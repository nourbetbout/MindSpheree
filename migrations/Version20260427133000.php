<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427133000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add crisis detection fields and stored crisis answers to AI preconsultation reports.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE rapports_ia ADD risk_level VARCHAR(30) DEFAULT 'LOW', ADD status VARCHAR(40) DEFAULT 'COMPLETED' NOT NULL, ADD crisis_detected TINYINT(1) DEFAULT 0 NOT NULL, ADD doctor_notified_at DATETIME DEFAULT NULL, ADD reviewed_at DATETIME DEFAULT NULL");
        $this->addSql('CREATE TABLE crisis_answers (id INT AUTO_INCREMENT NOT NULL, rapport_id INT NOT NULL, question LONGTEXT NOT NULL, answer_value INT DEFAULT NULL, created_at DATETIME NOT NULL, INDEX IDX_CRISIS_ANSWERS_RAPPORT (rapport_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE crisis_answers ADD CONSTRAINT FK_CRISIS_ANSWERS_RAPPORT FOREIGN KEY (rapport_id) REFERENCES rapports_ia (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS crisis_answers');
        $this->addSql('ALTER TABLE rapports_ia DROP risk_level, DROP status, DROP crisis_detected, DROP doctor_notified_at, DROP reviewed_at');
    }
}
