<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['card_instance_id' => ['nullable', 'integer'], 'mystery' => ['required', 'boolean'], 'idempotency_key' => ['required', 'string', 'max:100']];
    }
}
