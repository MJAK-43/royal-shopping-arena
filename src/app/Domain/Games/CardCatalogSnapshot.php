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
        $definitions = CardDefinition::query()->where('active', true)->where('default_stock', '>', 0)->orderBy('id')->get();
        if ($definitions->isEmpty()) {
            throw ValidationException::withMessages(['game' => 'Au moins une carte active et disponible est nécessaire avant le lancement.']);
        }
        foreach ($definitions as $definition) {
            $stock = $game->cardStocks()->create([
                'card_definition_id' => $definition->id,
                'price' => $definition->base_price,
                'initial_quantity' => $definition->default_stock,
                'active' => true,
            ]);
            foreach (range(1, $definition->default_stock) as $serial) {
                $stock->instances()->create([
                    'game_session_id' => $game->id,
                    'serial_number' => $serial,
                ]);
            }
        }
    }
}
