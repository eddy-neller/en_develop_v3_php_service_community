<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the userbar of a member.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member ADD userbar_name VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member DROP userbar_name');
    }
}
