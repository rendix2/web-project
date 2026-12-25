<?php declare(strict_types=1);

namespace App\Forms;

use App\Database\EntityManagerDecorator;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use Contributte\FormsBootstrap\Inputs\TextInput;
use Nette\Forms\Control;
use Nette\Forms\Form;
use Nette\Localization\Translator;
use Nette\Utils\Strings;

class UsernameFormControl extends TextInput
{
    private string|int|null $excludeUserId;

    private bool $taken;

    private bool $checksExistence;

    public function __construct(
        string                                  $label,
        private readonly Translator             $translator,
        private readonly EntityManagerDecorator $em
    )
    {
        parent::__construct($label);

        $this->excludeUserId = null;

        $this->taken = false;

        $this->checksExistence = true;

        $this->setOption(IconBootstrapRenderer::ICON, 'fas fa-user');

        $this
            ->setRequired('admin-user-edit.form.username.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->addRule(
                function (Control $control) : bool {
                    $value = $control->getValue();
                    $username = is_string($value) ? $value : '';

                    if (!$this->checksExistence || $username === '') {
                        return true;
                    }

                    if ($this->checkUsernameExists($username)) {
                        $this->taken = true;
                        $message = $this->translator
                            ->translate('admin-user-edit.form.username.exists', ['username' => $username]);

                        $this->addError($message, false);

                        return true;
                    }

                    return true;
                }
            );
    }

    public function setExcludeUserId(string|int|null $userId) : self
    {
        $this->excludeUserId = $userId;

        return $this;
    }

    /**
     * The form does not answer whether the value has an account (a visitor who asked too often).
     */
    public function withoutExistenceCheck() : self
    {
        $this->checksExistence = false;

        return $this;
    }

    /**
     * Whether the validation refused the value because it belongs to an account.
     */
    public function isTaken() : bool
    {
        return $this->taken;
    }

    private function checkUsernameExists(string $username) : bool
    {
        $qb = $this->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('u')
            ->select('COUNT(u.id)')

            ->where('LOWER(u.username) = :username')
            ->setParameter('username', Strings::lower($username));

        if ($this->excludeUserId !== null) {
            $qb
                ->andWhere('u.id != :excludeUserId')
                ->setParameter('excludeUserId', $this->excludeUserId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
