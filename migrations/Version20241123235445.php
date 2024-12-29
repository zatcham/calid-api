<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20241123235445 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE subscription_discount (id INT AUTO_INCREMENT NOT NULL, created_by_id INT NOT NULL, code VARCHAR(20) NOT NULL, type VARCHAR(20) NOT NULL, value NUMERIC(10, 2) NOT NULL, description VARCHAR(255) DEFAULT NULL, valid_from DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', valid_until DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', max_usages INT DEFAULT NULL, applicable_plans JSON NOT NULL, duration_months INT DEFAULT NULL, is_active TINYINT(1) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_864EEB2277153098 (code), INDEX IDX_864EEB22B03A8386 (created_by_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE subscription_discount_usage (id INT AUTO_INCREMENT NOT NULL, discount_id INT NOT NULL, user_id INT NOT NULL, subscription_id BINARY(16) NOT NULL COMMENT \'(DC2Type:uuid)\', used_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', ip_address VARCHAR(45) NOT NULL, user_agent VARCHAR(255) DEFAULT NULL, metadata JSON NOT NULL, discount_amount NUMERIC(10, 2) NOT NULL, original_amount NUMERIC(10, 2) NOT NULL, applied_rules JSON DEFAULT NULL, notes VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_D1C0A8234C7C611F (discount_id), INDEX IDX_D1C0A823A76ED395 (user_id), INDEX IDX_D1C0A8239A1887DC (subscription_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE subscription_discount ADD CONSTRAINT FK_864EEB22B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE subscription_discount_usage ADD CONSTRAINT FK_D1C0A8234C7C611F FOREIGN KEY (discount_id) REFERENCES subscription_discount (id)');
        $this->addSql('ALTER TABLE subscription_discount_usage ADD CONSTRAINT FK_D1C0A823A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE subscription_discount_usage ADD CONSTRAINT FK_D1C0A8239A1887DC FOREIGN KEY (subscription_id) REFERENCES subscriptions (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE subscription_discount DROP FOREIGN KEY FK_864EEB22B03A8386');
        $this->addSql('ALTER TABLE subscription_discount_usage DROP FOREIGN KEY FK_D1C0A8234C7C611F');
        $this->addSql('ALTER TABLE subscription_discount_usage DROP FOREIGN KEY FK_D1C0A823A76ED395');
        $this->addSql('ALTER TABLE subscription_discount_usage DROP FOREIGN KEY FK_D1C0A8239A1887DC');
        $this->addSql('DROP TABLE subscription_discount');
        $this->addSql('DROP TABLE subscription_discount_usage');
    }
}
