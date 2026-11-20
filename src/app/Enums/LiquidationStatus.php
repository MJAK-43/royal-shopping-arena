<?php

namespace App\Enums;

enum LiquidationStatus: string
{
    case SelectingFirst = 'selecting_first';
    case SelectingOpponent = 'selecting_opponent';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
}
