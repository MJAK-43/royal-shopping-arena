<?php

namespace App\Domain\Games;

/**
 * Rules of "Champ Miné Royal": a hidden board of X × 4 cells with X − 1 bombs, played in turns.
 * The board state lives in the mini-game runtime state; these helpers are pure.
 */
final class RoyalMinefield
{
    public const MIN_TEAMS = 2;

    public const MAX_TEAMS = 7;

    public const DEFAULT_VALUES = [50, 100, 150, 200, 250, 300, 500];

    public const DEFAULT_TURN_SECONDS = 20;

    public const REVEAL_SECONDS = 5;

    public static function supports(int $teamCount): bool
    {
        return $teamCount >= self::MIN_TEAMS && $teamCount <= self::MAX_TEAMS;
    }

    /**
     * Main board: X × 4 cells and X − 1 bombs. Tie-break board: 2k + 2 cells and a single bomb.
     *
     * @param  list<int>  $order
     * @param  list<int>  $values
     * @return array<string, mixed>
     */
    public static function newBoard(array $order, array $values, string $kind = 'main'): array
    {
        $teams = count($order);
        [$cellCount, $bombCount] = $kind === 'main' ? [$teams * 4, $teams - 1] : [$teams * 2 + 2, 1];
        $cells = array_fill(0, $bombCount, ['type' => 'bomb', 'value' => 0]);
        while (count($cells) < $cellCount) {
            $cells[] = ['type' => 'points', 'value' => (int) $values[random_int(0, count($values) - 1)]];
        }
        for ($i = count($cells) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$cells[$i], $cells[$j]] = [$cells[$j], $cells[$i]];
        }

        return [
            'kind' => $kind,
            'cells' => $cells,
            'revealed' => [],
            'order' => array_values($order),
            'turn' => 0,
            'points' => array_fill_keys(array_map('strval', $order), 0),
            'finished' => false,
        ];
    }

    public static function activeTeamId(array $board): ?int
    {
        if ($board['finished'] || $board['order'] === []) {
            return null;
        }

        return (int) $board['order'][$board['turn'] % count($board['order'])];
    }

    /** @return list<int> */
    public static function hiddenCells(array $board): array
    {
        return array_values(array_diff(array_keys($board['cells']), array_map('intval', array_keys($board['revealed']))));
    }

    /**
     * Opens a cell for the active team: points are added, a bomb wipes the team's points of this board.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [board, revealed cell]
     */
    public static function open(array $board, int $index, ?string $nickname, bool $automatic): array
    {
        $teamId = self::activeTeamId($board);
        $cell = $board['cells'][$index];
        $key = (string) $teamId;
        $board['points'][$key] = $cell['type'] === 'bomb' ? 0 : (int) ($board['points'][$key] ?? 0) + (int) $cell['value'];
        $revealed = [
            'type' => $cell['type'],
            'value' => (int) $cell['value'],
            'team_id' => $teamId,
            'nickname' => $nickname,
            'automatic' => $automatic,
            'turn' => (int) $board['turn'] + 1,
            'points_after' => $board['points'][$key],
        ];
        $board['revealed'][(string) $index] = $revealed;
        $board['turn']++;
        $board['finished'] = self::hiddenCells($board) === [];

        return [$board, $revealed];
    }

    /** @return list<int> team ids sharing the best score of the board */
    public static function leaders(array $board): array
    {
        $best = max($board['points']);

        return array_values(array_map('intval', array_keys(array_filter($board['points'], fn (int $points) => $points === $best))));
    }
}
