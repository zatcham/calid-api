<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260206151829 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE audit_log (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, entity_class VARCHAR(255) NOT NULL, entity_id VARCHAR(64) NOT NULL, event_type VARCHAR(50) NOT NULL, changes JSON DEFAULT NULL, metadata JSON DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_F6E1C0F5A76ED395 (user_id), INDEX idx_audit_entity_class (entity_class), INDEX idx_audit_entity_id (entity_id), INDEX idx_audit_event_type (event_type), INDEX idx_audit_created_at (created_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE device_group (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, name VARCHAR(100) NOT NULL, description LONGTEXT DEFAULT NULL, location VARCHAR(100) DEFAULT NULL, color VARCHAR(7) DEFAULT NULL, icon VARCHAR(50) DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_AB45A4A2A76ED395 (user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE device_group_devices (device_group_id INT NOT NULL, device_id INT NOT NULL, INDEX IDX_66A18D3370608067 (device_group_id), INDEX IDX_66A18D3394A4C7D4 (device_id), PRIMARY KEY(device_group_id, device_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE audit_log ADD CONSTRAINT FK_F6E1C0F5A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE device_group ADD CONSTRAINT FK_AB45A4A2A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE device_group_devices ADD CONSTRAINT FK_66A18D3370608067 FOREIGN KEY (device_group_id) REFERENCES device_group (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE device_group_devices ADD CONSTRAINT FK_66A18D3394A4C7D4 FOREIGN KEY (device_id) REFERENCES device (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sensor_alert ADD acknowledged TINYINT(1) DEFAULT 0 NOT NULL, ADD acknowledged_at DATETIME DEFAULT NULL, ADD severity VARCHAR(50) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_sensor_alert_created_at ON sensor_alert (created_at)');
        $this->addSql('CREATE INDEX idx_sensor_alert_acknowledged ON sensor_alert (acknowledged)');
        $this->addSql('DROP INDEX IDX_75EA56E0FB7336F0 ON messenger_messages');
        $this->addSql('DROP INDEX IDX_75EA56E0E3BD61CE ON messenger_messages');
        $this->addSql('DROP INDEX IDX_75EA56E016BA31DB ON messenger_messages');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages (queue_name, available_at, delivered_at, id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE audit_log DROP FOREIGN KEY FK_F6E1C0F5A76ED395');
        $this->addSql('ALTER TABLE device_group DROP FOREIGN KEY FK_AB45A4A2A76ED395');
        $this->addSql('ALTER TABLE device_group_devices DROP FOREIGN KEY FK_66A18D3370608067');
        $this->addSql('ALTER TABLE device_group_devices DROP FOREIGN KEY FK_66A18D3394A4C7D4');
        $this->addSql('DROP TABLE audit_log');
        $this->addSql('DROP TABLE device_group');
        $this->addSql('DROP TABLE device_group_devices');
        $this->addSql('DROP INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0 ON messenger_messages (queue_name)');
        $this->addSql('CREATE INDEX IDX_75EA56E0E3BD61CE ON messenger_messages (available_at)');
        $this->addSql('CREATE INDEX IDX_75EA56E016BA31DB ON messenger_messages (delivered_at)');
        $this->addSql('DROP INDEX idx_sensor_alert_created_at ON sensor_alert');
        $this->addSql('DROP INDEX idx_sensor_alert_acknowledged ON sensor_alert');
        $this->addSql('ALTER TABLE sensor_alert DROP acknowledged, DROP acknowledged_at, DROP severity');
    }
}
