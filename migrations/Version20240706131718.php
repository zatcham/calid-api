<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20240706131718 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE login_attempt ADD refresh_token_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE login_attempt ADD CONSTRAINT FK_8C11C1BF765F60E FOREIGN KEY (refresh_token_id) REFERENCES refresh_tokens (id)');
        $this->addSql('CREATE INDEX IDX_8C11C1BF765F60E ON login_attempt (refresh_token_id)');
        $this->addSql('ALTER TABLE user DROP plan');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE login_attempt DROP FOREIGN KEY FK_8C11C1BF765F60E');
        $this->addSql('DROP INDEX IDX_8C11C1BF765F60E ON login_attempt');
        $this->addSql('ALTER TABLE login_attempt DROP refresh_token_id');
        $this->addSql('ALTER TABLE user ADD plan VARCHAR(50) DEFAULT NULL');
    }
}
