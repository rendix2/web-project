<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * How `AdminUserUpdateFacade::update()` ended. Nothing was changed unless it is `Saved`.
 */
enum AdminUserUpdateResult
{
    case Saved;

    /** the change would leave no active administrator (`Service\LastAdministratorService`) */
    case LastAdministrator;
}
