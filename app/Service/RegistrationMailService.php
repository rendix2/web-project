<?php declare(strict_types=1);

namespace App\Service;

use App\Core\MailTemplateDirectories;
use App\Model\Entity\UserEntity;
use App\Model\Enum\MailType;
use Contributte\Mailing\IMailBuilderFactory;
use Exception;
use Nette\Localization\Translator;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * The mail with the activation link: the registration and a new activation link ask for it, the logged line has no body (`MailLogService`).
 */
class RegistrationMailService
{
    public function __construct(
        private readonly IMailBuilderFactory $mailBuilderFactory,
        private readonly Translator $translator,
        private readonly MailTemplateDirectories $mailTemplates,
        private readonly MailLogService $mailLog,
    )
    {
    }

    public function send(UserEntity $userEntity, #[\SensitiveParameter] string $activationKey, MailType $type) : void
    {
        $mail = $this->mailBuilderFactory->create();

        $subject = (string) $this->translator->translate('web-user-registration.mail.subject');

        $mail->addTo($userEntity->email, $userEntity->name . ' ' . $userEntity->surname);
        $mail->setSubject($subject);

        if ($this->translator instanceof LocaleAwareInterface) {
            $mail->setTemplateFile($this->mailTemplates->registration . '/registration.' . $this->translator->getLocale() . '.latte');
        } else {
            throw new Exception('Unknown translator without locale');
        }

        $mail->setParameters(
            [
                'userEntity' => $userEntity,
                'activationKey' => $activationKey,
            ]
        );

        $mail->send();

        $this->mailLog->log($userEntity->email, $type, $subject);
    }
}
