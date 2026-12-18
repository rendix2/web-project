<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Entity\MailEntity;
use Tests\Support\IntegrationTester;

/**
 * The log of the sent mails has no body (decided by the user 2026-12-07: reading mails is an invasion of privacy).
 */
class MailLogCest
{
    public function theLogOfTheMailsHasNoBody(IntegrationTester $I) : void
    {
        $fields = $I->em()->getClassMetadata(MailEntity::class)->getFieldNames();
        sort($fields);

        $I->assertSame(['createdAt', 'emailTo', 'id', 'subject', 'type', 'updatedAt'], $fields);
    }
}
