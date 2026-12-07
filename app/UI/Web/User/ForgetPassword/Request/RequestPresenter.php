<?php declare(strict_types=1);

namespace App\UI\Web\User\ForgetPassword\Request;

use App\Core\MailTemplateDirectories;
use App\Database\EntityManagerDecorator;
use App\Forms\IconBootstrapForm;
use App\Forms\Renderer\IconBootstrapRenderer;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserPasswordRequestEntity;
use App\Model\Enum\FlashType;
use App\Model\Enum\MailType;
use App\Service\LinkTokenService;
use App\Service\MailLogService;
use Contributte\Mailing\IMailBuilderFactory;
use Doctrine\DBAL\Exception as DbalException;
use Exception;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;
use stdClass;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;
use Tracy\ILogger;

class RequestPresenter extends Presenter
{
    public function __construct(
        private readonly EntityManagerDecorator                 $em,
        private readonly Translator                             $translator,
        private readonly IMailBuilderFactory                    $mailBuilderFactory,
        private readonly UserPasswordRequestAttemptCheckService $attemptCheckService,
        private readonly ILogger                                $logger,
        private readonly MailTemplateDirectories $mailTemplates,
        private readonly LinkTokenService                       $linkTokens,
        private readonly MailLogService                         $mailLog,
    )
    {
        parent::__construct();
    }

    public function createComponentRequestForm() : IconBootstrapForm
    {
        $form = new IconBootstrapForm();

        $form->setTranslator($this->translator);

        $form->addEmail('email', 'admin-user-edit.form.email.label')
            ->setRequired('admin-user-edit.form.email.required')
            ->setMaxLength(512)
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-at');

        $form->addSubmit('request', 'web-user-forgetPassword-request.form.submit.label')
            ->setOption(IconBootstrapRenderer::ICON, 'fas fa-paper-plane');

        $form->onSuccess[] = $this->requestFormSuccess(...);

        return $form;
    }

    /**
     * Odpověď (i časování, nakolik to jde) je ZÁMĚRNĚ stejná bez ohledu na to, jestli daný e-mail
     * v databázi existuje - jinak by šlo formulář zneužít k enumeraci registrovaných e-mailů
     * (zkoušet adresy a podle chybové/úspěšné odpovědi poznat, kdo má účet). Nikdy sem proto
     * nepřidávej `$this->error(...)`/jinou odlišitelnou odpověď pro "e-mail nenalezen".
     */
    public function requestFormSuccess(Form $form) : void
    {
        $values = $form->getValues(CreatePasswordRequestValues::class);
        $ip = $this->getHttpRequest()->getRemoteAddress() ?? '0.0.0.0';
        $succeeded = true;

        if (!$this->attemptCheckService->isIpBlocked($ip) && !$this->attemptCheckService->isEmailBlocked($values->email)) {
            $this->attemptCheckService->logAttempt($values->email, $ip);

            $userEntity = $this->em
                ->getRepository(UserEntity::class)
                ->findOneByEmail($values->email);

            if ($userEntity !== null) {
                $succeeded = $this->createAndSendPasswordRequest($userEntity);
            }
        }

        // Stejná hláška vždy - ať byl e-mail nalezen, neznámý, nebo je žadatel dočasně
        // zablokovaný kvůli příliš mnoha požadavkům (viz komentář výše) - ALE jen když
        // nepředchází skutečná provozní chyba (ta už svou vlastní hlášku ukázala a další
        // "úspěšná" hláška vedle ní by byla matoucí, ne bezpečnostně nutná - provozní chyba
        // sama o sobě nic o existenci účtu neprozrazuje).
        if ($succeeded) {
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Info;
            $flash->message = $this->translator->translate('web-user-forgetPassword-request.form.submit.success');

            $this->flashMessage($flash);
        }

        $this->redrawControl('flashes');
    }

    private function createAndSendPasswordRequest(UserEntity $userEntity) : bool
    {
        $oldRequests = $this->em
            ->getRepository(UserPasswordRequestEntity::class)
            ->findBy(
                [
                    'user' => $userEntity,
                ]
            );

        foreach ($oldRequests as $oldRequest) {
            $this->em->remove($oldRequest);
        }

        $this->em->flush();

        $userPasswordRequestEntity = new UserPasswordRequestEntity();
        $userPasswordRequestEntity->user = $userEntity;
        $forgetKey = $this->linkTokens->generate();
        $userPasswordRequestEntity->forgetKeyHash = $this->linkTokens->hash($forgetKey);

        $userEntity->addUserPasswordRequestEntity($userPasswordRequestEntity);

        try {
            $this->em->persist($userEntity);
            $this->em->flush();
        } catch (DbalException $exception) {
            // Nikdy neposílat e-mail s odkazem na žádost, která se ve skutečnosti neuložila -
            // odkaz by byl po kliknutí vždy "neplatný". Chyba samotná je jen provozní (neprozrazuje
            // nic o existenci účtu), takže se dá klidně přeložená a jasně ukázat.
            $this->logger->log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-forgetPassword-request.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return false;
        }

        $mail = $this->mailBuilderFactory->create();

        $mail->addTo($userEntity->email, $userEntity->name . ' ' . $userEntity->surname);
        $mail->setSubject((string) $this->translator->translate('web-user-forgetPassword-request.subject'));

        if ($this->translator instanceof LocaleAwareInterface) {
            $mail->setTemplateFile($this->mailTemplates->forgetPassword . '/request.' . $this->translator->getLocale() . '.latte');
        } else {
            throw new Exception('Unknown translator without locale');
        }

        $mail->setParameters(
            [
                'userEntity' => $userEntity,
                'forgetKey' => $forgetKey,
            ]
        );

        try {
            $mail->send();
        } catch (Throwable $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
            $flash = new stdClass();
            $flash->place = 'general';
            $flash->type = FlashType::Danger;
            $flash->message = $this->translator->translate('web-user-forgetPassword-request.form.submit.error');

            $this->flashMessage($flash);
            $this->redrawControl('flashes');

            return false;
        }

        try {
            $this->mailLog->log($userEntity->email, MailType::PasswordReset, (string) $this->translator->translate('web-user-forgetPassword-request.subject'));
            $this->em->flush();
        } catch (Throwable $exception) {
            // E-mail se v tuhle chvíli už odeslal - selhalo jen uložení do auditního logu mailů,
            // to uživateli do flash zprávy hlásit nemá smysl (nic z jeho pohledu nezhavarovalo).
            $this->logger->log($exception, ILogger::EXCEPTION);
        }

        return true;
    }
}
