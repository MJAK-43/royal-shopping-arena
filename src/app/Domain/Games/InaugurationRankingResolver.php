<?php

namespace App\Domain\Games;

use App\Models\GameSession;
use App\Models\MiniGameSession;
use Illuminate\Validation\ValidationException;

final class InaugurationRankingResolver
{
    public function __construct(private readonly GameEventRecorder $events) {}

    public function resolve(GameSession $game): MiniGameSession
    {
        $session = MiniGameSession::query()
            ->where('game_session_id', $game->id)
            ->whereHas('gameRound', fn ($query) => $query->where('number', $game->current_round))
            ->lockForUpdate()
            ->firstOrFail();
        if ($session->winner_team_id) {
            return $session;
        }

        $scores = $session->scores()->orderByDesc('score')->orderBy('team_id')->get();
        if ($scores->isEmpty()) {
            throw ValidationException::withMessages(['ranking' => 'Le classement ne contient aucune équipe.']);
        }
        $leaders = $scores->where('score', $scores->max('score'))->values();
        $tieBreak = null;
        $winner = $leaders->first();
        if ($leaders->count() > 1) {
            $nonce = random_bytes(16);
            $index = unpack('N', substr($nonce, 0, 4))[1] % $leaders->count();
            $winner = $leaders->get($index);
            $tieBreak = [
                'candidate_team_ids' => $leaders->pluck('team_id')->all(),
                'nonce' => bin2hex($nonce),
                'selected_index' => $index,
            ];
        }

        $session->update(['winner_team_id' => $winner->team_id, 'winner_tie_break' => $tieBreak]);
        $this->events->record($game, 'ranking.resolved', [
            'mini_game_session_id' => $session->id,
            'winner_team_id' => $winner->team_id,
            'score' => $winner->score,
            'tie_break' => $tieBreak,
        ]);

        return $session->fresh();
    }
}
