<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427123000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add pharmacy prescription order workflow';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE prescriptions ADD instructions LONGTEXT DEFAULT NULL, ADD doctor_signature VARCHAR(120) DEFAULT NULL, ADD pdf_path VARCHAR(255) DEFAULT NULL, CHANGE status status VARCHAR(40) NOT NULL");
        $this->addSql("UPDATE prescriptions SET status = 'SENT_TO_PATIENT' WHERE status IN ('ACTIVE', 'COMPLETED', 'SUSPENDED')");
        $this->addSql('ALTER TABLE pharmacies ADD pharmacist_id INT DEFAULT NULL, ADD city VARCHAR(100) DEFAULT NULL, ADD partner TINYINT(1) DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE pharmacies ADD CONSTRAINT FK_PHARMACIES_PHARMACIST FOREIGN KEY (pharmacist_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_PHARMACIES_PHARMACIST ON pharmacies (pharmacist_id)');
        $this->addSql('CREATE TABLE pharmacy_orders (id INT AUTO_INCREMENT NOT NULL, prescription_id INT NOT NULL, patient_id INT NOT NULL, pharmacy_id INT NOT NULL, status VARCHAR(40) NOT NULL, delivery_type VARCHAR(30) DEFAULT NULL, delivery_address VARCHAR(255) DEFAULT NULL, phone VARCHAR(30) DEFAULT NULL, delivery_notes LONGTEXT DEFAULT NULL, payment_method VARCHAR(40) NOT NULL, total_price DOUBLE PRECISION DEFAULT NULL, delivery_fee DOUBLE PRECISION DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, patient_consent_at DATETIME NOT NULL, pharmacy_note LONGTEXT DEFAULT NULL, INDEX IDX_PHARMACY_ORDERS_RX (prescription_id), INDEX IDX_PHARMACY_ORDERS_PATIENT (patient_id), INDEX IDX_PHARMACY_ORDERS_PHARMACY (pharmacy_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE pharmacy_orders ADD CONSTRAINT FK_PHARMACY_ORDERS_RX FOREIGN KEY (prescription_id) REFERENCES prescriptions (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pharmacy_orders ADD CONSTRAINT FK_PHARMACY_ORDERS_PATIENT FOREIGN KEY (patient_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE pharmacy_orders ADD CONSTRAINT FK_PHARMACY_ORDERS_PHARMACY FOREIGN KEY (pharmacy_id) REFERENCES pharmacies (id) ON DELETE CASCADE');
        $this->addSql('CREATE TABLE pharmacy_order_items (id INT AUTO_INCREMENT NOT NULL, pharmacy_order_id INT NOT NULL, medicine_name VARCHAR(160) NOT NULL, available TINYINT(1) DEFAULT 0 NOT NULL, price DOUBLE PRECISION DEFAULT NULL, note LONGTEXT DEFAULT NULL, INDEX IDX_PHARMACY_ORDER_ITEMS_ORDER (pharmacy_order_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE pharmacy_order_items ADD CONSTRAINT FK_PHARMACY_ORDER_ITEMS_ORDER FOREIGN KEY (pharmacy_order_id) REFERENCES pharmacy_orders (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS pharmacy_order_items');
        $this->addSql('DROP TABLE IF EXISTS pharmacy_orders');
        $this->addSql('ALTER TABLE pharmacies DROP FOREIGN KEY FK_PHARMACIES_PHARMACIST');
        $this->addSql('DROP INDEX IDX_PHARMACIES_PHARMACIST ON pharmacies');
        $this->addSql('ALTER TABLE pharmacies DROP pharmacist_id, DROP city, DROP partner');
        $this->addSql('ALTER TABLE prescriptions DROP instructions, DROP doctor_signature, DROP pdf_path, CHANGE status status VARCHAR(30) NOT NULL');
    }
}
