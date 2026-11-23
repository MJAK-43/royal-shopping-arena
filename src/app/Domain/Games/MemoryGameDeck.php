<?php

namespace App\Domain\Games;

use App\Models\MemoryGameAttempt;
use App\Models\MiniGameSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class MemoryGameDeck
{
    private const IMAGES = [
        '/images/games/camera.webp',
        '/images/games/chair.webp',
        '/images/games/headphones.webp',
        '/images/games/mall.webp',
        '/images/games/perfume.webp',
        '/images/games/sneaker.webp',
        '/images/games/sunglasses.webp',
        '/images/games/watch.webp',
    ];

    public function prepare(MiniGameSession $session, Carbon $startedAt): void
    {
        DB::transaction(function () use ($session, $startedAt) {
            $session = MiniGameSession::query()->with('gameRound.gameSession')->lockForUpdate()->findOrFail($session->id);
            $deck = MemoryGameAttempt::query()->where('mini_game_session_id', $session->id)->first(['deck'])?->deck;
            if (! is_array($deck)) {
                $images = $session->usages()->whereNull('resolved_at')->with('content:id,metadata')->latest('position')->first()?->content?->metadata['memory_images'] ?? self::IMAGES;
                $images = is_array($images) && count($images) === 8 ? array_values($images) : self::IMAGES;
                $deck = array_merge($images, $images);
                for ($index = count($deck) - 1; $index > 0; $index--) {
                    $swap = random_int(0, $index);
                    [$deck[$index], $deck[$swap]] = [$deck[$swap], $deck[$index]];
                }
            }

            $session->gameRound->gameSession->participants()->whereIn('team_id', $session->scores()->pluck('team_id'))->each(
                fn ($participant) => MemoryGameAttempt::query()->firstOrCreate(
                    ['mini_game_session_id' => $session->id, 'participant_id' => $participant->id],
                    [
                        'game_session_id' => $session->game_session_id,
                        'team_id' => $participant->team_id,
                        'deck' => $deck,
                        'matched_indices' => [],
                        'started_at' => $startedAt,
                    ],
                ),
            );
        });
    }

    /** @return array<string, mixed> */
    public function state(?MemoryGameAttempt $attempt): array
    {
        if (! $attempt) {
            return [
                'cards' => collect(range(0, 15))->map(fn ($index) => ['index' => $index, 'image' => null, 'matched' => false, 'selected' => false])->all(),
                'matched_pairs' => 0,
                'error_count' => 0,
                'duration_ms' => null,
                'started_at' => null,
                'completed_at' => null,
                'pending_hide_at' => null,
            ];
        }

        $matched = $attempt->matched_indices ?? [];
        $selected = array_values(array_filter([$attempt->first_selected_index, $attempt->second_selected_index], fn ($value) => $value !== null));

        return [
            'cards' => collect($attempt->deck)->map(fn ($image, $index) => [
                'index' => $index,
                'image' => in_array($index, $matched, true) || in_array($index, $selected, true) ? $image : null,
                'matched' => in_array($index, $matched, true),
                'selected' => in_array($index, $selected, true),
            ])->all(),
            'matched_pairs' => $attempt->matched_pairs,
            'error_count' => $attempt->error_count,
            'duration_ms' => $attempt->duration_ms,
            'started_at' => $attempt->started_at?->toIso8601String(),
            'completed_at' => $attempt->completed_at?->toIso8601String(),
            'pending_hide_at' => $attempt->pending_hide_at?->toIso8601String(),
        ];
    }
}
