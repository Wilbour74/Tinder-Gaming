<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208094418 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store each user’s selected passions.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_passion (passion VARCHAR(20) NOT NULL, user_id INT NOT NULL, INDEX IDX_22309355A76ED395 (user_id), PRIMARY KEY (user_id, passion)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE user_passion ADD CONSTRAINT FK_22309355A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_passion DROP FOREIGN KEY FK_22309355A76ED395');
        $this->addSql('DROP TABLE user_passion');
    }
}
