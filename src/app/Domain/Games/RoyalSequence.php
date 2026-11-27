<?php

namespace App\Domain\Games;

use Illuminate\Support\Carbon;

/**
 * Rules of "Séquence Royale": palette, per-round settings and secret sequence generation.
 */
final class RoyalSequence
{
    public const COUNTDOWN_SECONDS = 3;

    public const REVEAL_SECONDS = 6;

    public const POINTS_PER_ITEM = 100;

    public const COLORS = ['red', 'blue', 'green', 'yellow', 'purple', 'orange', 'pink', 'cyan'];

    public const OBJECTS = ['crown', 'key', 'gem', 'ball', 'car', 'book', 'star', 'heart'];

    public const MODES = ['progressive', 'colors', 'objects', 'mixed'];

    /** Recommended progression: 5 colours, 7 objects, then 10 mixed elements with repetitions. */
    public const DEFAULT_CONFIG = [
        'mode' => 'progressive',
        'rounds' => [
            ['length' => 5, 'display_ms' => 2000, 'answer_seconds' => 30],
            ['length' => 7, 'display_ms' => 1500, 'answer_seconds' => 40],
            ['length' => 10, 'display_ms' => 1000, 'answer_seconds' => 50],
        ],
    ];

    /** @return array{length: int, display_ms: int, answer_seconds: int, mode: string, repeats: bool} */
    public static function roundSettings(array $config, int $position): array
    {
        $config = array_replace_recursive(self::DEFAULT_CONFIG, $config);
        // Tie-break rounds replay the hardest settings.
        $index = min(3, max(1, $position)) - 1;
        $round = $config['rounds'][$index];
        $mode = $config['mode'] === 'progressive' ? ['colors', 'objects', 'mixed'][$index] : $config['mode'];
        $palette = self::palette($mode);

        return [
            'length' => (int) $round['length'],
            'display_ms' => (int) $round['display_ms'],
            'answer_seconds' => (int) $round['answer_seconds'],
            'mode' => $mode,
            // Advanced rounds may repeat an element; earlier rounds only when the palette is too small.
            'repeats' => $index === 2 || (int) $round['length'] > count($palette),
        ];
    }

    /** @return list<string> */
    public static function palette(string $mode): array
    {
        return match ($mode) {
            'colors' => self::COLORS,
            'objects' => self::OBJECTS,
            default => [...self::COLORS, ...self::OBJECTS],
        };
    }

    /** @return list<string> */
    public static function generate(int $length, string $mode, bool $repeats): array
    {
        $palette = self::palette($mode);
        if (! $repeats) {
            for ($i = count($palette) - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$palette[$i], $palette[$j]] = [$palette[$j], $palette[$i]];
            }

            return array_slice($palette, 0, $length);
        }

        $sequence = [];
        while (count($sequence) < $length) {
            $candidate = $palette[random_int(0, count($palette) - 1)];
            // Repetitions are allowed, but never twice in a row: the change would be invisible on screen.
            if ($candidate !== end($sequence)) {
                $sequence[] = $candidate;
            }
        }

        return $sequence;
    }

    /** @return array<string, mixed> runtime "current" entry for a newly presented round */
    public static function present(array $config, int $position, Carbon $now): array
    {
        $settings = self::roundSettings($config, $position);
        $countdownEndsAt = $now->copy()->addSeconds(self::COUNTDOWN_SECONDS);
        $displayEndsAt = $countdownEndsAt->copy()->addMilliseconds($settings['length'] * $settings['display_ms']);
        $answerEndsAt = $displayEndsAt->copy()->addSeconds($settings['answer_seconds']);

        return [
            'position' => $position,
            'sequence' => self::generate($settings['length'], $settings['mode'], $settings['repeats']),
            ...$settings,
            'countdown_ends_at' => $countdownEndsAt->format('Y-m-d\TH:i:s.vP'),
            'display_ends_at' => $displayEndsAt->format('Y-m-d\TH:i:s.vP'),
            'answer_ends_at' => $answerEndsAt->format('Y-m-d\TH:i:s.vP'),
        ];
    }

    /** @return list<int> */
    public static function correctPositions(array $secret, array $submitted): array
    {
        return array_values(array_keys(array_filter(
            $secret,
            fn (string $item, int $index) => ($submitted[$index] ?? null) === $item,
            ARRAY_FILTER_USE_BOTH,
        )));
    }
}
