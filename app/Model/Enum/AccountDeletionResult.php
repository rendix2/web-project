<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * How deleting an account ended. Nothing was deleted unless it is `Deleted`.
 */
enum AccountDeletionResult
{
    case Deleted;

    /** the account is the last active administrator (`Service\LastAdministratorService`) */
    case LastAdministrator;
}
