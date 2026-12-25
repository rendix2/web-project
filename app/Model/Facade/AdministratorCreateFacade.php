<?php declare(strict_types=1);

namespace App\Model\Facade;

use App\Database\EntityManagerDecorator;
use App\Forms\PasswordFormControlFactory;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Enum\BuiltInRole;
use App\UI\Admin\User\Create\CreateUserValues;
use Contributte\Translation\Translator;
use Exception;
use Nette\Forms\Form;
use Nette\Utils\Strings;
use Nette\Utils\Validators;
use Psr\Clock\ClockInterface;

/**
 * A new account with the role of the administrator; the role is made when the database has none (no migration inserts it).
 */
class AdministratorCreateFacade
{
    private const int MAX_LENGTH = 512;

    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly ClockInterface $clock,
        private readonly AdminUserCreateFacade $users,
        private readonly PasswordFormControlFactory $passwords,
        private readonly Translator $translator,
    )
    {
    }

    /**
     * @return list<string> why nothing was created, empty when the administrator was
     * @throws Exception the account could not be saved
     */
    public function create(string $username, string $email, string $name, string $surname, #[\SensitiveParameter] string $password) : array
    {
        $values = new CreateUserValues();
        $values->username = $username;
        $values->email = Strings::lower($email);
        $values->name = $name;
        $values->surname = $surname;
        $values->password = $password;
        $values->isActive = true;

        $errors = $this->errors($values);

        if ($errors === []) {
            $this->save($values);
        }

        return $errors;
    }

    /**
     * @throws Exception
     */
    private function save(CreateUserValues $values) : void
    {
        $this->em
            ->wrapInTransaction(
                function () use ($values) : void {
                    $role = $this->em
                        ->getRepository(RoleEntity::class)
                        ->findOneBy(['name' => BuiltInRole::Admin->value]);

                    if ($role === null) {
                        $role = new RoleEntity($this->clock->now());
                        $role->name = BuiltInRole::Admin->value;
                        $this->em->persist($role);
                    }

                    $user = $this->users->create($values);
                    $user->addRoleEntity($role);
                }
            );
    }

    /**
     * @return list<string>
     */
    private function errors(CreateUserValues $values) : array
    {
        $errors = [];
        $texts = [$values->username, $values->email, $values->name, $values->surname];

        foreach ($texts as $text) {
            if ($text === '' || Strings::length($text) > self::MAX_LENGTH) {
                $errors[] = 'Every argument needs 1 to ' . self::MAX_LENGTH . ' characters.';

                break;
            }
        }

        if (!Validators::isEmail($values->email)) {
            $errors[] = 'The e-mail address is not valid.';
        }

        $users = $this->em->getRepository(UserEntity::class);
        $sameName = $users->findOneByUsername($values->username);
        $sameEmail = $users->findOneByEmail($values->email);

        // an address another account had before is taken too, as in the forms
        $before = $this->em
            ->getRepository(UserEmailEntity::class)
            ->findOneBy(['email' => $values->email]);

        if ($sameName !== null || $sameEmail !== null || $before !== null) {
            $errors[] = 'The user name or the e-mail is taken.';
        }

        return [...$errors, ...$this->passwordErrors($values->password)];
    }

    /**
     * The rules of the password of the forms, asked of the control itself.
     *
     * @return list<string>
     */
    private function passwordErrors(#[\SensitiveParameter] string $password) : array
    {
        $form = new Form();
        $form->setTranslator($this->translator);
        $control = $this->passwords->create('admin-user-edit.form.password.label');
        $form->addComponent($control, 'password');
        $control->setValue($password);
        $control->validate();
        $errors = [];

        foreach ($control->getErrors() as $error) {
            $errors[] = (string) $error;
        }

        return $errors;
    }
}
