<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260426233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create forum user follow table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS user_follow (id INT AUTO_INCREMENT NOT NULL, follower_id INT NOT NULL, followed_id INT NOT NULL, created_at DATETIME NOT NULL, INDEX IDX_D8691B4190DFD3F4 (follower_id), INDEX IDX_D8691B41D956F010 (followed_id), UNIQUE INDEX UNIQ_USER_FOLLOW_PAIR (follower_id, followed_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE user_follow ADD CONSTRAINT FK_D8691B4190DFD3F4 FOREIGN KEY (follower_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_follow ADD CONSTRAINT FK_D8691B41D956F010 FOREIGN KEY (followed_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS user_follow');
    }
}
