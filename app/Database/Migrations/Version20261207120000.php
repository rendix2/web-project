<?php declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Types\IpAddressType;
use Doctrine\DBAL\Schema\Name\Identifier;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\PrimaryKeyConstraintEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207120000 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'create user_login table (successful sign ins)';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->createTable('public.user_login');
        $table->setComment('Every successful sign in');

        $table->addColumn('id', Types::BIGINT)
            ->setAutoincrement(true)
            ->setComment('ID');

        $table->addColumn('user_id', Types::BIGINT)
            ->setComment('User ID');

        $table->addColumn('method', Types::STRING)
            ->setLength(32)
            ->setComment('How the user signed in');

        $table->addColumn('ip_address', IpAddressType::NAME)
            ->setComment('IP address');

        $table->addColumn('country_code', Types::STRING)
            ->setLength(16)
            ->setNotnull(false)
            ->setComment('Country code');

        $table->addColumn('city', Types::STRING)
            ->setLength(255)
            ->setNotnull(false)
            ->setComment('City');

        $table->addColumn('browser', Types::STRING)
            ->setLength(64)
            ->setNotnull(false)
            ->setComment('Browser');

        $table->addColumn('browser_version', Types::STRING)
            ->setLength(64)
            ->setNotnull(false)
            ->setComment('Browser version');

        $table->addColumn('platform', Types::STRING)
            ->setLength(64)
            ->setNotnull(false)
            ->setComment('Operating system');

        $table->addColumn('user_agent', Types::STRING)
            ->setLength(1024)
            ->setNotnull(false)
            ->setComment('User-Agent header');

        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE)
            ->setComment('Created at');

        $table->addIndex(['user_id'], 'K__User_login__User_id');

        $primaryKey = new PrimaryKeyConstraintEditor();
        $primaryKey->setIsClustered(false);
        $primaryKey->setColumnNames(new UnqualifiedName(Identifier::unquoted('id')));

        $table->addPrimaryKeyConstraint($primaryKey->create())
            ->setComment('Successful sign ins of the users')
            ->addForeignKeyConstraint('users', ['user_id'], ['id'], ['onDelete' => 'CASCADE'], name: 'FK__User_login__User_id');
    }

    public function down(Schema $schema) : void
    {
        $schema->dropTable('public.user_login');
    }
}
