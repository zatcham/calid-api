<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260205170940 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add firmware rollout fields, firmware releases, calibration, retention policy, alert DSL column';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE device ADD target_firmware_version VARCHAR(32) DEFAULT NULL, ADD ota_status VARCHAR(32) DEFAULT NULL, ADD ota_progress SMALLINT DEFAULT NULL');
        $this->addSql('CREATE TABLE firmware_release (id INT AUTO_INCREMENT NOT NULL, version VARCHAR(64) NOT NULL, file_path VARCHAR(255) NOT NULL, checksum VARCHAR(64) NOT NULL, is_stable TINYINT(1) DEFAULT 0 NOT NULL, metadata JSON DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_1250E2C8B7F96542 (version), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE sensor_calibration (id INT AUTO_INCREMENT NOT NULL, sensor_id INT DEFAULT NULL, coefficients JSON NOT NULL, applied_data_type VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_15FE26ECE1A7E7C (sensor_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE sensor_calibration ADD CONSTRAINT FK_15FE26ECE1A7E7C FOREIGN KEY (sensor_id) REFERENCES sensor (id)');
        $this->addSql('CREATE TABLE retention_policy (id INT AUTO_INCREMENT NOT NULL, data_type VARCHAR(64) NOT NULL, retention_days INT NOT NULL, aggregation_interval VARCHAR(32) DEFAULT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE alert_condition ADD dsl_expression LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE device DROP target_firmware_version, DROP ota_status, DROP ota_progress');
        $this->addSql('DROP TABLE firmware_release');
        $this->addSql('DROP TABLE sensor_calibration');
        $this->addSql('DROP TABLE retention_policy');
        $this->addSql('ALTER TABLE alert_condition DROP dsl_expression');
    }
}
