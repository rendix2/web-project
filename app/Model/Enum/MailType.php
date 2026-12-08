<?php declare(strict_types=1);

namespace App\Model\Enum;

enum MailType : string
{
    case Registration = 'registration';
    case ActivationResend = 'activationResend';
    case PasswordReset = 'passwordReset';
    case EmailChangeConfirm = 'emailChangeConfirm';
    case EmailChangeRequested = 'emailChangeRequested';
    case EmailChanged = 'emailChanged';
    case PasswordChanged = 'passwordChanged';
}
