<?php

namespace App\Console\Commands;

use App\Domain\Games\AdvanceGamePhase;
use App\Enums\GameStatus;
use App\Models\GameSession;
use Illuminate\Console\Command;
use Throwable;

class AdvanceExpiredGames extends Command
{
    protected $signature = 'games:advance-expired';

    protected $description = 'Advance every game whose current phase timer has expired';

    public function handle(AdvanceGamePhase $advance): int
    {
        GameSession::query()
            ->where('status', GameStatus::InProgress)
            ->whereNotNull('phase_deadline_at')
            ->where('phase_deadline_at', '<=', now())
            ->orderBy('id')
            ->each(function (GameSession $game) use ($advance) {
                try {
                    $advance->handle($game, $game->state_version, "timer:{$game->id}:{$game->state_version}");
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        return self::SUCCESS;
    }
}
