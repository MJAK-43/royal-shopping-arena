<?php

namespace App\Domain\Games;

/**
 * The rules of the Players mode that several classes share: the games where each player plays on their own, the
 * points of an individual ranking, and the deck of power cards (only the cards about points).
 */
final class PlayersMode
{
    /** Points of a player's rank in an inauguration game, 1st to 3rd; every other player who played gets the last value. */
    public const RANKING_POINTS = [300, 200, 100];

    public const PARTICIPATION_POINTS = 50;

    /** Games played by captains, by whole teams or on one shared board: they cannot rank players one by one. */
    public const TEAM_GAMES = [
        'rock_paper_scissors', 'royal_duel', 'royal_coin_flip', 'color_war', 'royal_minefield', 'royal_sequence', 'royal_secret_code',
    ];

    /** The deck of a Players game, with the copies of each card: points only, and at least five cards that block. */
    public const DECK = [
        'royal_treasure' => 2,
        'royal_curse' => 2,
        'multiplier_x2' => 2,
        'multiplier_x5' => 1,
        'red_card' => 2,
        'total_robbery' => 1,
        'half_and_half' => 1,
        'royal_tax' => 1,
        'royal_exchange' => 1,
        'diverted_points' => 1,
        'royal_advantage' => 1,
        'second_chance' => 1,
        'royal_spy' => 1,
        'black_friday' => 1,
        'black_market' => 1,
        'royal_shield' => 5,
        'royal_intervention' => 2,
        'return_to_sender' => 1,
    ];

    /** Points of the Royal treasure and of the Royal curse. */
    public const TREASURE_POINTS = 300;

    public const CURSE_POINTS = 300;

    /** Reasons of the points a team earns during an inauguration game: in the Players mode, its players' ranks replace them. */
    public const GAME_POINT_REASONS = [
        'memory_game_performance', 'count_words_performance', 'mystery_timer_precision', 'royal_puzzle_performance',
        'click_royal_score', 'word_scramble_solved', 'baccalaureate_performance', 'extreme_wheel_result',
        'mini_game_correct_answer', 'mini_game_ranking', 'auction_score_bonus', 'mystery_images_found', 'card_diverted_points',
        'royal_number_victory', 'royal_reflex_victory', 'color_war_victory', 'rock_paper_scissors_victory', 'royal_coin_flip_victory',
        'royal_duel_victory', 'royal_minefield_victory', 'royal_secret_code_victory', 'royal_sequence_victory',
    ];
}
