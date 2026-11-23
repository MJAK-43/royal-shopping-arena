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
            'avatar' => $this->input('avatar') ?: 'crown-fox',
        ]);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'digits:6', Rule::exists('game_sessions', 'code')],
            'nickname' => ['required', 'string', 'min:2', 'max:40'],
            'avatar' => ['required', 'string', Rule::in([
                'crown-fox', 'royal-lion', 'star-panda', 'magic-cat',
                'cosmic-wolf', 'gold-owl', 'neon-bunny', 'brave-bear',
                'ruby-dragon', 'moon-koala', 'spark-tiger', 'velvet-deer',
            ])],
            'team_id' => ['required', 'integer', Rule::exists('teams', 'id')],
        ];
    }
}
