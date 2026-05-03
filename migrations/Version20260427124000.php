<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427124000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ensure pharmacien role exists';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT IGNORE INTO roles (name) VALUES ('PHARMACIEN')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM roles WHERE name = 'PHARMACIEN'");
    }
}
