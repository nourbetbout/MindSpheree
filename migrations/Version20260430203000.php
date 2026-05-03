<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260430203000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename PHARMACIST role to PHARMACIEN';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT IGNORE INTO roles (name) VALUES ('PHARMACIEN')");
        $this->addSql("UPDATE users u INNER JOIN roles old_role ON u.role_id = old_role.id INNER JOIN roles new_role ON new_role.name = 'PHARMACIEN' SET u.role_id = new_role.id WHERE old_role.name = 'PHARMACIST'");
        $this->addSql("DELETE FROM roles WHERE name = 'PHARMACIST'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("INSERT IGNORE INTO roles (name) VALUES ('PHARMACIST')");
        $this->addSql("UPDATE users u INNER JOIN roles old_role ON u.role_id = old_role.id INNER JOIN roles new_role ON new_role.name = 'PHARMACIST' SET u.role_id = new_role.id WHERE old_role.name = 'PHARMACIEN'");
        $this->addSql("DELETE FROM roles WHERE name = 'PHARMACIEN'");
    }
}
