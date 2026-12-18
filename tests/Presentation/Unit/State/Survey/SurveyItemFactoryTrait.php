<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Unit\State\Survey;

use App\Application\Survey\ReadModel\AnswerItem;
use App\Application\Survey\ReadModel\QuestionItem;
use App\Presentation\Survey\Presenter\SurveyResourcePresenter;
use App\Presentation\Survey\Security\SurveyReader;
use DateTimeImmutable;
use Symfony\Bundle\SecurityBundle\Security;

trait SurveyItemFactoryTrait
{
    private const string QUESTION_ID = '550e8400-e29b-41d4-a716-446655440000';

    private const string ANSWER_A = '550e8400-e29b-41d4-a716-4466554400a1';

    private const string ANSWER_B = '550e8400-e29b-41d4-a716-4466554400b2';

    private function createQuestionItem(bool $published = true): QuestionItem
    {
        return new QuestionItem(
            id: self::QUESTION_ID,
            title: 'Votre langage préféré ?',
            slug: 'votre-langage-prefere',
            published: $published,
            voteCount: 7,
            answers: [
                new AnswerItem(self::ANSWER_A, 'PHP', 0, 3),
                new AnswerItem(self::ANSWER_B, 'Python', 1, 4),
            ],
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-02 10:00:00'),
        );
    }

    private function reader(bool $isAdministrator = false): SurveyReader
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn($isAdministrator);

        return new SurveyReader($security);
    }

    private function presenter(bool $isAdministrator = false): SurveyResourcePresenter
    {
        return new SurveyResourcePresenter($this->reader($isAdministrator));
    }
}
