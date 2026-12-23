<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223104039 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'users.language_id: the language of the interface of a user (Czech for the existing ones)';
    }

    public function up(Schema $schema) : void
    {
        $users = $schema->getTable('public.users');
        // NULL until the existing users get their language in postUp(), the next migration makes it NOT NULL
        $users->addColumn('language_id', Types::BIGINT)
            ->setNotnull(false)
            ->setComment('Language of the interface');
        $users->addIndex(['language_id'], 'K__Users__Language_id');
        $users->addForeignKeyConstraint('language', ['language_id'], ['id'], [], name: 'FK__Users__Language_id');
    }

    public function postUp(Schema $schema) : void
    {
        // data: every existing user gets Czech (the default language); the next migration makes the column NOT NULL
        $this->connection->executeStatement("UPDATE users SET language_id = (SELECT id FROM language WHERE locale = 'cs')");
    }

    public function down(Schema $schema) : void
    {
        $users = $schema->getTable('public.users');
        $users->dropColumn('language_id');
    }
}
