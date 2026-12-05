<?php

namespace Tests\Feature;

use App\Domain\Games\Bots\BotRoster;
use App\Domain\Games\CardActivationEngine;
use App\Domain\Games\LiquidationEngine;
use App\Domain\Games\MiniGameSelector;
use App\Enums\CardActivationStatus;
use App\Enums\CardInstanceStatus;
use App\Enums\DistributionStatus;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\LiquidationStatus;
use App\Enums\ShopVisitStatus;
use App\Events\GameStateChanged;
use App\Models\CardActivation;
use App\Models\CardInstance;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\ShopVisit;
use App\Models\StoreDistributionBatch;
use App\Models\User;
use Database\Seeders\AuctionAdvantageSeeder;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RestartCardsAndVarietyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed([MiniGameCatalogSeeder::class, PowerCardCatalogSeeder::class]);
        if (class_exists(AuctionAdvantageSeeder::class)) {
            $this->seed(AuctionAdvantageSeeder::class);
        }
    }

    /** @return array{game: GameSession, organizer: User, players: list<array{token: string, model: Participant}>} */
    private function createGame(int $teamCount = 4, bool $start = true): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Partie à relancer',
            'team_count' => $teamCount,
            'max_participants' => 8,
            'store_count' => 8,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 60,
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
        if ($start) {
            $this->actingAs($organizer)->post(route('games.start', $game), [
                'expected_version' => 0,
                'idempotency_key' => 'start-restart-test',
            ])->assertRedirect();
        }

        return ['game' => $game->fresh('settings'), 'organizer' => $organizer, 'players' => $players];
    }

    private function giveCard(GameSession $game, int $teamId, string $key): CardInstance
    {
        $card = CardInstance::query()->where('game_session_id', $game->id)
            ->whereHas('stock.definition', fn ($query) => $query->where('key', $key))->where('status', 'available')->firstOrFail();
        $card->update(['owner_team_id' => $teamId, 'status' => CardInstanceStatus::Owned, 'acquired_at' => now()]);

        return $card->fresh('stock.definition');
    }

    public function test_the_organiser_restarts_a_game_with_the_same_teams_and_players(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'players' => $players] = $this->createGame(4, false);
        // Two computer players replace two of the people before the start.
        $players[2]['model']->delete();
        $players[3]['model']->delete();
        app(BotRoster::class)->fill($game->fresh(), 'hard');
        $game->teams()->orderBy('id')->first()->update(['name' => 'Les Rois', 'name_customized' => true]);
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start'])
            ->assertRedirect();
        $game->refresh()->teams()->orderBy('id')->first()->update(['points' => 900]);

        $response = $this->actingAs($organizer)->post(route('games.restart', $game), [
            'expected_version' => $game->state_version,
            'idempotency_key' => 'restart-1',
        ]);

        $game->refresh();
        $new = GameSession::query()->findOrFail($game->restarted_as_id);
        $response->assertRedirect(route('games.lobby', $new));
        $this->assertSame(GameStatus::Cancelled, $game->status);
        $this->assertSame(GameStatus::Lobby, $new->status);
        $this->assertSame($game->settings->store_count, $new->settings->store_count);
        $this->assertSame(['Les Rois', 'Équipe 2', 'Équipe 3', 'Équipe 4'], $new->teams()->orderBy('id')->pluck('name')->all());
        $this->assertSame([0, 0, 0, 0], $new->teams()->orderBy('id')->pluck('points')->map(fn ($points) => (int) $points)->all());
        $this->assertSame(4, $new->participants()->count());
        $this->assertSame(2, $new->participants()->where('is_bot', true)->count());
        $this->assertSame(0, $game->participants()->count());
        $this->assertSame(4, $new->participants()->whereIn('team_id', $new->teams()->pluck('id'))->distinct()->count('team_id'));

        // A player still on the old game page is sent to the new lobby, where their cookie works.
        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', $game))->assertRedirect(route('games.lobby', $new));
        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.lobby', $new))->assertOk();

        // Retrying the same restart does not create another game.
        $this->actingAs($organizer)->post(route('games.restart', $game), ['expected_version' => $game->state_version, 'idempotency_key' => 'restart-2'])
            ->assertRedirect(route('games.lobby', $new));
        $this->assertSame(2, GameSession::query()->count());

        // The new game starts normally with the same players.
        $this->actingAs($organizer)->post(route('games.start', $new), ['expected_version' => $new->fresh()->state_version, 'idempotency_key' => 'start-again'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(GameStatus::InProgress, $new->fresh()->status);
    }

    public function test_a_game_in_the_lobby_cannot_be_restarted(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->createGame(2, false);

        $this->actingAs($organizer)->from(route('games.lobby', $game))->post(route('games.restart', $game), [
            'expected_version' => $game->state_version,
            'idempotency_key' => 'restart-lobby',
        ])->assertSessionHasErrors('game');
        $this->assertNull($game->fresh()->restarted_as_id);
    }

    public function test_black_market_is_refused_with_a_message_when_the_target_has_no_card(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame();
        $game->update(['current_phase' => GamePhaseType::Rewards]);
        $card = $this->giveCard($game, $players[0]['model']->team_id, 'black_market');

        $this->withCookie('rsa_reconnect', $players[0]['token'])->from(route('games.play', $game))->post(route('games.cards.activate', $game), [
            'card_instance_id' => $card->id,
            'target_team_ids' => [$players[1]['model']->team_id],
            'idempotency_key' => 'black-market-empty',
        ])->assertSessionHasErrors(['card' => 'Équipe 2 ne possède aucune carte inutilisée à voler.']);

        $this->assertSame(CardInstanceStatus::Owned, $card->fresh()->status);
        $this->assertSame(0, CardActivation::query()->count());
    }

    public function test_a_card_tied_to_a_moment_explains_when_it_can_be_played(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame();
        $game->update(['current_phase' => GamePhaseType::Rewards]);
        $card = $this->giveCard($game, $players[0]['model']->team_id, 'veto_right');

        $this->withCookie('rsa_reconnect', $players[0]['token'])->from(route('games.play', $game))->post(route('games.cards.activate', $game), [
            'card_instance_id' => $card->id,
            'idempotency_key' => 'veto-too-early',
        ])->assertSessionHasErrors('card');

        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.inventory.0.can_activate', false)
                ->where('cards.inventory.0.windows_label', "Choix de l'adversaire"));
    }

    public function test_a_card_whose_effect_does_not_depend_on_the_moment_is_usable_at_any_phase(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame();
        $game->update(['current_phase' => GamePhaseType::StoreDistribution]);
        $spy = $this->giveCard($game, $players[0]['model']->team_id, 'royal_spy');

        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.inventory.0.can_activate', true)
                ->where('cards.inventory.0.windows_label', 'À tout moment'));
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.cards.activate', $game), [
            'card_instance_id' => $spy->id,
            'target_team_ids' => [$players[1]['model']->team_id],
            'idempotency_key' => 'spy-anytime',
        ])->assertSessionHasNoErrors();

        $this->assertSame(CardInstanceStatus::Used, $spy->fresh()->status);
        $this->assertSame($players[1]['model']->team_id, CardActivation::query()->firstOrFail()->effect_payload['revealed_team_id']);
    }

    public function test_black_market_steals_a_card_after_the_reaction_window_and_blocks_the_phase_until_then(): void
    {
        ['game' => $game, 'players' => $players, 'organizer' => $organizer] = $this->createGame();
        $game->update(['current_phase' => GamePhaseType::Rewards]);
        $card = $this->giveCard($game, $players[0]['model']->team_id, 'black_market');
        $loot = $this->giveCard($game, $players[1]['model']->team_id, 'royal_spy');

        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.cards.activate', $game), [
            'card_instance_id' => $card->id,
            'target_team_ids' => [$players[1]['model']->team_id],
            'idempotency_key' => 'black-market-go',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $activation = CardActivation::query()->firstOrFail();
        $this->assertSame(CardActivationStatus::PendingReaction, $activation->status);

        // The game waits for the card before moving on.
        $this->actingAs($organizer)->post(route('games.advance', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'advance-blocked'])
            ->assertSessionHasErrors('card');
        $this->assertSame(GamePhaseType::Rewards, $game->fresh()->current_phase);

        $this->travel(11)->seconds();
        $this->artisan('cards:resolve-expired')->assertSuccessful();

        $this->assertSame(CardActivationStatus::Resolved, $activation->fresh()->status);
        $this->assertSame($players[0]['model']->team_id, $loot->fresh()->owner_team_id);
        $this->assertSame(CardInstanceStatus::Used, $card->fresh()->status);
        $this->withCookie('rsa_reconnect', $players[2]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.recent_activations.0.card', 'Marché Noir')
                ->where('cards.recent_activations.0.result', 'Une carte a été volée.'));
    }

    public function test_a_card_that_can_no_longer_apply_never_blocks_the_game(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame();
        $game->update(['current_phase' => GamePhaseType::Rewards]);
        $card = $this->giveCard($game, $players[0]['model']->team_id, 'black_market');
        $loot = $this->giveCard($game, $players[1]['model']->team_id, 'royal_spy');
        $activation = app(CardActivationEngine::class)->activate($game, $players[0]['model'], $card->id, [$players[1]['model']->team_id], [], 'black-market-race');
        // During the reaction window, the target plays its only card.
        $loot->update(['status' => CardInstanceStatus::Used]);

        $this->travel(11)->seconds();
        $this->artisan('cards:resolve-expired')->assertSuccessful();

        $activation->refresh();
        $this->assertSame(CardActivationStatus::Resolved, $activation->status);
        $this->assertArrayHasKey('failed', $activation->effect_payload);
        // The card had no effect: its team gets it back.
        $this->assertSame(CardInstanceStatus::Owned, $card->fresh()->status);
        $this->assertFalse($game->cardActivations()->where('status', 'pending_reaction')->exists());
    }

    public function test_an_inauguration_never_replays_the_previous_inauguration_or_duel_game(): void
    {
        ['game' => $game] = $this->createGame(3);
        $playable = MiniGameType::query()->where('active', true)->whereIn('gameplay_scope', ['inauguration', 'both'])
            ->whereNotIn('slug', ['rock_paper_scissors', 'royal_duel', 'royal_number', 'royal_coin_flip', 'color_war'])->pluck('id')->take(3)->values();
        $game->settings->update(['mini_game_type_ids' => $playable->all()]);
        $round = $game->rounds()->firstOrFail();
        $game->miniGameSessions()->create([
            'game_round_id' => $round->id, 'mini_game_type_id' => $playable[0], 'status' => 'completed', 'question_count' => 1, 'started_at' => now(),
        ]);
        LiquidationMatch::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'selector_team_id' => $game->teams()->value('id'),
            'status' => LiquidationStatus::Resolved, 'mini_game_type_id' => $playable[1],
        ]);

        foreach (range(1, 15) as $attempt) {
            $this->assertSame($playable[2], app(MiniGameSelector::class)->choose($game->fresh('settings'), 2)->id);
        }
    }

    public function test_a_liquidation_never_replays_the_previous_duel_game(): void
    {
        ['game' => $game] = $this->createGame(3);
        $duelGames = MiniGameType::query()->where('active', true)->whereIn('gameplay_scope', ['liquidation', 'both'])
            ->whereHas('contents', fn ($query) => $query->where('active', true), '>=', 3)->pluck('id');
        $this->assertGreaterThanOrEqual(3, $duelGames->count());
        $teams = $game->teams()->orderBy('id')->pluck('id');

        foreach (range(1, 10) as $attempt) {
            // One liquidation per round: the previous one, then the current one.
            $previousRound = $game->rounds()->create(['number' => 2 * $attempt, 'started_at' => now()]);
            $round = $game->rounds()->create(['number' => 2 * $attempt + 1, 'started_at' => now()]);
            $game->update(['current_round' => $round->number]);
            $previous = LiquidationMatch::query()->create([
                'game_session_id' => $game->id, 'game_round_id' => $previousRound->id, 'selector_team_id' => $teams[0],
                'status' => LiquidationStatus::Resolved, 'mini_game_type_id' => $duelGames[$attempt % $duelGames->count()],
            ]);
            $current = LiquidationMatch::query()->create([
                'game_session_id' => $game->id, 'game_round_id' => $round->id, 'selector_team_id' => $teams[0],
                'first_team_id' => $teams[1], 'second_team_id' => $teams[2], 'status' => LiquidationStatus::InProgress, 'question_count' => 3,
            ]);
            $game->update(['current_phase' => GamePhaseType::Liquidation]);
            app(LiquidationEngine::class)->start($game->fresh('settings'));

            $this->assertNotSame($previous->mini_game_type_id, $current->fresh()->mini_game_type_id);
            $current->update(['status' => LiquidationStatus::Resolved]);
        }
    }

    public function test_the_winner_keeps_at_most_one_store_and_gives_one_per_team(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(4);
        $round = $game->rounds()->firstOrFail();
        $winner = $players[0]['model'];
        $stores = $game->stores()->orderBy('id')->limit(2)->get();
        $batch = StoreDistributionBatch::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'winner_team_id' => $winner->team_id,
            'store_count' => 2, 'status' => DistributionStatus::Pending,
        ]);
        foreach ($stores as $store) {
            $batch->allocations()->create(['store_id' => $store->id]);
        }
        $game->update(['current_phase' => GamePhaseType::StoreDistribution]);
        $submit = fn (array $teamIds, string $key) => $this->withCookie('rsa_reconnect', $players[0]['token'])->from(route('games.play', $game))
            ->post(route('games.distribution', $game), [
                'allocations' => $stores->values()->map(fn ($store, $index) => ['store_id' => $store->id, 'team_id' => $teamIds[$index]])->all(),
                'immune_store_id' => $stores[0]->id,
                'idempotency_key' => $key,
            ]);

        // Both stores for the winner: refused.
        $submit([$winner->team_id, $winner->team_id], 'keep-both')->assertSessionHasErrors('allocations');
        // Both stores for the same opponent: refused.
        $submit([$players[1]['model']->team_id, $players[1]['model']->team_id], 'same-opponent')->assertSessionHasErrors('allocations');
        $this->assertSame(0, $game->stores()->whereNotNull('owner_team_id')->count());

        // Giving everything away, one store per team, is allowed.
        $submit([$players[1]['model']->team_id, $players[2]['model']->team_id], 'one-each')->assertSessionHasNoErrors();
        $this->assertSame([$players[1]['model']->team_id, $players[2]['model']->team_id], $stores->map(fn ($store) => $store->fresh()->owner_team_id)->all());
    }

    public function test_the_shop_stays_open_briefly_so_a_player_can_use_a_card_only_usable_there(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(3);
        $round = $game->rounds()->firstOrFail();
        $spy = $this->giveCard($game, $players[0]['model']->team_id, 'royal_spy');
        // A card that only works in the shop.
        $spy->stock->definition->update(['activation_windows' => ['power_shop']]);
        $game->update(['current_phase' => GamePhaseType::PowerShop, 'phase_deadline_at' => now()->addMinutes(3)]);
        $visit = ShopVisit::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'team_id' => $players[0]['model']->team_id,
            'selection_order' => 1, 'status' => ShopVisitStatus::Open,
        ]);
        $visit->update(['visible_card_instance_ids' => CardInstance::query()->where('game_session_id', $game->id)->where('status', 'available')->limit(2)->pluck('id')->all()]);

        // The last visit ends: the shop does not close at once, the spy can still be played.
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.shop.skip', $game), ['idempotency_key' => 'skip-shop'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($game->fresh()->phase_deadline_at->between(now()->addSeconds(13), now()->addSeconds(16)));
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.cards.activate', $game), [
            'card_instance_id' => $spy->id,
            'target_team_ids' => [$players[1]['model']->team_id],
            'idempotency_key' => 'spy-in-shop',
        ])->assertSessionHasNoErrors();
        $this->assertSame(CardInstanceStatus::Used, $spy->fresh()->status);
    }

    public function test_the_shop_closes_at_once_when_no_player_holds_a_shop_card(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(3);
        $round = $game->rounds()->firstOrFail();
        $game->update(['current_phase' => GamePhaseType::PowerShop, 'phase_deadline_at' => now()->addMinutes(3)]);
        ShopVisit::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'team_id' => $players[0]['model']->team_id,
            'selection_order' => 1, 'status' => ShopVisitStatus::Open, 'visible_card_instance_ids' => [],
        ]);

        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.shop.skip', $game), ['idempotency_key' => 'skip-shop'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($game->fresh()->phase_deadline_at->lte(now()));
    }

    public function test_every_player_and_the_main_screen_see_what_a_played_card_does_and_whom_it_targets(): void
    {
        ['game' => $game, 'players' => $players, 'organizer' => $organizer] = $this->createGame(4);
        $game->update(['current_phase' => GamePhaseType::Rewards]);
        $card = $this->giveCard($game, $players[0]['model']->team_id, 'black_market');
        $this->giveCard($game, $players[1]['model']->team_id, 'royal_spy');
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.cards.activate', $game), [
            'card_instance_id' => $card->id,
            'target_team_ids' => [$players[1]['model']->team_id],
            'idempotency_key' => 'announce-black-market',
        ])->assertSessionHasNoErrors();

        // A player who is not involved, during the reaction window.
        $this->withCookie('rsa_reconnect', $players[3]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.announcement.card', 'Marché Noir')->where('cards.announcement.card_key', 'black_market')
                ->where('cards.announcement.source', 'Capitaine 0')
                ->where('cards.announcement.targets', ['Capitaine 1'])
                ->where('cards.announcement.status', 'pending_reaction')
                ->where('cards.announcement.description', "Vole au hasard une carte inutilisée d'un adversaire."));

        $this->travel(11)->seconds();
        $this->artisan('cards:resolve-expired')->assertSuccessful();

        // The main screen shows the result.
        $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.announcement.status', 'resolved')
                ->where('cards.announcement.result', 'Une carte a été volée.'));

        // The announcement goes away a little later.
        $this->travel(30)->seconds();
        $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.announcement', null));
    }

    public function test_the_spy_report_names_the_spied_team_and_stays_private_to_its_player(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(3);
        $game->update(['current_phase' => GamePhaseType::StoreDistribution]);
        $spy = $this->giveCard($game, $players[0]['model']->team_id, 'royal_spy');
        $this->giveCard($game, $players[1]['model']->team_id, 'black_market');
        $players[1]['model']->team->update(['points' => 1250]);

        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.cards.activate', $game), [
            'card_instance_id' => $spy->id,
            'target_team_ids' => [$players[1]['model']->team_id],
            'idempotency_key' => 'spy-report',
        ])->assertSessionHasNoErrors();

        // The spy's team, which has no card left, still sees the report, in the notification and on the page.
        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.inventory', [])
                ->where('cards.latest_reveal.team', 'Capitaine 1')
                ->where('cards.latest_reveal.points', 1250)
                ->where('cards.latest_reveal.cards.0.name', 'Marché Noir')
                ->where('cards.announcement.report.team', 'Capitaine 1'));

        // The other players see that a spy was played, not what it revealed.
        $this->withCookie('rsa_reconnect', $players[2]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.announcement.card', 'Espion Royal')
                ->where('cards.announcement.targets', ['Capitaine 1'])
                ->missing('cards.announcement.report')
                ->where('cards.latest_reveal', null));
    }

    public function test_an_organiser_click_on_a_game_that_changed_meanwhile_gets_a_readable_message(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->createGame(2);
        $stale = $game->state_version;
        $game->increment('state_version');

        $this->actingAs($organizer)->from(route('games.play', $game))->withHeaders(['X-Inertia' => 'true'])
            ->post(route('games.advance', $game), ['expected_version' => $stale, 'idempotency_key' => 'stale-advance'])
            ->assertRedirect(route('games.play', $game))
            ->assertSessionHasErrors(['conflict' => 'La partie a changé entre-temps : la page est à jour, recommencez si besoin.']);

        // A JSON client (a computer player) still gets the plain conflict status.
        $this->flushHeaders()->actingAs($organizer)->postJson(route('games.advance', $game), ['expected_version' => $stale, 'idempotency_key' => 'stale-advance-json'])
            ->assertStatus(409);
    }

    public function test_the_spy_report_is_kept_for_the_round_it_was_played_in(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(3);
        $game->update(['current_phase' => GamePhaseType::StoreDistribution]);
        $spy = $this->giveCard($game, $players[0]['model']->team_id, 'royal_spy');
        app(CardActivationEngine::class)->activate($game->fresh(), $players[0]['model'], $spy->id, [$players[1]['model']->team_id], [], 'spy-round');

        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.latest_reveal.team', 'Capitaine 1'));

        $game->rounds()->create(['number' => 2, 'started_at' => now()]);
        $game->update(['current_round' => 2]);
        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.latest_reveal', null));
    }

    public function test_everyone_sees_the_standings_at_the_end_of_a_liquidation(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(4);
        $round = $game->rounds()->firstOrFail();
        $teams = collect($players)->map(fn ($player) => $player['model']->team)->values();
        $teams[0]->update(['points' => 300]);
        $teams[1]->update(['points' => 900]);
        $teams[2]->update(['points' => 50, 'is_immune' => true]);
        $teams[3]->update(['points' => 0, 'status' => 'eliminated']);
        $stores = $game->stores()->orderBy('id')->get();
        $stores[0]->update(['owner_team_id' => $teams[0]->id]);
        $stores[1]->update(['owner_team_id' => $teams[0]->id]);
        $stores[2]->update(['owner_team_id' => $teams[2]->id]);
        LiquidationMatch::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'selector_team_id' => $teams[2]->id,
            'first_team_id' => $teams[0]->id, 'second_team_id' => $teams[3]->id, 'winner_team_id' => $teams[0]->id,
            'loser_team_id' => $teams[3]->id, 'status' => LiquidationStatus::Resolved,
        ]);
        $game->update(['current_phase' => GamePhaseType::Resolution]);

        // A player sees every team's points and stores, not only their own.
        $this->withCookie('rsa_reconnect', $players[1]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('phase_data.liquidation.standings.0.name', 'Capitaine 0')
                ->where('phase_data.liquidation.standings.0.stores_count', 2)
                ->where('phase_data.liquidation.standings.0.points', 300)
                ->where('phase_data.liquidation.standings.1.name', 'Capitaine 2')
                ->where('phase_data.liquidation.standings.1.is_immune', true)
                ->where('phase_data.liquidation.standings.2.name', 'Capitaine 1')
                ->where('phase_data.liquidation.standings.2.points', 900)
                ->where('phase_data.liquidation.standings.3.status', 'eliminated'));
    }

    public function test_an_organiser_goes_through_every_game_before_one_comes_back_across_their_games(): void
    {
        ['game' => $first, 'organizer' => $organizer] = $this->createGame(3);
        $playable = MiniGameType::query()->where('active', true)->whereIn('gameplay_scope', ['inauguration', 'both'])
            ->whereNotIn('slug', ['rock_paper_scissors', 'royal_duel', 'royal_number', 'royal_coin_flip', 'color_war'])->pluck('id')->take(3)->values();
        $first->settings->update(['mini_game_type_ids' => $playable->all()]);
        foreach ([$playable[0], $playable[1]] as $index => $typeId) {
            $round = $first->rounds()->create(['number' => $index + 2, 'started_at' => now()]);
            $first->miniGameSessions()->create(['game_round_id' => $round->id, 'mini_game_type_id' => $typeId, 'status' => 'completed', 'question_count' => 1, 'started_at' => now()]);
        }

        // A new game of the same organiser (a restart): the game not played yet comes first.
        $this->actingAs($organizer)->post(route('games.restart', $first), ['expected_version' => $first->fresh()->state_version, 'idempotency_key' => 'restart-cycle']);
        $second = GameSession::query()->findOrFail($first->fresh()->restarted_as_id);
        $this->actingAs($organizer)->post(route('games.start', $second), ['expected_version' => $second->fresh()->state_version, 'idempotency_key' => 'start-cycle'])
            ->assertSessionHasNoErrors();
        $second = $second->fresh('settings');
        foreach (range(1, 10) as $attempt) {
            $this->assertSame($playable[2], app(MiniGameSelector::class)->choose($second, 2)->id);
        }

        // Once every game has been played, the cycle starts again (without replaying the last game).
        $second->miniGameSessions()->create(['game_round_id' => $second->rounds()->create(['number' => 2, 'started_at' => now()])->id, 'mini_game_type_id' => $playable[2], 'status' => 'completed', 'question_count' => 1, 'started_at' => now()]);
        $drawn = collect(range(1, 20))->map(fn () => app(MiniGameSelector::class)->choose($second->fresh('settings'), 2)->id)->unique()->sort()->values();
        $this->assertNotContains($playable[2], $drawn->all());
        $this->assertNotEmpty($drawn);
        $this->assertEmpty(array_diff($drawn->all(), [$playable[0], $playable[1]]));
    }

    public function test_liquidation_duels_also_go_through_every_game_before_one_comes_back(): void
    {
        ['game' => $game] = $this->createGame(3);
        $duelGames = MiniGameType::query()->where('active', true)->whereIn('gameplay_scope', ['liquidation', 'both'])
            ->whereHas('contents', fn ($query) => $query->where('active', true), '>=', 3)->pluck('id');
        $teams = $game->teams()->orderBy('id')->pluck('id');
        $inaugurationTypeId = $game->miniGameSessions()->latest('id')->value('mini_game_type_id');
        $seen = collect();

        foreach (range(1, $duelGames->count() - 1) as $number) {
            $round = $game->rounds()->create(['number' => $number + 1, 'started_at' => now()]);
            $game->update(['current_round' => $round->number, 'current_phase' => GamePhaseType::Liquidation]);
            $match = LiquidationMatch::query()->create([
                'game_session_id' => $game->id, 'game_round_id' => $round->id, 'selector_team_id' => $teams[0],
                'first_team_id' => $teams[1], 'second_team_id' => $teams[2], 'status' => LiquidationStatus::InProgress, 'question_count' => 3,
            ]);
            app(LiquidationEngine::class)->start($game->fresh('settings'));
            $typeId = $match->fresh()->mini_game_type_id;
            $this->assertFalse($seen->contains($typeId), 'A duel game came back before the others were played.');
            $seen->push($typeId);
            $match->update(['status' => LiquidationStatus::Resolved]);
        }
        // Every duel game but possibly the inauguration one has been played once.
        $this->assertGreaterThanOrEqual($duelGames->count() - 2, $seen->unique()->count());
    }

    public function test_a_played_card_shows_what_moved_between_the_teams(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(3);
        $game->update(['current_phase' => GamePhaseType::Rewards]);
        $players[1]['model']->team->update(['points' => 800]);
        $players[2]['model']->team->update(['points' => 600]);
        $robbery = $this->giveCard($game, $players[0]['model']->team_id, 'total_robbery');
        app(CardActivationEngine::class)->activate($game->fresh(), $players[0]['model'], $robbery->id, [$players[1]['model']->team_id], [], 'robbery');
        $this->travel(11)->seconds();
        $this->artisan('cards:resolve-expired')->assertSuccessful();

        // Coins go from the robbed team to the robber.
        $this->withCookie('rsa_reconnect', $players[2]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.announcement.transfer.kind', 'points')
                ->where('cards.announcement.transfer.from.name', 'Capitaine 1')
                ->where('cards.announcement.transfer.to.name', 'Capitaine 0')
                ->where('cards.announcement.transfer.amount', '+800 pts'));

        // The same card blocked by a shield shows the shield.
        $this->travel(40)->seconds();
        $half = $this->giveCard($game, $players[0]['model']->team_id, 'half_and_half');
        $shield = $this->giveCard($game, $players[2]['model']->team_id, 'royal_shield');
        $activation = app(CardActivationEngine::class)->activate($game->fresh(), $players[0]['model'], $half->id, [$players[2]['model']->team_id], [], 'half');
        app(CardActivationEngine::class)->react($game->fresh(), $players[2]['model'], $activation->id, $shield->id, $players[2]['model']->team_id, 'cancel', 'shield');
        $this->travel(11)->seconds();
        $this->artisan('cards:resolve-expired')->assertSuccessful();
        $this->withCookie('rsa_reconnect', $players[1]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('cards.announcement.transfer.kind', 'shield')
                ->where('cards.announcement.transfer.to.name', 'Capitaine 2')
                ->where('cards.announcement.transfer.amount', 'Bloquée !'));
    }
}
