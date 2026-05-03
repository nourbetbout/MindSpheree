<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260427190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add forum media uploads and comment reports';
    }

    public function up(Schema $schema): void
    {
        $schemaManager = $this->connection->createSchemaManager();

        if ($schemaManager->tablesExist(['post'])) {
            $columns = array_change_key_case($schemaManager->listTableColumns('post'), CASE_LOWER);

            if (!isset($columns['media_name'])) {
                $this->addSql('ALTER TABLE post ADD media_name VARCHAR(255) DEFAULT NULL');
            }

            if (!isset($columns['media_size'])) {
                $this->addSql('ALTER TABLE post ADD media_size INT DEFAULT NULL');
            }
        }

        if (!$schemaManager->tablesExist(['report'])) {
            $this->addSql('CREATE TABLE `report` (id INT AUTO_INCREMENT NOT NULL, reporter_id INT NOT NULL, comment_id INT NOT NULL, reason VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_C42F7784E1CFE6F5 (reporter_id), INDEX IDX_C42F7784F8697D13 (comment_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
            $this->addSql('ALTER TABLE `report` ADD CONSTRAINT FK_C42F7784E1CFE6F5 FOREIGN KEY (reporter_id) REFERENCES users (id)');
            $this->addSql('ALTER TABLE `report` ADD CONSTRAINT FK_C42F7784F8697D13 FOREIGN KEY (comment_id) REFERENCES `comment` (id)');
        }
    }

    public function down(Schema $schema): void
    {
        $schemaManager = $this->connection->createSchemaManager();

        if ($schemaManager->tablesExist(['report'])) {
            $this->addSql('DROP TABLE `report`');
        }

        if ($schemaManager->tablesExist(['post'])) {
            $columns = array_change_key_case($schemaManager->listTableColumns('post'), CASE_LOWER);

            if (isset($columns['media_name'])) {
                $this->addSql('ALTER TABLE post DROP media_name');
            }

            if (isset($columns['media_size'])) {
                $this->addSql('ALTER TABLE post DROP media_size');
            }
        }
    }
}
