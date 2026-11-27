<?php

namespace App\Console\Commands;

use App\Domain\Games\Bots\BotPlayer;
use App\Enums\GameStatus;
use App\Models\GameSession;
use Illuminate\Console\Command;
use Throwable;

class PlayComputerPlayers extends Command
{
    protected $signature = 'games:play-bots {--passes=3 : Passes per run, spread over one second}';

    protected $description = 'Let the computer players of every running game play';

    public function handle(BotPlayer $bots): int
    {
        // Computer players' internal requests must not create a session row each time.
        config(['session.driver' => 'array']);
        $passes = max(1, (int) $this->option('passes'));

        foreach (range(1, $passes) as $pass) {
            $startedAt = microtime(true);
            GameSession::query()
                ->where('status', GameStatus::InProgress)
                ->whereHas('participants', fn ($query) => $query->where('is_bot', true))
                ->orderBy('id')
                ->each(function (GameSession $game) use ($bots) {
                    try {
                        $bots->play($game);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                });
            if ($pass < $passes) {
                usleep(max(0, (int) ((0.3 - (microtime(true) - $startedAt)) * 1_000_000)));
            }
        }

        return self::SUCCESS;
    }
}
