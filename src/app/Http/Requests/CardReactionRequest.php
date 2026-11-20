<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CardReactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'counter_card_instance_id' => ['nullable', 'integer'],
            'protected_team_id' => ['required', 'integer'],
            'reaction_type' => ['required', 'in:cancel,reflect,refuse'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
