<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            // Computer players fill the empty teams so that a single person can play a full game.
            $table->boolean('is_bot')->default(false)->after('is_ready');
            $table->string('bot_level', 10)->nullable()->after('is_bot');
        });
    }

    public function down(): void
    {
        Schema::table('participants', fn (Blueprint $table) => $table->dropColumn(['is_bot', 'bot_level']));
    }
};
