<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The key of the link is stored only as its SHA-256 hash.
 */
final class Version20261207100000 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'user_activation: only the hash of the key';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->getTable('public.user_activation');
        $table->renameColumn('activation_key', 'activation_key_hash')
            ->setLength(64)
            ->setComment('SHA-256 of the key in the link');
        $table->addUniqueIndex(['activation_key_hash'], 'UK__User_activation__Activation_key_hash');
    }

    public function down(Schema $schema) : void
    {
        $table = $schema->getTable('public.user_activation');
        $table->dropIndex('UK__User_activation__Activation_key_hash');
        $table->renameColumn('activation_key_hash', 'activation_key')
            ->setLength(1024)
            ->setComment('Activation key');
    }
}
