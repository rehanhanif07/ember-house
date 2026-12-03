<?php

namespace App\Enums;

enum OnlineStatus: string
{
    case Open = 'open';
    case Busy = 'busy';
    case Paused = 'paused';
}
