<?php

declare(strict_types=1);

namespace App\Application\Forum\Port;

use App\Application\Forum\ReadModel\CategoryActivity;
use App\Application\Forum\ReadModel\LastPost;
use App\Domain\Forum\ValueObject\TopicId;

/**
 * L'activité qu'affichent les pages, sans appartenir à aucun agrégat : nombre de messages d'une
 * catégorie et dernier message, avec le titre de son sujet. Le repository les tient à jour à chaque
 * écriture ; ce Port ne fait que les lire, en une requête par page.
 */
interface ForumActivityReaderInterface
{
    /**
     * @return array<string, CategoryActivity> indexé par catégorie, toutes les catégories
     */
    public function categories(): array;

    /**
     * Un sujet sans dernier message (supprimé entre-temps) n'est pas dans le résultat.
     *
     * @param list<TopicId> $topicIds
     *
     * @return array<string, LastPost> indexé par sujet
     */
    public function lastPostsOfTopics(array $topicIds): array;
}
