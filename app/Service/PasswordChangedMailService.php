<?php declare(strict_types=1);

namespace App\Service;

use App\Core\MailTemplateDirectories;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Enum\MailType;
use Contributte\Mailing\IMailBuilderFactory;
use Exception;
use Nette\Localization\Translator;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Throwable;
use Tracy\ILogger;

/**
 * Tells the owner of an account that its password was changed - by himself, by the forgotten password link or by an
 * administrator. Called AFTER the change is saved, a new way to change a password calls it too.
 *
 * @package App\Service
 */
class PasswordChangedMailService
{
    public function __construct(
        private readonly EntityManagerDecorator  $em,
        private readonly IMailBuilderFactory     $mailBuilderFactory,
        private readonly Translator              $translator,
        private readonly MailTemplateDirectories $mailTemplates,
        private readonly MailLogService          $mailLog,
        private readonly ILogger                 $logger,
    )
    {
    }

    /**
     * Never throws: the password IS changed, a failed notice is only logged.
     */
    public function send(UserEntity $user) : void
    {
        try {
            if (!$this->translator instanceof LocaleAwareInterface) {
                throw new Exception('Unknown translator without locale');
            }

            $subject = (string) $this->translator->translate('web-user-changePassword.mail.changed.subject');

            $mail = $this->mailBuilderFactory->create();
            $mail->addTo($user->email, $user->name . ' ' . $user->surname);
            $mail->setSubject($subject);
            $mail->setTemplateFile($this->mailTemplates->changePassword . '/changed.' . $this->translator->getLocale() . '.latte');
            $mail->setParameters(['userEntity' => $user]);
            $mail->send();

            $this->mailLog->log($user->email, MailType::PasswordChanged, $subject);
            $this->em->flush();
        } catch (Throwable $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
        }
    }
}
