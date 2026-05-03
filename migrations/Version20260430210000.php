<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260430210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add optional facial authentication fields to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD face_descriptor JSON DEFAULT NULL, ADD face_auth_enabled TINYINT(1) DEFAULT 0 NOT NULL, ADD face_registered_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP face_descriptor, DROP face_auth_enabled, DROP face_registered_at');
    }
}
