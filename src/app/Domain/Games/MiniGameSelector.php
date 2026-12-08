<?php

namespace App\Domain\Games;

use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameType;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class MiniGameSelector
{
    public function choose(GameSession $game, int $roundNumber): MiniGameType
    {
        $lastTypeId = $game->miniGameSessions()->latest('id')->value('mini_game_type_id');
        // The last liquidation duel was played right before this inauguration: avoid replaying it too.
        $lastDuelTypeId = LiquidationMatch::query()->where('game_session_id', $game->id)->whereNotNull('mini_game_type_id')
            ->latest('id')->value('mini_game_type_id');
        $globalLastTypeId = MiniGameType::query()
            ->join('mini_game_sessions', 'mini_game_types.id', '=', 'mini_game_sessions.mini_game_type_id')
            ->where('mini_game_sessions.game_session_id', '!=', $game->id)
            ->latest('mini_game_sessions.id')
            ->value('mini_game_types.id');
        $usedContentIds = $game->miniGameSessions()
            ->join('game_content_usage', 'mini_game_sessions.id', '=', 'game_content_usage.mini_game_session_id')
            ->pluck('game_content_usage.mini_game_content_id');
        $representedTeamCount = $game->teams()->where('status', 'active')->whereHas('participants')->count();

        $selectedTypeIds = $game->settings?->mini_game_type_ids;
        // Players mode: only the games where each player plays on their own, so that every player can be ranked.
        $playersMode = (bool) $game->settings?->isPlayersMode();
        // 2: avoid every recent game, 1: avoid only the previous inauguration, 0: allow anything.
        $eligible = fn (int $avoidRepeats) => MiniGameType::query()
            ->where('active', true)
            ->whereIn('gameplay_scope', ['inauguration', 'both'])
            // Only the games the organiser selected for this game (all of them when nothing was chosen).
            ->when($selectedTypeIds, fn ($query) => $query->whereIn('id', $selectedTypeIds))
            ->when($avoidRepeats >= 1 && $lastTypeId, fn ($query) => $query->whereKeyNot($lastTypeId))
            ->when($avoidRepeats >= 2 && $lastDuelTypeId, fn ($query) => $query->whereKeyNot($lastDuelTypeId))
            ->when($avoidRepeats >= 2 && $globalLastTypeId && $globalLastTypeId !== $lastTypeId, fn ($query) => $query->whereKeyNot($globalLastTypeId))
            ->when($playersMode, fn ($query) => $query->whereNotIn('slug', PlayersMode::TEAM_GAMES))
            ->when($representedTeamCount !== 2, fn ($query) => $query->whereNotIn('slug', MiniGameEngine::CAPTAIN_DUELS))
            ->when(! in_array($representedTeamCount, [2, 4], true), fn ($query) => $query->where('slug', '!=', 'color_war'))
            // Champ Miné Royal is only drawn for 2 to 7 represented teams.
            ->when(! RoyalMinefield::supports($representedTeamCount), fn ($query) => $query->where('slug', '!=', 'royal_minefield'))
            ->whereHas(
                'contents',
                fn ($query) => $query->where('active', true)->whereNotIn('id', $usedContentIds),
                '>=',
                $roundNumber === 1 ? 10 : 3,
            )
            ->get();
        // The same game never comes back twice in a row; only when nothing else is playable (a selection of a
        // single game, or no new content left) is replaying it better than blocking the round.
        $eligible = $eligible(2)->whenEmpty(fn () => $eligible(1))->whenEmpty(fn () => $eligible(0));

        if ($eligible->isEmpty()) {
            throw ValidationException::withMessages(['mini_game' => 'Aucun des jeux sélectionnés pour cette partie n’est jouable avec ces équipes ou n’a encore de contenu inédit.']);
        }

        // Every game of the organiser's cycle is played before one comes back, across their games.
        return $this->secureChoice(app(GameCycle::class)->inauguration($game, $eligible));
    }

    /** @template TKey of array-key @template TValue */
    private function secureChoice(Collection $items): mixed
    {
        return $items->values()->get(random_int(0, $items->count() - 1));
    }
}
