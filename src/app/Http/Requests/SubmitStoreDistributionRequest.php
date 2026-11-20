<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitStoreDistributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.store_id' => ['required', 'integer', 'distinct'],
            'allocations.*.team_id' => ['required', 'integer'],
            'immune_store_id' => ['required', 'integer'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
