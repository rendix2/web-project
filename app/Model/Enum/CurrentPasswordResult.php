<?php declare(strict_types=1);

namespace App\Model\Enum;

enum CurrentPasswordResult
{
    case Correct;
    case Wrong;
    /** too many wrong ones, not even the right password is accepted for a while */
    case Blocked;
}
