<?php

namespace Tests\Feature;

use App\Domain\Games\InaugurationRankingResolver;
use App\Domain\Games\MiniGameEngine;
use App\Enums\GamePhaseType;
use App\Events\GameStateChanged;
use App\Models\AuctionResult;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\MysteryImageAttempt;
use App\Models\Participant;
use App\Models\ReflexPress;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MysteryImagesAndReflexTest extends TestCase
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
    private function createGameWith(string $slug, int $membersTeamOne = 1, int $membersTeamTwo = 1): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Tournoi Arcade',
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

        $this->actingAs($organizer)->post(route('games.start', $game), [
            'expected_version' => 0,
            'idempotency_key' => 'start-arcade',
        ])->assertRedirect();
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', $slug)->value('id'),
        ]);
        $this->artisan('games:advance-expired')->assertSuccessful();

        return ['game' => $game->fresh(), 'organizer' => $organizer, 'participants' => $participants];
    }

    private function launch(GameSession $game, User $organizer): GameSession
    {
        $game->refresh();
        $this->actingAs($organizer)->post(route('games.mini-game.launch', $game), [
            'expected_version' => $game->state_version,
            'idempotency_key' => 'launch-arcade',
        ])->assertRedirect()->assertSessionHasNoErrors();

        return $game->fresh();
    }

    private function guess(GameSession $game, array $participant, string $word, string $key): \Illuminate\Testing\TestResponse
    {
        return $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.mystery-images.guess', $game), [
            'guess' => $word,
            'idempotency_key' => $key,
        ]);
    }

    private function press(GameSession $game, array $participant, bool $early, ?int $reaction, string $key): \Illuminate\Testing\TestResponse
    {
        return $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.royal-reflex.press', $game), [
            'early' => $early,
            'reaction_ms' => $reaction,
            'idempotency_key' => $key,
        ]);
    }

    public function test_mystery_images_keeps_the_word_secret_and_ranks_words_then_errors_then_time(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGameWith('mystery_images', 2, 1);
        $session = MiniGameSession::query()->firstOrFail();
        $this->assertSame(5, $session->question_count);
        $game = $this->launch($game, $organizer);
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
        $word = $usage->content->correct_answer['value'];
        $this->assertSame(1, $usage->content->metadata['round']);
        $this->assertEqualsWithDelta($usage->presented_at->copy()->addSeconds(45 + 5)->getTimestamp(), $game->phase_deadline_at->getTimestamp(), 1);

        $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('phase_data.mini_game.question.metadata.images', 4)
                ->where('phase_data.mini_game.question.metadata.length', mb_strlen($word))
                ->missing('phase_data.mini_game.question.correct_answer')
                ->where('phase_data.mini_game.mystery_images.word', null)
                ->where('phase_data.mini_game.mystery_images.revealed', false));
        foreach ($usage->content->metadata['images'] as $image) {
            $this->assertStringNotContainsStringIgnoringCase($word, $image['src'].$image['alt']);
        }

        Carbon::setTestNow($usage->presented_at->copy()->addSeconds(5));
        $this->guess($game, $participants[0], str_repeat('Z', mb_strlen($word) + 1), 'wrong-length')->assertSessionHasErrors('mystery_images');
        $this->guess($game, $participants[0], str_repeat('Z', mb_strlen($word)), 'wrong-word')->assertSessionHasNoErrors();
        Carbon::setTestNow($usage->presented_at->copy()->addSeconds(10));
        $this->guess($game, $participants[1], mb_strtolower($word), 'team-one-found')->assertSessionHasNoErrors();
        $this->guess($game, $participants[0], $word, 'team-one-again')->assertSessionHasErrors('mystery_images');
        $this->assertSame(2, MysteryImageAttempt::query()->count());

        Carbon::setTestNow($usage->presented_at->copy()->addSeconds(20));
        $this->guess($game, $participants[2], $word, 'team-two-found')->assertSessionHasNoErrors();
        $game->refresh();
        $this->assertEqualsWithDelta(now()->addSeconds(MiniGameEngine::MYSTERY_IMAGES_REVEAL_SECONDS)->getTimestamp(), $game->phase_deadline_at->getTimestamp(), 1);
        $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.mystery_images.word', $word)
                ->where('phase_data.mini_game.mystery_images.team_found', true));

        Carbon::setTestNow($game->phase_deadline_at);
        $this->artisan('games:advance-expired')->assertSuccessful();
        // Rounds 2 to 5 follow the progression 2 easy, 2 medium, 1 hard (45, 60 then 75 seconds).
        foreach (array_slice(MiniGameEngine::MYSTERY_IMAGES_DIFFICULTIES, 1, null, true) as $index => $difficulty) {
            $round = $session->usages()->whereNull('resolved_at')->with('content')->firstOrFail();
            $this->assertSame($index + 1, $round->position);
            $this->assertSame($difficulty, $round->content->metadata['round']);
            $seconds = [1 => 45, 2 => 60, 3 => 75][$difficulty];
            $this->assertSame($seconds, $round->content->metadata['seconds']);
            if ($round->position === 2) {
                Carbon::setTestNow($round->presented_at->copy()->addSeconds(30));
                $this->guess($game, $participants[2], $round->content->correct_answer['value'], 'team-two-second')->assertSessionHasNoErrors();
                Carbon::setTestNow($round->presented_at->copy()->addSeconds($seconds + 2));
                $this->guess($game, $participants[0], $round->content->correct_answer['value'], 'too-late')->assertSessionHasErrors('mystery_images');
            }
            Carbon::setTestNow($round->presented_at->copy()->addSeconds($seconds + MiniGameEngine::MYSTERY_IMAGES_REVEAL_SECONDS));
            $this->artisan('games:advance-expired')->assertSuccessful();
        }

        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([1, 2], $scores->pluck('correct_answers')->all());
        $this->assertSame([1, 0], $scores->pluck('error_count')->all());
        $this->assertSame([10000, 50000], $scores->pluck('response_time_ms')->all());
        $this->assertSame([200, 400], $game->teams()->orderBy('id')->take(2)->pluck('points')->all());
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[1]->team_id, $session->fresh()->winner_team_id);
    }

    public function test_royal_reflex_penalises_false_starts_awards_fastest_clicks_and_breaks_ties(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'participants' => $participants] = $this->createGameWith('royal_reflex');
        $session = MiniGameSession::query()->firstOrFail();
        $this->assertSame(5, $session->question_count);
        $this->actingAs($organizer)->post(route('games.royal-reflex.configure', $game), [
            'rounds' => 3,
            'first_points' => 100,
            'second_points' => 0,
            'false_start_penalty' => 100,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())->post(route('games.royal-reflex.configure', $game), [
            'rounds' => 9, 'first_points' => 999, 'second_points' => 0, 'false_start_penalty' => 0,
        ])->assertForbidden();
        $this->assertSame(3, $session->fresh()->question_count);

        $game = $this->launch($game, $organizer);
        $signal = fn () => Carbon::parse($session->fresh()->runtime_state['current']['signal_at']);
        $usage = fn () => $session->usages()->whereNull('resolved_at')->firstOrFail();

        // Round 1: the deadline never depends on the random delay, and the signal stays within 2–6 s after the countdown.
        $first = $usage();
        $this->assertEqualsWithDelta($first->presented_at->copy()->addSeconds(14)->getTimestamp(), $game->phase_deadline_at->getTimestamp(), 1);
        $countdownEnd = Carbon::parse($session->fresh()->runtime_state['current']['countdown_ends_at']);
        $this->assertEqualsWithDelta($first->presented_at->copy()->addSeconds(3)->getTimestamp(), $countdownEnd->getTimestamp(), 1);
        $delay = $countdownEnd->diffInMilliseconds($signal());
        $this->assertGreaterThanOrEqual(2000, $delay);
        $this->assertLessThanOrEqual(6000, $delay);
        $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.mini_game.royal_reflex.eligible', true)
                ->where('phase_data.mini_game.royal_reflex.results', []));

        Carbon::setTestNow($countdownEnd->copy()->subMilliseconds(200));
        $this->press($game, $participants[1], true, null, 'countdown-click')->assertSessionHasErrors('reflex');
        Carbon::setTestNow($countdownEnd->copy()->addMilliseconds(500));
        $this->press($game, $participants[1], false, 200, 'r1-early')->assertSessionHasNoErrors();
        $this->press($game, $participants[1], false, 200, 'r1-early-again')->assertSessionHasErrors('reflex');
        Carbon::setTestNow($signal()->addMilliseconds(220));
        $this->press($game, $participants[0], false, 180, 'r1-valid')->assertSessionHasNoErrors();
        $this->assertTrue(ReflexPress::query()->where('participant_id', $participants[1]['model']->id)->firstOrFail()->false_start);
        $this->assertSame(180, ReflexPress::query()->where('participant_id', $participants[0]['model']->id)->firstOrFail()->reaction_ms);
        Carbon::setTestNow($game->fresh()->phase_deadline_at);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $this->assertSame(['100', '-100'], array_map('strval', array_values($session->fresh()->runtime_state['team_points'])));

        // Round 2: a claimed reaction can only remove a bounded network delay.
        $second = $usage();
        Carbon::setTestNow($signal()->addMilliseconds(150));
        $this->press($game, $participants[1], false, 10, 'r2-fast')->assertSessionHasNoErrors();
        Carbon::setTestNow($signal()->addMilliseconds(300));
        $this->press($game, $participants[0], false, 250, 'r2-second')->assertSessionHasNoErrors();
        $this->assertSame(80, ReflexPress::query()->where('mini_game_content_id', $second->mini_game_content_id)
            ->where('participant_id', $participants[1]['model']->id)->value('reaction_ms'));
        Carbon::setTestNow($game->fresh()->phase_deadline_at);
        $this->artisan('games:advance-expired')->assertSuccessful();

        // Round 3: team two wins again and nobody else clicks: both teams end at 100 points.
        $third = $usage();
        Carbon::setTestNow($signal()->addMilliseconds(260));
        $this->press($game, $participants[1], false, 240, 'r3-fast')->assertSessionHasNoErrors();
        Carbon::setTestNow($signal()->addSeconds(6));
        $this->press($game, $participants[0], false, 5000, 'r3-late')->assertSessionHasErrors('reflex');
        Carbon::setTestNow($third->presented_at->copy()->addSeconds(14));
        $this->artisan('games:advance-expired')->assertSuccessful();

        $session->refresh();
        $this->assertSame(GamePhaseType::Inauguration, $game->fresh()->current_phase);
        $this->assertTrue($session->runtime_state['tie_break']);
        $this->assertSame(4, $session->question_count);

        $fourth = $usage();
        $this->assertSame(4, $fourth->position);
        Carbon::setTestNow($signal()->addMilliseconds(190));
        $this->press($game, $participants[0], false, 170, 'r4-winner')->assertSessionHasNoErrors();
        Carbon::setTestNow($game->fresh()->phase_deadline_at);
        $this->artisan('games:advance-expired')->assertSuccessful();

        $this->assertSame(GamePhaseType::Ranking, $game->fresh()->current_phase);
        $scores = $session->scores()->orderBy('team_id')->get();
        $this->assertSame([MiniGameEngine::REFLEX_SCORE_OFFSET + 200, MiniGameEngine::REFLEX_SCORE_OFFSET + 100], $scores->pluck('score')->all());
        $this->assertSame([2, 2], $scores->pluck('correct_answers')->all());
        $this->assertSame([0, 1], $scores->pluck('error_count')->all());
        $this->assertSame(1000, $game->teams()->orderBy('id')->value('points'));
        app(InaugurationRankingResolver::class)->resolve($game->fresh());
        $this->assertSame($scores[0]->team_id, $session->fresh()->winner_team_id);
    }
}
