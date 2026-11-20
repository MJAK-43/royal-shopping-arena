<?php

namespace App\Enums;

enum GameStatus: string
{
    case Draft = 'draft';
    case Lobby = 'lobby';
    case Cancelled = 'cancelled';
}
