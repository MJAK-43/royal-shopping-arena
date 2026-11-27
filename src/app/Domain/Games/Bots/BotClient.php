<?php

namespace App\Domain\Games\Bots;

use App\Domain\Games\ParticipantSession;
use App\Models\GameSession;
use App\Models\Participant;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a computer player's actions through the same HTTP routes as a player's phone.
 *
 * Going through the real routes means a computer player obeys exactly the same rules, timers, rate
 * limits and side effects (reveals, automatic advances, broadcasts) as a human player.
 */
final class BotClient
{
    /** The reconnection token of a computer player, derived from the application key. */
    public static function token(Participant $bot): string
    {
        return hash_hmac('sha256', "royal-arena-bot:{$bot->id}", (string) config('app.key'));
    }

    /** @param array<string, mixed> $data */
    public function post(Participant $bot, GameSession $game, string $routeName, array $data = [], array $parameters = []): bool
    {
        $url = route($routeName, ['game' => $game->code, ...$parameters]);
        $encrypter = app('encrypter');
        $cookie = $encrypter->encrypt(CookieValuePrefix::create(ParticipantSession::COOKIE, $encrypter->getKey()).self::token($bot), false);
        $request = Request::create($url, 'POST', $data, [ParticipantSession::COOKIE => $cookie], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_REFERER' => route('games.play', $game->code),
            // Internal request: same-origin, like the form posts of the game page.
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        $kernel = app(HttpKernel::class);
        // A computer player is never signed in, even when it runs in a process that has a signed-in user.
        app('auth')->forgetGuards();
        try {
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        $status = $response->getStatusCode();
        if ($status >= 400) {
            Log::debug('Computer player action refused', [
                'participant_id' => $bot->id,
                'route' => $routeName,
                'status' => $status,
                'body' => mb_substr((string) $response->getContent(), 0, 300),
            ]);

            return false;
        }

        return true;
    }
}
