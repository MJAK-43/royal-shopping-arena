<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizer_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->char('code', 6)->unique();
            $table->string('name', 100);
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedSmallInteger('current_round')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('game_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('team_count');
            $table->unsignedSmallInteger('max_participants');
            $table->unsignedSmallInteger('store_count');
            $table->unsignedSmallInteger('stores_per_inauguration');
            $table->unsignedSmallInteger('phase_duration_seconds')->default(60);
            $table->boolean('destiny_gift_enabled')->default(true);
            $table->boolean('last_place_revenge_enabled')->default(true);
            $table->unsignedInteger('mystery_box_price')->default(600);
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->char('color', 7);
            $table->string('emblem', 40)->default('crown');
            $table->unsignedBigInteger('points')->default(0);
            $table->string('status', 24)->default('active');
            $table->boolean('is_immune')->default(false);
            $table->timestamps();
            $table->unique(['game_session_id', 'name']);
        });

        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nickname', 40);
            $table->char('session_token_hash', 64)->unique();
            $table->boolean('is_captain')->default(false);
            $table->boolean('is_ready')->default(false);
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['game_session_id', 'nickname']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participants');
        Schema::dropIfExists('teams');
        Schema::dropIfExists('game_settings');
        Schema::dropIfExists('game_sessions');
    }
};
