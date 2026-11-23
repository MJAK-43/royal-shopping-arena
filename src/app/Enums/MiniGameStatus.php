<?php

namespace App\Enums;

enum MiniGameStatus: string
{
    case Briefing = 'briefing';
    case Active = 'active';
    case Completed = 'completed';
}
