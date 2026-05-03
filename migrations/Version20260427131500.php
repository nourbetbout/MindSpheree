<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427131500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add delivery city and pharmacy estimated time to pharmacy orders.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE pharmacy_orders ADD city VARCHAR(100) DEFAULT NULL, ADD estimated_time VARCHAR(80) DEFAULT NULL');
        $this->addSql("UPDATE pharmacy_orders SET status = 'SENT_TO_PHARMACY' WHERE status = 'SENT_TO_PARTNER_PHARMACY'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE pharmacy_orders SET status = 'SENT_TO_PARTNER_PHARMACY' WHERE status = 'SENT_TO_PHARMACY'");
        $this->addSql('ALTER TABLE pharmacy_orders DROP city, DROP estimated_time');
    }
}
