<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Device and DevicePin tables for M2M communication.
 */
final class Version20260204210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add device and device_pin tables for M2M device management';
    }

    public function up(Schema $schema): void
    {
        // Device table
        $this->addSql('CREATE TABLE device (
            id INT AUTO_INCREMENT NOT NULL,
            user_id INT NOT NULL,
            name VARCHAR(255) NOT NULL,
            hardware_id VARCHAR(64) NOT NULL,
            device_type VARCHAR(32) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT \'offline\',
            firmware_version VARCHAR(32) DEFAULT NULL,
            api_key VARCHAR(128) NOT NULL,
            mqtt_client_id VARCHAR(64) NOT NULL,
            reporting_interval INT NOT NULL DEFAULT 60,
            ip_address VARCHAR(45) DEFAULT NULL,
            wifi_ssid VARCHAR(64) DEFAULT NULL,
            wifi_rssi SMALLINT DEFAULT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            last_seen_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            provisioned_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            config JSON DEFAULT NULL,
            UNIQUE INDEX UNIQ_92FB68E1FFA0C183 (hardware_id),
            UNIQUE INDEX UNIQ_92FB68E16DDEA6A6 (mqtt_client_id),
            INDEX idx_device_hardware_id (hardware_id),
            INDEX IDX_92FB68E1A76ED395 (user_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('ALTER TABLE device ADD CONSTRAINT FK_92FB68E1A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');

        // DevicePin table
        $this->addSql('CREATE TABLE device_pin (
            id INT AUTO_INCREMENT NOT NULL,
            device_id INT NOT NULL,
            sensor_id INT DEFAULT NULL,
            pin_identifier VARCHAR(16) NOT NULL,
            label VARCHAR(64) DEFAULT NULL,
            sensor_type VARCHAR(32) DEFAULT NULL,
            pin_role VARCHAR(32) DEFAULT NULL,
            mode VARCHAR(16) NOT NULL DEFAULT \'input\',
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            capabilities JSON DEFAULT NULL,
            config JSON DEFAULT NULL,
            data_types JSON DEFAULT NULL,
            last_value DOUBLE PRECISION DEFAULT NULL,
            last_read_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX unique_device_pin (device_id, pin_identifier),
            INDEX IDX_A6D4E4A94A7C4681 (device_id),
            INDEX IDX_A6D4E4A9A247991F (sensor_id),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('ALTER TABLE device_pin ADD CONSTRAINT FK_A6D4E4A94A7C4681 FOREIGN KEY (device_id) REFERENCES device (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE device_pin ADD CONSTRAINT FK_A6D4E4A9A247991F FOREIGN KEY (sensor_id) REFERENCES sensor (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE device_pin DROP FOREIGN KEY FK_A6D4E4A94A7C4681');
        $this->addSql('ALTER TABLE device_pin DROP FOREIGN KEY FK_A6D4E4A9A247991F');
        $this->addSql('DROP TABLE device_pin');
        $this->addSql('ALTER TABLE device DROP FOREIGN KEY FK_92FB68E1A76ED395');
        $this->addSql('DROP TABLE device');
    }
}
