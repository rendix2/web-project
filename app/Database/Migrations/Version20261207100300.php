<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * The log of the sent mails keeps no body (private, with working links), but the type of the mail.
 */
final class Version20261207100300 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'mail: the type instead of the body';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->getTable('public.mail');
        $table->dropColumn('body');
        $table->addColumn('type', Types::STRING)
            ->setLength(32)
            ->setComment('Type');
    }

    public function down(Schema $schema) : void
    {
        $table = $schema->getTable('public.mail');
        $table->dropColumn('type');
        $table->addColumn('body', Types::TEXT)
            ->setDefault('')
            ->setComment('Body');
    }
}
