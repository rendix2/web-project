<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The key of the link is stored only as its SHA-256 hash.
 */
final class Version20261207100100 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'user_password_request: only the hash of the key';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->getTable('public.user_password_request');
        $table->renameColumn('forget_key', 'forget_key_hash')
            ->setLength(64)
            ->setComment('SHA-256 of the key in the link');
        $table->addUniqueIndex(['forget_key_hash'], 'UK__User_password_request__Forget_key_hash');
    }

    public function down(Schema $schema) : void
    {
        $table = $schema->getTable('public.user_password_request');
        $table->dropIndex('UK__User_password_request__Forget_key_hash');
        $table->renameColumn('forget_key_hash', 'forget_key')
            ->setLength(1024)
            ->setComment('Forget password key');
    }
}
