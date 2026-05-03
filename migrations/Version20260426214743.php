<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260426214743 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE IF NOT EXISTS messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('DROP TABLE IF EXISTS sessions');
        $this->addSql('DROP INDEX IF EXISTS name ON roles');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS UNIQ_B63E2EC75E237E06 ON roles (name)');
        $this->addSql('ALTER TABLE users CHANGE consent consent TINYINT DEFAULT 0 NOT NULL, CHANGE created_at created_at DATETIME NOT NULL, CHANGE account_active account_active TINYINT DEFAULT 1, CHANGE adresse adresse VARCHAR(255) DEFAULT NULL, CHANGE last_login last_login DATETIME DEFAULT NULL, CHANGE photo_url photo_url VARCHAR(255) DEFAULT NULL, CHANGE telephone telephone VARCHAR(20) DEFAULT NULL, CHANGE verified verified TINYINT DEFAULT 0 NOT NULL, CHANGE license_number license_number VARCHAR(50) DEFAULT NULL, CHANGE specialization specialization VARCHAR(100) DEFAULT NULL, CHANGE verification_documents verification_documents VARCHAR(255) DEFAULT NULL');
        $this->addSql('DROP INDEX IF EXISTS email ON users');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS UNIQ_1483A5E9E7927C74 ON users (email)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE sessions (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, token VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_general_ci`, expiration DATETIME DEFAULT \'current_timestamp()\' NOT NULL, INDEX user_id (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_general_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('ALTER TABLE sessions ADD CONSTRAINT `sessions_ibfk_1` FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('DROP TABLE IF EXISTS messenger_messages');
        $this->addSql('DROP INDEX IF EXISTS UNIQ_B63E2EC75E237E06 ON roles');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS name ON roles (name)');
        $this->addSql('ALTER TABLE users CHANGE telephone telephone VARCHAR(20) DEFAULT \'NULL\', CHANGE adresse adresse VARCHAR(255) DEFAULT \'NULL\', CHANGE photo_url photo_url VARCHAR(255) DEFAULT \'NULL\', CHANGE consent consent TINYINT DEFAULT 0, CHANGE last_login last_login DATETIME DEFAULT \'NULL\', CHANGE created_at created_at DATETIME DEFAULT \'current_timestamp()\' NOT NULL, CHANGE account_active account_active TINYINT DEFAULT b\'1\', CHANGE verified verified TINYINT DEFAULT 0, CHANGE license_number license_number VARCHAR(50) DEFAULT \'NULL\', CHANGE specialization specialization VARCHAR(100) DEFAULT \'NULL\', CHANGE verification_documents verification_documents VARCHAR(255) DEFAULT \'NULL\'');
        $this->addSql('DROP INDEX IF EXISTS UNIQ_1483A5E9E7927C74 ON users');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS email ON users (email)');
    }
}
