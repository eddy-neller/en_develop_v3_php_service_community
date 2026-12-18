<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the survey_question and survey_answer tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE survey_question (id UUID NOT NULL, title VARCHAR(100) NOT NULL, slug VARCHAR(128) NOT NULL, published BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX SurveyQuestionPublishedIdx ON survey_question (published)');
        $this->addSql('CREATE UNIQUE INDEX SurveyQuestionTitleUniq ON survey_question (title)');
        $this->addSql('CREATE UNIQUE INDEX SurveyQuestionSlugUniq ON survey_question (slug)');
        $this->addSql('CREATE TABLE survey_answer (id UUID NOT NULL, question_id UUID NOT NULL, title VARCHAR(100) NOT NULL, position SMALLINT NOT NULL, vote_count INT DEFAULT 0 NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX SurveyAnswerQuestionIdx ON survey_answer (question_id)');
        $this->addSql('ALTER TABLE survey_answer ADD CONSTRAINT FK_F2D382491E27F6BF FOREIGN KEY (question_id) REFERENCES survey_question (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE survey_answer');
        $this->addSql('DROP TABLE survey_question');
    }
}
