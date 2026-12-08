<?php

namespace App\Domain\Games\CardEffects;

use App\Models\CardActivation;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameType;
use App\Models\TeamCardEffect;

final class TeamStatusCardEffect implements CardEffect
{
    public function apply(CardActivation $activation, array $blockedTeamIds = [], array $reflectedTeamIds = []): array
    {
        $activation->loadMissing('instance.stock.definition');
        $key = $activation->instance->stock->definition->key;
        if (in_array($key, ['diverted_points', 'red_card'], true) && array_intersect($activation->target_team_ids ?? [], $blockedTeamIds)) {
            return ['cancelled_for_team_ids' => array_values($blockedTeamIds)];
        }
        $teamId = $activation->source_team_id;
        if ($key === 'guardian_angel') {
            $teamId = $activation->target_team_ids[0] ?? $teamId;
        }
        $effect = TeamCardEffect::query()->create([
            'game_session_id' => $activation->game_session_id,
            'team_id' => $teamId,
            'card_activation_id' => $activation->id,
            'effect_key' => $key,
            'payload' => ['target_team_ids' => $activation->target_team_ids],
            'expires_after_round' => $activation->gameRound?->number,
        ]);
        if ($key === 'royal_advantage') {
            $game = GameSession::query()->findOrFail($activation->game_session_id);
            if ($game->current_phase?->value === 'liquidation') {
                $match = LiquidationMatch::query()->where('game_session_id', $activation->game_session_id)->latest('id')->firstOrFail();
                if ($match->first_team_id === $teamId) {
                    $match->increment('first_score');
                }
                if ($match->second_team_id === $teamId) {
                    $match->increment('second_score');
                }
                $effect->update(['consumed_at' => now()]);
            }
        }
        if ($key === 'rock_paper_scissors') {
            $match = LiquidationMatch::query()->where('game_session_id', $activation->game_session_id)->latest('id')->first();
            if ($match && in_array($teamId, [$match->first_team_id, $match->second_team_id], true)) {
                $match->update([
                    'duel_mode' => 'rps',
                    'mini_game_type_id' => MiniGameType::query()->where('slug', 'rock_paper_scissors')->value('id'),
                    'question_count' => max(5, (int) $match->question_count),
                ]);
                $match->questions()->whereNull('resolved_at')->update([
                    'override_prompt' => 'Pierre, feuille ou ciseaux ?',
                    'override_options' => ['Pierre', 'Feuille', 'Ciseaux'],
                ]);
            }
        }

        return ['effect_id' => $effect->id, 'effect_key' => $key];
    }
}
