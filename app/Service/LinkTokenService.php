<?php declare(strict_types=1);

namespace App\Service;

use Nette\Utils\Random;

/**
 * The secret of a link sent by e-mail (activation, password reset, e-mail change): the mail holds the token, the database only
 * its SHA-256 hash - whoever reads the table cannot use what he finds there.
 *
 * @package App\Service
 */
class LinkTokenService
{
    public function generate() : string
    {
        return Random::generate(64, '0-9a-f');
    }

    public function hash(#[\SensitiveParameter] string $token) : string
    {
        return hash('sha256', $token);
    }
}
