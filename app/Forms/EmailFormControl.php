<?php declare(strict_types=1);

namespace App\Forms;

use App\Database\EntityManagerDecorator;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use Contributte\FormsBootstrap\BootstrapForm;
use Contributte\FormsBootstrap\Inputs\TextInput;
use Nette\Application\UI\Form;
use Nette\Forms\Control;
use Nette\Localization\Translator;
use Nette\Utils\Strings;
use Nette\Utils\Validators;

/**
 * class EmailFormControl
 */
class EmailFormControl extends TextInput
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

        $this->setOption(IconBootstrapRenderer::ICON, 'fas fa-at');

        $this
            ->setHtmlType('email')
            ->setNullable(BootstrapForm::$allwaysUseNullable)
            ->setRequired('admin-user-edit.form.email.required')
            ->addRule(Form::Email, 'admin-user-edit.form.email.invalidFormat')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->addFilter(static fn (mixed $value) : mixed => is_string($value) ? Strings::lower(trim($value)) : $value)

            ->addRule(
                function (Control $control) : bool {
                    $value = $control->getValue();
                    $email = is_string($value) ? $value : '';

                    if (!$this->checksExistence || !Validators::isEmail($email)) {
                        return true;
                    }

                    if ($this->checkEmailExists($email)) {
                        $this->taken = true;
                        $this->addError($this->translator->translate('admin-user-edit.form.email.exists', ['email' => $email]), false);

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
     * Whether the validation refused the address because it belongs to an account: the page can offer what to do then.
     */
    public function isTaken() : bool
    {
        return $this->taken;
    }

    private function checkEmailExists(string $email) : bool
    {
        $qbUser = $this
            ->em
            ->getRepository(UserEntity::class)
            ->createQueryBuilder('u')
            ->select('COUNT(u.id)')

            ->where('LOWER(u.email) = :email')
            ->setParameter('email', Strings::lower($email));

        if ($this->excludeUserId !== null) {
            $qbUser->andWhere('u.id != :excludeUserId')
                ->setParameter('excludeUserId', $this->excludeUserId);
        }

        $usedByUsers = (int) $qbUser->getQuery()->getSingleScalarResult();

        if ($usedByUsers > 0) {
            return true;
        }

        $qbHistory = $this
            ->em
            ->getRepository(UserEmailEntity::class)
            ->createQueryBuilder('ue')
            ->select('COUNT(ue.id)')

            ->where('LOWER(ue.email) = :email')
            ->setParameter('email', Strings::lower($email));

        if ($this->excludeUserId !== null) {
            $qbHistory
                ->andWhere('ue.user != :excludeUserId')
                ->setParameter('excludeUserId', $this->excludeUserId);
        }

        return (int) $qbHistory->getQuery()->getSingleScalarResult() > 0;
    }
}
