<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JoinGameRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => preg_replace('/\D/', '', (string) $this->input('code')),
            'nickname' => trim((string) $this->input('nickname')),
        ]);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'digits:6', Rule::exists('game_sessions', 'code')],
            'nickname' => ['required', 'string', 'min:2', 'max:40'],
            'team_id' => ['required', 'integer', Rule::exists('teams', 'id')],
        ];
    }
}
