<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the gallery_category and gallery_image tables.';
    }

    public function up(Schema $schema): void
    {
        // `image_count` est tenu par incréments SQL à chaque écriture d'image : la contrainte arrête
        // un décrément en trop au lieu de laisser le compteur dériver. Doctrine ne décrit pas les
        // CHECK, elle n'existe donc qu'ici.
        $this->addSql('CREATE TABLE gallery_category (id UUID NOT NULL, parent_id UUID DEFAULT NULL, title VARCHAR(100) NOT NULL, slug VARCHAR(128) NOT NULL, description TEXT DEFAULT NULL, image_count INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id), CONSTRAINT gallery_category_image_count_check CHECK (image_count >= 0))');
        $this->addSql('CREATE INDEX GalleryCategoryParentIdx ON gallery_category (parent_id)');
        $this->addSql('CREATE UNIQUE INDEX GalleryCategoryTitleUniq ON gallery_category (title)');
        $this->addSql('CREATE UNIQUE INDEX GalleryCategorySlugUniq ON gallery_category (slug)');
        $this->addSql('CREATE TABLE gallery_image (id UUID NOT NULL, category_id UUID NOT NULL, owner_id UUID DEFAULT NULL, image_name VARCHAR(255) NOT NULL, width INT NOT NULL, height INT NOT NULL, weight INT NOT NULL, view_count INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX GalleryImageCategoryIdx ON gallery_image (category_id)');
        $this->addSql('CREATE INDEX GalleryImageOwnerIdx ON gallery_image (owner_id)');
        // RESTRICT, pas CASCADE : une catégorie qui contient encore une sous-catégorie ou une image
        // ne disparaît pas, même si l'application se trompait.
        $this->addSql('ALTER TABLE gallery_category ADD CONSTRAINT FK_GALLERY_CATEGORY_PARENT FOREIGN KEY (parent_id) REFERENCES gallery_category (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE gallery_image ADD CONSTRAINT FK_GALLERY_IMAGE_CATEGORY FOREIGN KEY (category_id) REFERENCES gallery_category (id) ON DELETE RESTRICT NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE gallery_image');
        $this->addSql('DROP TABLE gallery_category');
    }
}
