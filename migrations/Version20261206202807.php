<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206202807 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the dating application schema before subscriptions move to their own table.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            $schema->hasTable('user') || $schema->hasTable('photo') || $schema->hasTable('user_matches'),
            'This baseline requires an empty application schema or an existing record for version 20261206202807.',
        );

        $this->addSql('CREATE TABLE photo (id INT AUTO_INCREMENT NOT NULL, path VARCHAR(255) NOT NULL, user_id INT NOT NULL, INDEX IDX_14B78418A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user (id INT AUTO_INCREMENT NOT NULL, username VARCHAR(180) NOT NULL, description TEXT NOT NULL, serious_relationship TINYINT NOT NULL, birthdate DATE NOT NULL, gender TINYTEXT NOT NULL, preferences JSON NOT NULL, age_preference VARCHAR(5) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, subscription VARCHAR(7) DEFAULT \'free\' NOT NULL, profile_view_day VARCHAR(10) DEFAULT NULL, daily_profile_views INT DEFAULT 0 NOT NULL, UNIQUE INDEX UNIQ_IDENTIFIER_USERNAME (username), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user_matches (id INT AUTO_INCREMENT NOT NULL, user_one_liked TINYINT NOT NULL, user_two_liked TINYINT NOT NULL, seen_by_user_one TINYINT NOT NULL, seen_by_user_two TINYINT NOT NULL, status TINYINT NOT NULL, user_one_id INT NOT NULL, user_two_id INT NOT NULL, INDEX IDX_5E2B0BB09EC8D52E (user_one_id), INDEX IDX_5E2B0BB0F59432E1 (user_two_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE photo ADD CONSTRAINT FK_14B78418A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE user_matches ADD CONSTRAINT FK_5E2B0BB09EC8D52E FOREIGN KEY (user_one_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_matches ADD CONSTRAINT FK_5E2B0BB0F59432E1 FOREIGN KEY (user_two_id) REFERENCES user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('This baseline shares its version with an earlier production schema.');
    }
}
