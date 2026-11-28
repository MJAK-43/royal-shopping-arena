<?php

namespace App\Models;

use App\Enums\GamePhaseType;
use Illuminate\Database\Eloquent\Model;

class CardDefinition extends Model
{
    /** Activation window of a card whose effect does not depend on the moment: usable at any phase. */
    public const ANY_PHASE = 'any';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['activation_windows' => 'array', 'hostile' => 'boolean', 'counter_card' => 'boolean', 'active' => 'boolean'];
    }

    /** Whether a team can play this card during the given phase (counter cards are only played in reaction). */
    public function usableIn(?GamePhaseType $phase): bool
    {
        $windows = $this->activation_windows ?? [];

        return ! $this->counter_card && $phase !== null
            && (in_array(self::ANY_PHASE, $windows, true) || in_array($phase->value, $windows, true));
    }

    public function windowsLabel(): string
    {
        $windows = $this->activation_windows ?? [];

        return match (true) {
            $this->counter_card => 'En réaction à une carte hostile',
            in_array(self::ANY_PHASE, $windows, true) => 'À tout moment',
            default => collect($windows)->map(fn ($window) => GamePhaseType::tryFrom($window)?->label() ?? $window)->join(', '),
        };
    }
}
