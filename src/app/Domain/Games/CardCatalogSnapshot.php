<?php

namespace App\Domain\Games;

use App\Models\CardDefinition;
use App\Models\GameSession;
use Illuminate\Validation\ValidationException;

final class CardCatalogSnapshot
{
    public function create(GameSession $game): void
    {
        if ($game->cardStocks()->exists()) {
            return;
        }
        // Players mode: only the cards about points, in the quantities of its own deck.
        $deck = $game->settings?->isPlayersMode() ? PlayersMode::DECK : null;
        $definitions = CardDefinition::query()->where('active', true)
            ->when($deck, fn ($query) => $query->whereIn('key', array_keys($deck)), fn ($query) => $query->where('default_stock', '>', 0))
            ->orderBy('id')->get();
        if ($definitions->isEmpty()) {
            throw ValidationException::withMessages(['game' => 'Au moins une carte active et disponible est nécessaire avant le lancement.']);
        }
        foreach ($definitions as $definition) {
            $quantity = $deck[$definition->key] ?? (int) $definition->default_stock;
            $stock = $game->cardStocks()->create([
                'card_definition_id' => $definition->id,
                'price' => $definition->base_price,
                'initial_quantity' => $quantity,
                'active' => true,
            ]);
            foreach (range(1, $quantity) as $serial) {
                $stock->instances()->create([
                    'game_session_id' => $game->id,
                    'serial_number' => $serial,
                ]);
            }
        }
    }
}
