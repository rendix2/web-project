<?php declare(strict_types=1);

namespace App\UI\Web\User\Login;

use App\Core\AutoLoginService;
use App\Core\SignedInUser;
use App\Core\UsernameAndPasswordAuthenticator;
use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Enum\FlashType;
use App\Model\Enum\LoginMethod;
use App\Service\GeoIpService;
use App\Service\LoginLogService;
use Doctrine\DBAL\Exception as DbalException;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use Nette\Security\AuthenticationException;
use stdClass;
use Tracy\ILogger;

class LoginPresenter extends Presenter
{
    /** the page that asked for the login (Presenter::storeRequest()); the default keeps it out of the links */
    #[Persistent]
    public string $backlink = '';

    public function __construct(
        private readonly SignedInUser $signedInUser,
        private readonly Translator                       $translator,
        private readonly EntityManagerDecorator           $em,
        private readonly UsernameAndPasswordAuthenticator $usernameAndPasswordAuthenticator,
        private readonly GeoIpService                     $geoIpService,
        private readonly AutoLoginService                 $autoLoginService,
        private readonly ILogger                          $logger,
        private readonly LoginLogService                  $loginLog,
    )
    {
        parent::__construct();
    }

    public function renderDefault() : void
    {
        if ($this->getUser()->isLoggedIn()) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-login.alreadyLoggedIn');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }

    public function createComponentLoginForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $form->addText('username', 'web-user-login.form.username.label')
            ->setRequired('web-user-login.form.username.required')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-user');

        $form->addPassword('password', 'web-user-login.form.password.label')
            ->addRule(Form::MaxLength, 'forms.error.maxLength', 512)
            ->setRequired('web-user-login.form.password.required')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-lock');

        $form->addCheckbox('stayLoggedIn', 'web-user-login.form.stayLoggedIn');

        $submitButton = $form->addSubmit('login', 'web-user-login.form.submit.name')
            ->setHtmlAttribute('class', 'mt-2')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-sign-in-alt');

        if ($this->getUser()->isLoggedIn()) {
            $submitButton
                ->setDisabled();
        }

        $form->onSuccess[] = $this->loginFormSuccess(...);

        return $form;
    }

    public function loginFormSuccess(Form $form) : void
    {
        $values = $form->getValues(LoginValues::class);

        $username = $values->username;
        $password = $values->password;
        $stayLoggedIn = $values->stayLoggedIn;
        $ip = $this->getHttpRequest()->getRemoteAddress();

        try {
            $this->getUser()->setAuthenticator($this->usernameAndPasswordAuthenticator);
            $this->getUser()->login($username, $password);
            $this->loginLog->record($this->signedInUser->get()->id, LoginMethod::Password);
            // Bez "zůstat přihlášen" ať sezení skutečně skončí brzy - s ním ho drží při životě
            // hlavně autologin cookie/entita níže, tohle je jen limit té samotné session. Nette
            // hlásí (fatální kvůli tracy.strictMode) chybu, pokud je tahle hodnota delší než
            // session.expiration v config/common.neon (14 dní) - proto ne '30 days'.
            $this->getUser()->setExpiration($stayLoggedIn ? '14 days' : '2 hours');

            if ($stayLoggedIn) {
                $userEntity = $this->em
                    ->getRepository(UserEntity::class)
                    ->findOneBy(
                        [
                            'id' => $this->signedInUser->id(),
                        ]
                    );

                if ($userEntity === null) {
                    throw new AuthenticationException('web-user-login.error.userNotFoundAfterLogin');
                }

                if ($ip === null) {
                    // the column of the address is `inet`: a request without a remote address is stored as the unspecified one
                    $ip = '0.0.0.0';
                    $geoIpCountry = null;
                } else {
                    $geoIpArray = $this->geoIpService->getInfo($ip);

                    $geoIpCountry = $geoIpArray['country'];
                }

                try {
                    // token + cookie, která přežije zavření prohlížeče (AutoLoginService::remember())
                    $this->autoLoginService->remember($this, $userEntity, $ip, $geoIpCountry);
                } catch (DbalException $exception) {
                    $this->logger->log($exception, ILogger::EXCEPTION);
                    $flash = new stdClass();
                    $flash->place = 'general';
                    $flash->type = FlashType::Danger;
                    $flash->message = $this->translator->translate('web-user-login.form.submit.autoLoginError');

                    $this->flashMessage($flash);
                    $this->redrawControl('flashes');
                }
            }

            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Success;
            $flash->message = $this->translator->translate('web-user-login.form.submit.success');

            $this->flashMessage($flash);
            $this->restoreRequest($this->backlink);
            $this->redirect(':Web:Home:default');
        } catch (AuthenticationException $exception) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            // the message of the exception is a translation key (the authenticators throw keys)
            $flash->message = $this->translator->translate($exception->getMessage());

            $this->flashMessage($flash);
            $this->redrawControl('flashes');
        }
    }
}
