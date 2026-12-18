<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the jukebox_category and jukebox_song tables.';
    }

    public function up(Schema $schema): void
    {
        // `song_count` est tenu par incréments SQL à chaque écriture de morceau : la contrainte arrête
        // un décrément en trop au lieu de laisser le compteur dériver. Doctrine ne décrit pas les
        // CHECK, elle n'existe donc qu'ici.
        $this->addSql('CREATE TABLE jukebox_category (id UUID NOT NULL, parent_id UUID DEFAULT NULL, title VARCHAR(100) NOT NULL, slug VARCHAR(128) NOT NULL, description TEXT DEFAULT NULL, song_count INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id), CONSTRAINT jukebox_category_song_count_check CHECK (song_count >= 0))');
        $this->addSql('CREATE INDEX JukeboxCategoryParentIdx ON jukebox_category (parent_id)');
        $this->addSql('CREATE UNIQUE INDEX JukeboxCategoryTitleUniq ON jukebox_category (title)');
        $this->addSql('CREATE UNIQUE INDEX JukeboxCategorySlugUniq ON jukebox_category (slug)');
        $this->addSql('CREATE TABLE jukebox_song (id UUID NOT NULL, category_id UUID NOT NULL, owner_id UUID DEFAULT NULL, title VARCHAR(255) NOT NULL, file_name VARCHAR(255) NOT NULL, ms_duration INT NOT NULL, weight INT NOT NULL, listen_count INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX JukeboxSongCategoryIdx ON jukebox_song (category_id)');
        $this->addSql('CREATE INDEX JukeboxSongOwnerIdx ON jukebox_song (owner_id)');
        // RESTRICT, pas CASCADE : une catégorie qui contient encore une sous-catégorie ou un morceau
        // ne disparaît pas, même si l'application se trompait.
        $this->addSql('ALTER TABLE jukebox_category ADD CONSTRAINT FK_JUKEBOX_CATEGORY_PARENT FOREIGN KEY (parent_id) REFERENCES jukebox_category (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE jukebox_song ADD CONSTRAINT FK_JUKEBOX_SONG_CATEGORY FOREIGN KEY (category_id) REFERENCES jukebox_category (id) ON DELETE RESTRICT NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE jukebox_song');
        $this->addSql('DROP TABLE jukebox_category');
    }
}
