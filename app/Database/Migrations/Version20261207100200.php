<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * The link "it was not me" of the warning sent to the current address.
 */
final class Version20261207100200 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'user_email_change_request: token of the cancel link';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->getTable('public.user_email_change_request');
        $table->addColumn('cancel_token_hash', Types::STRING)
            ->setLength(64)
            ->setComment('SHA-256 of the token of the cancel link');
        $table->addUniqueIndex(['cancel_token_hash'], 'UK__User_email_change_request__Cancel_token_hash');
    }

    public function down(Schema $schema) : void
    {
        $table = $schema->getTable('public.user_email_change_request');
        $table->dropIndex('UK__User_email_change_request__Cancel_token_hash');
        $table->dropColumn('cancel_token_hash');
    }
}
