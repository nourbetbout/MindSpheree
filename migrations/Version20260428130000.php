<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260428130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create emotion scanner scan history table.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('emotion_scans')) {
            return;
        }

        $this->addSql('CREATE TABLE emotion_scans (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, emotion VARCHAR(40) NOT NULL, confidence DOUBLE PRECISION NOT NULL, points INT NOT NULL, exercise LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, INDEX IDX_9F30EAAA76ED395 (user_id), INDEX emotion_scan_user_day_idx (user_id, created_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE emotion_scans ADD CONSTRAINT FK_9F30EAAA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        if (!$schema->hasTable('emotion_scans')) {
            return;
        }

        $this->addSql('ALTER TABLE emotion_scans DROP FOREIGN KEY FK_9F30EAAA76ED395');
        $this->addSql('DROP TABLE emotion_scans');
    }
}
