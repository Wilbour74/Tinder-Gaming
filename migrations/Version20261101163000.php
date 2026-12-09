<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261101163000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace the multiple age preferences with one selected age range.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE user ADD age_preference VARCHAR(5) NOT NULL DEFAULT '18-24'");
        $this->addSql("UPDATE user SET age_preference = JSON_UNQUOTE(JSON_EXTRACT(age_preferences, '$[0]')) WHERE JSON_LENGTH(age_preferences) > 0");
        $this->addSql('ALTER TABLE user DROP age_preferences');
        $this->addSql('ALTER TABLE user ALTER age_preference DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD age_preferences JSON DEFAULT NULL');
        $this->addSql('UPDATE user SET age_preferences = JSON_ARRAY(age_preference)');
        $this->addSql('ALTER TABLE user MODIFY age_preferences JSON NOT NULL');
        $this->addSql('ALTER TABLE user DROP age_preference');
    }
}
