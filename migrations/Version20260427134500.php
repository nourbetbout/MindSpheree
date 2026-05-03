<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427134500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add advanced account security fields, audit logs, security alerts and login attempts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE users ADD is_blocked TINYINT(1) DEFAULT 0 NOT NULL, ADD blocked_until DATETIME DEFAULT NULL, ADD failed_login_attempts INT DEFAULT 0 NOT NULL, ADD last_login_ip VARCHAR(45) DEFAULT NULL, ADD last_user_agent LONGTEXT DEFAULT NULL, ADD two_factor_code VARCHAR(10) DEFAULT NULL, ADD two_factor_code_expires_at DATETIME DEFAULT NULL");
        $this->addSql('CREATE TABLE user_audit_logs (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, action VARCHAR(60) NOT NULL, ip_address VARCHAR(45) DEFAULT NULL, user_agent LONGTEXT DEFAULT NULL, details JSON DEFAULT NULL, created_at DATETIME NOT NULL, INDEX IDX_USER_AUDIT_USER (user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE user_audit_logs ADD CONSTRAINT FK_USER_AUDIT_USER FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE TABLE security_alerts (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, type VARCHAR(60) NOT NULL, risk_score INT NOT NULL, message LONGTEXT NOT NULL, status VARCHAR(30) NOT NULL, ip_address VARCHAR(45) DEFAULT NULL, user_agent LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, INDEX IDX_SECURITY_ALERT_USER (user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE security_alerts ADD CONSTRAINT FK_SECURITY_ALERT_USER FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE TABLE login_attempts (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, email VARCHAR(180) NOT NULL, ip_address VARCHAR(45) DEFAULT NULL, user_agent LONGTEXT DEFAULT NULL, success TINYINT(1) NOT NULL, reason VARCHAR(160) DEFAULT NULL, created_at DATETIME NOT NULL, INDEX IDX_LOGIN_ATTEMPT_USER (user_id), INDEX IDX_LOGIN_ATTEMPT_EMAIL_DATE (email, created_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE login_attempts ADD CONSTRAINT FK_LOGIN_ATTEMPT_USER FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS login_attempts');
        $this->addSql('DROP TABLE IF EXISTS security_alerts');
        $this->addSql('DROP TABLE IF EXISTS user_audit_logs');
        $this->addSql('ALTER TABLE users DROP is_blocked, DROP blocked_until, DROP failed_login_attempts, DROP last_login_ip, DROP last_user_agent, DROP two_factor_code, DROP two_factor_code_expires_at');
    }
}
