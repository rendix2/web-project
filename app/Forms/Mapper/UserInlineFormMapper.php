<?php declare(strict_types=1);

namespace App\Forms\Mapper;

use App\Model\Entity\UserEntity;
use App\Model\Rule\FullNameRule;
use App\UI\Admin\User\Edit\EditUserValues;
use App\UI\Admin\User\List\UserInlineEditValues;
use Nette\Forms\Container;

/**
 * The inline edit of the user list (full name in one field, username, "active" as a yes / no select) <-> UserEntity.
 *
 * The inline form is not the edit form: its fields are other ones, so it has its own mapper. It maps FIELDS only; the facade
 * (`AdminUserUpdateFacade`) decides about the last administrator and the history.
 */
class UserInlineFormMapper
{
    public function __construct(
        private readonly FullNameRule $fullNames,
    )
    {
    }

    public function fill(Container $form, UserEntity $user) : void
    {
        $form->setDefaults(
            [
                'fullName' => $user->name . ' ' . $user->surname,
                'username' => $user->username,
                'isActive' => (int) $user->isActive,
            ],
        );
    }

    /**
     * The submitted values as the values of the edit form, `null` when the full name is not a name and a surname.
     */
    public function edit(UserInlineEditValues $values) : ?EditUserValues
    {
        $fullName = $this->fullNames->split($values->fullName);

        if ($fullName === null) {
            return null;
        }

        $edit = new EditUserValues();
        $edit->name = $fullName['name'];
        $edit->surname = $fullName['surname'];
        $edit->username = $values->username;
        $edit->isActive = (bool) $values->isActive;

        return $edit;
    }
}
