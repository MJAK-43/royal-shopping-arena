<?php

namespace Tests\Feature;

use App\Domain\Games\InaugurationRankingResolver;
use App\Domain\Games\MiniGameSelector;
use App\Domain\Games\RoyalSequence;
use App\Enums\GamePhaseType;
use App\Events\GameStateChanged;
use App\Models\AuctionResult;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoyalSequenceAndMinefieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(MiniGameCatalogSeeder::class);
        $this->seed(PowerCardCatalogSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{game: GameSession, organizer: User, participants: array<int, array{model: Participant, token: string}>} */
    private function createGame(array $membersPerTeam = [1, 1], int $teamCount = 3): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Tournoi Mémoire',
            'team_count' => $teamCount,
            'max_participants' => 40,
            'store_count' => 9,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 60,
            'question_duration_seconds' => 23,
            'destiny_gift_enabled' => true,
            'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $teams = $game->teams()->orderBy('id')->get();
        $participants = [];
        foreach ($membersPerTeam as $teamIndex => $memberCount) {
            foreach (range(1, $memberCount) as $memberIndex) {
                $token = bin2hex(random_bytes(32));
                $participants[] = ['model' => $game->participants()->create([
                    'team_id' => $teams[$teamIndex]->id,
                    'nickname' => "T{$teamIndex}J{$memberIndex}",
                    'session_token_hash' => hash('sha256', $token),
                    'is_captain' => $memberIndex === 1,
                    'is_ready' => true,
                    'last_seen_at' => now(),
                ]), 'token' => $token];
            }
        }

        return ['game' => $game, 'organizer' => $organizer, 'participants' => $participants];
    }

    private function openWith(string $slug, GameSession $game, User $organizer): GameSession
    {
        $this->actingAs($organizer)->post(route('games.start', $game), [
            'expected_version' => 0,
            'idempotency_key' => 'start-memory',
        ])->assertRedirect();
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', $slug)->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();

        return $game->fresh();
    }

    private function launch(GameSession $game, User $organizer): GameSession
    {
        $game->refresh();
        $this->actingAs($organizer)->post(route('games.mini-game.launch', $game), [
            'expected_version' => $game->state_version,
            'idempotency_key' => 'launch-memory',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $game->fresh();
    }

    private function submit(GameSession $game, array $participant, array $sequence, string $key): TestResponse
    {
        return $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.royal-sequence.submit', $game), [
            'sequence' => $sequence,
            'idempotency_key' => $key,
        ]);
    }

    private function pick(GameSession $game, array $participant, int $cell, string $key): TestResponse
    {
        return $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.royal-minefield.pick', $game), [
            'cell' => $cell,
            'idempotency_key' => $key,
        ]);
    }

    private function current(MiniGameSession $session): array
    {
        return $session->fresh()->runtime_state['current'];
    }

    public function test_royal_sequence_hides_the_sequence_after_display_and_scores_exact_positions(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $game = $this->openWith('royal_sequence', $game, $organizer);
        $session = MiniGameSession::query()->firstOrFail();
        $this->assertSame(3, $session->question_count);
        $game = $this->launch($game, $organizer);

        $round = $this->current($session);
        $this->assertSame([3, 2000, 20, 'colors'], [$round['length'], $round['display_ms'], $round['answer_seconds'], $round['mode']]);
        $this->assertCount(3, array_unique($round['sequence']));
        $this->assertEmpty(array_diff($round['sequence'], RoyalSequence::COLORS));
        $displayEnd = Carbon::parse($round['display_ends_at']);
        $this->assertEqualsWithDelta($displayEnd->copy()->addSeconds(20 + RoyalSequence::REVEAL_SECONDS)->getTimestamp(), $game->phase_deadline_at->getTimestamp(), 1);

        Carbon::setTestNow(Carbon::parse($round['countdown_ends_at'])->addMilliseconds(500));
        $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page->where('phase_data.mini_game.royal_sequence.sequence', $round['sequence']));
        $this->submit($game, $participants[0], $round['sequence'], 'during-display')->assertSessionHasErrors('sequence');

        Carbon::setTestNow($displayEnd->copy()->addSeconds(2));
        $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page->where('phase_data.mini_game.royal_sequence.sequence', null)
                ->where('phase_data.mini_game.royal_sequence.revealed', false));
        $this->submit($game, $participants[0], array_slice($round['sequence'], 0, 2), 'too-short')->assertSessionHasErrors('sequence');
        $this->submit($game, $participants[0], $round['sequence'], 'team-one-perfect')->assertSessionHasNoErrors();
        $this->submit($game, $participants[0], $round['sequence'], 'team-one-again')->assertSessionHasErrors('sequence');

        // Swapping the second and third elements keeps only the first of the 3 positions.
        $partial = $round['sequence'];
        [$partial[1], $partial[2]] = [$partial[2], $partial[1]];
        Carbon::setTestNow($displayEnd->copy()->addSeconds(5));
        $this->submit($game, $participants[1], $partial, 'team-two-partial')->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(now()->addSeconds(RoyalSequence::REVEAL_SECONDS)->getTimestamp(), $game->fresh()->phase_deadline_at->getTimestamp(), 1);
        $this->withCookie('rsa_reconnect', $participants[1]['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page->where('phase_data.mini_game.royal_sequence.revealed', true)
                ->where('phase_data.mini_game.royal_sequence.sequence', $round['sequence'])
                ->where('phase_data.mini_game.royal_sequence.team_answer.correct_positions', [0]));

        Carbon::setTestNow($game->fresh()->phase_deadline_at);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $second = $this->current($session);
        $this->assertSame([2, 4, 'objects'], [$second['position'], $second['length'], $second['mode']]);
        $this->assertEmpty(array_diff($second['sequence'], RoyalSequence::OBJECTS));
        Carbon::setTestNow(Carbon::parse($second['display_ends_at'])->addSeconds(3));
        $this->submit($game, $participants[0], $second['sequence'], 'team-one-second')->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse($second['answer_ends_at'])->addSeconds(RoyalSequence::REVEAL_SECONDS));
        $this->artisan('games:advance-expired')->assertSuccessful();

        $third = $this->current($session);
        $this->assertSame([5, 'mixed'], [$third['length'], $third['mode']]);
        foreach (array_slice($third['sequence'], 1) as $index => $item) {
            $this->assertNotSame($third['sequence'][$index], $item, 'Deux éléments identiques ne se suivent jamais.');
        }
        Carbon::setTestNow(Carbon::parse($third['answer_ends_at'])->addSeconds(RoyalSequence::REVEAL_SECONDS));
        $this->artisan('games:advance-expired')->assertSuccessful();

        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([7, 1], $scores->pluck('correct_answers')->all());
        $this->assertSame([700, 100], $scores->pluck('score')->all());
        $this->assertSame([2, 0], $scores->pluck('tie_break_score')->all());
        $this->assertSame([2000 + 3000 + 30000, 5000 + 25000 + 30000], $scores->pluck('response_time_ms')->all());
        $this->assertSame(1000, $game->teams()->orderBy('id')->value('points'));
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[0]->team_id, $session->fresh()->winner_team_id);
    }

    public function test_royal_sequence_perfect_tie_triggers_a_tie_break_round_and_admin_settings_apply(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame();
        $game = $this->openWith('royal_sequence', $game, $organizer);
        $session = MiniGameSession::query()->firstOrFail();
        $this->actingAs($organizer)->post(route('games.royal-sequence.configure', $game), [
            'mode' => 'objects',
            'rounds' => [
                ['length' => 4, 'display_ms' => 1000, 'answer_seconds' => 20],
                ['length' => 5, 'display_ms' => 800, 'answer_seconds' => 20],
                ['length' => 6, 'display_ms' => 600, 'answer_seconds' => 20],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $game = $this->launch($game, $organizer);

        foreach ([1, 2, 3] as $position) {
            $round = $this->current($session);
            $this->assertSame([$position, $position + 3, 'objects'], [$round['position'], $round['length'], $round['mode']]);
            Carbon::setTestNow(Carbon::parse($round['display_ends_at'])->addSeconds(4));
            $this->submit($game, $participants[0], $round['sequence'], "tie-a-{$position}")->assertSessionHasNoErrors();
            $this->submit($game, $participants[1], $round['sequence'], "tie-b-{$position}")->assertSessionHasNoErrors();
            Carbon::setTestNow($game->fresh()->phase_deadline_at);
            $this->artisan('games:advance-expired')->assertSuccessful();
        }

        $session->refresh();
        $this->assertTrue($session->runtime_state['tie_break']);
        $this->assertSame(4, $session->question_count);
        $this->assertSame(GamePhaseType::Inauguration, $game->fresh()->current_phase);
        $tieBreak = $this->current($session);
        $this->assertSame(6, $tieBreak['length']);
        Carbon::setTestNow(Carbon::parse($tieBreak['display_ends_at'])->addSeconds(2));
        $this->submit($game, $participants[1], $tieBreak['sequence'], 'tie-break-b')->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse($tieBreak['answer_ends_at'])->addSeconds(RoyalSequence::REVEAL_SECONDS));
        $this->artisan('games:advance-expired')->assertSuccessful();

        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([15, 15], $scores->pluck('correct_answers')->all());
        $this->assertSame([0, 1], $scores->pluck('moves_count')->all());
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[1]->team_id, $session->fresh()->winner_team_id);
    }

    public function test_royal_minefield_is_only_drawn_for_two_to_seven_teams(): void
    {
        MiniGameType::query()->where('slug', '!=', 'royal_minefield')->update(['active' => false]);

        ['game' => $small] = $this->createGame([1, 1, 1]);
        $this->assertSame('royal_minefield', app(MiniGameSelector::class)->choose($small, 1)->slug);

        ['game' => $large] = $this->createGame(array_fill(0, 8, 1), 8);
        $this->expectException(ValidationException::class);
        app(MiniGameSelector::class)->choose($large, 1);
    }

    public function test_royal_minefield_turns_bombs_timeouts_and_tie_break_grid(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGame([2, 1]);
        [$captainOne, $memberOne, $captainTwo] = $participants;
        $game = $this->openWith('royal_minefield', $game, $organizer);
        $session = MiniGameSession::query()->firstOrFail();
        $teamIds = $session->scores()->orderBy('team_id')->pluck('team_id')->all();
        $this->actingAs($organizer)->post(route('games.royal-minefield.configure', $game), [
            'values' => [50, 100, 500],
            'turn_seconds' => 15,
            'order' => $teamIds,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $game = $this->launch($game, $organizer);

        $state = $session->fresh()->runtime_state;
        $this->assertCount(8, $state['board']['cells']);
        $this->assertSame(1, collect($state['board']['cells'])->where('type', 'bomb')->count());
        $this->assertEmpty(collect($state['board']['cells'])->where('type', 'points')->pluck('value')->diff([50, 100, 500]));
        $this->assertEqualsWithDelta(now()->addSeconds(15)->getTimestamp(), $game->phase_deadline_at->getTimestamp(), 1);

        // Deterministic board for the scenario.
        $values = [100, 0, 50, 200, 300, 100, 150, 100];
        $state['board']['cells'] = array_map(fn (int $value) => ['type' => $value === 0 ? 'bomb' : 'points', 'value' => $value], $values);
        $session->update(['runtime_state' => $state]);

        $this->withCookie('rsa_reconnect', $captainTwo['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('phase_data.mini_game.royal_minefield.board.cells')
                ->where('phase_data.mini_game.royal_minefield.board.cell_count', 8)
                ->where('phase_data.mini_game.royal_minefield.active_team_id', $teamIds[0])
                ->where('phase_data.mini_game.royal_minefield.can_pick', false));
        $this->pick($game, $captainTwo, 0, 'not-your-turn')->assertSessionHasErrors('minefield');
        $this->pick($game, $memberOne, 0, 'not-captain')->assertSessionHasErrors('minefield');

        $this->pick($game, $captainOne, 0, 'p1')->assertSessionHasNoErrors();
        $this->pick($game, $captainTwo, 0, 'already-open')->assertSessionHasErrors('minefield');
        $this->pick($game, $captainTwo, 1, 'p2-bomb')->assertSessionHasNoErrors();
        foreach ([[2, $captainOne], [4, $captainTwo], [3, $captainOne], [5, $captainTwo], [6, $captainOne]] as [$cell, $captain]) {
            $this->pick($game, $captain, $cell, "pick-{$cell}")->assertSessionHasNoErrors();
        }
        $this->assertSame(['500', '400'], array_map('strval', array_values($session->fresh()->runtime_state['board']['points'])));

        // Team two lets its timer run out: the server opens the last cell for it.
        Carbon::setTestNow($game->fresh()->phase_deadline_at);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $board = $session->fresh()->runtime_state['board'];
        $this->assertTrue($board['finished']);
        $this->assertTrue($board['revealed']['7']['automatic']);
        $this->assertSame([500, 500], $session->scores()->orderBy('team_id')->pluck('score')->all());

        // 500 – 500: a small tie-break grid (2 × 2 + 2 cells, one bomb) decides.
        Carbon::setTestNow($game->fresh()->phase_deadline_at);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $state = $session->fresh()->runtime_state;
        $this->assertSame('tiebreak', $state['board']['kind']);
        $this->assertCount(6, $state['board']['cells']);
        $this->assertSame(1, collect($state['board']['cells'])->where('type', 'bomb')->count());
        $state['board']['cells'] = array_map(fn (int $value) => ['type' => $value === 0 ? 'bomb' : 'points', 'value' => $value], [100, 0, 50, 50, 50, 50]);
        $session->update(['runtime_state' => $state]);
        foreach ([[0, $captainOne], [1, $captainTwo], [2, $captainOne], [3, $captainTwo], [4, $captainOne], [5, $captainTwo]] as [$cell, $captain]) {
            $this->pick($game, $captain, $cell, "tie-{$cell}")->assertSessionHasNoErrors();
        }
        Carbon::setTestNow($game->fresh()->phase_deadline_at);
        $this->artisan('games:advance-expired')->assertSuccessful();

        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([500, 500], $scores->pluck('score')->all());
        $this->assertSame([1, 0], $scores->pluck('tie_break_score')->all());
        $this->assertSame([7, 7], $scores->pluck('correct_answers')->all());
        $this->assertSame([0, 2], $scores->pluck('error_count')->all());
        $this->assertSame(1000, $game->teams()->orderBy('id')->value('points'));
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($teamIds[0], $session->fresh()->winner_team_id);
    }
}
