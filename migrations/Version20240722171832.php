<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240722171832 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE sensor_alert ADD alert_condition_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE sensor_alert ADD CONSTRAINT FK_51B91C294A263ECC FOREIGN KEY (alert_condition_id) REFERENCES alert_condition (id)');
        $this->addSql('CREATE INDEX IDX_51B91C294A263ECC ON sensor_alert (alert_condition_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE sensor_alert DROP FOREIGN KEY FK_51B91C294A263ECC');
        $this->addSql('DROP INDEX IDX_51B91C294A263ECC ON sensor_alert');
        $this->addSql('ALTER TABLE sensor_alert DROP alert_condition_id');
    }
}
