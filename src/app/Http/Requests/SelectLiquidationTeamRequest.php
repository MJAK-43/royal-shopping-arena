<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SelectLiquidationTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'team_id' => ['required_without:participant_id', 'nullable', 'integer'],
            // Players mode: a player is designated, not a team.
            'participant_id' => ['nullable', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
