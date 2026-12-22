<?php declare(strict_types=1);

namespace App\Service;

use App\Core\MailTemplateDirectories;
use App\Model\Entity\UserEntity;
use Contributte\Mailing\IMailBuilderFactory;
use Exception;
use Nette\Localization\Translator;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * The mail with the link of the forgotten password. The line in the log of the sent mails is written by the caller, AFTER the mail has gone
 * (a failed log must not be taken for a mail that was not sent).
 */
class PasswordResetMailService
{
    public function __construct(
        private readonly IMailBuilderFactory $mailBuilderFactory,
        private readonly Translator $translator,
        private readonly MailTemplateDirectories $mailTemplates,
    )
    {
    }

    /**
     * @return string the subject that was sent
     */
    public function send(UserEntity $userEntity, #[\SensitiveParameter] string $forgetKey) : string
    {
        $mail = $this->mailBuilderFactory->create();
        $subject = (string) $this->translator->translate('web-user-forgetPassword-request.subject');

        $mail->addTo($userEntity->email, $userEntity->name . ' ' . $userEntity->surname);
        $mail->setSubject($subject);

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

        $mail->send();

        return $subject;
    }
}
