<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $logicTypeId = DB::table('mini_game_types')->where('slug', 'logic')->value('id');
        if (! $logicTypeId) {
            return;
        }

        DB::table('mini_game_sessions')
            ->where('mini_game_type_id', $logicTypeId)
            ->whereIn('status', ['briefing', 'active'])
            ->get(['id', 'current_position'])
            ->each(fn ($session) => DB::table('mini_game_sessions')->where('id', $session->id)->update([
                'question_count' => max(3, (int) $session->current_position),
            ]));
    }

    public function down(): void
    {
        // Existing sessions keep their normalized length.
    }
};
