<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250101161038 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE subscription_invoice ADD subscription_id BINARY(16) DEFAULT NULL COMMENT \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE subscription_invoice ADD CONSTRAINT FK_E370F7DF9A1887DC FOREIGN KEY (subscription_id) REFERENCES subscriptions (id)');
        $this->addSql('CREATE INDEX IDX_E370F7DF9A1887DC ON subscription_invoice (subscription_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE subscription_invoice DROP FOREIGN KEY FK_E370F7DF9A1887DC');
        $this->addSql('DROP INDEX IDX_E370F7DF9A1887DC ON subscription_invoice');
        $this->addSql('ALTER TABLE subscription_invoice DROP subscription_id');
    }
}
