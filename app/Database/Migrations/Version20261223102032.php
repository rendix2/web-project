<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Name\Identifier;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\PrimaryKeyConstraintEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223102032 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'create language table (the languages of the interface) with cs, en, sk';
    }

    public function up(Schema $schema) : void
    {
        $table = $schema->createTable('public.language');
        $table->setComment('Languages of the interface');

        $table->addColumn('id', Types::BIGINT)
            ->setAutoincrement(true)
            ->setComment('ID');

        $table->addColumn('name', Types::STRING)
            ->setLength(512)
            ->setComment('Name of the language in itself');

        $table->addColumn('locale', Types::STRING)
            ->setLength(16)
            ->setComment('Locale of the translations');

        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE)
            ->setComment('Created at');

        $table->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE)
            ->setNotnull(false)
            ->setComment('Updated at');

        $table->addUniqueIndex(['locale'], 'UK__Language__Locale');

        $primaryKey = new PrimaryKeyConstraintEditor();
        $primaryKey->setIsClustered(false);
        $primaryKey->setColumnNames(new UnqualifiedName(Identifier::unquoted('id')));

        $table->addPrimaryKeyConstraint($primaryKey->create());
    }

    public function postUp(Schema $schema) : void
    {
        // data: the languages the application is translated to (translation.locales.whitelist), the Schema API has no rows
        $languages = [
            'cs' => 'Čeština',
            'en' => 'English',
            'sk' => 'Slovenčina',
        ];

        foreach ($languages as $locale => $name) {
            $this->connection
                ->insert(
                    'language',
                    [
                        'name' => $name,
                        'locale' => $locale,
                        'created_at' => '2026-12-23 00:00:00+00',
                    ],
                );
        }
    }

    public function down(Schema $schema) : void
    {
        $schema->dropTable('public.language');
    }
}
