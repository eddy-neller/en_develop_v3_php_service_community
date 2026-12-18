<?php

declare(strict_types=1);

namespace App\Domain\Survey\Event;

use App\Domain\SharedKernel\Event\DomainEventInterface;
use App\Domain\Survey\ValueObject\QuestionId;

/**
 * Fait métier survenu sur une question de sondage.
 *
 * Un consommateur qui réagit à tout le contexte se type sur ce marqueur au lieu d'énumérer les
 * événements : un événement ajouté plus tard ne peut pas être oublié.
 */
interface SurveyDomainEventInterface extends DomainEventInterface
{
    public function getQuestionId(): QuestionId;
}
