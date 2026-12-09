<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208141640 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Move each profile view counter to its user without losing recorded views.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD profile_view_day VARCHAR(10) DEFAULT NULL, ADD daily_profile_views INT DEFAULT 0 NOT NULL');
        $this->addSql('UPDATE user u JOIN profile_view_counter counter ON counter.user_id = u.id
            SET u.profile_view_day = counter.profile_view_day, u.daily_profile_views = counter.daily_profile_views');
        $this->addSql('DROP TABLE profile_view_counter');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE profile_view_counter (profile_view_day VARCHAR(10) DEFAULT NULL, daily_profile_views INT DEFAULT 0 NOT NULL, user_id INT NOT NULL, PRIMARY KEY (user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE profile_view_counter ADD CONSTRAINT FK_5FD7C0FFA76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('INSERT INTO profile_view_counter (user_id, profile_view_day, daily_profile_views)
            SELECT id, profile_view_day, daily_profile_views FROM user
            WHERE profile_view_day IS NOT NULL OR daily_profile_views <> 0');
        $this->addSql('ALTER TABLE user DROP profile_view_day, DROP daily_profile_views');
    }
}
