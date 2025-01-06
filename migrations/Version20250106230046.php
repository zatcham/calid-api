<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250106230046 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE sensor_access (id INT AUTO_INCREMENT NOT NULL, sensor_id INT NOT NULL, user_id INT NOT NULL, organization_id INT DEFAULT NULL, granted_by_id INT NOT NULL, access_level VARCHAR(20) NOT NULL, granted_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_A8FE0544A247991F (sensor_id), INDEX IDX_A8FE0544A76ED395 (user_id), INDEX IDX_A8FE054432C8A3DE (organization_id), INDEX IDX_A8FE05443151C11F (granted_by_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE sensor_access ADD CONSTRAINT FK_A8FE0544A247991F FOREIGN KEY (sensor_id) REFERENCES sensor (id)');
        $this->addSql('ALTER TABLE sensor_access ADD CONSTRAINT FK_A8FE0544A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE sensor_access ADD CONSTRAINT FK_A8FE054432C8A3DE FOREIGN KEY (organization_id) REFERENCES organisation (id)');
        $this->addSql('ALTER TABLE sensor_access ADD CONSTRAINT FK_A8FE05443151C11F FOREIGN KEY (granted_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE sensor ADD is_public TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE sensor_access DROP FOREIGN KEY FK_A8FE0544A247991F');
        $this->addSql('ALTER TABLE sensor_access DROP FOREIGN KEY FK_A8FE0544A76ED395');
        $this->addSql('ALTER TABLE sensor_access DROP FOREIGN KEY FK_A8FE054432C8A3DE');
        $this->addSql('ALTER TABLE sensor_access DROP FOREIGN KEY FK_A8FE05443151C11F');
        $this->addSql('DROP TABLE sensor_access');
        $this->addSql('ALTER TABLE sensor DROP is_public');
    }
}
