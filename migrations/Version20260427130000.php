<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Allow pharmacy coordinates to be optional for admin pharmacy creation.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pharmacies CHANGE latitude latitude DOUBLE PRECISION DEFAULT NULL, CHANGE longitude longitude DOUBLE PRECISION DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE pharmacies SET latitude = 36.8065 WHERE latitude IS NULL');
        $this->addSql('UPDATE pharmacies SET longitude = 10.1815 WHERE longitude IS NULL');
        $this->addSql('ALTER TABLE pharmacies CHANGE latitude latitude DOUBLE PRECISION NOT NULL, CHANGE longitude longitude DOUBLE PRECISION NOT NULL');
    }
}
