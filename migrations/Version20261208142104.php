<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208142104 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the daily profile quota only in cache.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP profile_view_day, DROP daily_profile_views');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD profile_view_day VARCHAR(10) DEFAULT NULL, ADD daily_profile_views INT DEFAULT 0 NOT NULL');
    }
}
