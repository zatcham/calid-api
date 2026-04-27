<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260209150352 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE api_request_log (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, method VARCHAR(10) NOT NULL, endpoint VARCHAR(500) NOT NULL, status_code SMALLINT NOT NULL, ip_address VARCHAR(45) DEFAULT NULL, user_agent VARCHAR(500) DEFAULT NULL, response_time_ms INT NOT NULL, request_size INT DEFAULT NULL, response_size INT DEFAULT NULL, request_id VARCHAR(36) DEFAULT NULL, metadata JSON DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_api_request_log_created_at (created_at), INDEX idx_api_request_log_user_id (user_id), INDEX idx_api_request_log_endpoint (endpoint), INDEX idx_api_request_log_status_code (status_code), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE api_request_log ADD CONSTRAINT FK_2862A307A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE user ADD deleted_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', ADD deleted_by VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE api_request_log DROP FOREIGN KEY FK_2862A307A76ED395');
        $this->addSql('DROP TABLE api_request_log');
        $this->addSql('ALTER TABLE user DROP deleted_at, DROP deleted_by');
    }
}
