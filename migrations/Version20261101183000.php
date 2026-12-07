<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261101183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track which participant has seen each profile in a match.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_matches ADD seen_by_user_one TINYINT(1) NOT NULL DEFAULT 0, ADD seen_by_user_two TINYINT(1) NOT NULL DEFAULT 0');
        $this->addSql('UPDATE user_matches SET seen_by_user_one = 1');
        $this->addSql('UPDATE user_matches SET seen_by_user_two = 1 WHERE user_two_liked = 1');
        $this->addSql('ALTER TABLE user_matches ALTER seen_by_user_one DROP DEFAULT, ALTER seen_by_user_two DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_matches DROP seen_by_user_one, DROP seen_by_user_two');
    }
}
