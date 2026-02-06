<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240708152159 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE alert_condition (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, `condition` VARCHAR(255) NOT NULL, threshold DOUBLE PRECISION NOT NULL, enabled TINYINT(1) DEFAULT 1 NOT NULL, INDEX IDX_CA89597A76ED395 (user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE alert_condition_sensor (alert_condition_id INT NOT NULL, sensor_id INT NOT NULL, INDEX IDX_28F0549E4A263ECC (alert_condition_id), INDEX IDX_28F0549EA247991F (sensor_id), PRIMARY KEY(alert_condition_id, sensor_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE alert_condition ADD CONSTRAINT FK_CA89597A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE alert_condition_sensor ADD CONSTRAINT FK_28F0549E4A263ECC FOREIGN KEY (alert_condition_id) REFERENCES alert_condition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE alert_condition_sensor ADD CONSTRAINT FK_28F0549EA247991F FOREIGN KEY (sensor_id) REFERENCES sensor (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sensor_alert_condition DROP FOREIGN KEY FK_45ED9FAEA76ED395');
        $this->addSql('ALTER TABLE sensor_alert_condition_sensor DROP FOREIGN KEY FK_C29F57F79DC5BD0F');
        $this->addSql('ALTER TABLE sensor_alert_condition_sensor DROP FOREIGN KEY FK_C29F57F7A247991F');
        $this->addSql('DROP TABLE sensor_alert_condition');
        $this->addSql('DROP TABLE sensor_alert_condition_sensor');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE sensor_alert_condition (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, `condition` VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, threshold DOUBLE PRECISION NOT NULL, enabled TINYINT(1) DEFAULT 1 NOT NULL, INDEX IDX_45ED9FAEA76ED395 (user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE sensor_alert_condition_sensor (sensor_alert_condition_id INT NOT NULL, sensor_id INT NOT NULL, INDEX IDX_C29F57F7A247991F (sensor_id), INDEX IDX_C29F57F79DC5BD0F (sensor_alert_condition_id), PRIMARY KEY(sensor_alert_condition_id, sensor_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('ALTER TABLE sensor_alert_condition ADD CONSTRAINT FK_45ED9FAEA76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE sensor_alert_condition_sensor ADD CONSTRAINT FK_C29F57F79DC5BD0F FOREIGN KEY (sensor_alert_condition_id) REFERENCES sensor_alert_condition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sensor_alert_condition_sensor ADD CONSTRAINT FK_C29F57F7A247991F FOREIGN KEY (sensor_id) REFERENCES sensor (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE alert_condition DROP FOREIGN KEY FK_CA89597A76ED395');
        $this->addSql('ALTER TABLE alert_condition_sensor DROP FOREIGN KEY FK_28F0549E4A263ECC');
        $this->addSql('ALTER TABLE alert_condition_sensor DROP FOREIGN KEY FK_28F0549EA247991F');
        $this->addSql('DROP TABLE alert_condition');
        $this->addSql('DROP TABLE alert_condition_sensor');
    }
}
