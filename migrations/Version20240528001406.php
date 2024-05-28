<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240528001406 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE sensor_sensor_tags (sensor_id INT NOT NULL, sensor_tags_id INT NOT NULL, INDEX IDX_AA8D7514A247991F (sensor_id), INDEX IDX_AA8D75149062C8FE (sensor_tags_id), PRIMARY KEY(sensor_id, sensor_tags_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE sensor_tags (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, name VARCHAR(255) NOT NULL, unique_id VARCHAR(255) NOT NULL, INDEX IDX_42580589A76ED395 (user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE sensor_sensor_tags ADD CONSTRAINT FK_AA8D7514A247991F FOREIGN KEY (sensor_id) REFERENCES sensor (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sensor_sensor_tags ADD CONSTRAINT FK_AA8D75149062C8FE FOREIGN KEY (sensor_tags_id) REFERENCES sensor_tags (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sensor_tags ADD CONSTRAINT FK_42580589A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE sensor_sensor_tags DROP FOREIGN KEY FK_AA8D7514A247991F');
        $this->addSql('ALTER TABLE sensor_sensor_tags DROP FOREIGN KEY FK_AA8D75149062C8FE');
        $this->addSql('ALTER TABLE sensor_tags DROP FOREIGN KEY FK_42580589A76ED395');
        $this->addSql('DROP TABLE sensor_sensor_tags');
        $this->addSql('DROP TABLE sensor_tags');
    }
}
