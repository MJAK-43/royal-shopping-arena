<?php

namespace App\Console\Commands;

use App\Domain\Games\CardActivationEngine;
use App\Enums\CardActivationStatus;
use App\Models\CardActivation;
use Illuminate\Console\Command;
use Throwable;

class ResolveExpiredCardActivations extends Command
{
    protected $signature = 'cards:resolve-expired';

    protected $description = 'Resolve hostile cards after their reaction window';

    public function handle(CardActivationEngine $cards): int
    {
        CardActivation::query()->where('status', CardActivationStatus::PendingReaction)
            ->where('reaction_deadline_at', '<=', now())->orderBy('id')->each(function (CardActivation $activation) use ($cards) {
                try {
                    $cards->resolve($activation);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        return self::SUCCESS;
    }
}
