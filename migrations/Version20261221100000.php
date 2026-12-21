<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the mailbox_message and mailbox_received_message tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mailbox_message (id UUID NOT NULL, sender_id UUID DEFAULT NULL, subject VARCHAR(80) NOT NULL, body TEXT NOT NULL, recipient_ids JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX MailboxMessageSenderIdx ON mailbox_message (sender_id, created_at)');
        // Doctrine ne sait pas décrire les CHECK : celui-ci n'existe qu'ici (`ReceivedMessageEntity`).
        $this->addSql("CREATE TABLE mailbox_received_message (id UUID NOT NULL, message_id UUID NOT NULL, recipient_id UUID NOT NULL, state VARCHAR(16) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id), CONSTRAINT mailbox_received_message_state_check CHECK (state IN ('unread', 'read', 'archived', 'deleted')))");
        $this->addSql('CREATE INDEX MailboxReceivedRecipientIdx ON mailbox_received_message (recipient_id, created_at)');
        $this->addSql('CREATE INDEX MailboxReceivedRecipientStateIdx ON mailbox_received_message (recipient_id, state)');
        $this->addSql('CREATE INDEX IDX_2B16E7D537A1329 ON mailbox_received_message (message_id)');
        $this->addSql('CREATE UNIQUE INDEX MailboxReceivedMessageUniq ON mailbox_received_message (message_id, recipient_id)');
        $this->addSql('ALTER TABLE mailbox_received_message ADD CONSTRAINT FK_MAILBOX_RECEIVED_MESSAGE FOREIGN KEY (message_id) REFERENCES mailbox_message (id) ON DELETE RESTRICT NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mailbox_received_message');
        $this->addSql('DROP TABLE mailbox_message');
    }
}
