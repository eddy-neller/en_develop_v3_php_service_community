<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225100100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the owner of the jukebox songs.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX JukeboxSongOwnerIdx');
        $this->addSql('ALTER TABLE jukebox_song DROP owner_id');
    }

    /**
     * La colonne revient vide : les propriétaires effacés ne se retrouvent pas.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE jukebox_song ADD owner_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX JukeboxSongOwnerIdx ON jukebox_song (owner_id)');
    }
}
