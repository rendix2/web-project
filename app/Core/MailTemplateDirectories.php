<?php declare(strict_types=1);

namespace App\Core;

/**
 * The directories of the e-mail templates (`<name>.<locale>.latte`), set in App\Bootstrap like every path of the application.
 */
final readonly class MailTemplateDirectories
{
    public function __construct(
        public string $registration,
        public string $changeEmail,
        public string $forgetPassword,
        public string $changePassword,
    )
    {
    }
}
