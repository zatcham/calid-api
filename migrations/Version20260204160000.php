<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260204160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add two_factor_audit_log table and address_line2 column';
    }

    public function up(Schema $schema): void
    {
        // Create two_factor_audit_log table
        $this->addSql('CREATE TABLE two_factor_audit_log (
            id INT AUTO_INCREMENT NOT NULL,
            user_id INT NOT NULL,
            event_type VARCHAR(50) NOT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent VARCHAR(500) DEFAULT NULL,
            metadata JSON DEFAULT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            INDEX idx_audit_user (user_id),
            INDEX idx_audit_event (event_type),
            INDEX idx_audit_created (created_at),
            PRIMARY KEY(id),
            CONSTRAINT FK_AUDIT_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        // Add address_line2 to user_address table if it doesn't exist
        $this->addSql('ALTER TABLE user_address ADD COLUMN IF NOT EXISTS address_line2 VARCHAR(255) DEFAULT NULL AFTER address_line');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE two_factor_audit_log');
        $this->addSql('ALTER TABLE user_address DROP COLUMN address_line2');
    }
}
