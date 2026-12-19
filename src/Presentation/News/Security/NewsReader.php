<?php

declare(strict_types=1);

namespace App\Presentation\News\Security;

use App\Application\News\ReadModel\ArticleItem;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Qui lit ou écrit les actualités : un visiteur anonyme, un membre, un modérateur ou
 * l'administrateur.
 *
 * Les cas d'usage décident de ce qu'il **voit** (`Article::isVisibleTo()`) et de ce qu'il **peut**
 * (`Article::assertEditableBy()`, `Comment::assertEditableBy()`) ; il ne s'agit ici que de leur dire
 * qui il est, et de choisir les champs que le presenter lui montre.
 */
final readonly class NewsReader
{
    public function __construct(
        private Security $security,
    ) {
    }

    /**
     * Le `sub` du JWT, ou `null` pour un visiteur anonyme.
     */
    public function userAccountId(): ?string
    {
        return $this->security->getUser()?->getUserIdentifier();
    }

    public function isAdministrator(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }

    public function isModerator(): bool
    {
        return $this->security->isGranted('ROLE_MODERATEUR');
    }

    /**
     * L'auteur doit savoir si son article est encore en attente, et retrouver toutes ses traductions
     * pour le corriger ; les autres ne reçoivent que des articles publiés, qu'ils ne corrigent pas.
     */
    public function isEditorOf(ArticleItem $article): bool
    {
        return $this->isAdministrator()
            || (null !== $article->authorId && $article->authorId === $this->userAccountId());
    }
}
