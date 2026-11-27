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
            'last_place_revenge_enabled' => ['sometimes', 'boolean'],
            'mystery_box_price' => ['required', 'integer', 'between:0,100000'],
            'card_inventory_limit' => ['sometimes', 'integer', 'between:1,10'],
            'mini_game_type_ids' => ['sometimes', 'nullable', 'array', 'min:1'],
            'mini_game_type_ids.*' => ['integer', 'exists:mini_game_types,id'],
        ];
    }
}
