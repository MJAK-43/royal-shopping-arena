<?php

namespace Tests\Feature;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\SpecialEventEngine;
use App\Enums\CardInstanceStatus;
use App\Enums\GamePhaseType;
use App\Enums\MiniGameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\SurpriseEvent;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GamePhaseSixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed([MiniGameCatalogSeeder::class, PowerCardCatalogSeeder::class]);
    }

    private function createGame(int $teamCount = 5): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Événements royaux',
            'team_count' => $teamCount,
            'max_participants' => max(8, $teamCount),
            'store_count' => 8,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 60,
            'destiny_gift_enabled' => true,
            'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600,
            'card_inventory_limit' => 3,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $players = [];
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $token = bin2hex(random_bytes(32));
            $players[] = ['token' => $token, 'model' => Participant::query()->create([
                'game_session_id' => $game->id,
                'team_id' => $team->id,
                'nickname' => "Capitaine {$index}",
                'session_token_hash' => hash('sha256', $token),
                'is_captain' => true,
                'is_ready' => true,
                'last_seen_at' => now(),
            ])];
        }
        $this->actingAs($organizer)->post(route('games.start', $game), [
            'expected_version' => 0,
            'idempotency_key' => 'start-events',
        ])->assertRedirect();

        return ['game' => $game->fresh('settings'), 'organizer' => $organizer, 'players' => $players];
    }

    private function enterSurprise(GameSession $game): SurpriseEvent
    {
        $game->update(['current_phase' => GamePhaseType::SurpriseEvent, 'phase_deadline_at' => now()->addMinute()]);

        return app(SpecialEventEngine::class)->startDestinyGift($game->fresh()) ?? throw new \RuntimeException('Expected a destiny event.');
    }

    public function test_destiny_gift_triggers_once_at_five_and_three_active_teams(): void
    {
        ['game' => $five] = $this->createGame(5);
        $first = $this->enterSurprise($five);
        $again = app(SpecialEventEngine::class)->startDestinyGift($five);

        $this->assertSame($first->id, $again?->id);
        $this->assertSame(5, $first->active_team_threshold);
        $this->assertSame(1, $five->surpriseEvents()->where('trigger_key', 'destiny:5')->count());

        ['game' => $three] = $this->createGame(3);
        $event = $this->enterSurprise($three);
        $this->assertSame(3, $event->active_team_threshold);
    }

    public function test_secret_vote_allows_self_vote_and_majority_selects_the_recipient(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame();
        $event = $this->enterSurprise($game);
        $targetId = $players[0]['model']->team_id;

        foreach ($players as $index => $player) {
            $target = $index < 3 ? $targetId : $player['model']->team_id;
            app(SpecialEventEngine::class)->vote($game, $player['model'], $target, "vote-{$index}");
        }

        $event->refresh();
        $this->assertSame('ready_to_open', $event->status);
        $this->assertSame($targetId, $event->recipient_team_id);
        $this->assertSame($targetId, $event->votes()->where('voter_team_id', $targetId)->value('target_team_id'));

        $response = $this->withCookie('rsa_reconnect', $players[1]['token'])->get(route('games.play', $game));
        $response->assertOk()->assertDontSee('target_team_id');
    }

    public function test_only_recipient_opens_box_and_point_penalty_never_goes_below_zero(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame();
        $event = $this->enterSurprise($game);
        $recipient = $players[0]['model'];
        $recipient->team()->update(['points' => 150]);
        $game->stores()->get()->each(fn ($store, $index) => $store->update([
            'owner_team_id' => $players[$index % count($players)]['model']->team_id,
            'status' => 'owned',
        ]));
        $game->cardStocks()->with('instances')->get()->each(fn ($stock) => $stock->instances()->update(['status' => CardInstanceStatus::Destroyed]));

        foreach ($players as $index => $player) {
            app(SpecialEventEngine::class)->vote($game, $player['model'], $recipient->team_id, "penalty-vote-{$index}");
        }

        $this->expectException(ValidationException::class);
        try {
            app(SpecialEventEngine::class)->openDestinyGift($game, $players[1]['model'], 'wrong-opener');
        } finally {
            $event = app(SpecialEventEngine::class)->openDestinyGift($game, $recipient, 'right-opener');
            $this->assertSame('point_penalty', $event->reward_type);
            $this->assertSame(0, $recipient->team->fresh()->points);
            $this->assertSame(-150, $event->reward_payload['amount']);
        }
    }

    public function test_expired_vote_is_resolved_with_a_verifiable_tie_break_before_phase_can_continue(): void
    {
        ['game' => $game] = $this->createGame();
        $event = $this->enterSurprise($game);
        $version = $game->fresh()->state_version;

        app(AdvanceGamePhase::class)->handle($game->fresh(), $version, 'close-empty-vote');

        $event->refresh();
        $this->assertSame('ready_to_open', $event->status);
        $this->assertCount(5, $event->tie_break['candidate_team_ids']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $event->tie_break['nonce']);
        $this->assertSame(GamePhaseType::SurpriseEvent, $game->fresh()->current_phase);
    }

    public function test_last_place_revenge_is_once_from_round_two_and_grants_a_free_available_card(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(4);
        $round = $game->rounds()->create(['number' => 2, 'started_at' => now()]);
        $game->update(['current_round' => 2, 'current_phase' => GamePhaseType::Rewards]);
        $game->settings()->update(['last_place_revenge_round' => 2]);
        $session = MiniGameSession::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $round->id,
            'mini_game_type_id' => MiniGameType::query()->firstOrFail()->id,
            'status' => MiniGameStatus::Completed,
            'question_count' => 1,
            'current_position' => 1,
            'started_at' => now(),
            'completed_at' => now(),
        ]);
        foreach ([400, 300, 200, 100] as $index => $score) {
            $session->scores()->create(['team_id' => $players[$index]['model']->team_id, 'score' => $score]);
        }

        $event = app(SpecialEventEngine::class)->resolveLastPlaceRevenge($game->fresh('settings'));
        $again = app(SpecialEventEngine::class)->resolveLastPlaceRevenge($game->fresh('settings'));

        $this->assertSame($event?->id, $again?->id);
        $this->assertSame($players[3]['model']->team_id, $event?->recipient_team_id);
        $this->assertSame('power_card', $event?->reward_type);
        $this->assertFalse($players[3]['model']->team->fresh()->is_immune);
        $this->assertDatabaseHas('card_instances', [
            'id' => $event?->reward_payload['card_instance_id'],
            'owner_team_id' => $players[3]['model']->team_id,
            'status' => CardInstanceStatus::Owned->value,
        ]);
        $this->assertSame(1, $game->surpriseEvents()->where('type', 'last_place_revenge')->count());
    }
}
