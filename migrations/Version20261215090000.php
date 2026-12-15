<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the member table, provisioned from identity facts, rename the inbox to processed_event and widen its event id.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE member (user_account_id UUID NOT NULL, username VARCHAR(100) DEFAULT NULL, username_as_of TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, status VARCHAR(16) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (user_account_id))');
        // L'inbox sert aussi aux evenements d'integration : `processed_domain_event` ne decrivait
        // plus que la moitie de son role. Renommee, ses lignes restent.
        $this->addSql('ALTER TABLE processed_domain_event RENAME TO processed_event');
        $this->addSql('ALTER INDEX processed_domain_event_pkey RENAME TO processed_event_pkey');
        // L'inbox recoit desormais des `eventId` frappes par un autre service : le contrat n'en fixe
        // pas le format (32 hexadecimaux chez identity aujourd'hui, un UUID en ferait 36).
        $this->addSql('ALTER TABLE processed_event ALTER event_id TYPE VARCHAR(64)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE processed_event ALTER event_id TYPE VARCHAR(32)');
        $this->addSql('ALTER INDEX processed_event_pkey RENAME TO processed_domain_event_pkey');
        $this->addSql('ALTER TABLE processed_event RENAME TO processed_domain_event');
        $this->addSql('DROP TABLE member');
    }
}
