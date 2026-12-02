<?php declare(strict_types=1);

namespace App\Model\Enum;

/**
 * The kind of a flash message (`$flash->type`): the Bootstrap alert colour and its icon.
 */
enum FlashType : string
{
    case Success = 'success';
    case Danger = 'danger';
    case Info = 'info';
    case Warning = 'warning';

    public function icon() : string
    {
        return match ($this) {
            self::Success => 'fas fa-check-circle',
            self::Danger => 'fas fa-exclamation-triangle',
            self::Info => 'fas fa-info-circle',
            self::Warning => 'fas fa-exclamation-circle',
        };
    }
}
