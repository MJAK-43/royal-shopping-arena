<?php

namespace App\Domain\Games;

use App\Models\GameSession;
use RuntimeException;

final class GameCodeGenerator
{
    public function generate(): string
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $code = (string) random_int(100000, 999999);

            if (! GameSession::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Impossible de générer un code de partie unique.');
    }
}
