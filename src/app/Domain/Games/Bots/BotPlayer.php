<?php

namespace App\Domain\Games\Bots;

use App\Domain\Games\LiquidationSelectionEngine;
use App\Domain\Games\MiniGameEngine;
use App\Domain\Games\RoyalMinefield;
use App\Domain\Games\RoyalSequence;
use App\Enums\DistributionStatus;
use App\Enums\GamePhaseType;
use App\Enums\LiquidationStatus;
use App\Enums\MiniGameStatus;
use App\Enums\TeamStatus;
use App\Http\Controllers\MysteryImagesController;
use App\Models\Answer;
use App\Models\Bid;
use App\Models\CardInstance;
use App\Models\GameContentUsage;
use App\Models\GameRound;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\LiquidationQuestion;
use App\Models\MemoryGameAttempt;
use App\Models\MiniGameContent;
use App\Models\MiniGameReadiness;
use App\Models\MiniGameSession;
use App\Models\MysteryImageAttempt;
use App\Models\Participant;
use App\Models\PlayerRoundScore;
use App\Models\ReflexPress;
use App\Models\RoyalSequenceAnswer;
use App\Models\SecretCodeAttempt;
use App\Models\ShopVisit;
use App\Models\StoreDistributionBatch;
use App\Models\SurpriseEvent;
use App\Models\Team;
use App\Models\TeamCardEffect;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Plays for the computer players of a game.
 *
 * Every decision is derived from a stable pseudo-random roll per player and per situation, so repeated
 * passes of the scheduler agree on what a computer player does and when. The level sets how often it is
 * right and how quickly it reacts; it then acts through the same routes as a human player.
 */
final class BotPlayer
{
    /** Chance of a right answer. */
    private const ACCURACY = ['easy' => 0.45, 'medium' => 0.65, 'hard' => 0.85];

    /** When a computer player answers, as a fraction of the time available. */
    private const PACE = ['easy' => [0.45, 0.85], 'medium' => [0.3, 0.65], 'hard' => [0.15, 0.45]];

    public function __construct(private readonly BotClient $client) {}

    public function play(GameSession $game): void
    {
        $bots = $game->participants()->where('is_bot', true)->with('team')->orderBy('id')->get()
            ->filter(fn (Participant $bot) => $bot->team && $bot->team->status === TeamStatus::Active);
        if ($bots->isEmpty() || ! $game->current_phase) {
            return;
        }

        foreach ($bots as $bot) {
            $game->refresh();
            match ($game->current_phase) {
                GamePhaseType::Auction => $this->bid($game, $bot),
                GamePhaseType::Inauguration => $this->inauguration($game, $bot),
                GamePhaseType::PowerShop => $this->shop($game, $bot),
                GamePhaseType::StoreDistribution => $this->distribute($game, $bot),
                GamePhaseType::FirstLiquidationSelection, GamePhaseType::OpponentSelection => $this->selectLiquidationTeam($game, $bot),
                GamePhaseType::Liquidation => $this->liquidation($game, $bot),
                GamePhaseType::SurpriseEvent => $this->surprise($game, $bot),
                default => null,
            };
        }
    }

    // ---------------------------------------------------------------- Phases

    private function bid(GameSession $game, Participant $bot): void
    {
        $round = $this->round($game);
        $points = (int) $bot->team->fresh()->points;
        if (! $bot->is_captain || $points < 1 || ! $game->phase_deadline_at || $game->phase_deadline_at->isPast()
            || Bid::query()->where('game_round_id', $round->id)->where('team_id', $bot->team_id)->exists()) {
            return;
        }
        $key = "bid:{$round->id}";
        if (! $this->due($bot, $key, $this->phaseStartedAt($game), $game->phase_deadline_at->copy()->subSeconds(2))) {
            return;
        }
        // A computer player bets between 5 % and 35 % of its points.
        $amount = max(1, (int) round($points * (0.05 + 0.3 * $this->roll($bot, "{$key}:amount"))));
        $this->send($bot, $game, 'games.bid', ['amount' => min($points, $amount)], $key);
    }

    private function inauguration(GameSession $game, Participant $bot): void
    {
        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
            ->whereIn('status', [MiniGameStatus::Briefing->value, MiniGameStatus::Active->value])->latest('id')->first();
        if (! $session) {
            return;
        }
        if ($session->status === MiniGameStatus::Briefing) {
            if (! MiniGameReadiness::query()->where('mini_game_session_id', $session->id)->where('participant_id', $bot->id)->exists()) {
                $this->send($bot, $game, 'games.mini-game.ready', [], "ready:{$session->id}", 5);
            }

            return;
        }
        if (! $session->scores()->where('team_id', $bot->team_id)->exists()) {
            return;
        }
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->first();
        if (! $usage) {
            return;
        }

        match ($session->type->slug) {
            'visual_memory' => $this->memory($game, $bot, $session),
            'word_scramble' => $this->letters($game, $bot, $session, $usage),
            'mystery_timer' => $this->mysteryTimer($game, $bot, $session, $usage),
            'royal_puzzle' => $this->puzzle($game, $bot, $session, $usage),
            'click_royal' => $this->clickRoyal($game, $bot, $session, $usage),
            'color_war' => $this->colorWar($game, $bot, data_get($session->runtime_state, 'assignments', []), $usage->presented_at, $game->phase_deadline_at, "cw:{$usage->id}"),
            'royal_secret_code' => $this->secretCode($game, $bot, $session, $usage),
            'mystery_images' => $this->mysteryImages($game, $bot, $session, $usage),
            'royal_reflex' => $this->reflex($game, $bot, $session, $usage),
            'royal_sequence' => $this->sequence($game, $bot, $session, $usage),
            'royal_minefield' => $this->minefield($game, $bot, $session),
            default => $this->answer($game, $bot, $session, $usage),
        };
    }

    private function shop(GameSession $game, Participant $bot): void
    {
        $round = $this->round($game);
        $visit = ShopVisit::query()->where('game_round_id', $round->id)->where('team_id', $bot->team_id)->where('status', 'open')->first();
        if (! $bot->is_captain || ! $visit) {
            return;
        }
        $key = "shop:{$visit->id}";
        if (! $this->due($bot, $key, $visit->updated_at, $visit->updated_at->copy()->addSeconds(10))) {
            return;
        }
        $team = $bot->team->fresh();
        $inventoryFull = $team->cards()->where('status', 'owned')->count() >= (int) $game->settings->card_inventory_limit;
        $affordable = CardInstance::query()->with('stock')->whereIn('id', $visit->visible_card_instance_ids ?? [])
            ->where('status', 'available')->get()
            ->filter(fn (CardInstance $card) => (int) $card->stock?->price <= $team->points * 0.5)->values();
        // A computer player buys an affordable card two times out of three.
        if (! $inventoryFull && $affordable->isNotEmpty() && $this->roll($bot, "{$key}:buy") < 0.66) {
            $card = $affordable->get((int) floor($this->roll($bot, "{$key}:card") * $affordable->count()));
            $this->send($bot, $game, 'games.shop.purchase', ['card_instance_id' => $card->id, 'mystery' => false], $key);

            return;
        }
        $this->send($bot, $game, 'games.shop.skip', [], "{$key}:skip");
    }

    private function distribute(GameSession $game, Participant $bot): void
    {
        $round = $this->round($game);
        $batch = StoreDistributionBatch::query()->where('game_round_id', $round->id)->first();
        if (! $bot->is_captain || ! $batch || $batch->status === DistributionStatus::Completed || $batch->winner_team_id !== $bot->team_id) {
            return;
        }
        $key = "distribution:{$batch->id}";
        if (! $this->due($bot, $key, $this->phaseStartedAt($game), $this->phaseStartedAt($game)->copy()->addSeconds(8))) {
            return;
        }
        // One store per team: first those owed by the "Droit du Roi", then one for itself, then one for each of
        // the poorest teams (they are the least threatening).
        $active = Team::query()->where('game_session_id', $game->id)->where('status', TeamStatus::Active->value)->withCount('stores')->get();
        $owed = TeamCardEffect::query()->where('game_session_id', $game->id)->where('effect_key', 'kings_right')
            ->whereNull('consumed_at')->where('expires_after_round', '>=', $game->current_round)
            ->whereIn('team_id', $active->pluck('id'))->pluck('team_id');
        $others = $active->where('id', '!=', $bot->team_id)->sortBy(fn (Team $team) => $team->stores_count * 100000 + $team->points)->pluck('id');
        $recipients = $owed->reject(fn ($id) => $id === $bot->team_id)->push($bot->team_id)->merge($others)->unique()->values();
        $storeIds = $batch->allocations()->orderBy('store_id')->pluck('store_id')->values();
        $allocations = $storeIds->map(fn (int $storeId, int $index) => [
            'store_id' => $storeId,
            'team_id' => $recipients->get($index % $recipients->count()),
        ]);
        $immune = $allocations->firstWhere('team_id', $bot->team_id)['store_id'] ?? $storeIds->first();
        $this->send($bot, $game, 'games.distribution', ['allocations' => $allocations->all(), 'immune_store_id' => $immune], $key);
    }

    private function selectLiquidationTeam(GameSession $game, Participant $bot): void
    {
        $round = $this->round($game);
        $match = LiquidationMatch::query()->where('game_round_id', $round->id)->first();
        if ($match && $game->settings()->value('game_mode') === 'players') {
            $this->selectLiquidationPlayer($game, $bot, $match, $round);

            return;
        }
        if (! $bot->is_captain || ! $match) {
            return;
        }
        $first = $game->current_phase === GamePhaseType::FirstLiquidationSelection;
        $status = $first ? LiquidationStatus::SelectingFirst : LiquidationStatus::SelectingOpponent;
        $chooser = $first ? $match->selector_team_id : $match->first_team_id;
        if ($match->status !== $status || $chooser !== $bot->team_id) {
            return;
        }
        $key = ($first ? 'first' : 'opponent').":{$match->id}";
        if (! $this->due($bot, $key, $this->phaseStartedAt($game), $this->phaseStartedAt($game)->copy()->addSeconds(8))) {
            return;
        }
        $active = Team::query()->where('game_session_id', $game->id)->where('status', TeamStatus::Active->value)->withCount('stores')->get();
        $candidates = $active->reject(fn (Team $team) => $team->id === $chooser || ($active->count() > 2 && $team->is_immune))->values();
        if ($candidates->isEmpty()) {
            return;
        }
        // Aim at the richest team in stores, then in points.
        $target = $candidates->sortByDesc(fn (Team $team) => $team->stores_count * 100000 + $team->points)->first();
        $this->send($bot, $game, $first ? 'games.liquidation.first' : 'games.liquidation.opponent', ['team_id' => $target->id], $key);
    }

    /** Players mode: the bot designates the player who brought the most points, then an opponent at random. */
    private function selectLiquidationPlayer(GameSession $game, Participant $bot, LiquidationMatch $match, GameRound $round): void
    {
        $first = $game->current_phase === GamePhaseType::FirstLiquidationSelection;
        $selections = app(LiquidationSelectionEngine::class);
        $status = $first ? LiquidationStatus::SelectingFirst : LiquidationStatus::SelectingOpponent;
        if ($match->status !== $status || ! $selections->canChoose($match, $bot, $first)) {
            return;
        }
        $key = ($first ? 'first-player' : 'opponent-player').":{$match->id}";
        if (! $this->due($bot, $key, $this->phaseStartedAt($game), $this->phaseStartedAt($game)->copy()->addSeconds(8))) {
            return;
        }
        $candidates = $selections->eligiblePlayers($game, $match, $first);
        if ($candidates->isEmpty()) {
            return;
        }
        $points = PlayerRoundScore::query()->where('game_round_id', $round->id)->pluck('points', 'participant_id');
        $target = $first
            ? $candidates->sortByDesc(fn (Participant $player) => [(int) ($points[$player->id] ?? 0), -$player->id])->first()
            : $candidates->get((int) floor($this->roll($bot, "{$key}:pick") * $candidates->count()) % $candidates->count());
        $this->send($bot, $game, $first ? 'games.liquidation.first' : 'games.liquidation.opponent', ['participant_id' => $target->id], $key);
    }

    private function liquidation(GameSession $game, Participant $bot): void
    {
        $match = LiquidationMatch::query()->with('type')->where('game_session_id', $game->id)->latest('id')->first();
        if (! $match || $match->status !== LiquidationStatus::InProgress || ! in_array($bot->team_id, [$match->first_team_id, $match->second_team_id], true)) {
            return;
        }
        // Players mode: only the two designated players play the duel.
        if ($match->first_participant_id && ! in_array($bot->id, [$match->first_participant_id, $match->second_participant_id], true)) {
            return;
        }
        $question = LiquidationQuestion::query()->with('content')->where('liquidation_match_id', $match->id)
            ->whereNull('resolved_at')->latest('position')->first();
        if (! $question || $question->deadline_at->isPast()) {
            return;
        }
        if ($match->type?->slug === 'color_war') {
            $assignments = ['red' => [$match->first_team_id], 'blue' => [$match->second_team_id]];
            $this->colorWar($game, $bot, $assignments, Carbon::parse($question->opened_at), Carbon::parse($question->deadline_at), "lcw:{$question->id}");

            return;
        }
        if ($question->answers()->where('participant_id', $bot->id)->exists() || ($match->duel_mode === 'rps' && ! $bot->is_captain && ! $match->first_participant_id)) {
            return;
        }
        $key = "liquidation:{$question->id}";
        $pace = $match->duel_mode === 'rps' ? [0.1, 0.5] : null;
        if (! $this->due($bot, $key, Carbon::parse($question->opened_at), Carbon::parse($question->deadline_at)->subSecond(), $pace)) {
            return;
        }
        $value = $match->duel_mode === 'rps'
            ? $this->pick($bot, "{$key}:rps", $question->content->options ?? ['Pierre', 'Feuille', 'Ciseaux'])
            : $this->choose($bot, $key, $question->content);
        $this->send($bot, $game, 'games.liquidation.answer', ['answer' => $value], $key);
    }

    private function surprise(GameSession $game, Participant $bot): void
    {
        $event = SurpriseEvent::query()->where('game_session_id', $game->id)->where('game_round_id', $this->round($game)->id)
            ->where('type', 'destiny_gift')->first();
        if (! $bot->is_captain || ! $event) {
            return;
        }
        if ($event->status === 'voting' && ! $event->votes()->where('voter_team_id', $bot->team_id)->exists()) {
            $key = "vote:{$event->id}";
            if (! $this->due($bot, $key, $event->created_at, $event->created_at->copy()->addSeconds(10))) {
                return;
            }
            // The Destiny gift is a gamble: the computer hands it to the leading opponent.
            $target = Team::query()->where('game_session_id', $game->id)->where('status', TeamStatus::Active->value)
                ->whereKeyNot($bot->team_id)->orderByDesc('points')->first();
            if ($target) {
                $this->send($bot, $game, 'games.surprise.vote', ['target_team_id' => $target->id], $key);
            }
        }
        if ($event->status === 'ready_to_open' && $event->recipient_team_id === $bot->team_id) {
            $key = "gift:{$event->id}";
            if ($this->due($bot, $key, $event->updated_at, $event->updated_at->copy()->addSeconds(6))) {
                $this->send($bot, $game, 'games.surprise.open', [], $key);
            }
        }
    }

    // ---------------------------------------------------------------- Mini-games

    /** Answer games: quiz, logic, sequences, pyramid, baccalaureate, wheel, word count and secret duels. */
    private function answer(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        $slug = $session->type->slug;
        if (in_array($slug, MiniGameEngine::CAPTAIN_DUELS, true) && ! $bot->is_captain) {
            return;
        }
        if ($slug === 'royal_number' && ! collect($session->runtime_state['eligible_participant_ids'] ?? [])->map(fn ($id) => (int) $id)->contains($bot->id)) {
            return;
        }
        if (Answer::query()->where('mini_game_session_id', $session->id)->where('mini_game_content_id', $usage->mini_game_content_id)
            ->where('participant_id', $bot->id)->exists()) {
            return;
        }
        $key = "answer:{$usage->id}";
        $quick = in_array($slug, [...MiniGameEngine::CAPTAIN_DUELS, 'royal_number'], true);
        if (! $game->phase_deadline_at || ! $this->due($bot, $key, $usage->presented_at, $game->phase_deadline_at->copy()->subSecond(), $quick ? [0.1, 0.5] : null)) {
            return;
        }
        $content = $usage->content;
        // La Roue Extrême is drawn by the server: the computer spins its turns like a player.
        if ($slug === 'extreme_wheel') {
            foreach (range(1, max(1, (int) data_get($content->metadata, 'turns', 3))) as $turn) {
                $this->send($bot, $game, 'games.wheel.spin', [], "{$key}:spin:{$turn}", 30);
            }

            return;
        }
        $value = match ($slug) {
            'rock_paper_scissors', 'royal_coin_flip' => $this->pick($bot, $key, $content->options ?? ['Pile', 'Face']),
            'royal_duel' => $this->duelCard($bot, $session, $key),
            'royal_number' => (string) (int) round(15 + 70 * $this->roll($bot, $key)),
            'count_words' => (string) $this->nearNumber($bot, $key, (int) data_get($content->correct_answer, 'value', 0)),
            'royal_baccalaureate' => $this->baccalaureate($bot, $key, $content),
            'royal_pyramid' => $this->pyramid($bot, $key, (string) data_get($content->correct_answer, 'value', '')),
            default => $this->choose($bot, $key, $content),
        };
        $this->send($bot, $game, 'games.answer', ['answer' => $value], $key);
    }

    private function memory(GameSession $game, Participant $bot, MiniGameSession $session): void
    {
        $attempt = MemoryGameAttempt::query()->where('mini_game_session_id', $session->id)->where('participant_id', $bot->id)->first();
        if (! $attempt || $attempt->completed_at || $attempt->pending_hide_at?->isFuture()) {
            return;
        }
        $interval = ['easy' => 1700, 'medium' => 1200, 'hard' => 850][$bot->bot_level] ?? 1200;
        $pending = $attempt->first_selected_index !== null && $attempt->second_selected_index === null;
        $flips = ($attempt->matched_pairs + $attempt->error_count) * 2 + ($pending ? 1 : 0);
        if (now()->lt($attempt->started_at->copy()->addMilliseconds(($flips + 1) * $interval))) {
            return;
        }
        $deck = array_values($attempt->deck);
        $hidden = collect(array_keys($deck))->diff($attempt->matched_indices ?? [])->values();
        $key = "memory:{$attempt->id}:{$flips}";
        if ($pending) {
            $first = $attempt->first_selected_index;
            $others = $hidden->reject(fn (int $index) => $index === $first)->values();
            $match = $others->first(fn (int $index) => $deck[$index] === $deck[$first]);
            $card = $match !== null && $this->roll($bot, $key) < $this->accuracy($bot)
                ? $match
                : $others->get((int) floor($this->roll($bot, "{$key}:any") * $others->count()));
        } else {
            $card = $hidden->get((int) floor($this->roll($bot, $key) * $hidden->count()));
        }
        if ($card !== null) {
            $this->send($bot, $game, 'games.memory.flip', ['card_index' => $card], $key, 1);
        }
    }

    private function letters(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        if (Answer::query()->where('mini_game_session_id', $session->id)->where('mini_game_content_id', $usage->mini_game_content_id)
            ->where('participant_id', $bot->id)->exists()) {
            return;
        }
        $key = "letters:{$usage->id}";
        $limit = $usage->presented_at->copy()->addSeconds((int) data_get($usage->content->metadata, 'seconds', 45));
        if (! $this->due($bot, $key, $usage->presented_at, $limit->min($game->phase_deadline_at ?? $limit))) {
            return;
        }
        $word = mb_strtoupper(Str::ascii((string) data_get($usage->content->correct_answer, 'value', '')));
        $found = $this->roll($bot, $key) < $this->accuracy($bot);
        $this->send($bot, $game, 'games.letters.attempt', $found
            ? ['word' => $word]
            : ['word' => strrev($word), 'finish' => true], $key);
    }

    private function mysteryTimer(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        if (Answer::query()->where('mini_game_session_id', $session->id)->where('mini_game_content_id', $usage->mini_game_content_id)
            ->where('participant_id', $bot->id)->exists()) {
            return;
        }
        $metadata = $usage->content->metadata;
        $start = $usage->presented_at->copy()->addSeconds((int) data_get($metadata, 'countdown_seconds', 3));
        $target = (int) data_get($metadata, 'target_ms', 30000);
        $spread = ['easy' => 3000, 'medium' => 1500, 'hard' => 500][$bot->bot_level] ?? 1500;
        $key = "timer:{$usage->id}";
        $stopAt = max(500, $target + (int) round((2 * $this->roll($bot, $key) - 1) * $spread));
        if (now()->gte($start->copy()->addMilliseconds($stopAt))) {
            $this->send($bot, $game, 'games.mystery-timer.stop', [], $key);
        }
    }

    private function puzzle(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        if (Answer::query()->where('mini_game_session_id', $session->id)->where('mini_game_content_id', $usage->mini_game_content_id)
            ->where('participant_id', $bot->id)->exists()) {
            return;
        }
        $metadata = $usage->content->metadata;
        $start = $usage->presented_at->copy()->addSeconds((int) data_get($metadata, 'preview_seconds', 5) + (int) data_get($metadata, 'countdown_seconds', 3));
        $key = "puzzle:{$usage->id}";
        if (! $this->due($bot, $key, $start, $start->copy()->addSeconds((int) data_get($metadata, 'seconds', 180)))) {
            return;
        }
        // Solve the puzzle by swapping each misplaced piece into its own position.
        $order = array_map('intval', data_get($metadata, 'initial_order', range(0, 15)));
        $actions = [];
        foreach (array_keys($order) as $position) {
            while ($order[$position] !== $position) {
                $piece = $order[$position];
                $actions[] = [$position, $piece];
                [$order[$position], $order[$piece]] = [$order[$piece], $order[$position]];
            }
        }
        $this->send($bot, $game, 'games.royal-puzzle.finish', ['actions' => $actions], $key);
    }

    private function clickRoyal(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        if (Answer::query()->where('mini_game_session_id', $session->id)->where('mini_game_content_id', $usage->mini_game_content_id)
            ->where('participant_id', $bot->id)->exists()) {
            return;
        }
        if ($usage->position > 1 && (int) $session->scores()->where('team_id', $bot->team_id)->value('score') < (int) $session->scores()->max('score')) {
            return;
        }
        $metadata = $usage->content->metadata;
        $durationMs = (int) data_get($metadata, 'seconds', 30) * 1000;
        $end = $usage->presented_at->copy()->addSeconds((int) data_get($metadata, 'countdown_seconds', 3))->addMilliseconds($durationMs);
        // The deadline closes right at the end of the clicks: send them at the first pass after it.
        if (now()->lt($end)) {
            return;
        }
        $key = "clicks:{$usage->id}";
        $base = ['easy' => 5.0, 'medium' => 6.5, 'hard' => 8.0][$bot->bot_level] ?? 6.5;
        $interval = (int) round(1000 / ($base - 0.8 + 1.6 * $this->roll($bot, $key)));
        $clicks = [];
        for ($time = $interval; $time <= $durationMs; $time += $interval) {
            $clicks[] = $time;
        }
        $this->send($bot, $game, 'games.click-royal.finish', ['clicks' => $clicks], $key);
    }

    /** @param array{red?: array<int, int>, blue?: array<int, int>} $assignments */
    private function colorWar(GameSession $game, Participant $bot, array $assignments, ?Carbon $presentedAt, ?Carbon $deadline, string $context): void
    {
        $teams = collect([...($assignments['red'] ?? []), ...($assignments['blue'] ?? [])])->map(fn ($id) => (int) $id);
        if (! $presentedAt || ! $deadline || ! $teams->contains($bot->team_id) || now()->lt($presentedAt->copy()->addSeconds(3)) || now()->gt($deadline)) {
            return;
        }
        // Clicks are sent in one batch per second.
        $second = now()->timestamp;
        $key = "{$context}:{$second}";
        $rate = ['easy' => 4, 'medium' => 6, 'hard' => 8][$bot->bot_level] ?? 6;
        $count = max(1, min(10, $rate - 1 + (int) floor(3 * $this->roll($bot, $key))));
        $this->send($bot, $game, 'games.color-war.click', ['count' => $count], $key, 2);
    }

    private function secretCode(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        $eligible = collect($session->runtime_state['eligible_team_ids'] ?? $session->scores()->pluck('team_id')->all())->map(fn ($id) => (int) $id);
        $attempts = SecretCodeAttempt::query()->where('mini_game_session_id', $session->id)->where('team_id', $bot->team_id)->orderBy('id')->get();
        if (! $eligible->contains($bot->team_id) || $attempts->contains('completed', true) || ! $game->phase_deadline_at || $game->phase_deadline_at->isPast()) {
            return;
        }
        $interval = ['easy' => 9, 'medium' => 6, 'hard' => 4][$bot->bot_level] ?? 6;
        $currentAttempts = $attempts->where('mini_game_content_id', $usage->mini_game_content_id);
        if (now()->lt($usage->presented_at->copy()->addSeconds(3 + ($currentAttempts->count() + 1) * $interval))) {
            return;
        }
        $images = collect(data_get($usage->content->metadata, 'images', []))->pluck('id')->map(fn ($id) => (string) $id)->values();
        // Keep the positions already found and never retry an image where it was already wrong.
        $locked = [];
        $wrong = [];
        $last = $attempts->last();
        foreach ($last?->correct_positions ?? [] as $position) {
            $locked[$position] = $last->submitted_order[$position];
        }
        foreach ($currentAttempts as $attempt) {
            foreach ($attempt->submitted_order as $position => $image) {
                if (! in_array($position, $attempt->correct_positions ?? [], true)) {
                    $wrong[$position][] = $image;
                }
            }
        }
        $key = "secret:{$usage->id}:{$currentAttempts->count()}";
        $remaining = $images->diff($locked)->values();
        $order = [];
        foreach (range(0, 4) as $position) {
            if (isset($locked[$position])) {
                $order[$position] = $locked[$position];

                continue;
            }
            $options = $remaining->diff($wrong[$position] ?? [])->values();
            $options = $options->isEmpty() ? $remaining : $options;
            $image = $options->get((int) floor($this->roll($bot, "{$key}:{$position}") * $options->count()));
            $order[$position] = $image;
            $remaining = $remaining->reject(fn (string $id) => $id === $image)->values();
        }
        $this->send($bot, $game, 'games.royal-secret-code.attempt', ['order' => array_values($order)], $key);
    }

    private function mysteryImages(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        $attempts = MysteryImageAttempt::query()->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)->where('team_id', $bot->team_id)->get();
        $found = $this->roll($bot, "mystery:{$usage->id}") < $this->accuracy($bot);
        if ($attempts->contains('is_correct', true) || (! $found && $attempts->count() >= 2)) {
            return;
        }
        $length = (int) data_get($usage->content->metadata, 'length', 0);
        $words = collect(explode('|', (string) data_get($usage->content->correct_answer, 'value', '')))
            ->map(fn (string $word) => MysteryImagesController::normalize($word))->filter();
        $word = $words->first(fn (string $candidate) => $length === 0 || mb_strlen($candidate) === $length) ?? $words->first();
        if (! $word) {
            return;
        }
        $seconds = (int) data_get($usage->content->metadata, 'seconds', 45);
        $key = "mystery:{$usage->id}:{$attempts->count()}";
        [$min, $max] = $this->pace($bot);
        $fraction = $found ? $max : ($attempts->count() + 1) * $max / 3;
        if (now()->lt($usage->presented_at->copy()->addMilliseconds((int) ($seconds * 1000 * min(0.95, $fraction))))) {
            return;
        }
        // A wrong guess keeps the right length: the letters of the word in another order.
        $guess = $found ? $word : str_shuffle($word);
        if (! $found && $guess === $word) {
            $guess = strrev($word);
        }
        if (! $found && $guess === $word) {
            return;
        }
        $this->send($bot, $game, 'games.mystery-images.guess', ['guess' => $guess], $key);
    }

    private function reflex(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        $state = $session->runtime_state ?? [];
        $eligible = collect($state['eligible_team_ids'] ?? [])->map(fn ($id) => (int) $id);
        if (! $eligible->contains($bot->team_id) || ! data_get($state, 'current.signal_at')
            || ReflexPress::query()->where('mini_game_session_id', $session->id)->where('mini_game_content_id', $usage->mini_game_content_id)
                ->where('participant_id', $bot->id)->exists()) {
            return;
        }
        $key = "reflex:{$usage->id}";
        $countdownEnds = Carbon::parse((string) data_get($state, 'current.countdown_ends_at'));
        $signal = Carbon::parse((string) data_get($state, 'current.signal_at'));
        $falseStart = ['easy' => 0.08, 'medium' => 0.04, 'hard' => 0.02][$bot->bot_level] ?? 0.04;
        if ($this->roll($bot, "{$key}:early") < $falseStart) {
            $pressAt = $countdownEnds->copy()->addMilliseconds((int) ($countdownEnds->diffInMilliseconds($signal) * 0.6));
            if (now()->gte($pressAt) && now()->lt($signal)) {
                $this->send($bot, $game, 'games.royal-reflex.press', ['early' => true], $key);
            }

            return;
        }
        [$fastest, $slowest] = ['easy' => [420, 700], 'medium' => [300, 460], 'hard' => [210, 320]][$bot->bot_level] ?? [300, 460];
        $reaction = (int) round($fastest + ($slowest - $fastest) * $this->roll($bot, $key));
        if (now()->gte($signal->copy()->addMilliseconds($reaction))) {
            $this->send($bot, $game, 'games.royal-reflex.press', ['early' => false, 'reaction_ms' => $reaction], $key);
        }
    }

    private function sequence(GameSession $game, Participant $bot, MiniGameSession $session, GameContentUsage $usage): void
    {
        $state = $session->runtime_state ?? [];
        $current = $state['current'] ?? [];
        $eligible = collect($state['eligible_team_ids'] ?? [])->map(fn ($id) => (int) $id);
        if (! $eligible->contains($bot->team_id) || empty($current['sequence']) || empty($current['display_ends_at'])
            || RoyalSequenceAnswer::query()->where('mini_game_session_id', $session->id)->where('mini_game_content_id', $usage->mini_game_content_id)
                ->where('team_id', $bot->team_id)->exists()) {
            return;
        }
        $key = "sequence:{$usage->id}";
        if (! $this->due($bot, $key, Carbon::parse($current['display_ends_at']), Carbon::parse($current['answer_ends_at'])->subSecond())) {
            return;
        }
        $palette = RoyalSequence::palette((string) ($current['mode'] ?? 'colors'));
        $perItem = ['easy' => 0.7, 'medium' => 0.82, 'hard' => 0.93][$bot->bot_level] ?? 0.82;
        $answer = collect($current['sequence'])->map(function (string $item, int $index) use ($bot, $key, $palette, $perItem) {
            if ($this->roll($bot, "{$key}:{$index}") < $perItem) {
                return $item;
            }
            $others = array_values(array_diff($palette, [$item]));

            return $others[(int) floor($this->roll($bot, "{$key}:{$index}:other") * count($others))] ?? $item;
        })->all();
        $this->send($bot, $game, 'games.royal-sequence.submit', ['sequence' => $answer], $key);
    }

    private function minefield(GameSession $game, Participant $bot, MiniGameSession $session): void
    {
        $board = $session->runtime_state['board'] ?? null;
        if (! $bot->is_captain || ! $board || ($board['finished'] ?? false) || RoyalMinefield::activeTeamId($board) !== $bot->team_id) {
            return;
        }
        $hidden = RoyalMinefield::hiddenCells($board);
        if ($hidden === []) {
            return;
        }
        $key = "minefield:{$session->id}:".count($hidden);
        // The turn starts when the computer first sees it; it then thinks for 2 to 4 seconds.
        Cache::add("bot-turn:{$bot->id}:{$key}", now()->getTimestampMs(), 300);
        $seenAt = (int) Cache::get("bot-turn:{$bot->id}:{$key}");
        if (now()->getTimestampMs() < $seenAt + 2000 + (int) (2000 * $this->roll($bot, $key))) {
            return;
        }
        $cell = $hidden[(int) floor($this->roll($bot, "{$key}:cell") * count($hidden))];
        $this->send($bot, $game, 'games.royal-minefield.pick', ['cell' => $cell], $key);
    }

    // ---------------------------------------------------------------- Answers

    /** The right answer with the level's probability, otherwise a plausible wrong one. */
    private function choose(Participant $bot, string $key, MiniGameContent $content): string
    {
        $correct = (string) data_get($content->correct_answer, 'value', '');
        $right = $this->roll($bot, "{$key}:right") < $this->accuracy($bot);
        $options = array_values(array_map('strval', $content->options ?? []));
        if ($options !== []) {
            $wrong = array_values(array_diff($options, [$correct]));

            return $right || $wrong === [] ? $correct : $this->pick($bot, "{$key}:wrong", $wrong);
        }
        if ($right) {
            return $correct;
        }
        if (is_numeric($correct)) {
            return (string) ((int) $correct + 1 + (int) floor(3 * $this->roll($bot, "{$key}:delta")));
        }
        if (mb_strlen($correct) === 1 && ctype_alpha($correct)) {
            return chr((ord(strtoupper($correct)) - 64) % 26 + 65);
        }

        return 'Je ne sais pas';
    }

    private function duelCard(Participant $bot, MiniGameSession $session, string $key): string
    {
        $hand = data_get($session->runtime_state, 'hands.'.$bot->id, MiniGameEngine::ROYAL_DUEL_HAND);
        $cards = collect($hand)->flatMap(fn (int $count, string $card) => array_fill(0, max(0, $count), $card))->values()->all();

        return $cards === [] ? 'Citoyen' : $this->pick($bot, $key, $cards);
    }

    private function nearNumber(Participant $bot, string $key, int $correct): int
    {
        if ($this->roll($bot, "{$key}:right") < $this->accuracy($bot)) {
            return $correct;
        }
        $delta = 1 + (int) floor(3 * $this->roll($bot, "{$key}:delta"));

        return max(0, $this->roll($bot, "{$key}:sign") < 0.5 ? $correct - $delta : $correct + $delta);
    }

    private function baccalaureate(Participant $bot, string $key, MiniGameContent $content): string
    {
        $letter = mb_strtolower((string) data_get($content->metadata, 'letter', ''));

        return collect(data_get($content->metadata, 'categories', []))->map(function (array $category, int $index) use ($bot, $key, $letter) {
            $words = collect($category['accepted_words'] ?? [])
                ->filter(fn (string $word) => str_starts_with(mb_strtolower(Str::ascii($word)), $letter))->values()->all();
            if ($words === [] || $this->roll($bot, "{$key}:{$index}") >= $this->accuracy($bot)) {
                return '';
            }

            return $this->pick($bot, "{$key}:{$index}:word", $words);
        })->implode('|');
    }

    /** "a:1|b:1|…": each object goes to the right floor with the level's probability. */
    private function pyramid(Participant $bot, string $key, string $correct): string
    {
        return collect(explode('|', $correct))->filter()->map(function (string $placement, int $index) use ($bot, $key) {
            [$item, $floor] = array_pad(explode(':', $placement, 2), 2, '1');
            if ($this->roll($bot, "{$key}:{$index}") < $this->accuracy($bot) + 0.1) {
                return "{$item}:{$floor}";
            }
            $other = (int) $floor === 4 ? 3 : (int) $floor + 1;

            return "{$item}:{$other}";
        })->implode('|');
    }

    // ---------------------------------------------------------------- Helpers

    /** Sends an action at most once every few seconds, so a refused action is not repeated at every pass. */
    private function send(Participant $bot, GameSession $game, string $route, array $data, string $key, int $retrySeconds = 3): bool
    {
        if (! Cache::add("bot-action:{$bot->id}:{$key}", true, $retrySeconds)) {
            return false;
        }

        return $this->client->post($bot, $game, $route, $data + ['idempotency_key' => "bot:{$bot->id}:{$key}"]);
    }

    /** Whether the moment chosen for this action, inside the time window, has come. */
    private function due(Participant $bot, string $key, ?Carbon $start, ?Carbon $end, ?array $pace = null): bool
    {
        if (! $start) {
            return true;
        }
        $end ??= $start->copy()->addSeconds(10);
        $window = max(0.0, $start->diffInMilliseconds($end));
        [$min, $max] = $pace ?? $this->pace($bot);
        $fraction = $min + ($max - $min) * $this->roll($bot, "{$key}:time");

        return now()->gte($start->copy()->addMilliseconds((int) round($window * $fraction)));
    }

    /** A stable pseudo-random number in [0, 1) for this computer player and this situation. */
    private function roll(Participant $bot, string $key): float
    {
        return hexdec(substr(hash('sha256', "{$bot->id}|{$bot->game_session_id}|{$key}"), 0, 12)) / 0x1000000000000;
    }

    /** @param list<string> $options */
    private function pick(Participant $bot, string $key, array $options): string
    {
        $options = array_values($options);

        return (string) ($options[(int) floor($this->roll($bot, $key) * count($options))] ?? $options[0] ?? '');
    }

    private function accuracy(Participant $bot): float
    {
        return self::ACCURACY[$bot->bot_level] ?? self::ACCURACY['medium'];
    }

    /** @return array{0: float, 1: float} */
    private function pace(Participant $bot): array
    {
        return self::PACE[$bot->bot_level] ?? self::PACE['medium'];
    }

    private function round(GameSession $game): GameRound
    {
        return $game->rounds()->where('number', $game->current_round)->firstOrFail();
    }

    private function phaseStartedAt(GameSession $game): Carbon
    {
        return Carbon::parse($game->phases()->whereNull('completed_at')->latest('id')->value('started_at') ?? now());
    }
}
