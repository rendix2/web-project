<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225023453 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'user_auto_login: series and replaced token of the cookie (every "stay logged in" ends)';
    }

    public function up(Schema $schema) : void
    {
        // a token issued before has no series, its cookie cannot be checked any more: everybody signs in again
        $this->addSql('DELETE FROM user_auto_login');

        $table = $schema->getTable('public.user_auto_login');

        $table->addColumn('series_hash', Types::STRING)
            ->setLength(64)
            ->setComment('SHA-256 of the series of the cookie');

        $table->addColumn('previous_token_hash', Types::STRING)
            ->setLength(64)
            ->setNotnull(false)
            ->setComment('SHA-256 of the replaced token');

        $table->addColumn('rotated_at', Types::DATETIMETZ_IMMUTABLE)
            ->setNotnull(false)
            ->setComment('Token replaced at');

        $table->addUniqueIndex(['series_hash'], 'UK__User_auto_login__Series_hash');
    }

    public function down(Schema $schema) : void
    {
        $table = $schema->getTable('public.user_auto_login');

        $table->dropIndex('UK__User_auto_login__Series_hash');
        $table->dropColumn('series_hash');
        $table->dropColumn('previous_token_hash');
        $table->dropColumn('rotated_at');
    }
}
