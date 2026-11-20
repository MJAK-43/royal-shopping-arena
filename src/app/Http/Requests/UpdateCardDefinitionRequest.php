<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCardDefinitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return [
            'base_price' => ['required', 'integer', 'between:0,100000'],
            'default_stock' => ['required', 'integer', 'between:0,10'],
            'active' => ['required', 'boolean'],
        ];
    }
}
