<?php declare(strict_types=1);

namespace App\Database\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208081120 extends AbstractMigration
{
    public function getDescription() : string
    {
        return 'the role Admin can never be deleted or renamed, and there is only one';
    }

    public function up(Schema $schema) : void
    {
        // Schema API has no triggers and functions. A rule of the database: it holds for any code and for a hand in Adminer too.
        // OR REPLACE: `make db` drops the tables, not the functions
        $this->addSql(
            <<<'SQL'
                CREATE OR REPLACE FUNCTION protect_admin_role() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'The role Admin cannot be deleted' USING ERRCODE = 'restrict_violation';
                    END IF;
    
                    IF NEW.name IS DISTINCT FROM OLD.name THEN
                        RAISE EXCEPTION 'The role Admin cannot be renamed' USING ERRCODE = 'restrict_violation';
                    END IF;
    
                    RETURN NEW;
                END
                $$
                SQL,
        );

        // Schema API has no triggers
        $this->addSql(
            "CREATE TRIGGER protect_admin_role BEFORE UPDATE OR DELETE ON role FOR EACH ROW WHEN (OLD.name = 'Admin') EXECUTE FUNCTION protect_admin_role()"
        );

        // Schema API has no expression index: a second "admin" would give the same permissions and could never be removed
        $this->addSql("CREATE UNIQUE INDEX UK__Role__Admin_name ON role (lower(name)) WHERE lower(name) = 'admin'");
    }

    public function down(Schema $schema) : void
    {
        // the index of up(), the Schema API does not know it
        $this->addSql('DROP INDEX UK__Role__Admin_name');
        // Schema API has no triggers
        $this->addSql('DROP TRIGGER protect_admin_role ON role');
        // Schema API has no functions
        $this->addSql('DROP FUNCTION protect_admin_role()');
    }
}
