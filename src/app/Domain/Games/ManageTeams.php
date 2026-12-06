<?php

namespace App\Domain\Games;

use App\Domain\Games\Bots\BotRoster;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The organiser adds or removes teams, in the lobby or while the game is played.
 * - Added during a game, a team starts with no points and no store; a computer player can play it, or new players
 *   join it with the game code.
 * - Removed in the lobby, the team disappears (it must have no human player left). Removed during a game, it leaves
 *   like an eliminated team (marked as withdrawn): its stores become neutral again and it no longer plays.
 */
final class ManageTeams
{
    public const MAX_TEAMS = 8;

    private const LIQUIDATION_PHASES = [
        GamePhaseType::FirstLiquidationSelection,
        GamePhaseType::OpponentSelection,
        GamePhaseType::Liquidation,
        GamePhaseType::Resolution,
    ];

    public function __construct(
        private readonly GameEventRecorder $events,
        private readonly TransferStoreOwnership $stores,
        private readonly BotRoster $bots,
    ) {}

    public function add(GameSession $game, ?string $name = null, ?string $botLevel = null, ?User $actor = null): Team
    {
        $team = DB::transaction(function () use ($game, $name, $botLevel, $actor) {
            $game = $this->lockOpenGame($game);
            $teams = $game->teams()->get(['id', 'name', 'color']);
            if ($teams->count() >= self::MAX_TEAMS) {
                throw ValidationException::withMessages(['team' => 'Une partie compte '.self::MAX_TEAMS.' équipes au maximum.']);
            }

            $name = trim((string) $name);
            if ($name === '') {
                for ($number = $teams->count() + 1; $name === '' || $teams->contains('name', $name); $number++) {
                    $name = "Équipe {$number}";
                }
            } elseif ($teams->contains('name', $name)) {
                throw ValidationException::withMessages(['name' => 'Une équipe porte déjà ce nom.']);
            }
            $color = collect(CreateGame::TEAM_COLORS)->first(fn (string $color) => ! $teams->contains('color', $color))
                ?? CreateGame::TEAM_COLORS[$teams->count() % count(CreateGame::TEAM_COLORS)];

            $team = $game->teams()->create([
                'name' => $name,
                'name_customized' => ! str_starts_with($name, 'Équipe '),
                'color' => $color,
                'emblem' => 'crown',
                'status' => TeamStatus::Active,
            ]);
            if ($botLevel) {
                if ($game->participants()->count() >= $game->settings->max_participants) {
                    $game->settings->update(['max_participants' => $game->participants()->count() + 1]);
                }
                $this->bots->addToTeam($game, $team, $botLevel);
            }
            $game->settings->update(['team_count' => $teams->count() + 1]);
            $game->increment('state_version');
            $this->events->record($game, 'team.added', [
                'team_id' => $team->id,
                'name' => $team->name,
                'bot_level' => $botLevel,
                'during_game' => $game->status !== GameStatus::Lobby,
            ], actor: $actor);

            return $team;
        });
        GameStateChanged::dispatch($game->fresh());

        return $team;
    }

    public function remove(GameSession $game, Team $team, ?User $actor = null): void
    {
        DB::transaction(function () use ($game, $team, $actor) {
            $game = $this->lockOpenGame($game);
            $team = Team::query()->whereKey($team->id)->where('game_session_id', $game->id)->lockForUpdate()->first();
            if (! $team) {
                throw ValidationException::withMessages(['team' => 'Cette équipe n’appartient pas à la partie.']);
            }

            if ($game->status === GameStatus::Lobby) {
                if ($game->teams()->count() <= 2) {
                    throw ValidationException::withMessages(['team' => 'Une partie se joue à deux équipes au moins.']);
                }
                if ($team->participants()->where('is_bot', false)->exists()) {
                    throw ValidationException::withMessages(['team' => 'Des joueurs sont dans cette équipe : ils doivent d’abord en choisir une autre.']);
                }
                $team->participants()->where('is_bot', true)->delete();
                $team->delete();
                $game->settings->update(['team_count' => $game->teams()->count()]);
                $game->increment('state_version');
                $this->events->record($game, 'team.removed', ['team_id' => $team->id, 'name' => $team->name], actor: $actor);

                return;
            }

            if ($team->status !== TeamStatus::Active) {
                throw ValidationException::withMessages(['team' => 'Cette équipe ne joue déjà plus.']);
            }
            if ($game->teams()->where('status', TeamStatus::Active->value)->count() <= 2) {
                throw ValidationException::withMessages(['team' => 'Il doit rester au moins deux équipes en jeu : pour arrêter, annulez la partie.']);
            }
            if (in_array($game->current_phase, self::LIQUIDATION_PHASES, true)) {
                $match = LiquidationMatch::query()->where('game_session_id', $game->id)
                    ->whereHas('gameRound', fn ($query) => $query->where('number', $game->current_round))
                    ->whereNull('resolved_at')->first();
                if ($match && in_array($team->id, [$match->selector_team_id, $match->first_team_id, $match->second_team_id], true)) {
                    throw ValidationException::withMessages(['team' => 'Cette équipe joue la liquidation en cours : retirez-la après la résolution.']);
                }
            }

            foreach ($team->stores()->lockForUpdate()->get() as $store) {
                $this->stores->handle($store, null, 'team_withdrawn', "withdrawn:{$team->id}:store:{$store->id}", $actor);
            }
            $team->update(['status' => TeamStatus::Eliminated, 'withdrawn_at' => now(), 'is_immune' => false]);
            $game->increment('state_version');
            $this->events->record($game, 'team.withdrawn', ['team_id' => $team->id, 'name' => $team->name], actor: $actor);
        });
        GameStateChanged::dispatch($game->fresh());
    }

    private function lockOpenGame(GameSession $game): GameSession
    {
        $game = GameSession::query()->lockForUpdate()->with('settings')->findOrFail($game->id);
        if (! in_array($game->status, [GameStatus::Lobby, GameStatus::InProgress, GameStatus::Paused], true)) {
            throw ValidationException::withMessages(['team' => 'Cette partie est terminée : ses équipes ne changent plus.']);
        }

        return $game;
    }
}
