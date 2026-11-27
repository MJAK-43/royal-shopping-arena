<?php

namespace App\Http\Controllers;

use App\Domain\Games\CreateGame;
use App\Enums\UserRole;
use App\Http\Requests\CreateGameRequest;
use App\Models\GameSession;
use App\Models\MiniGameType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GameSessionController extends Controller
{
    public function index(Request $request): Response
    {
        $games = GameSession::query()
            ->where('organizer_id', $request->user()->id)
            ->withCount('participants')
            ->latest()
            ->get(['id', 'code', 'name', 'status', 'created_at']);

        return Inertia::render('Dashboard', ['games' => $games, 'can_manage_cards' => $request->user()->role === UserRole::Admin]);
    }

    public function create(): Response
    {
        return Inertia::render('games/Create', ['mini_games' => self::selectableMiniGames()]);
    }

    /** Games an organiser can include in a game: every active inauguration game of the catalog. */
    public static function selectableMiniGames(): \Illuminate\Support\Collection
    {
        return MiniGameType::query()->where('active', true)->whereIn('gameplay_scope', ['inauguration', 'both'])
            ->orderBy('name')->get(['id', 'slug', 'name', 'cover_image']);
    }

    public function store(CreateGameRequest $request, CreateGame $creator): RedirectResponse
    {
        $game = $creator->handle($request->user(), $request->validated());

        return to_route('games.lobby', $game)->with('success', 'Le lobby royal est ouvert.');
    }
}
