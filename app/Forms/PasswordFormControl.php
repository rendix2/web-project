<?php declare(strict_types=1);

namespace App\Forms;

use App\Model\Entity\UserEntity;
use Contributte\FormsBootstrap\Inputs\TextInput;
use Jgxvx\Cilician\Service\Cilician;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Forms\Control;
use Nette\Security\Passwords;
use Nette\Utils\Html;
use Tracy\ILogger;

/**
 * class PasswordFormControl
 *
 * @package App\Forms
 */
class PasswordFormControl extends TextInput
{
    private const int MIN_LENGTH = 8;

    private bool $showPasswordEnabled;

    private ?UserEntity $historyUser;

    public function __construct(
        string                      $label,
        private readonly Cilician   $cilician,
        private readonly Passwords  $passwords,
        private readonly ILogger    $logger,
    )
    {
        parent::__construct($label);

        $this->showPasswordEnabled = true;
        $this->historyUser = null;

        $this->setHtmlType('password');

        $this
            ->setRequired('admin-user-edit.form.password.required')
            ->addRule(Form::MinLength, 'admin-user-edit.form.password.ruleMinLength', self::MIN_LENGTH)
            ->addRule(
                function (Control $control) : bool {
                    $password = $control->getValue();

                    if (!is_string($password) || $password === '') {
                        return true;
                    }

                    try {
                        $result = $this->cilician->checkPassword($password);

                        return !$result->isPwned();
                    } catch (\Throwable $exception) {
                        // the password goes on: the service being down must not stop registrations. Only the class of the
                        // failure, its message holds the address with a part of the hash
                        $this->logger->log('Breached password check failed: ' . $exception::class, ILogger::WARNING);

                        return true;
                    }
                },
                'admin-user-edit.form.password.pwnedError'
            )
            ->addRule(
                function (Control $control) : bool {
                    $password = $control->getValue();

                    if ($this->historyUser === null || !is_string($password) || $password === '') {
                        return true;
                    }

                    foreach ($this->historyUser->passwords as $usedPassword) {
                        if ($this->passwords->verify($password, $usedPassword->password)) {
                            $presenter = $this->lookup(Presenter::class, false);

                            if ($presenter instanceof Presenter) {
                                $presenter->redrawControl();
                            }

                            return false;
                        }
                    }

                    return true;
                },
                'admin-user-edit.form.password.alreadyUsed'
            )
            ->addCondition(Form::MinLength, self::MIN_LENGTH)
            ->addRule(Form::Pattern, 'admin-user-edit.form.password.ruleAtLeastNumber', '.*[0-9].*')
            ->addRule(Form::Pattern, 'admin-user-edit.form.password.ruleAtLeastLowerChar', '.*[a-z].*')
            ->addRule(Form::Pattern, 'admin-user-edit.form.password.ruleAtLeastUpperChar', '.*[A-Z].*')
            ->endCondition();
    }

    public function setShowPasswordEnabled(bool $showPasswordEnabled) : void
    {
        $this->showPasswordEnabled = $showPasswordEnabled;
    }

    public function setHistoryUser(UserEntity $user) : self
    {
        $this->historyUser = $user;

        return $this;
    }

    public function getControl() : Html
    {
        $control = parent::getControl();
        $control->addClass('form-control');

        $wrapper = Html::el('div')->addClass('input-group');

        $prepend = Html::el('span')->addClass('input-group-text');
        $prepend->addHtml(Html::el('i')->addClass('fa fa-lock'));
        $wrapper->addHtml($prepend);

        $wrapper->addHtml($control);

        if ($this->showPasswordEnabled) {
            $button = Html::el('button')
                ->addClass('btn btn-outline-secondary')
                ->type('button')
                ->addAttributes(
                    [
                        'data-password-toggle' => 'password',
                        'data-password-target' => $control->id,
                    ],
                );

            $icon = Html::el('i')->addClass('fa fa-eye');
            $button->addHtml($icon);

            $wrapper->addHtml($button);
        }

        return $wrapper;
    }

    public function getControlPart() : Html
    {
        return parent::getControl();
    }

    /**
     * Generates current control HTML.
     */
    public function generate(Html $control) : Html
    {
        return $control;
    }
}
