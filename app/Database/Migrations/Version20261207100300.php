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

    public function preDown(Schema $schema) : void
    {
        // data: the bodies of the log were never kept after up(), so a NOT NULL body cannot be filled for the old rows; the log of
        // sent mails goes (the original column had no default, adding it NOT NULL to a table with rows fails)
        $this->addSql('DELETE FROM mail');
    }

    public function down(Schema $schema) : void
    {
        $table = $schema->getTable('public.mail');
        $table->dropColumn('type');
        $table->addColumn('body', Types::TEXT)
            ->setComment('Body');
    }
}
