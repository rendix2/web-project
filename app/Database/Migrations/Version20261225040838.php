<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225040838 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'users.session_key is filled and NOT NULL';
    }

    public function up(Schema $schema) : void
    {
        // data first (addSql runs before the schema change); the key is not a secret, it never leaves the server
        $this->addSql('UPDATE users SET session_key = md5(random()::text || id::text) WHERE session_key IS NULL');

        $schema->getTable('public.users')->getColumn('session_key')->setNotnull(true);
    }

    public function down(Schema $schema) : void
    {
        $schema->getTable('public.users')->getColumn('session_key')->setNotnull(false);
    }
}
