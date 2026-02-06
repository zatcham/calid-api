<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260206000500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add feature_flags and api_keys tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE feature_flags (
            id INT AUTO_INCREMENT NOT NULL,
            feature_key VARCHAR(100) NOT NULL,
            enabled TINYINT(1) NOT NULL,
            rollout INT NOT NULL,
            description VARCHAR(255) DEFAULT NULL,
            updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX uniq_feature_key (feature_key),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('CREATE TABLE api_keys (
            id INT AUTO_INCREMENT NOT NULL,
            user_id INT NOT NULL,
            `key` VARCHAR(64) NOT NULL,
            scopes JSON DEFAULT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            expires_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            last_used_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            usage_count INT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL,
            metadata JSON DEFAULT NULL,
            INDEX idx_api_key_user (user_id),
            UNIQUE INDEX UNIQ_API_KEYS_KEY (`key`),
            PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        $this->addSql('ALTER TABLE api_keys ADD CONSTRAINT FK_API_KEYS_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE api_keys DROP FOREIGN KEY FK_API_KEYS_USER');
        $this->addSql('DROP TABLE api_keys');
        $this->addSql('DROP TABLE feature_flags');
    }
}
