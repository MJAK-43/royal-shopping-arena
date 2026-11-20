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
            'team_id' => ['required', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
