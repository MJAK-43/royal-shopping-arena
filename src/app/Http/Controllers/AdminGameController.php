<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\GameSession;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminGameController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->role === UserRole::Admin, 403);

        $games = GameSession::query()
            ->with('organizer:id,name,email')
            ->withCount(['participants', 'teams'])
            ->latest()
            ->get()
            ->map(fn (GameSession $game) => [
                'id' => $game->id,
                'code' => $game->code,
                'name' => $game->name,
                'status' => $game->status->value,
                'current_round' => $game->current_round,
                'current_phase' => $game->current_phase ? [
                    'value' => $game->current_phase->value,
                    'label' => $game->current_phase->label(),
                ] : null,
                'participants_count' => $game->participants_count,
                'teams_count' => $game->teams_count,
                'organizer' => $game->organizer?->only(['id', 'name', 'email']),
                'created_at' => $game->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/games/Index', [
            'games' => $games,
        ]);
    }
}
