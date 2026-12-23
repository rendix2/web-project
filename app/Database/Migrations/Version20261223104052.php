<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223104052 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'users.language_id is NOT NULL (every user got a language in the migration before)';
    }

    public function up(Schema $schema) : void
    {
        $schema->getTable('public.users')->getColumn('language_id')->setNotnull(true);
    }

    public function down(Schema $schema) : void
    {
        $schema->getTable('public.users')->getColumn('language_id')->setNotnull(false);
    }
}
