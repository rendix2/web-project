<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fails on a database that already has two roles of one name (the query to find them is in readme.md).
 */
final class Version20261225053021 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'the name of a role is unique, ignoring case';
    }

    public function up(Schema $schema) : void
    {
        // Schema API has no expression index
        $this->addSql('CREATE UNIQUE INDEX UK__Role__Lower_name ON role (lower(name))');
    }

    public function down(Schema $schema) : void
    {
        // the index of up(), the Schema API does not know it
        $this->addSql('DROP INDEX UK__Role__Lower_name');
    }
}
