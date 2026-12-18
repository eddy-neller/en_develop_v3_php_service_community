<?php

declare(strict_types=1);

namespace App\Domain\Survey\ValueObject;

/**
 * Une réponse telle que l'administrateur l'envoie quand il crée ou corrige une question : une
 * réponse **existante** de la question, désignée par son identifiant, ou une réponse **nouvelle**,
 * à qui le cas d'usage a déjà tiré un identifiant.
 *
 * La distinction ne se devine pas à l'identifiant : seul l'appelant sait s'il l'a reçu du client
 * ou tiré lui-même. C'est elle qui permet à `Question` de refuser une réponse qui n'est pas la
 * sienne plutôt que de l'adopter.
 */
final readonly class AnswerDraft
{
    private function __construct(
        private AnswerId $id,
        private AnswerTitle $title,
        private bool $existing,
    ) {
    }

    public static function existing(AnswerId $id, AnswerTitle $title): self
    {
        return new self($id, $title, true);
    }

    public static function fresh(AnswerId $id, AnswerTitle $title): self
    {
        return new self($id, $title, false);
    }

    public function getId(): AnswerId
    {
        return $this->id;
    }

    public function getTitle(): AnswerTitle
    {
        return $this->title;
    }

    public function isExisting(): bool
    {
        return $this->existing;
    }

    public function equals(self $other): bool
    {
        return $this->id->equals($other->id)
            && $this->title->equals($other->title)
            && $this->existing === $other->existing;
    }
}
