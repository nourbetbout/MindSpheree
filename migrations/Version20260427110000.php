<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add AI preconsultation report metadata and doctor review fields';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rapports_ia ADD metadata JSON DEFAULT NULL, ADD doctor_note LONGTEXT DEFAULT NULL, ADD validated_by_doctor TINYINT(1) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rapports_ia DROP metadata, DROP doctor_note, DROP validated_by_doctor');
    }
}
