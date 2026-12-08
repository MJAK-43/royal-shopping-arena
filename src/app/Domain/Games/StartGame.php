<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\AuctionAdvantage;
use App\Models\GameSession;
use App\Models\MiniGameType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StartGame
{
    public const STORE_CATEGORIES = ['Mode', 'Maison', 'Loisirs', 'Gastronomie', 'Tech', 'Beauté'];

    public function __construct(
        private readonly GameEventRecorder $events,
        private readonly CardCatalogSnapshot $cards,
    ) {}

    public function handle(GameSession $game, User $actor, int $expectedVersion, string $idempotencyKey): GameSession
    {
        $game = DB::transaction(function () use ($game, $actor, $expectedVersion, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->with('settings')->findOrFail($game->id);

            if ($this->events->find($game, $idempotencyKey)) {
                return $game;
            }
            if ((int) $game->state_version !== $expectedVersion) {
                throw new ConflictHttpException("L'état de la partie a changé. Rechargez la page.");
            }

            if ($game->status !== GameStatus::Lobby) {
                throw ValidationException::withMessages(['game' => 'Cette partie ne peut plus être lancée.']);
            }
            $selectedTypeIds = $game->settings?->mini_game_type_ids;
            $eligibleTypeCount = MiniGameType::query()
                ->where('active', true)
                ->whereIn('gameplay_scope', ['inauguration', 'both'])
                ->when($selectedTypeIds, fn ($query) => $query->whereIn('id', $selectedTypeIds))
                ->whereHas('contents', fn ($query) => $query->where('active', true), '>=', 10)
                ->count();
            if ($eligibleTypeCount < 1 || AuctionAdvantage::query()->where('active', true)->doesntExist()) {
                throw ValidationException::withMessages(['game' => 'Sélectionnez au moins un jeu jouable pour cette partie.']);
            }

            $participants = $game->participants()->get(['team_id', 'is_ready']);
            if ($participants->pluck('team_id')->filter()->unique()->count() < 2) {
                throw ValidationException::withMessages(['game' => 'Au moins deux équipes représentées sont nécessaires.']);
            }
            if ($participants->contains(fn ($participant) => ! $participant->is_ready)) {
                throw ValidationException::withMessages(['game' => 'Tous les joueurs doivent être prêts.']);
            }

            $now = now();
            // Every team starts at zero: show the first auction, then let the scheduler skip it immediately.
            $deadline = $now;
            $round = $game->rounds()->create(['number' => 1, 'started_at' => $now]);
            $phase = GamePhasePlan::first();
            $game->phases()->create([
                'game_round_id' => $round->id,
                'phase' => $phase,
                'position' => GamePhasePlan::position($phase),
                'started_at' => $now,
                'deadline_at' => $deadline,
            ]);

            // The Players mode has no mall.
            foreach ($game->settings->isPlayersMode() ? [] : range(1, $game->settings->store_count) as $number) {
                $game->stores()->create([
                    'name' => sprintf('Boutique %02d', $number),
                    'category' => self::STORE_CATEGORIES[($number - 1) % count(self::STORE_CATEGORIES)],
                ]);
            }
            $this->cards->create($game);

            $revengeRound = null;
            if ($game->settings->last_place_revenge_enabled) {
                $expectedRounds = $game->settings->isPlayersMode()
                    ? max(2, (int) $game->settings->round_limit)
                    : max(2, (int) ceil($game->settings->store_count / $game->settings->stores_per_inauguration));
                $revengeRound = random_int(2, $expectedRounds);
            }
            $game->settings->update(['last_place_revenge_round' => $revengeRound]);

            $game->update([
                'status' => GameStatus::InProgress,
                'current_round' => 1,
                'current_phase' => $phase,
                'state_version' => $game->state_version + 1,
                'phase_deadline_at' => $deadline,
                'started_at' => $now,
            ]);
            $this->events->record($game, 'game.started', [
                'round' => 1,
                'phase' => $phase->value,
                'store_count' => $game->settings->store_count,
                'last_place_revenge_scheduled' => (bool) $revengeRound,
            ], $idempotencyKey, $actor);

            return $game->fresh();
        });

        GameStateChanged::dispatch($game);

        return $game;
    }
}
