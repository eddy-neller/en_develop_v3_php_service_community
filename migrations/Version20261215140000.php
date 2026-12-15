<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the public profile of a member.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE member ADD profile JSONB DEFAULT '{}' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member DROP profile');
    }
}
