<?php declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Types\IpAddressType;
use Doctrine\DBAL\Schema\Name\Identifier;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\PrimaryKeyConstraintEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rate limits of the registration and of the new activation e-mail (App\Service\FormAttemptService).
 */
final class Version20261127150000 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'create form attempt table (rate limits of public forms)';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->createTable('public.form_attempt');
        $table->setComment('Attempts of rate limited public forms');

        $table->addColumn('id', Types::BIGINT)
            ->setAutoincrement(true)
            ->setComment('ID');

        $table->addColumn('type', Types::STRING)
            ->setLength(32)
            ->setComment('Form');

        $table->addColumn('email', Types::STRING)
            ->setLength(512)
            ->setComment('Email');

        $table->addColumn('ip_address', IpAddressType::NAME)
            ->setComment('IP Address');

        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE)
            ->setComment('Created at');

        $table->addIndex(['type', 'ip_address', 'created_at'], 'K__Form_attempt__Type_ip_address_created_at');
        $table->addIndex(['type', 'email', 'created_at'], 'K__Form_attempt__Type_email_created_at');

        $primaryKey = new PrimaryKeyConstraintEditor();
        $primaryKey->setIsClustered(false);
        $primaryKey->setColumnNames(new UnqualifiedName(Identifier::unquoted('id')));

        $table->addPrimaryKeyConstraint($primaryKey->create())
            ->setComment('Attempts of rate limited forms');
    }

    public function down(Schema $schema) : void
    {
        $schema->dropTable('public.form_attempt');
    }
}
