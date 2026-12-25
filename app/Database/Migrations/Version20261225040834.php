<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225040834 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'users.session_key: what the sessions of a user carry, a new one ends them (nullable until filled)';
    }

    public function up(Schema $schema) : void
    {
        $schema->getTable('public.users')
            ->addColumn('session_key', Types::STRING)
            ->setLength(32)
            ->setNotnull(false)
            ->setComment('Sessions of the user carry its fingerprint');
    }

    public function down(Schema $schema) : void
    {
        $schema->getTable('public.users')->dropColumn('session_key');
    }
}
