<?php

namespace App\Enums;

enum CardInstanceStatus: string
{
    case Available = 'available';
    case Owned = 'owned';
    case Pending = 'pending';
    case Used = 'used';
    case Destroyed = 'destroyed';
}
