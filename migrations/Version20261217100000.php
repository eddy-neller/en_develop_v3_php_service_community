<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the partner table.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE partner (id UUID NOT NULL, owner_id UUID DEFAULT NULL, title VARCHAR(100) NOT NULL, slug VARCHAR(128) NOT NULL, url VARCHAR(100) NOT NULL, description JSONB NOT NULL, click_count INT DEFAULT 0 NOT NULL, published BOOLEAN DEFAULT false NOT NULL, image_name VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX PartnerOwnerIdx ON partner (owner_id)');
        $this->addSql('CREATE INDEX PartnerClickCountIdx ON partner (click_count)');
        $this->addSql('CREATE INDEX PartnerPublishedIdx ON partner (published)');
        $this->addSql('CREATE UNIQUE INDEX PartnerTitleUniq ON partner (title)');
        $this->addSql('CREATE UNIQUE INDEX PartnerSlugUniq ON partner (slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE partner');
    }
}
