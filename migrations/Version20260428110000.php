<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260428110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add appointment type for online or in-person rendezvous.';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('rendezvous') || $schema->getTable('rendezvous')->hasColumn('type')) {
            return;
        }

        $this->addSql('ALTER TABLE rendezvous ADD type VARCHAR(20) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        if (!$schema->hasTable('rendezvous') || !$schema->getTable('rendezvous')->hasColumn('type')) {
            return;
        }

        $this->addSql('ALTER TABLE rendezvous DROP type');
    }
}
