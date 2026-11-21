<?php

namespace Tests\Feature;

use App\Domain\Games\CardActivationEngine;
use App\Domain\Games\PowerShopEngine;
use App\Enums\CardInstanceStatus;
use App\Enums\GamePhaseType;
use App\Enums\MiniGameStatus;
use App\Enums\UserRole;
use App\Events\GameStateChanged;
use App\Models\CardDefinition;
use App\Models\CardInstance;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\ShopVisit;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class GamePhaseFiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed([MiniGameCatalogSeeder::class, PowerCardCatalogSeeder::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createGame(): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Cartes royales', 'team_count' => 4, 'max_participants' => 8,
            'store_count' => 8, 'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60,
            'destiny_gift_enabled' => true, 'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600, 'card_inventory_limit' => 3,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $players = [];
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $token = bin2hex(random_bytes(32));
            $players[] = ['token' => $token, 'model' => Participant::query()->create([
                'game_session_id' => $game->id, 'team_id' => $team->id, 'nickname' => "C{$index}",
                'session_token_hash' => hash('sha256', $token), 'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now(),
            ])];
        }
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start-cards'])->assertRedirect();

        return ['game' => $game->fresh('settings'), 'organizer' => $organizer, 'players' => $players];
    }

    private function ranking(GameSession $game, array $scores): MiniGameSession
    {
        $round = $game->rounds()->firstOrFail();
        $session = MiniGameSession::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id,
            'mini_game_type_id' => MiniGameType::query()->firstOrFail()->id,
            'status' => MiniGameStatus::Completed, 'question_count' => 1, 'current_position' => 1,
            'started_at' => now(), 'completed_at' => now(),
        ]);
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $session->scores()->create(['team_id' => $team->id, 'score' => $scores[$index]]);
        }

        return $session;
    }

    private function giveCard(GameSession $game, int $teamId, string $key): CardInstance
    {
        $card = CardInstance::query()->where('game_session_id', $game->id)
            ->whereHas('stock.definition', fn ($query) => $query->where('key', $key))->where('status', 'available')->firstOrFail();
        $card->update(['owner_team_id' => $teamId, 'status' => CardInstanceStatus::Owned, 'acquired_at' => now()]);

        return $card->fresh('stock.definition');
    }

    public function test_catalog_has_twenty_three_types_and_twenty_five_unique_instances(): void
    {
        ['game' => $game] = $this->createGame();
        $this->assertDatabaseCount('card_definitions', 23);
        $this->assertSame(25, CardDefinition::query()->sum('default_stock'));
        $this->assertSame(25, $game->cardStocks()->withCount('instances')->get()->sum('instances_count'));
        $this->assertSame(2, CardDefinition::query()->whereIn('key', ['royal_shield', 'royal_intervention'])->count());
        $this->assertSame(4, CardDefinition::query()->whereIn('key', ['royal_shield', 'royal_intervention'])->sum('default_stock'));
    }

    public function test_admin_changes_only_future_prices_after_a_game_has_started(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->createGame();
        $organizer->update(['role' => UserRole::Admin]);
        $definition = CardDefinition::query()->where('key', 'royal_spy')->firstOrFail();
        $frozenPrice = $game->cardStocks()->where('card_definition_id', $definition->id)->value('price');

        $this->actingAs($organizer)->patch(route('cards.update', $definition), [
            'base_price' => $definition->base_price + 200,
            'default_stock' => 1,
            'active' => true,
        ])->assertRedirect();

        $this->assertSame($frozenPrice + 200, $definition->fresh()->base_price);
        $this->assertSame($frozenPrice, $game->cardStocks()->where('card_definition_id', $definition->id)->value('price'));
    }

    public function test_shop_offers_two_visible_cards_and_purchase_is_atomic_and_idempotent(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame();
        $this->ranking($game, [400, 300, 200, 100]);
        $players[0]['model']->team()->update(['points' => 5000]);
        $game->update(['current_phase' => GamePhaseType::PowerShop, 'phase_deadline_at' => now()->addMinute()]);
        app(PowerShopEngine::class)->start($game);
        $visit = ShopVisit::query()->where('team_id', $players[0]['model']->team_id)->firstOrFail();
        $this->assertCount(2, $visit->visible_card_instance_ids);
        $card = CardInstance::query()->with('stock')->findOrFail($visit->visible_card_instance_ids[0]);
        $before = $players[0]['model']->team->fresh()->points;

        $payload = ['card_instance_id' => $card->id, 'mystery' => false, 'idempotency_key' => 'buy-visible'];
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.shop.purchase', $game), $payload)->assertRedirect();
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.shop.purchase', $game), $payload)->assertRedirect();

        $this->assertSame(CardInstanceStatus::Owned, $card->fresh()->status);
        $this->assertSame($players[0]['model']->team_id, $card->fresh()->owner_team_id);
        $this->assertSame($before - $card->stock->price, $players[0]['model']->team->fresh()->points);
        $this->assertDatabaseCount('point_transactions', 1);
    }

    public function test_mystery_box_never_returns_one_of_the_two_visible_cards(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame();
        $this->ranking($game, [400, 300, 200, 100]);
        $players[0]['model']->team()->update(['points' => 5000]);
        $game->update(['current_phase' => GamePhaseType::PowerShop]);
        app(PowerShopEngine::class)->start($game);
        $visit = ShopVisit::query()->where('team_id', $players[0]['model']->team_id)->firstOrFail();

        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.shop.purchase', $game), [
            'card_instance_id' => null, 'mystery' => true, 'idempotency_key' => 'buy-mystery',
        ])->assertRedirect();

        $visit->refresh();
        $this->assertNotContains($visit->purchased_card_instance_id, $visit->visible_card_instance_ids);
        $this->assertSame(600, $game->settings->mystery_box_price);
    }

    public function test_organizer_can_close_shop_when_player_does_not_choose_a_card(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'players' => $players] = $this->createGame();
        $session = $this->ranking($game, [400, 300, 200, 100]);
        $session->update(['winner_team_id' => $players[0]['model']->team_id]);
        $game->update(['current_phase' => GamePhaseType::PowerShop, 'phase_deadline_at' => now()->addMinute()]);
        app(PowerShopEngine::class)->start($game);
        $visit = ShopVisit::query()->where('team_id', $players[0]['model']->team_id)->firstOrFail();

        $this->actingAs($organizer)->post(route('games.advance', $game), [
            'expected_version' => $game->fresh()->state_version,
            'idempotency_key' => 'organizer-closes-unanswered-shop',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertSame('skipped', $visit->fresh()->status->value);
        $this->assertNotNull($visit->fresh()->completed_at);
        $this->assertSame(GamePhaseType::StoreDistribution, $game->fresh()->current_phase);
        $this->assertDatabaseCount('card_instances', 25);
        $this->assertDatabaseHas('game_event_logs', ['event_type' => 'shop.pending_visits_closed']);
    }

    public function test_hostile_card_can_be_cancelled_for_one_target_by_royal_shield(): void
    {
        Carbon::setTestNow('2026-11-20 18:00:00');
        ['game' => $game, 'players' => $players] = $this->createGame();
        $attacker = $players[0]['model'];
        $target = $players[1]['model'];
        $attacker->team()->update(['points' => 100]);
        $target->team()->update(['points' => 900]);
        $robbery = $this->giveCard($game, $attacker->team_id, 'total_robbery');
        $shield = $this->giveCard($game, $target->team_id, 'royal_shield');
        $game->update(['current_phase' => GamePhaseType::Rewards]);

        $activation = app(CardActivationEngine::class)->activate($game, $attacker, $robbery->id, [$target->team_id], [], 'activate-robbery');
        $this->assertSame('pending_reaction', $activation->status->value);
        app(CardActivationEngine::class)->react($game, $target, $activation->id, $shield->id, $target->team_id, 'cancel', 'shield-reaction');
        Carbon::setTestNow('2026-11-20 18:00:11');
        app(CardActivationEngine::class)->resolve($activation);

        $this->assertSame(100, $attacker->team->fresh()->points);
        $this->assertSame(900, $target->team->fresh()->points);
        $this->assertSame(CardInstanceStatus::Used, $robbery->fresh()->status);
        $this->assertSame(CardInstanceStatus::Used, $shield->fresh()->status);
    }

    public function test_unopposed_half_and_half_transfers_half_the_target_balance(): void
    {
        Carbon::setTestNow('2026-11-20 19:00:00');
        ['game' => $game, 'players' => $players] = $this->createGame();
        $attacker = $players[0]['model'];
        $target = $players[1]['model'];
        $target->team()->update(['points' => 901]);
        $card = $this->giveCard($game, $attacker->team_id, 'half_and_half');
        $game->update(['current_phase' => GamePhaseType::Rewards]);
        $activation = app(CardActivationEngine::class)->activate($game, $attacker, $card->id, [$target->team_id], [], 'activate-half');
        Carbon::setTestNow('2026-11-20 19:00:11');
        app(CardActivationEngine::class)->resolve($activation);

        $this->assertSame(450, $attacker->team->fresh()->points);
        $this->assertSame(451, $target->team->fresh()->points);
        $this->assertDatabaseCount('point_transactions', 2);
    }

    public function test_royal_intervention_protects_one_other_target_of_a_multi_team_power(): void
    {
        Carbon::setTestNow('2026-11-20 20:00:00');
        ['game' => $game, 'players' => $players] = $this->createGame();
        $attacker = $players[0]['model'];
        foreach (array_slice($players, 1) as $player) {
            $player['model']->team()->update(['points' => 200]);
        }
        $tax = $this->giveCard($game, $attacker->team_id, 'royal_tax');
        $intervention = $this->giveCard($game, $players[3]['model']->team_id, 'royal_intervention');
        $game->update(['current_phase' => GamePhaseType::Rewards]);
        $activation = app(CardActivationEngine::class)->activate($game, $attacker, $tax->id, [], [], 'activate-tax');

        $this->withCookie('rsa_reconnect', $players[3]['token'])->get(route('games.play', $game))->assertOk();
        app(CardActivationEngine::class)->react(
            $game,
            $players[3]['model'],
            $activation->id,
            $intervention->id,
            $players[1]['model']->team_id,
            'cancel',
            'intervene-for-other',
        );
        Carbon::setTestNow('2026-11-20 20:00:11');
        app(CardActivationEngine::class)->resolve($activation);

        $this->assertSame(200, $players[1]['model']->team->fresh()->points);
        $this->assertSame(100, $players[2]['model']->team->fresh()->points);
        $this->assertSame(100, $players[3]['model']->team->fresh()->points);
        $this->assertSame(200, $attacker->team->fresh()->points);
    }
}
