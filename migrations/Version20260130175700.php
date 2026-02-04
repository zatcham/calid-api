<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260130175700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add two-factor authentication tables and user field';
    }

    public function up(Schema $schema): void
    {
        // Add twoFactorEnabled to user table
        $this->addSql('ALTER TABLE user ADD two_factor_enabled TINYINT(1) DEFAULT 0 NOT NULL');

        // Create user_totp_secret table
        $this->addSql('CREATE TABLE user_totp_secret (
            id INT AUTO_INCREMENT NOT NULL,
            user_id INT NOT NULL,
            secret VARCHAR(255) NOT NULL,
            verified TINYINT(1) NOT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            verified_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX UNIQ_TOTP_USER (user_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_TOTP_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        // Create user_recovery_code table
        $this->addSql('CREATE TABLE user_recovery_code (
            id INT AUTO_INCREMENT NOT NULL,
            user_id INT NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            used TINYINT(1) NOT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            used_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            INDEX IDX_RECOVERY_USER (user_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_RECOVERY_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        // Create user_trusted_device table
        $this->addSql('CREATE TABLE user_trusted_device (
            id INT AUTO_INCREMENT NOT NULL,
            user_id INT NOT NULL,
            token_hash VARCHAR(64) NOT NULL,
            device_name VARCHAR(255) NOT NULL,
            user_agent VARCHAR(500) DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            expires_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            last_used_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            UNIQUE INDEX UNIQ_TRUSTED_TOKEN (token_hash),
            INDEX IDX_TRUSTED_USER (user_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_TRUSTED_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        // Create user_passkey table
        $this->addSql('CREATE TABLE user_passkey (
            id INT AUTO_INCREMENT NOT NULL,
            user_id INT NOT NULL,
            credential_id VARCHAR(255) NOT NULL,
            public_key_credential_source LONGTEXT NOT NULL,
            name VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            last_used_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            sign_count INT NOT NULL,
            aaguid VARCHAR(255) DEFAULT NULL,
            UNIQUE INDEX UNIQ_PASSKEY_CREDENTIAL (credential_id),
            INDEX IDX_PASSKEY_USER (user_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_PASSKEY_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');

        // Create two_factor_email_code table
        $this->addSql('CREATE TABLE two_factor_email_code (
            id INT AUTO_INCREMENT NOT NULL,
            user_id INT NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            expires_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\',
            used TINYINT(1) NOT NULL,
            INDEX IDX_EMAIL_CODE_USER (user_id),
            PRIMARY KEY(id),
            CONSTRAINT FK_EMAIL_CODE_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE two_factor_email_code');
        $this->addSql('DROP TABLE user_passkey');
        $this->addSql('DROP TABLE user_trusted_device');
        $this->addSql('DROP TABLE user_recovery_code');
        $this->addSql('DROP TABLE user_totp_secret');
        $this->addSql('ALTER TABLE user DROP two_factor_enabled');
    }
}
