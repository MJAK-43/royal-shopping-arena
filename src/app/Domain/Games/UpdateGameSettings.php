<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\GameSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The organiser changes the rules of a game, in the lobby or while it is played: the liquidation mode, the store
 * target, the number of stores of the mall and per inauguration, the durations, prices and surprises.
 * During a game, new stores join the mall as neutral stores, and only neutral stores that never had an owner can
 * leave it; the changes apply from the next phase, and the store target at the next victory check.
 */
final class UpdateGameSettings
{
    /** The settings this action can change. */
    public const FIELDS = [
        'max_participants', 'store_count', 'stores_per_inauguration', 'phase_duration_seconds', 'question_duration_seconds',
        'destiny_gift_enabled', 'destiny_gift_interval', 'last_place_revenge_enabled', 'mystery_box_price',
        'card_inventory_limit', 'liquidation_mode', 'stores_to_win', 'round_limit',
    ];

    public function __construct(private readonly GameEventRecorder $events) {}

    /**
     * @param  array<string, mixed>  $data  Validated values; the keys left out keep their value.
     * @return list<string> The settings that changed.
     */
    public function handle(GameSession $game, array $data, ?User $actor = null): array
    {
        $changed = DB::transaction(function () use ($game, $data, $actor) {
            $game = GameSession::query()->lockForUpdate()->with('settings')->findOrFail($game->id);
            if (! in_array($game->status, [GameStatus::Lobby, GameStatus::InProgress, GameStatus::Paused], true)) {
                throw ValidationException::withMessages(['settings' => 'Cette partie est terminée : ses réglages ne changent plus.']);
            }
            /** @var GameSetting $settings */
            $settings = $game->settings;
            $values = array_intersect_key($data, array_flip(self::FIELDS));
            if (array_key_exists('name', $data) && trim((string) $data['name']) !== '' && trim((string) $data['name']) !== $game->name) {
                $game->update(['name' => trim((string) $data['name'])]);
                $nameChanged = true;
            }

            $mode = $values['liquidation_mode'] ?? $settings->liquidation_mode;
            $storeCount = (int) ($values['store_count'] ?? $settings->store_count);
            $perInauguration = (int) ($values['stores_per_inauguration'] ?? $settings->stores_per_inauguration);
            $target = $mode === 'bankruptcy' ? (int) ($values['stores_to_win'] ?? $settings->stores_to_win ?? 0) : null;
            $errors = [];
            if ($perInauguration > $storeCount) {
                $errors['stores_per_inauguration'] = 'Une inauguration ne peut pas ouvrir plus de magasins que le centre n’en compte.';
            }
            if ($mode === 'bankruptcy' && ($target < 2 || $target > $storeCount)) {
                $errors['stores_to_win'] = $target < 2
                    ? 'Indiquez un objectif d’au moins 2 magasins.'
                    : 'L’objectif ne peut pas dépasser le nombre de magasins du centre.';
            }
            if (isset($values['max_participants'])) {
                if ((int) $values['max_participants'] < $settings->team_count) {
                    $errors['max_participants'] = 'Il faut au moins un joueur possible par équipe.';
                } elseif ((int) $values['max_participants'] < $game->participants()->count()) {
                    $errors['max_participants'] = 'Des joueurs ont déjà rejoint la partie : le maximum ne peut pas descendre en dessous.';
                }
            }
            // Players mode: the number of rounds can change, but not below the round being played.
            if ($settings->isPlayersMode()) {
                unset($values['liquidation_mode'], $values['stores_to_win'], $values['store_count'], $values['stores_per_inauguration']);
                $limit = (int) ($values['round_limit'] ?? $settings->round_limit);
                if (array_key_exists('round_limit', $values) && ($limit < 1 || $limit < (int) $game->current_round)) {
                    $errors['round_limit'] = $limit < 1
                        ? 'Indiquez au moins une manche d’inauguration.'
                        : 'La partie en est déjà à la manche '.$game->current_round.' : le nombre de manches ne peut pas descendre en dessous.';
                }
            } else {
                unset($values['round_limit']);
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            if (! $settings->isPlayersMode()) {
                $values['stores_to_win'] = $target;
            } else {
                $storeCount = (int) $settings->store_count;
            }

            // Once the game has started, the mall itself grows or shrinks.
            if ($game->status !== GameStatus::Lobby && $storeCount !== $settings->store_count) {
                $this->resizeMall($game, $storeCount);
            }
            // The last-place revenge switched on during the game: it comes at the next round.
            if (($values['last_place_revenge_enabled'] ?? false) && ! $settings->last_place_revenge_enabled && $game->status !== GameStatus::Lobby) {
                $values['last_place_revenge_round'] = (int) $game->current_round + 1;
            }

            $settings->fill($values);
            $changed = array_keys($settings->getDirty());
            if (isset($nameChanged)) {
                $changed[] = 'name';
            }
            $settings->save();
            if ($changed) {
                $game->increment('state_version');
                $this->events->record($game, 'settings.updated', ['changed' => $changed], actor: $actor);
            }

            return $changed;
        });

        if ($changed) {
            GameStateChanged::dispatch($game->fresh());
        }

        return $changed;
    }

    private function resizeMall(GameSession $game, int $storeCount): void
    {
        $current = $game->stores()->count();
        if ($storeCount > $current) {
            $names = $game->stores()->pluck('name')->all();
            $number = $current;
            for ($added = 0; $added < $storeCount - $current; $added++) {
                do {
                    $number++;
                    $name = sprintf('Boutique %02d', $number);
                } while (in_array($name, $names, true));
                $names[] = $name;
                $game->stores()->create([
                    'name' => $name,
                    'category' => StartGame::STORE_CATEGORIES[($number - 1) % count(StartGame::STORE_CATEGORIES)],
                ]);
            }

            return;
        }

        // Only stores that never had an owner and are not being distributed can close.
        $removable = $game->stores()->whereNull('owner_team_id')
            ->whereDoesntHave('ownershipHistory')
            ->whereNotIn('id', DB::table('store_distribution_allocations')->select('store_id'))
            ->orderByDesc('id')->limit($current - $storeCount)->pluck('id');
        if ($removable->count() < $current - $storeCount) {
            $minimum = $current - $removable->count();
            throw ValidationException::withMessages([
                'store_count' => "Des magasins sont déjà attribués : le centre doit en garder au moins {$minimum}.",
            ]);
        }
        $game->stores()->whereIn('id', $removable)->delete();
    }
}
