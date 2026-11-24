<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\SubmitMiniGameAnswer;
use App\Enums\MiniGameStatus;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class SkillChallengeController extends Controller
{
    public function finishPuzzle(
        Request $request,
        GameSession $game,
        ParticipantSession $participants,
        SubmitMiniGameAnswer $answers,
    ): RedirectResponse {
        $validated = $request->validate([
            'actions' => ['present', 'array', 'max:500'],
            'actions.*' => ['array', 'size:2'],
            'actions.*.*' => ['required', 'integer', 'min:0', 'max:15'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);
        [$session, $usage] = $this->activeUsage($game, 'royal_puzzle');
        $order = array_map('intval', data_get($usage->content->metadata, 'initial_order', range(0, 15)));
        if (count($order) !== 16 || count(array_unique($order)) !== 16) {
            throw ValidationException::withMessages(['puzzle' => 'La configuration du puzzle est invalide.']);
        }

        foreach ($validated['actions'] as [$first, $second]) {
            if ($first === $second) {
                throw ValidationException::withMessages(['puzzle' => 'Un déplacement doit échanger deux pièces différentes.']);
            }
            [$order[$first], $order[$second]] = [$order[$second], $order[$first]];
        }

        $previewMs = ((int) data_get($usage->content->metadata, 'preview_seconds', 5)) * 1000;
        $countdownMs = ((int) data_get($usage->content->metadata, 'countdown_seconds', 3)) * 1000;
        $limitMs = ((int) data_get($usage->content->metadata, 'seconds', 180)) * 1000;
        $startedAt = $usage->presented_at->copy()->addMilliseconds($previewMs + $countdownMs);
        if (now()->lessThan($startedAt)) {
            throw ValidationException::withMessages(['puzzle' => 'Attendez le signal GO avant de déplacer les pièces.']);
        }
        $elapsedMs = max(0, min($limitMs, (int) $startedAt->diffInMilliseconds(now())));
        $correct = collect($order)->filter(fn (int $piece, int $position) => $piece === $position)->count();
        $complete = $correct === 16;
        if (! $complete && $elapsedMs < $limitMs - 250) {
            throw ValidationException::withMessages(['puzzle' => 'Le puzzle ne peut être envoyé avant sa réussite ou la fin du temps.']);
        }
        $payload = 'complete:'.($complete ? 1 : 0).";correct:{$correct};moves:".count($validated['actions']).";elapsed:{$elapsedMs}";
        $answers->handle($game->fresh(), $participant, $payload, $validated['idempotency_key']);

        return back(303)->with('success', 'Résultat du puzzle enregistré.');
    }

    public function finishClicks(
        Request $request,
        GameSession $game,
        ParticipantSession $participants,
        SubmitMiniGameAnswer $answers,
    ): RedirectResponse {
        $validated = $request->validate([
            'clicks' => ['present', 'array', 'max:1000'],
            'clicks.*' => ['required', 'integer', 'min:0', 'max:30000'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);
        [$session, $usage] = $this->activeUsage($game, 'click_royal');
        $eligibleTeams = $this->clickEligibleTeamIds($session, $usage->position);
        if (! $eligibleTeams->contains($participant->team_id)) {
            throw ValidationException::withMessages(['clicks' => 'Seuls les joueurs à égalité participent au duel de départage.']);
        }

        $seconds = (int) data_get($usage->content->metadata, 'seconds', 30);
        $durationMs = $seconds * 1000;
        $countdownMs = ((int) data_get($usage->content->metadata, 'countdown_seconds', 3)) * 1000;
        $startedAt = $usage->presented_at->copy()->addMilliseconds($countdownMs);
        if (now()->lessThan($startedAt->copy()->addMilliseconds($durationMs))) {
            throw ValidationException::withMessages(['clicks' => 'Le défi doit durer jusqu’à la fin du chronomètre.']);
        }

        $timestamps = array_map('intval', $validated['clicks']);
        $this->validateClickRhythm($timestamps, $durationMs);
        $payload = 'clicks:'.count($timestamps).";elapsed:{$durationMs}";
        $answers->handle($game->fresh(), $participant, $payload, $validated['idempotency_key']);

        return back(303)->with('success', 'Performance Click Royal enregistrée.');
    }

    public function continuePuzzle(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        return $this->continueAfterReveal($request, $game, $participants, $advance, 'royal_puzzle');
    }

    public function continueClicks(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        return $this->continueAfterReveal($request, $game, $participants, $advance, 'click_royal');
    }

    private function continueAfterReveal(
        Request $request,
        GameSession $game,
        ParticipantSession $participants,
        AdvanceGamePhase $advance,
        string $slug,
    ): RedirectResponse {
        $validated = $request->validate([
            'expected_version' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        abort_unless($participants->resolve($request, $game), 403);
        [$session, $usage] = $this->activeUsage($game, $slug);
        $teamIds = $slug === 'click_royal'
            ? $this->clickEligibleTeamIds($session, $usage->position)
            : $session->scores()->pluck('team_id');
        $expected = $game->participants()->whereIn('team_id', $teamIds)->count();
        $received = Answer::query()->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)->distinct()->count('participant_id');
        if ($expected === 0 || $received < $expected) {
            throw ValidationException::withMessages(['reveal' => 'Tous les joueurs concernés doivent avoir terminé avant de continuer.']);
        }
        $advance->handle($game->fresh(), (int) $validated['expected_version'], $validated['idempotency_key']);

        return back(303);
    }

    /** @return array{MiniGameSession, mixed} */
    private function activeUsage(GameSession $game, string $slug): array
    {
        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
            ->where('status', MiniGameStatus::Active)->latest('id')->firstOrFail();
        if ($session->type->slug !== $slug) {
            throw ValidationException::withMessages(['game' => 'Cette épreuve n’est pas ouverte.']);
        }
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();

        return [$session, $usage];
    }

    /** @return Collection<int, int> */
    private function clickEligibleTeamIds(MiniGameSession $session, int $position): Collection
    {
        if ($position === 1) {
            return $session->scores()->pluck('team_id');
        }
        $maximum = (int) $session->scores()->max('score');

        return $session->scores()->where('score', $maximum)->pluck('team_id');
    }

    /** @param array<int, int> $timestamps */
    private function validateClickRhythm(array $timestamps, int $durationMs): void
    {
        $windowStart = 0;
        foreach ($timestamps as $index => $timestamp) {
            if ($timestamp < 0 || $timestamp > $durationMs) {
                throw ValidationException::withMessages(['clicks' => 'Un clic se trouve hors de la durée autorisée.']);
            }
            if ($index > 0 && $timestamp <= $timestamps[$index - 1]) {
                throw ValidationException::withMessages(['clicks' => 'La chronologie des clics est invalide.']);
            }
            if ($index > 0 && $timestamp - $timestamps[$index - 1] < 10) {
                throw ValidationException::withMessages(['clicks' => 'Des clics automatisés ont été détectés.']);
            }
            while ($windowStart < $index && $timestamp - $timestamps[$windowStart] >= 1000) {
                $windowStart++;
            }
            if ($index - $windowStart + 1 > 25) {
                throw ValidationException::withMessages(['clicks' => 'La fréquence de clics dépasse la limite humaine autorisée.']);
            }
        }
    }
}
