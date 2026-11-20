<?php

namespace App\Http\Controllers;

use App\Domain\Games\ParticipantSession;
use App\Enums\UserRole;
use App\Models\GameSession;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LobbyController extends Controller
{
    public function show(Request $request, GameSession $game, ParticipantSession $sessions): Response
    {
        $participant = $sessions->resolve($request, $game);
        $user = $request->user();
        $staffCanView = $user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin);

        abort_unless($staffCanView || $participant, 403);

        $participant?->update(['last_seen_at' => now()]);
        $game->load([
            'settings',
            'teams' => fn ($query) => $query->with(['participants' => fn ($participants) => $participants->orderBy('nickname')]),
        ]);

        return Inertia::render('games/Lobby', [
            'game' => [
                'code' => $game->code,
                'name' => $game->name,
                'status' => $game->status,
                'participant_count' => $game->participants()->count(),
                'max_participants' => $game->settings->max_participants,
                'teams' => $game->teams,
            ],
            'viewer' => [
                'is_staff' => (bool) $staffCanView,
                'participant_id' => $participant?->id,
            ],
        ]);
    }
}
