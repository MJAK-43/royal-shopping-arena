<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Games removed from the catalog at the organiser's request. */
    private const RETIRED = [
        'secret_codes', 'store_capture', 'click_race', 'draw_mime', 'interactive_auction', 'estimation',
        'fair_price', 'negotiation_market', 'mystery_word', 'observation', 'ranking', 'memory_pairs',
        'image_puzzle', 'reflex', 'wheel_fortune', 'color_rush', 'cooperative_signal',
    ];

    public function up(): void
    {
        foreach (self::RETIRED as $slug) {
            $typeId = DB::table('mini_game_types')->where('slug', $slug)->value('id');
            if (! $typeId) {
                continue;
            }
            try {
                DB::transaction(function () use ($typeId) {
                    DB::table('mini_game_contents')->where('mini_game_type_id', $typeId)->delete();
                    DB::table('mini_game_types')->where('id', $typeId)->delete();
                });
            } catch (QueryException) {
                // Already played in a past game: keep the history, but take the game out of the catalog.
                DB::table('mini_game_types')->where('id', $typeId)->update(['active' => false, 'updated_at' => now()]);
                DB::table('mini_game_contents')->where('mini_game_type_id', $typeId)->update(['active' => false, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Retired games are restored by reactivating them manually; deleted rows cannot be rebuilt here.
    }
};
