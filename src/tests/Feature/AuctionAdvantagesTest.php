<?php

namespace Tests\Feature;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\SubmitBid;
use App\Enums\GamePhaseType;
use App\Events\GameStateChanged;
use App\Models\AuctionAdvantage;
use App\Models\CardInstance;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\ShopVisit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The advantage won at the auction works in every game, helps the team and never decides the game on its own.
 */
class AuctionAdvantagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(DatabaseSeeder::class);
    }

    /**
     * A game of three teams whose first team wins the auction (with the given advantage) for 200 points,
     * then plays an inauguration game that ends with the given scores.
     *
     * @param  array<int, int>  $scores  scores of the three teams, in team order
     * @return array{game: GameSession, teams: list<int>, players: list<Participant>}
     */
    private function playRound(string $advantage, array $scores, string $gameType = 'general_knowledge'): array
    {
        AuctionAdvantage::query()->update(['active' => false]);
        AuctionAdvantage::query()->where('key', $advantage)->update(['active' => true]);
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Avantages', 'team_count' => 3, 'max_participants' => 8, 'store_count' => 6,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600, 'card_inventory_limit' => 3,
            'mini_game_type_ids' => [MiniGameType::query()->where('slug', $gameType)->value('id')],
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $players = [];
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $players[] = $game->participants()->create([
                'team_id' => $team->id, 'nickname' => "Joueur {$index}", 'session_token_hash' => hash('sha256', self::token($game, $index)),
                'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now(),
            ]);
        }
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start'])->assertSessionHasNoErrors();
        $game->teams()->update(['points' => 1000]);
        $game->refresh()->update(['current_phase' => GamePhaseType::Auction, 'phase_deadline_at' => now()->addMinute()]);
        app(SubmitBid::class)->handle($game->fresh(), $players[0]->fresh(), 200, 'bid');

        $this->advance($game, 'auction');      // Auction → advantage reveal
        $this->advance($game, 'reveal');       // Advantage reveal → inauguration
        $session = MiniGameSession::query()->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        $session->update(['status' => 'completed']);
        foreach ($players as $index => $player) {
            $session->scores()->updateOrCreate(['team_id' => $player->team_id], ['score' => $scores[$index], 'response_time_ms' => 1000]);
        }
        $game->refresh()->update(['current_phase' => GamePhaseType::Ranking]);
        $this->advance($game, 'ranking');      // Ranking → rewards

        return ['game' => $game->fresh(), 'teams' => array_map(fn (Participant $player) => $player->team_id, $players), 'players' => $players];
    }

    private static function token(GameSession $game, int $index): string
    {
        return str_pad("{$game->id}x{$index}", 64, '0');
    }

    private function advance(GameSession $game, string $key): void
    {
        $game->refresh();
        app(AdvanceGamePhase::class)->handle($game, $game->state_version, $key);
    }

    private function points(GameSession $game, int $teamId): int
    {
        return (int) $game->teams()->whereKey($teamId)->value('points');
    }

    public function test_only_the_new_advantages_can_be_drawn(): void
    {
        $this->assertEqualsCanonicalizing(
            ['royal_bonus', 'bid_insurance', 'tie_crown', 'free_card', 'shop_pass'],
            AuctionAdvantage::query()->where('active', true)->pluck('key')->all(),
        );
        $this->assertTrue(AuctionAdvantage::query()->where('active', true)->whereNotNull('compatible_game_types')->doesntExist());
    }

    public function test_the_royal_bonus_raises_the_ranking_points_by_half(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->playRound('royal_bonus', [0, 900, 500]);

        // The bidder paid 200, then finished third: 100 points raised to 150.
        $this->assertSame(1000 - 200 + 150, $this->points($game, $teams[0]));
        $this->assertGreaterThanOrEqual(1300, $this->points($game, $teams[1]));
    }

    public function test_the_bid_insurance_gives_the_bid_back_when_the_team_does_not_win(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->playRound('bid_insurance', [0, 900, 500]);
        $this->assertSame(1000 - 200 + 100 + 200, $this->points($game, $teams[0]));

        // A winner keeps paying for the advantage.
        ['game' => $game, 'teams' => $teams] = $this->playRound('bid_insurance', [900, 0, 500]);
        $this->assertSame(1000 - 200 + 300, $this->points($game, $teams[0]));
    }

    public function test_the_tie_crown_wins_a_tie_for_first_place_and_gives_points(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->playRound('tie_crown', [900, 900, 900]);

        $session = MiniGameSession::query()->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        $this->assertSame($teams[0], $session->winner_team_id);
        $this->assertSame('tie_crown', $session->winner_tie_break['advantage']);
        $this->assertSame(1000 - 200 + 300 + 100, $this->points($game, $teams[0]));
    }

    public function test_the_tie_crown_does_not_beat_a_better_score(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->playRound('tie_crown', [500, 900, 900]);

        $session = MiniGameSession::query()->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        $this->assertNotSame($teams[0], $session->winner_team_id);
        $this->assertSame(1000 - 200 + 100 + 100, $this->points($game, $teams[0]));
    }

    public function test_the_free_card_gives_a_power_card_at_once(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->playRound('free_card', [0, 900, 500]);

        $this->assertSame(1, CardInstance::query()->where('game_session_id', $game->id)->where('owner_team_id', $teams[0])->where('status', 'owned')->count());
    }

    public function test_the_shop_pass_opens_the_shop_to_the_auction_winner(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->playRound('shop_pass', [0, 900, 500]);
        $this->advance($game, 'rewards');      // Rewards → power shop

        $this->assertSame(GamePhaseType::PowerShop, $game->fresh()->current_phase);
        $visitors = ShopVisit::query()->where('game_session_id', $game->id)->orderBy('selection_order')->pluck('team_id')->all();
        $this->assertSame([$teams[1], $teams[0]], $visitors);
    }

    public function test_the_ranking_screen_names_the_advantage(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->playRound('royal_bonus', [0, 900, 500]);
        $game->update(['current_phase' => GamePhaseType::Ranking]);

        $this->withCookie('rsa_reconnect', self::token($game, 1))->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('phase_data.auction_advantage.key', 'royal_bonus')
                ->where('phase_data.auction_advantage.team_id', $teams[0]));
    }

    public function test_the_closed_auction_reveals_every_bid_from_the_lowest(): void
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Mises', 'team_count' => 3, 'max_participants' => 8, 'store_count' => 6,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $players = [];
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $players[] = $game->participants()->create([
                'team_id' => $team->id, 'nickname' => "Joueur {$index}", 'session_token_hash' => hash('sha256', self::token($game, $index)),
                'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now(),
            ]);
        }
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start'])->assertSessionHasNoErrors();
        auth()->logout();
        $game->teams()->update(['points' => 1000]);
        $game->refresh()->update(['current_phase' => GamePhaseType::Auction, 'phase_deadline_at' => now()->addMinute()]);
        app(SubmitBid::class)->handle($game->fresh(), $players[1]->fresh(), 300, 'bid-1');
        app(SubmitBid::class)->handle($game->fresh(), $players[2]->fresh(), 120, 'bid-2');
        app(SubmitBid::class)->handle($game->fresh(), $players[0]->fresh(), 450, 'bid-0');

        // While it is open, nobody sees the amounts.
        $this->withCookie('rsa_reconnect', self::token($game, 1))->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->missing('phase_data.auction_result'));

        $this->advance($game, 'auction');
        $this->withCookie('rsa_reconnect', self::token($game, 1))->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('phase_data.auction_result.bids.0.amount', 120)
                ->where('phase_data.auction_result.bids.0.team.id', $players[2]->team_id)
                ->where('phase_data.auction_result.bids.2.amount', 450)
                ->where('phase_data.auction_result.winner.id', $players[0]->team_id));
    }
}
