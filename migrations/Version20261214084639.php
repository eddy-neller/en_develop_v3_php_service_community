<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214084639 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the portfolio site table.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE portfolio_site (id UUID NOT NULL, title VARCHAR(100) NOT NULL, slug VARCHAR(128) NOT NULL, url VARCHAR(200) NOT NULL, date DATE NOT NULL, role JSONB NOT NULL, technology VARCHAR(200) NOT NULL, description JSONB NOT NULL, click_count INT DEFAULT 0 NOT NULL, published BOOLEAN DEFAULT false NOT NULL, image_name VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX PortfolioSiteDateIdx ON portfolio_site (date)');
        $this->addSql('CREATE INDEX PortfolioSitePublishedIdx ON portfolio_site (published)');
        $this->addSql('CREATE UNIQUE INDEX PortfolioSiteTitleUniq ON portfolio_site (title)');
        $this->addSql('CREATE UNIQUE INDEX PortfolioSiteSlugUniq ON portfolio_site (slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE portfolio_site');
    }
}
