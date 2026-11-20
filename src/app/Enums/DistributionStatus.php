<?php

namespace App\Enums;

enum DistributionStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
}
