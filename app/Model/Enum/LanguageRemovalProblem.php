<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * Why a language cannot be deleted (`Model\Rule\LanguageRemovalRule`).
 */
enum LanguageRemovalProblem
{
    case IsDefault;
    case HasUsers;
}
