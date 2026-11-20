<?php

namespace App\Enums;

enum ShopVisitStatus: string
{
    case Waiting = 'waiting';
    case Open = 'open';
    case Purchased = 'purchased';
    case Skipped = 'skipped';
}
