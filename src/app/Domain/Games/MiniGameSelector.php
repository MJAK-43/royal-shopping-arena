<?php

namespace App\Domain\Games;

use App\Models\GameSession;
use App\Models\MiniGameType;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class MiniGameSelector
{
    public function choose(GameSession $game, int $roundNumber): MiniGameType
    {
        if ($roundNumber === 1) {
            return MiniGameType::query()->where('slug', 'general_knowledge')->where('active', true)->firstOrFail();
        }

        $lastTypeId = $game->miniGameSessions()->latest('id')->value('mini_game_type_id');
        $usedContentIds = $game->miniGameSessions()
            ->join('game_content_usage', 'mini_game_sessions.id', '=', 'game_content_usage.mini_game_session_id')
            ->pluck('game_content_usage.mini_game_content_id');

        $eligible = MiniGameType::query()
            ->where('active', true)
            ->when($lastTypeId, fn ($query) => $query->whereKeyNot($lastTypeId))
            ->whereHas('contents', fn ($query) => $query->where('active', true)->whereNotIn('id', $usedContentIds))
            ->get();

        if ($eligible->isEmpty()) {
            throw ValidationException::withMessages(['mini_game' => 'Aucun contenu inédit compatible n’est disponible.']);
        }

        return $this->secureChoice($eligible);
    }

    /** @template TKey of array-key @template TValue */
    private function secureChoice(Collection $items): mixed
    {
        return $items->values()->get(random_int(0, $items->count() - 1));
    }
}
