<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260428113000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ensure rendezvous.type column exists after appointment module replacement.';
    }

    public function up(Schema $schema): void
    {
        $exists = (bool) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rendezvous' AND COLUMN_NAME = 'type'"
        );

        if (!$exists) {
            $this->addSql('ALTER TABLE rendezvous ADD type VARCHAR(20) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $exists = (bool) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rendezvous' AND COLUMN_NAME = 'type'"
        );

        if ($exists) {
            $this->addSql('ALTER TABLE rendezvous DROP type');
        }
    }
}
