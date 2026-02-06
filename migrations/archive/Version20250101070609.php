<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250101070609 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE organisation (id INT AUTO_INCREMENT NOT NULL, billing_contact_id INT NOT NULL, name VARCHAR(255) NOT NULL, INDEX IDX_E6E132B46BC64ADB (billing_contact_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE subscription_invoice (id INT AUTO_INCREMENT NOT NULL, user_id INT DEFAULT NULL, organisation_id INT DEFAULT NULL, invoice_number VARCHAR(20) NOT NULL, amount DOUBLE PRECISION NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', currency VARCHAR(3) NOT NULL, pdf_path VARCHAR(255) DEFAULT NULL, UNIQUE INDEX UNIQ_E370F7DF2DA68207 (invoice_number), INDEX IDX_E370F7DFA76ED395 (user_id), INDEX IDX_E370F7DF9E6B1585 (organisation_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE organisation ADD CONSTRAINT FK_E6E132B46BC64ADB FOREIGN KEY (billing_contact_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE subscription_invoice ADD CONSTRAINT FK_E370F7DFA76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE subscription_invoice ADD CONSTRAINT FK_E370F7DF9E6B1585 FOREIGN KEY (organisation_id) REFERENCES organisation (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE organisation DROP FOREIGN KEY FK_E6E132B46BC64ADB');
        $this->addSql('ALTER TABLE subscription_invoice DROP FOREIGN KEY FK_E370F7DFA76ED395');
        $this->addSql('ALTER TABLE subscription_invoice DROP FOREIGN KEY FK_E370F7DF9E6B1585');
        $this->addSql('DROP TABLE organisation');
        $this->addSql('DROP TABLE subscription_invoice');
    }
}
