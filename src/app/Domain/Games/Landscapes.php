<?php

namespace App\Domain\Games;

use App\Models\GameSession;

/**
 * The landscapes the game takes place in, one per round. The organiser chooses the order; without a choice the
 * landscapes follow each other in this list. Their look and their sounds live in the game page.
 */
final class Landscapes
{
    public const ALL = [
        'palace' => 'Palais royal',
        'christmas' => 'Marché de Noël',
        'garden' => 'Jardin enchanté',
        'neon' => 'Cité néon',
        'desert' => 'Oasis dorée',
        'ice' => 'Royaume de glace',
        'volcano' => 'Forge volcanique',
    ];

    /** Styles of the players' characters. */
    public const CHARACTER_STYLES = [
        'expressive' => 'Avatars expressifs',
        'illustrated' => 'Personnages illustrés',
        'relief' => 'Relief 3D',
    ];

    /** @return list<string> the order chosen by the organiser, or every landscape */
    public static function sequence(GameSession $game): array
    {
        $chosen = array_values(array_filter((array) ($game->settings?->landscapes ?? []), fn ($key) => isset(self::ALL[$key])));

        return $chosen ?: array_keys(self::ALL);
    }

    /** The landscape of a round; the sequence starts again after its last landscape. */
    public static function forRound(GameSession $game, ?int $round): string
    {
        $sequence = self::sequence($game);

        return $sequence[(max(1, (int) $round) - 1) % count($sequence)];
    }

    /** @return list<array{key: string, name: string}> */
    public static function options(array $items): array
    {
        return array_map(fn (string $key) => ['key' => $key, 'name' => $items[$key]], array_keys($items));
    }
}
