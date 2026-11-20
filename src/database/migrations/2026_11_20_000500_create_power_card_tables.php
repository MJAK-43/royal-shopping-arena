<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('liquidation_matches', function (Blueprint $table) {
            $table->string('duel_mode', 24)->default('trivia')->after('status');
            $table->unsignedTinyInteger('rematch_count')->default(0)->after('duel_mode');
        });
        Schema::table('liquidation_questions', function (Blueprint $table) {
            $table->text('override_prompt')->nullable()->after('mini_game_content_id');
            $table->json('override_options')->nullable()->after('override_prompt');
        });
        Schema::table('game_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('card_inventory_limit')->default(3)->after('mystery_box_price');
        });

        Schema::create('card_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 100);
            $table->text('description');
            $table->unsignedInteger('base_price');
            $table->unsignedTinyInteger('default_stock')->default(1);
            $table->string('effect_handler', 60);
            $table->json('activation_windows');
            $table->string('target_mode', 30)->default('none');
            $table->boolean('hostile')->default(false);
            $table->boolean('counter_card')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('game_card_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_definition_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('price');
            $table->unsignedTinyInteger('initial_quantity');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['game_session_id', 'card_definition_id']);
        });

        Schema::create('card_instances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_card_stock_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->unsignedTinyInteger('serial_number');
            $table->string('status', 24)->default('available');
            $table->timestamp('acquired_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->unique(['game_card_stock_id', 'serial_number']);
        });

        Schema::create('shop_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('selection_order');
            $table->string('status', 24)->default('waiting');
            $table->json('visible_card_instance_ids')->nullable();
            $table->foreignId('purchased_card_instance_id')->nullable()->constrained('card_instances')->nullOnDelete();
            $table->boolean('mystery_purchase')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['game_round_id', 'team_id']);
            $table->unique(['game_round_id', 'selection_order']);
        });

        Schema::create('card_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('card_instance_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->json('target_team_ids')->nullable();
            $table->json('target_store_ids')->nullable();
            $table->string('status', 30)->default('pending_reaction');
            $table->json('effect_payload')->nullable();
            $table->timestamp('reaction_deadline_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('idempotency_key', 100);
            $table->timestamps();
            $table->unique(['game_session_id', 'idempotency_key']);
        });

        Schema::create('card_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_activation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_instance_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('responder_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('protected_team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('reaction_type', 30)->default('cancel');
            $table->timestamps();
            $table->unique(['card_activation_id', 'protected_team_id']);
            $table->unique('card_instance_id');
        });

        Schema::create('team_card_effects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_activation_id')->constrained()->cascadeOnDelete();
            $table->string('effect_key', 60);
            $table->json('payload')->nullable();
            $table->unsignedSmallInteger('expires_after_round')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->index(['game_session_id', 'team_id', 'effect_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_card_effects');
        Schema::dropIfExists('card_reactions');
        Schema::dropIfExists('card_activations');
        Schema::dropIfExists('shop_visits');
        Schema::dropIfExists('card_instances');
        Schema::dropIfExists('game_card_stocks');
        Schema::dropIfExists('card_definitions');
        Schema::table('game_settings', fn (Blueprint $table) => $table->dropColumn('card_inventory_limit'));
        Schema::table('liquidation_questions', fn (Blueprint $table) => $table->dropColumn(['override_prompt', 'override_options']));
        Schema::table('liquidation_matches', fn (Blueprint $table) => $table->dropColumn(['duel_mode', 'rematch_count']));
    }
};
