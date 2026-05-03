<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427141000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Enable advanced authentication security only for new accounts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD advanced_security_enabled TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP advanced_security_enabled');
    }
}
