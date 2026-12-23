<?php declare(strict_types=1);

namespace App\Forms\Mapper;

use App\Model\Entity\LanguageEntity;
use App\Model\Entity\UserEntity;
use App\UI\Web\User\Edit\EditUserProfileValues;
use Nette\Forms\Container;

/**
 * The form of the own profile (name, surname, language) <-> UserEntity. The administrator's form of the same fields is `UserFormMapper`;
 * a signed in user may change nothing else of his account here (not the username, not the activity: those are the administrator's).
 *
 * @package App\Forms\Mapper
 */
class UserProfileFormMapper
{
    public function fill(Container $form, UserEntity $user) : void
    {
        $form->setDefaults(
            [
                'name' => $user->name,
                'surname' => $user->surname,
                'language' => $user->language->id,
            ],
        );
    }

    public function apply(EditUserProfileValues $values, UserEntity $user, LanguageEntity $language) : UserEntity
    {
        $user->name = $values->name;
        $user->surname = $values->surname;
        $user->language = $language;

        return $user;
    }
}
