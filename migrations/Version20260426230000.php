<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260426230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create medical alert table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS medical_alert (id INT AUTO_INCREMENT NOT NULL, patient_id INT NOT NULL, doctor_id INT NOT NULL, type VARCHAR(80) NOT NULL, severity VARCHAR(30) NOT NULL, title VARCHAR(160) NOT NULL, message LONGTEXT NOT NULL, status VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, read_at DATETIME DEFAULT NULL, INDEX IDX_8D73F8D16B899279 (patient_id), INDEX IDX_8D73F8D187F4FB17 (doctor_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE medical_alert ADD CONSTRAINT FK_8D73F8D16B899279 FOREIGN KEY (patient_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE medical_alert ADD CONSTRAINT FK_8D73F8D187F4FB17 FOREIGN KEY (doctor_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS medical_alert');
    }
}
