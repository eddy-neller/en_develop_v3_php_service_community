<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213124408 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the guestbook signature table.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE guestbook_signature (id UUID NOT NULL, author VARCHAR(40) NOT NULL, message TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX GuestbookSignatureCreatedAtIdx ON guestbook_signature (created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE guestbook_signature');
    }
}
