<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\GameSession;
use Illuminate\Foundation\Http\FormRequest;

class GameControlRequest extends FormRequest
{
    public function authorize(): bool
    {
        $game = $this->route('game');
        $user = $this->user();

        return $game instanceof GameSession
            && $user !== null
            && ($game->organizer_id === $user->id || $user->role === UserRole::Admin);
    }

    public function rules(): array
    {
        return [
            'expected_version' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ];
    }
}
