<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CardActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'card_instance_id' => ['required', 'integer'],
            'target_team_ids' => ['sometimes', 'array'],
            'target_team_ids.*' => ['integer', 'distinct'],
            'target_store_ids' => ['sometimes', 'array'],
            'target_store_ids.*' => ['integer', 'distinct'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
