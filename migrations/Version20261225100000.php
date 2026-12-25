<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the owner of the gallery images.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX GalleryImageOwnerIdx');
        $this->addSql('ALTER TABLE gallery_image DROP owner_id');
    }

    /**
     * La colonne revient vide : les propriétaires effacés ne se retrouvent pas.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE gallery_image ADD owner_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX GalleryImageOwnerIdx ON gallery_image (owner_id)');
    }
}
