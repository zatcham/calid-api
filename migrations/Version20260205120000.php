<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Event store table for event sourcing and audit trail.
 */
final class Version20260205120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add event_store table for event bus persistence';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE event_store (
            id VARCHAR(36) NOT NULL,
            event_name VARCHAR(255) NOT NULL,
            payload JSON NOT NULL,
            occurred_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            processed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            error TEXT DEFAULT NULL,
            retry_count INT NOT NULL DEFAULT 0,
            aggregate_id VARCHAR(255) DEFAULT NULL,
            version INT NOT NULL DEFAULT 1,
            INDEX idx_event_name_occurred (event_name, occurred_at),
            INDEX idx_aggregate_id (aggregate_id),
            INDEX idx_processed_at (processed_at),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE event_store');
    }
}
