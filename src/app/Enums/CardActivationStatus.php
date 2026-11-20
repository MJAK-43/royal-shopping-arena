<?php

namespace App\Enums;

enum CardActivationStatus: string
{
    case PendingReaction = 'pending_reaction';
    case Resolved = 'resolved';
    case Cancelled = 'cancelled';
}
