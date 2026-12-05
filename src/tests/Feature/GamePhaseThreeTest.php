<?php

namespace Tests\Feature;

use App\Domain\Games\ExtremeWheel;
use App\Domain\Games\InaugurationRankingResolver;
use App\Domain\Games\LiquidationSelectionEngine;
use App\Domain\Games\PowerShopEngine;
use App\Domain\Games\StoreDistributionEngine;
use App\Enums\GamePhaseType;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\Answer;
use App\Models\AuctionAdvantage;
use App\Models\AuctionResult;
use App\Models\GameContentUsage;
use App\Models\GameSession;
use App\Models\MemoryGameAttempt;
use App\Models\MiniGameContent;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\SecretCodeAttempt;
use App\Models\ShopVisit;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GamePhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(MiniGameCatalogSeeder::class);
        $this->seed(PowerCardCatalogSeeder::class);
    }

    /** @return array{game: GameSession, organizer: User, participants: array<int, array{model: Participant, token: string}>} */
    private function createGame(int $membersTeamOne = 1, int $membersTeamTwo = 1): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Tournoi Phase 3',
            'team_count' => 3,
            'max_participants' => 12,
            'store_count' => 9,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 60,
            'question_duration_seconds' => 23,
            'destiny_gift_enabled' => true,
            'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $teams = $game->teams()->orderBy('id')->take(2)->get();
        $participants = [];

        foreach ([$membersTeamOne, $membersTeamTwo] as $teamIndex => $memberCount) {
            foreach (range(1, $memberCount) as $memberIndex) {
                $token = bin2hex(random_bytes(32));
                $participant = $game->participants()->create([
                    'team_id' => $teams[$teamIndex]->id,
                    'nickname' => "T{$teamIndex}J{$memberIndex}",
                    'session_token_hash' => hash('sha256', $token),
                    'is_captain' => $memberIndex === 1,
                    'is_ready' => true,
                    'last_seen_at' => now(),
                ]);
                $participants[] = ['model' => $participant, 'token' => $token];
            }
        }

        return compact('game', 'organizer', 'participants');
    }

    private function start(GameSession $game, User $organizer): GameSession
    {
        $this->actingAs($organizer)->post(route('games.start', $game), [
            'expected_version' => 0,
            'idempotency_key' => 'start-phase-three',
        ])->assertRedirect();

        return $game->fresh();
    }

    private function launchMiniGame(GameSession $game, User $organizer, string $key = 'launch-test-mini-game'): GameSession
    {
        $game->refresh();
        $this->actingAs($organizer)->post(route('games.mini-game.launch', $game), [
            'expected_version' => $game->state_version,
            'idempotency_key' => $key,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $game->fresh();
    }

    public function test_catalog_contains_diverse_types_and_a_testable_content_bank(): void
    {
        $this->assertDatabaseCount('mini_game_types', 23);
        $this->assertDatabaseCount('mini_game_contents', 539);
        $this->assertDatabaseCount('auction_advantages', 11);
        $this->assertSame(5, AuctionAdvantage::query()->where('active', true)->count());
    }

    public function test_first_zero_balance_auction_is_shown_then_skipped_without_artificial_points(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->createGame();
        $game = $this->start($game, $organizer);

        $this->assertSame(GamePhaseType::Auction, $game->current_phase);
        $this->assertTrue($game->phase_deadline_at->lessThanOrEqualTo(now()));

        $this->artisan('games:advance-expired')->assertSuccessful();
        $this->assertSame(GamePhaseType::AdvantageReveal, $game->fresh()->current_phase);
        $result = AuctionResult::query()->firstOrFail();
        $this->assertNull($result->winner_team_id);
        $this->assertSame(0, $result->highest_amount);
        $this->assertDatabaseCount('point_transactions', 0);

        $this->artisan('games:advance-expired')->assertSuccessful();
        $game->refresh();
        $this->assertSame(GamePhaseType::Inauguration, $game->current_phase);
        $miniGame = MiniGameSession::query()->with('type')->firstOrFail();
        $this->assertContains($miniGame->type->gameplay_scope, ['inauguration', 'both']);
        $this->assertSame(match ($miniGame->type->slug) {
            'visual_memory', 'extreme_wheel', 'mystery_timer', 'royal_puzzle', 'click_royal', 'color_war', 'royal_secret_code', 'royal_minefield' => 1,
            'logic', 'royal_pyramid', 'royal_baccalaureate', 'word_scramble', 'count_words', 'royal_number', 'royal_sequence' => 3,
            'mystery_images' => 5,
            'sequence' => 5,
            'rock_paper_scissors', 'royal_duel', 'royal_coin_flip', 'royal_reflex' => 5,
            default => 10,
        }, $miniGame->question_count);
        $this->assertSame(0, $miniGame->current_position);
        $this->assertSame('briefing', $miniGame->status->value);
        $this->assertNull($game->phase_deadline_at);
        $game = $this->launchMiniGame($game, $organizer, 'launch-zero-balance-test');
        $this->assertSame(1, $miniGame->fresh()->current_position);
        $this->assertSame(0, $game->teams()->sum('points'));
        $expectedSeconds = match ($miniGame->type->slug) {
            'royal_pyramid', 'extreme_wheel' => 180,
            'royal_baccalaureate' => 60,
            'rock_paper_scissors' => 10,
            'royal_duel' => 15,
            'royal_number' => 30,
            'royal_coin_flip' => 15,
            'word_scramble' => 45,
            'count_words' => (int) data_get($miniGame->usages()->with('content')->firstOrFail()->content->metadata, 'seconds', 45),
            'mystery_timer' => (int) ceil(data_get($miniGame->usages()->with('content')->firstOrFail()->content->metadata, 'target_ms', 30000) / 1000) + 33,
            'royal_puzzle' => 188,
            'click_royal' => 33,
            'color_war' => 33,
            'royal_secret_code' => 183,
            'mystery_images' => 50,
            'royal_reflex' => 14,
            'royal_sequence' => 3 + 3 * 2 + 20 + 6,
            'royal_minefield' => 20,
            default => 23,
        };
        $this->assertTrue($game->phase_deadline_at->between(now()->addSeconds($expectedSeconds - 2), now()->addSeconds($expectedSeconds + 1)));
    }

    public function test_bid_is_captain_only_bounded_by_balance_and_hidden_from_other_teams(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame(2, 1);
        $game = $this->start($game, $organizer);
        $captain = $participants[0];
        $member = $participants[1];
        $otherCaptain = $participants[2];
        $captain['model']->team()->update(['points' => 500]);
        $game->update(['phase_deadline_at' => now()->addMinute()]);

        $this->withCookie('rsa_reconnect', $member['token'])->post(route('games.bid', $game), [
            'amount' => 100,
            'idempotency_key' => 'member-bid',
        ])->assertSessionHasErrors('bid');

        $this->withCookie('rsa_reconnect', $captain['token'])->post(route('games.bid', $game), [
            'amount' => 501,
            'idempotency_key' => 'too-high',
        ])->assertSessionHasErrors('amount');

        $this->withCookie('rsa_reconnect', $captain['token'])->post(route('games.bid', $game), [
            'amount' => 300,
            'idempotency_key' => 'valid-secret-bid',
        ])->assertRedirect();

        $this->withCookie('rsa_reconnect', $captain['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.own_bid', 300)
                ->where('viewer.nickname', 'T0J1')
                ->where('game.teams.0.display_name', 'T0J1'));
        $this->withCookie('rsa_reconnect', $otherCaptain['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page->where('phase_data.own_bid', null)->where('phase_data.bid_count', 1));
    }

    public function test_tied_auction_is_auditable_and_only_the_winner_pays(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $game = $this->start($game, $organizer);
        foreach ($game->teams()->whereHas('participants')->get() as $team) {
            $team->update(['points' => 1000]);
        }
        $game->update(['phase_deadline_at' => now()->addMinute()]);

        foreach ($participants as $index => $participant) {
            $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.bid', $game), [
                'amount' => 300,
                'idempotency_key' => "tie-bid-{$index}",
            ])->assertRedirect();
        }

        $game->refresh();
        $this->actingAs($organizer)->post(route('games.advance', $game), [
            'expected_version' => $game->state_version,
            'idempotency_key' => 'resolve-tied-auction',
        ])->assertRedirect();

        $result = AuctionResult::query()->firstOrFail();
        $this->assertContains($result->winner_team_id, collect($participants)->pluck('model.team_id')->all());
        $this->assertCount(2, $result->tie_break['candidate_team_ids']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $result->tie_break['nonce']);
        $balances = $game->teams()->whereHas('participants')->pluck('points')->sort()->values()->all();
        $this->assertSame([700, 1000], $balances);
        $this->assertDatabaseCount('point_transactions', 1);
    }

    public function test_numeric_answer_from_the_browser_is_accepted_and_stored_as_text(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'general_knowledge')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-numeric-test');

        $usage = MiniGameSession::query()->firstOrFail()->usages()->firstOrFail();
        $usage->update([
            'mini_game_content_id' => MiniGameContent::query()->where('content_key', 'year-leap')->value('id'),
        ]);
        $usage->load('content');
        $correct = $usage->content->correct_answer['value'];

        $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.answer', $game), [
            'answer' => (int) $correct,
            'idempotency_key' => 'numeric-browser-answer',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($correct, Answer::query()->firstOrFail()->answer['value']);
    }

    public function test_players_can_ready_up_and_organizer_can_force_launch_the_briefing(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game->refresh();
        $session = MiniGameSession::query()->firstOrFail();

        $this->assertSame('briefing', $session->status->value);
        $this->assertSame(0, $session->current_position);
        $this->withCookie('rsa_reconnect', $participants[0]['token'])
            ->post(route('games.mini-game.ready', $game))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('mini_game_readiness', [
            'mini_game_session_id' => $session->id,
            'participant_id' => $participants[0]['model']->id,
        ]);

        $this->launchMiniGame($game, $organizer, 'force-launch-before-all-ready');
        $this->assertSame('active', $session->fresh()->status->value);
        $this->assertSame(1, $session->fresh()->current_position);
        $this->assertDatabaseHas('game_event_logs', [
            'game_session_id' => $game->id,
            'event_type' => 'mini_game.launched',
        ]);
    }

    public function test_memory_flash_is_a_server_validated_timed_pair_round(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'visual_memory')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();

        $session = MiniGameSession::query()->with('type')->firstOrFail();
        $this->assertSame('visual_memory', $session->type->slug);
        $this->assertSame(1, $session->question_count);
        $game = $this->launchMiniGame($game, $organizer, 'launch-memory-pairs');
        $this->assertDatabaseCount('memory_game_attempts', 2);
        MemoryGameAttempt::query()->delete();
        $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))->assertOk();
        $this->assertDatabaseCount('memory_game_attempts', 2);
        $attempts = MemoryGameAttempt::query()->orderBy('participant_id')->get();
        $this->assertSame($attempts[0]->deck, $attempts[1]->deck);
        $this->assertCount(16, $attempts[0]->deck);
        $this->assertCount(8, array_unique($attempts[0]->deck));

        $firstAttempt = $attempts[0];
        $groups = collect($firstAttempt->deck)->groupBy(fn ($image) => $image, preserveKeys: true)->values();
        $firstPair = $groups->first()->keys()->values();
        foreach ($firstPair as $index) {
            $this->withCookie('rsa_reconnect', $participants[0]['token'])
                ->post(route('games.memory.flip', $game), ['card_index' => $index], ['Accept' => 'application/json'])
                ->assertOk();
        }
        $this->assertSame(1, $firstAttempt->fresh()->matched_pairs);

        $remaining = collect($firstAttempt->deck)->keys()->reject(fn ($index) => $firstPair->contains($index));
        $wrongFirst = $remaining->first();
        $wrongSecond = $remaining->first(fn ($index) => $firstAttempt->deck[$index] !== $firstAttempt->deck[$wrongFirst]);
        $this->withCookie('rsa_reconnect', $participants[0]['token'])
            ->post(route('games.memory.flip', $game), ['card_index' => $wrongFirst], ['Accept' => 'application/json'])->assertOk();
        $this->withCookie('rsa_reconnect', $participants[0]['token'])
            ->post(route('games.memory.flip', $game), ['card_index' => $wrongSecond], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('state.error_count', 1);
        Carbon::setTestNow(now()->addSeconds(2));

        foreach ($participants as $participantIndex => $participant) {
            $attempt = MemoryGameAttempt::query()->where('participant_id', $participant['model']->id)->firstOrFail();
            foreach (collect($attempt->deck)->groupBy(fn ($image) => $image, preserveKeys: true) as $indices) {
                $pair = $indices->keys()->values();
                if (collect($attempt->matched_indices ?? [])->contains($pair[0])) {
                    continue;
                }
                foreach ($pair as $index) {
                    $this->withCookie('rsa_reconnect', $participant['token'])
                        ->post(route('games.memory.flip', $game), ['card_index' => $index], ['Accept' => 'application/json'])
                        ->assertOk();
                }
            }
        }

        $this->assertDatabaseCount('answers', 2);
        $this->assertSame([980, 1000], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([980, 1000], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
        Carbon::setTestNow();
    }

    public function test_logic_express_uses_three_distinct_random_puzzle_categories_and_awards_up_to_one_thousand_points(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'logic')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();

        $session = MiniGameSession::query()->with('type')->firstOrFail();
        $this->assertSame('logic', $session->type->slug);
        $this->assertSame(3, $session->question_count);
        $game = $this->launchMiniGame($game, $organizer, 'launch-logic-puzzles');
        $categories = [];

        for ($position = 1; $position <= 3; $position++) {
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $categories[] = $usage->content->metadata['logic_category'];
            $correct = $usage->content->correct_answer['value'];
            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.answer', $game), [
                    'answer' => $correct,
                    'idempotency_key' => "logic-{$position}-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }
        }

        $this->assertCount(3, array_unique($categories));
        $this->assertSame([1000, 1000], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([1000, 1000], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);

        ['game' => $nextGame, 'organizer' => $nextOrganizer] = $this->createGame();
        $this->start($nextGame, $nextOrganizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->latest('id')->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'logic')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $this->launchMiniGame($nextGame, $nextOrganizer, 'launch-next-logic-puzzles');
        $nextContentId = MiniGameSession::query()->where('game_session_id', $nextGame->id)->firstOrFail()
            ->usages()->value('mini_game_content_id');
        $this->assertNotContains($nextContentId, $session->usages()->pluck('mini_game_content_id'));
    }

    public function test_royal_pyramid_keeps_correction_visible_and_uses_one_timer_for_three_levels(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'royal_pyramid')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();

        $session = MiniGameSession::query()->with('type')->firstOrFail();
        $this->assertSame(3, $session->question_count);
        $game = $this->launchMiniGame($game, $organizer, 'launch-royal-pyramid');
        $deadline = $game->phase_deadline_at->copy();
        $this->assertTrue($deadline->between(now()->addSeconds(178), now()->addSeconds(181)));

        for ($position = 1; $position <= 3; $position++) {
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $correct = $usage->content->correct_answer['value'];
            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.answer', $game), [
                    'answer' => $correct,
                    'idempotency_key' => "pyramid-{$position}-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }

            $this->assertSame(GamePhaseType::Inauguration, $game->fresh()->current_phase);
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
                ->assertOk()->assertInertia(fn ($page) => $page
                ->where('phase_data.mini_game.all_answered', true)
                ->where('phase_data.mini_game.pyramid_feedback.a', true));

            $game->refresh();
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.pyramid.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => "pyramid-continue-{$position}",
            ])->assertRedirect()->assertSessionHasNoErrors();

            if ($position < 3) {
                $this->assertTrue($game->fresh()->phase_deadline_at->equalTo($deadline));
            }
        }

        $this->assertSame([1000, 1000], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_royal_baccalaureate_validates_five_words_for_three_timed_rounds(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'royal_baccalaureate')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $session = MiniGameSession::query()->firstOrFail();
        $game = $this->launchMiniGame($game, $organizer, 'launch-royal-baccalaureate');
        $this->assertTrue($game->phase_deadline_at->between(now()->addSeconds(58), now()->addSeconds(61)));

        for ($position = 1; $position <= 3; $position++) {
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $brands = $usage->content->metadata['categories'][0];
            $this->assertSame('Marque', $brands['label']);
            // Typed without accents, capitals, spaces or punctuation ("loreal" for "L'Oréal"), a brand still counts.
            $brand = collect($brands['accepted_words'])->first(fn (string $word) => preg_match('/[^A-Za-z]/', $word) === 1) ?? $brands['accepted_words'][0];
            $words = explode('|', $usage->content->correct_answer['value']);
            $words[0] = preg_replace('/[^a-z]/', '', strtolower(Str::ascii($brand)));
            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.answer', $game), [
                    'answer' => $index === 1 ? implode('|', $words) : $usage->content->correct_answer['value'],
                    'idempotency_key' => "baccalaureate-{$position}-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }
        }

        $this->assertSame([1000, 1000], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([15, 15], $session->scores()->orderBy('team_id')->pluck('correct_answers')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_extreme_wheel_ranks_the_three_turn_totals_including_negative_values(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'extreme_wheel')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-extreme-wheel');

        // The server drew these turns; the total sent by the phone is ignored.
        $session = MiniGameSession::query()->firstOrFail();
        $runtime = $session->runtime_state ?? [];
        foreach ([[500, 100, 100], [-100, -300, 200]] as $index => $values) {
            $runtime['wheel'][(string) $participants[$index]['model']->id] = [
                'turns' => array_map(fn (int $value) => ['chain' => [$value], 'indexes' => [0], 'value' => $value], $values),
                'total' => array_sum($values),
            ];
        }
        $session->update(['runtime_state' => $runtime]);
        foreach ([0, 1] as $index) {
            $this->withCookie('rsa_reconnect', $participants[$index]['token'])->post(route('games.answer', $game), [
                'answer' => '10000',
                'idempotency_key' => "wheel-{$index}",
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame([700, -200], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([700, 0], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_the_server_draws_the_extreme_wheel_turns(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'extreme_wheel')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-extreme-wheel');
        $player = $participants[0];

        // A total sent before the three turns is refused.
        $this->withCookie('rsa_reconnect', $player['token'])->post(route('games.answer', $game), ['answer' => '3000', 'idempotency_key' => 'cheat'])
            ->assertSessionHasErrors('answer');
        foreach ([1, 2, 3] as $turn) {
            $this->withCookie('rsa_reconnect', $player['token'])->post(route('games.wheel.spin', $game), ['idempotency_key' => "spin-{$turn}"])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        // The same request sent twice plays one turn only, and a fourth turn is refused.
        $this->withCookie('rsa_reconnect', $player['token'])->post(route('games.wheel.spin', $game), ['idempotency_key' => 'spin-3'])
            ->assertSessionHasNoErrors();
        $this->withCookie('rsa_reconnect', $player['token'])->post(route('games.wheel.spin', $game), ['idempotency_key' => 'spin-4'])
            ->assertSessionHasErrors('wheel');

        $session = MiniGameSession::query()->firstOrFail();
        $segments = $session->usages()->with('content')->firstOrFail()->content->metadata['segments'];
        $state = ExtremeWheel::stateOf($session, $player['model']->id);
        $this->assertCount(3, $state['turns']);
        foreach ($state['turns'] as $turn) {
            $this->assertIsNumeric(end($turn['chain']));
            $this->assertSame(array_map(fn (int $index) => $segments[$index], $turn['indexes']), $turn['chain']);
        }
        // The answer is the server's total, and a reloaded page shows the turns already played.
        $this->assertSame(ExtremeWheel::format($state['total']), Answer::query()->where('participant_id', $player['model']->id)->value('answer')['value']);
        $this->withCookie('rsa_reconnect', $player['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->has('phase_data.mini_game.wheel.turns', 3));
    }

    public function test_rock_paper_scissors_reveals_both_choices_and_replays_draws_until_three_wins(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'rock_paper_scissors')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-rps');
        $session = MiniGameSession::query()->firstOrFail();
        $this->assertTrue($game->phase_deadline_at->between(now()->addSeconds(8), now()->addSeconds(11)));

        foreach ([['Pierre', 'Pierre'], ['Pierre', 'Ciseaux'], ['Feuille', 'Pierre'], ['Ciseaux', 'Feuille']] as $round => $choices) {
            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.answer', $game), [
                    'answer' => $choices[$index],
                    'idempotency_key' => "rps-{$round}-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }
            $this->assertSame(GamePhaseType::Inauguration, $game->fresh()->current_phase);
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
                ->assertOk()->assertInertia(fn ($page) => $page
                ->where('phase_data.mini_game.all_answered', true)
                ->has('phase_data.mini_game.rps.reveal', 2));
            $game->refresh();
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.rps.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => "rps-continue-{$round}",
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(6, $session->fresh()->question_count);
        $this->assertSame([3, 0], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([1000, 0], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_royal_duel_plays_five_games_with_discarded_ties_forfeits_and_a_deciding_game(): void
    {
        // Thirteen confrontations in a few milliseconds would hit the per-minute request limit.
        $this->withoutMiddleware(ThrottleRequests::class);
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'royal_duel')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-royal-duel');
        $session = MiniGameSession::query()->firstOrFail();
        $this->assertTrue($game->phase_deadline_at->between(now()->addSeconds(13), now()->addSeconds(16)));
        $step = 0;

        $play = function (?string $first, ?string $second) use (&$game, &$step, $participants, $organizer, $session) {
            $step++;
            foreach ([$first, $second] as $index => $card) {
                if ($card) {
                    $this->withCookie('rsa_reconnect', $participants[$index]['token'])->post(route('games.answer', $game), [
                        'answer' => $card,
                        'idempotency_key' => "royal-duel-{$step}-{$index}",
                    ])->assertRedirect()->assertSessionHasNoErrors();
                }
            }
            $game->refresh();
            if ($first && $second) {
                $this->actingAs($organizer)->post(route('games.royal-duel.continue', $game), [
                    'expected_version' => $game->state_version,
                    'idempotency_key' => "royal-duel-continue-{$step}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            } else {
                // A captain who plays no card within 15 seconds loses the game.
                Carbon::setTestNow($game->phase_deadline_at->copy()->addSecond());
                $this->artisan('games:advance-expired')->assertSuccessful();
                Carbon::setTestNow();
            }
            $game->refresh();

            return $session->fresh()->runtime_state;
        };
        $points = fn () => $session->scores()->orderBy('team_id')->pluck('score')->all();
        $captainOne = (string) $participants[0]['model']->id;

        // Game 1: identical Citoyens are discarded, then the Roi beats the Citoyen.
        $state = $play('Citoyen', 'Citoyen');
        $this->assertSame([1, 2, 2], [$state['game'], $state['confrontation'], $state['hands'][$captainOne]['Citoyen']]);
        $this->actingAs($organizer)->get(route('games.play', $game))->assertInertia(fn (Assert $page) => $page
            ->where('phase_data.mini_game.royal_duel.game', 1)
            ->where('phase_data.mini_game.royal_duel.confrontation', 2)
            ->where("phase_data.mini_game.royal_duel.inventory.{$captainOne}.Citoyen", 2));
        $state = $play('Roi', 'Citoyen');
        $this->assertSame([2, 1, 3], [$state['game'], $state['confrontation'], $state['hands'][$captainOne]['Citoyen']]);
        $this->assertSame([1, 0], $points());

        // Game 2: the five cards all match, so both hands run out and each team scores 1 point.
        $play('Roi', 'Roi');
        $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.answer', $game), [
            'answer' => 'Roi',
            'idempotency_key' => 'royal-duel-king-already-played',
        ])->assertSessionHasErrors('answer');
        $play('Esclave', 'Esclave');
        $play('Citoyen', 'Citoyen');
        $play('Citoyen', 'Citoyen');
        $state = $play('Citoyen', 'Citoyen');
        $this->assertSame(3, $state['game']);
        $this->assertSame([2, 1], $points());

        $play('Esclave', 'Roi');      // Game 3: the Esclave beats the Roi.
        $play(null, 'Citoyen');       // Game 4: captain one forfeits.
        $play('Roi', 'Esclave');      // Game 5: the Esclave beats the Roi → 3–3.
        $this->assertSame([3, 3], $points());
        $this->assertSame(GamePhaseType::Inauguration, $game->fresh()->current_phase);

        $state = $play('Citoyen', 'Esclave'); // Deciding game.
        $this->assertSame([4, 3], $points());
        $this->assertSame(['win', 'tie', 'win'], [collect($state['history'])->last()['outcome'], $state['history'][0]['outcome'], $state['history'][1]['outcome']]);
        $this->assertSame([1000, 0], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_royal_number_keeps_the_draw_secret_scores_three_rounds_and_rejects_out_of_range_values(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'royal_number')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-royal-number');
        $session = MiniGameSession::query()->firstOrFail();

        $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.answer', $game), [
            'answer' => 101,
            'idempotency_key' => 'royal-number-invalid',
        ])->assertRedirect()->assertSessionHasErrors('answer');

        foreach ([0, 1, 0] as $round => $winnerIndex) {
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $target = (int) data_get($usage->content->correct_answer, 'value');
            $values = [$target === 100 ? 0 : 100, $target === 100 ? 0 : 100];
            $values[$winnerIndex] = $target;

            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.answer', $game), [
                'answer' => $values[0],
                'idempotency_key' => "royal-number-{$round}-0",
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.royal_number.target', null)
                ->has('phase_data.mini_game.royal_number.reveal', 0));

            $this->withCookie('rsa_reconnect', $participants[1]['token'])->post(route('games.answer', $game), [
                'answer' => $values[1],
                'idempotency_key' => "royal-number-{$round}-1",
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.royal_number.target', $target)
                ->has('phase_data.mini_game.royal_number.reveal', 2));

            $game->refresh();
            $this->actingAs($organizer)->post(route('games.royal-number.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => "royal-number-continue-{$round}",
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame([2, 1], $session->fresh()->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([1000, 0], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_royal_coin_flip_is_server_drawn_and_uses_sudden_death_after_five_tied_lancers(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'royal_coin_flip')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-royal-coin-flip');
        $session = MiniGameSession::query()->firstOrFail();

        for ($round = 0; $round < 6; $round++) {
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $result = (string) data_get($usage->content->correct_answer, 'value');
            $opposite = $result === 'Pile' ? 'Face' : 'Pile';
            $choices = $round < 5 ? [$result, $result] : [$result, $opposite];

            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.answer', $game), [
                'answer' => $choices[0],
                'idempotency_key' => "royal-coin-{$round}-0",
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.royal_coin_flip.result', null)
                ->has('phase_data.mini_game.royal_coin_flip.reveal', 0));

            $this->withCookie('rsa_reconnect', $participants[1]['token'])->post(route('games.answer', $game), [
                'answer' => $choices[1],
                'idempotency_key' => "royal-coin-{$round}-1",
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.royal_coin_flip.result', $result)
                ->has('phase_data.mini_game.royal_coin_flip.reveal', 2));

            $game->refresh();
            $this->actingAs($organizer)->post(route('games.royal-coin-flip.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => "royal-coin-continue-{$round}",
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(6, $session->fresh()->question_count);
        $this->assertSame([6, 5], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([1000, 0], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_letters_in_folie_tracks_attempts_and_uses_official_tie_break_order(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'word_scramble')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-letters');
        $session = MiniGameSession::query()->firstOrFail();
        $this->assertTrue($game->phase_deadline_at->between(now()->addSeconds(43), now()->addSeconds(46)));

        for ($position = 1; $position <= 3; $position++) {
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $correct = $usage->content->correct_answer['value'];
            $wrong = strrev($correct);
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.letters.attempt', $game), [
                'word' => $wrong,
                'idempotency_key' => "letters-wrong-{$position}",
            ], ['Accept' => 'application/json'])->assertOk()->assertJson(['correct' => false, 'error_count' => 1, 'complete' => false]);
            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.letters.attempt', $game), [
                    'word' => $correct,
                    'idempotency_key' => "letters-correct-{$position}-{$index}",
                ], ['Accept' => 'application/json'])->assertOk()->assertJson(['correct' => true, 'complete' => true]);
            }
        }

        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([3, 3], $scores->pluck('correct_answers')->all());
        $this->assertSame([3, 0], $scores->pluck('error_count')->all());
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[1]->team_id, $session->fresh()->winner_team_id);
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_count_words_uses_three_difficulties_one_definitive_answer_and_official_ranking(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'count_words')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-count-words');
        $session = MiniGameSession::query()->firstOrFail();
        $difficulties = [];
        $lengths = [];

        for ($position = 1; $position <= 3; $position++) {
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $difficulties[] = $usage->content->metadata['difficulty'];
            $lengths[] = $usage->content->metadata['word_count'];
            $correct = (int) $usage->content->correct_answer['value'];

            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.answer', $game), [
                    'answer' => $correct + $index,
                    'idempotency_key' => "count-words-{$position}-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }

            $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
                ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.all_answered', true)
                ->where('phase_data.mini_game.count_words.correct_count', $correct)
                ->has('phase_data.mini_game.count_words.results', 2));

            $game->refresh();
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.count-words.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => "count-words-continue-{$position}",
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(['Facile', 'Moyen', 'Difficile'], $difficulties);
        $this->assertSame([90, 135, 200], $lengths);
        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([3, 0], $scores->pluck('correct_answers')->all());
        $this->assertSame([0, 3], $scores->pluck('error_count')->all());
        $this->assertGreaterThanOrEqual(447, $scores[0]->score);
        $this->assertSame(210, $scores[1]->score);
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[0]->team_id, $session->fresh()->winner_team_id);
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_mystery_timer_uses_server_milliseconds_and_ranks_the_smallest_absolute_gap(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'mystery_timer')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-mystery-timer');
        $session = MiniGameSession::query()->firstOrFail();
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
        $target = (int) $usage->content->metadata['target_ms'];
        $startedAt = $usage->presented_at->copy()->addSeconds(3);

        try {
            Carbon::setTestNow($startedAt->copy()->addMilliseconds($target - 200));
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.mystery-timer.stop', $game), [
                'idempotency_key' => 'timer-stop-first',
            ])->assertRedirect()->assertSessionHasNoErrors();

            Carbon::setTestNow($startedAt->copy()->addMilliseconds($target + 500));
            $this->withCookie('rsa_reconnect', $participants[1]['token'])->post(route('games.mystery-timer.stop', $game), [
                'idempotency_key' => 'timer-stop-second',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
                ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.all_answered', true)
                ->where('phase_data.mini_game.mystery_timer.target_ms', $target)
                ->has('phase_data.mini_game.mystery_timer.results', 2));

            $game->refresh();
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.mystery-timer.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => 'timer-continue',
            ])->assertRedirect()->assertSessionHasNoErrors();
        } finally {
            Carbon::setTestNow();
        }

        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([300, 400], $scores->pluck('error_count')->all());
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[0]->team_id, $session->fresh()->winner_team_id);
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_royal_puzzle_replays_swaps_and_ranks_completion_pieces_time_then_moves(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'royal_puzzle')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-royal-puzzle');
        $session = MiniGameSession::query()->firstOrFail();
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
        $this->assertTrue($game->phase_deadline_at->between(now()->addSeconds(186), now()->addSeconds(189)));
        $this->assertFileExists(public_path(ltrim($usage->content->metadata['image'], '/')));

        $order = array_map('intval', $usage->content->metadata['initial_order']);
        $actions = [];
        for ($position = 0; $position < 16; $position++) {
            if ($order[$position] === $position) {
                continue;
            }
            $other = array_search($position, $order, true);
            $actions[] = [$position, $other];
            [$order[$position], $order[$other]] = [$order[$other], $order[$position]];
        }
        $startedAt = $usage->presented_at->copy()->addSeconds(8);

        try {
            Carbon::setTestNow($startedAt->copy()->addSeconds(20));
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.royal-puzzle.finish', $game), [
                'actions' => $actions,
                'idempotency_key' => 'puzzle-complete',
            ])->assertRedirect()->assertSessionHasNoErrors();

            Carbon::setTestNow($startedAt->copy()->addSeconds(180));
            $this->withCookie('rsa_reconnect', $participants[1]['token'])->post(route('games.royal-puzzle.finish', $game), [
                'actions' => [],
                'idempotency_key' => 'puzzle-timeout',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
                ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.all_answered', true)
                ->has('phase_data.mini_game.royal_puzzle.results', 2)
                ->where('phase_data.mini_game.royal_puzzle.results.0.complete', 1)
                ->where('phase_data.mini_game.royal_puzzle.results.0.correct', 16));

            $game->refresh();
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.royal-puzzle.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => 'puzzle-continue',
            ])->assertRedirect()->assertSessionHasNoErrors();
        } finally {
            Carbon::setTestNow();
        }

        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([1, 0], $scores->pluck('correct_answers')->all());
        $this->assertSame([0, 16], $scores->pluck('error_count')->all());
        $this->assertSame(1000, $scores[0]->score);
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[0]->team_id, $session->fresh()->winner_team_id);
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_click_royal_validates_click_rhythm_and_opens_a_ten_second_tie_break(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'click_royal')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-click-royal');
        $session = MiniGameSession::query()->firstOrFail();
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
        $this->assertSame(30, $usage->content->metadata['seconds']);
        $clicks = range(100, 10000, 100);

        try {
            Carbon::setTestNow($usage->presented_at->copy()->addSeconds(33));
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.click-royal.finish', $game), [
                'clicks' => range(0, 99),
                'idempotency_key' => 'click-bot-rejected',
            ])->assertSessionHasErrors('clicks');

            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.click-royal.finish', $game), [
                    'clicks' => $clicks,
                    'idempotency_key' => "click-main-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }

            $game->refresh();
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.click-royal.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => 'click-main-continue',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $game->refresh();
            $session->refresh();
            $tieUsage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $this->assertSame(2, $session->question_count);
            $this->assertSame(10, $tieUsage->content->metadata['seconds']);
            $this->assertTrue($game->phase_deadline_at->between(now()->addSeconds(12), now()->addSeconds(14)));

            Carbon::setTestNow($tieUsage->presented_at->copy()->addSeconds(13));
            foreach ([80, 70] as $index => $count) {
                $this->withCookie('rsa_reconnect', $participants[$index]['token'])->post(route('games.click-royal.finish', $game), [
                    'clicks' => range(100, $count * 100, 100),
                    'idempotency_key' => "click-duel-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }

            $game->refresh();
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.click-royal.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => 'click-duel-continue',
            ])->assertRedirect()->assertSessionHasNoErrors();
        } finally {
            Carbon::setTestNow();
        }

        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([100, 100], $scores->pluck('score')->all());
        $this->assertSame([80, 70], $scores->pluck('tie_break_score')->all());
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[0]->team_id, $session->fresh()->winner_team_id);
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_color_war_counts_every_click_and_restarts_a_fifty_fifty_tie(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'color_war')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $session = MiniGameSession::query()->firstOrFail();
        $teamIds = $session->scores()->orderBy('team_id')->pluck('team_id');

        $this->actingAs($organizer)->post(route('games.color-war.assign', $game), [
            'red_team_ids' => [$teamIds[0]],
            'duration_seconds' => 10,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $game = $this->launchMiniGame($game, $organizer, 'launch-color-war');
        $usage = $session->usages()->whereNull('resolved_at')->firstOrFail();

        try {
            Carbon::setTestNow($usage->presented_at->copy()->addSeconds(3));
            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.color-war.click', $game), [
                    'count' => 4,
                    'idempotency_key' => "color-tie-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }
            Carbon::setTestNow($usage->presented_at->copy()->addSeconds(14));
            $this->artisan('games:advance-expired')->assertSuccessful();

            $session->refresh();
            $this->assertSame(2, $session->question_count);
            $this->assertSame(2, $session->current_position);
            $rematch = $session->usages()->whereNull('resolved_at')->firstOrFail();
            Carbon::setTestNow($rematch->presented_at->copy()->addSeconds(3));
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.color-war.click', $game), [
                'count' => 9,
                'idempotency_key' => 'color-red-wins',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->withCookie('rsa_reconnect', $participants[1]['token'])->post(route('games.color-war.click', $game), [
                'count' => 3,
                'idempotency_key' => 'color-blue-loses',
            ])->assertRedirect()->assertSessionHasNoErrors();
            Carbon::setTestNow($rematch->presented_at->copy()->addSeconds(14));
            $this->artisan('games:advance-expired')->assertSuccessful();
        } finally {
            Carbon::setTestNow();
        }

        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([9, 3], $scores->pluck('correct_answers')->all());
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[0]->team_id, $session->fresh()->winner_team_id);
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_secret_code_uses_one_shared_secret_and_locks_correct_image_positions(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'royal_secret_code')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-secret-code');
        $session = MiniGameSession::query()->firstOrFail();
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
        $secret = explode('|', $usage->content->correct_answer['value']);
        $partial = $secret;
        [$partial[3], $partial[4]] = [$partial[4], $partial[3]];

        try {
            Carbon::setTestNow($usage->presented_at->copy()->addSeconds(3));
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.royal-secret-code.attempt', $game), [
                'order' => $partial,
                'idempotency_key' => 'secret-partial',
            ])->assertRedirect()->assertSessionHasNoErrors();

            $attempt = SecretCodeAttempt::query()->firstOrFail();
            $this->assertSame([0, 1, 2], $attempt->correct_positions);
            $changedLocked = $partial;
            [$changedLocked[0], $changedLocked[1]] = [$changedLocked[1], $changedLocked[0]];
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.royal-secret-code.attempt', $game), [
                'order' => $changedLocked,
                'idempotency_key' => 'secret-break-lock',
            ])->assertSessionHasErrors('secret_code');

            Carbon::setTestNow($usage->presented_at->copy()->addSeconds(4));
            foreach ($participants as $index => $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.royal-secret-code.attempt', $game), [
                    'order' => $secret,
                    'idempotency_key' => "secret-complete-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
                Carbon::setTestNow(now()->addSecond());
            }
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(3, SecretCodeAttempt::query()->count());
        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([5, 5], $scores->pluck('correct_answers')->all());
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[0]->team_id, $session->fresh()->winner_team_id);
        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
    }

    public function test_inauguration_ranking_uses_response_time_after_score(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'general_knowledge')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $this->launchMiniGame($game, $organizer, 'launch-time-ranking');
        $session = MiniGameSession::query()->firstOrFail();
        $scores = $session->scores()->orderBy('team_id')->get();
        $scores[0]->update(['score' => 500, 'correct_answers' => 5, 'response_time_ms' => 12500]);
        $scores[1]->update(['score' => 500, 'correct_answers' => 5, 'response_time_ms' => 8100]);

        app(InaugurationRankingResolver::class)->resolve($game->fresh());

        $this->assertSame($scores[1]->team_id, $session->fresh()->winner_team_id);
        $this->assertNull($session->fresh()->winner_tie_break);
    }

    public function test_team_majority_and_captain_tie_break_award_fixed_team_points_once(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame(3, 2);
        $game = $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'general_knowledge')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-majority-test');
        $game->refresh();

        $session = MiniGameSession::query()->firstOrFail();
        $usage = $session->usages()->with('content')->firstOrFail();
        $numericContent = MiniGameContent::query()->where('content_key', 'continents')->firstOrFail();
        $usage->update(['mini_game_content_id' => $numericContent->id]);
        $usage->load('content');
        $correct = $usage->content->correct_answer['value'];
        $wrong = collect($usage->content->options)->first(fn ($option) => $option !== $correct) ?? 'incorrect';
        $submitted = [
            $correct,
            $correct,
            $wrong,
            $correct,
            $wrong,
        ];

        foreach ($participants as $index => $participant) {
            $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.answer', $game), [
                'answer' => $submitted[$index],
                'idempotency_key' => "answer-{$index}",
            ])->assertRedirect();
        }

        $session->refresh();
        $this->assertSame(2, $session->current_position);
        $this->assertSame([100, 100], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([100, 100], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
        $this->assertDatabaseCount('answers', 5);
        $this->assertDatabaseCount('point_transactions', 2);

        $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.answer', $game), [
            'answer' => $correct,
            'idempotency_key' => 'answer-0',
        ])->assertRedirect();
        $this->assertDatabaseCount('answers', 5);
        $this->assertDatabaseCount('point_transactions', 2);
    }

    public function test_content_is_never_reused_within_a_game(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->latest('id')->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'general_knowledge')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-content-test');

        for ($index = 0; $index < 10; $index++) {
            $game->refresh();
            $this->actingAs($organizer)->post(route('games.advance', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => "empty-question-{$index}",
            ])->assertRedirect();
        }

        $this->assertDatabaseCount('game_content_usage', 10);
        $this->assertSame(10, GameContentUsage::query()->distinct()->count('mini_game_content_id'));

        $firstTypeId = MiniGameSession::query()->firstOrFail()->mini_game_type_id;
        for ($index = 0; $game->fresh()->current_round === 1 && $index < 50; $index++) {
            $game->refresh();
            if ($game->current_phase === GamePhaseType::StoreDistribution) {
                $batch = $game->distributions()->with('allocations')->firstOrFail();
                $captain = $game->participants()->where('team_id', $batch->winner_team_id)->firstOrFail();
                app(StoreDistributionEngine::class)->submit(
                    $game,
                    $captain,
                    $batch->allocations->values()->map(fn ($allocation, $position) => [
                        'store_id' => $allocation->store_id,
                        // One store per team: the winner keeps the first one and gives the others away.
                        'team_id' => collect([$batch->winner_team_id])->merge($game->teams()->where('status', 'active')->whereKeyNot($batch->winner_team_id)->pluck('id'))
                            ->get($position % $game->teams()->where('status', 'active')->count()),
                    ])->all(),
                    $batch->allocations->first()->store_id,
                    'phase-three-distribution',
                );
                $game->refresh();
            }
            if ($game->current_phase === GamePhaseType::PowerShop) {
                while ($visit = ShopVisit::query()->where('game_session_id', $game->id)->where('status', 'open')->first()) {
                    $captain = $game->participants()->where('team_id', $visit->team_id)->firstOrFail();
                    app(PowerShopEngine::class)->skip($game, $captain, "phase-three-shop-{$visit->id}");
                }
                $game->refresh();
            }
            if ($game->current_phase === GamePhaseType::FirstLiquidationSelection) {
                $match = $game->liquidationMatches()->firstOrFail();
                $captain = $game->participants()->where('team_id', $match->selector_team_id)->firstOrFail();
                $target = $game->teams()->where('status', TeamStatus::Active->value)->where('is_immune', false)->whereKeyNot($match->selector_team_id)->firstOrFail();
                app(LiquidationSelectionEngine::class)->selectFirst($game, $captain, $target->id, 'phase-three-first-team');
                $game->refresh();
            }
            if ($game->current_phase === GamePhaseType::OpponentSelection) {
                $match = $game->liquidationMatches()->firstOrFail();
                $captain = $game->participants()->where('team_id', $match->first_team_id)->firstOrFail();
                $target = $game->teams()->where('status', TeamStatus::Active->value)->where('is_immune', false)->whereKeyNot($match->first_team_id)->firstOrFail();
                app(LiquidationSelectionEngine::class)->selectOpponent($game, $captain, $target->id, 'phase-three-opponent');
                $match->update([
                    'mini_game_type_id' => MiniGameType::query()->where('slug', 'sequence')->value('id'),
                ]);
                $game->refresh();
            }
            $this->post(route('games.advance', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => "finish-round-{$index}",
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $game->refresh();
        $this->assertSame(2, $game->current_round, 'La partie est restée en phase '.$game->current_phase->value);
        $this->post(route('games.advance', $game), [
            'expected_version' => $game->state_version,
            'idempotency_key' => 'resolve-round-two-auction',
        ])->assertRedirect();
        $this->assertNotSame($firstTypeId, AuctionResult::query()->latest('id')->firstOrFail()->mini_game_type_id);
    }

    public function test_double_score_advantage_changes_only_the_winner_team_reward(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $this->start($game, $organizer);
        $this->artisan('games:advance-expired')->assertSuccessful();

        $winner = $participants[0]['model']->team;
        $advantage = AuctionAdvantage::query()->where('key', 'double_score')->firstOrFail();
        AuctionResult::query()->firstOrFail()->update([
            'winner_team_id' => $winner->id,
            'auction_advantage_id' => $advantage->id,
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'general_knowledge')->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $game = $this->launchMiniGame($game, $organizer, 'launch-double-score-test');

        $session = MiniGameSession::query()->firstOrFail();
        $correct = $session->usages()->with('content')->firstOrFail()->content->correct_answer['value'];
        foreach ($participants as $index => $participant) {
            $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.answer', $game), [
                'answer' => $correct,
                'idempotency_key' => "double-answer-{$index}",
            ])->assertRedirect();
        }

        $this->assertSame([200, 100], $session->scores()->orderBy('team_id')->pluck('score')->all());
        $this->assertSame([200, 100], $game->teams()->whereHas('participants')->orderBy('id')->pluck('points')->all());
    }
}
