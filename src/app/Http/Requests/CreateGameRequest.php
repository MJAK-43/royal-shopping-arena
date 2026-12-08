<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'team_count' => ['required', 'integer', 'between:2,8'],
            'max_participants' => ['required', 'integer', 'between:2,80', 'gte:team_count'],
            'store_count' => ['required', 'integer', 'between:4,100'],
            'stores_per_inauguration' => ['required', 'integer', 'between:1,20', 'lte:store_count'],
            'phase_duration_seconds' => ['required', 'integer', 'between:15,600'],
            'question_duration_seconds' => ['sometimes', 'integer', 'between:10,300'],
            'destiny_gift_enabled' => ['sometimes', 'boolean'],
            'destiny_gift_interval' => ['sometimes', 'integer', 'between:1,20'],
            'last_place_revenge_enabled' => ['sometimes', 'boolean'],
            'mystery_box_price' => ['required', 'integer', 'between:0,100000'],
            'card_inventory_limit' => ['sometimes', 'integer', 'between:1,10'],
            // Bankruptcy: the loser of a liquidation stays with nothing, and the first team to own this many stores wins.
            'liquidation_mode' => ['sometimes', 'in:elimination,bankruptcy'],
            'stores_to_win' => ['exclude_unless:liquidation_mode,bankruptcy', 'required', 'integer', 'min:2', 'lte:store_count'],
            // Players mode: no stores, a fixed number of inauguration rounds, and every player ranked on their own.
            'game_mode' => ['sometimes', 'in:stores,players'],
            'round_limit' => ['exclude_unless:game_mode,players', 'required', 'integer', 'between:1,30'],
            'mini_game_type_ids' => ['sometimes', 'nullable', 'array', 'min:1'],
            'mini_game_type_ids.*' => ['integer', 'exists:mini_game_types,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'stores_to_win.required' => 'Indiquez le nombre de magasins à atteindre pour gagner.',
            'stores_to_win.lte' => 'L’objectif ne peut pas dépasser le nombre de magasins du centre.',
            'stores_to_win.min' => 'L’objectif doit être d’au moins 2 magasins.',
            'round_limit.required' => 'Indiquez le nombre de manches d’inauguration à jouer.',
            'round_limit.between' => 'Une partie compte de 1 à 30 manches d’inauguration.',
        ];
    }
}
