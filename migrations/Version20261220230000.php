<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the contact table.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE contact (id UUID NOT NULL, requester_id UUID NOT NULL, recipient_id UUID NOT NULL, status VARCHAR(16) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id), CONSTRAINT contact_status_check CHECK (status IN ('asked', 'accepted', 'ignored')), CONSTRAINT contact_not_self_check CHECK (requester_id <> recipient_id))");
        $this->addSql('CREATE INDEX ContactRequesterIdx ON contact (requester_id, created_at)');
        $this->addSql('CREATE INDEX ContactRecipientIdx ON contact (recipient_id, created_at)');
        // Une seule demande entre deux membres, quel qu'en soit le sens. Doctrine ne sait pas décrire
        // un index sur expression, ni les CHECK : ils n'existent qu'ici (`ContactEntity`).
        $this->addSql('CREATE UNIQUE INDEX ContactPairUniq ON contact (LEAST(requester_id, recipient_id), GREATEST(requester_id, recipient_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE contact');
    }
}
