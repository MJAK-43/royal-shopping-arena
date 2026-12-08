<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Models\GameSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateGame
{
    public const TEAM_COLORS = ['#8B5CF6', '#F59E0B', '#0EA5E9', '#EC4899', '#10B981', '#EF4444', '#6366F1', '#14B8A6'];

    public function __construct(private readonly GameCodeGenerator $codes) {}

    public function handle(User $organizer, array $data): GameSession
    {
        return DB::transaction(function () use ($organizer, $data) {
            $game = GameSession::query()->create([
                'organizer_id' => $organizer->id,
                'code' => $this->codes->generate(),
                'name' => $data['name'],
                'status' => GameStatus::Lobby,
            ]);

            $game->settings()->create([
                'team_count' => $data['team_count'],
                'max_participants' => $data['max_participants'],
                'store_count' => $data['store_count'],
                'stores_per_inauguration' => $data['stores_per_inauguration'],
                'phase_duration_seconds' => $data['phase_duration_seconds'],
                'question_duration_seconds' => $data['question_duration_seconds'] ?? 30,
                'destiny_gift_enabled' => $data['destiny_gift_enabled'] ?? false,
                'destiny_gift_interval' => (int) ($data['destiny_gift_interval'] ?? 3),
                'last_place_revenge_enabled' => $data['last_place_revenge_enabled'] ?? false,
                'mystery_box_price' => $data['mystery_box_price'],
                'card_inventory_limit' => $data['card_inventory_limit'] ?? 3,
                'liquidation_mode' => $data['liquidation_mode'] ?? 'elimination',
                'stores_to_win' => ($data['liquidation_mode'] ?? 'elimination') === 'bankruptcy' ? (int) $data['stores_to_win'] : null,
                'game_mode' => $data['game_mode'] ?? 'stores',
                'round_limit' => ($data['game_mode'] ?? 'stores') === 'players' ? (int) $data['round_limit'] : null,
                'mini_game_type_ids' => isset($data['mini_game_type_ids']) ? array_values(array_map('intval', $data['mini_game_type_ids'])) : null,
            ]);

            foreach (range(1, $data['team_count']) as $number) {
                $game->teams()->create([
                    'name' => "Équipe {$number}",
                    'color' => self::TEAM_COLORS[($number - 1) % count(self::TEAM_COLORS)],
                    'emblem' => 'crown',
                ]);
            }

            return $game->load('settings', 'teams');
        });
    }
}
