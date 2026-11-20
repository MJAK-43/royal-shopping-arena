<?php

namespace App\Enums;

enum GameStatus: string
{
    case Draft = 'draft';
    case Lobby = 'lobby';
    case InProgress = 'in_progress';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
