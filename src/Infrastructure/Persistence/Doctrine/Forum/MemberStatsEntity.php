<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\UuidInterface;

/**
 * Nombre de messages qu'un membre a écrits dans le forum : l'ancien `User.nbForumMessage` de l'API
 * en_develop_v2. Une ligne par auteur, créée à son premier message.
 *
 * **Jamais écrite par l'ORM** : `DoctrineTopicRepository` et `DoctrinePostRepository` la tiennent en
 * SQL (`INSERT … ON CONFLICT DO UPDATE`), dans la transaction de chaque message ajouté ou supprimé.
 * Cartographiée pour que le schéma la connaisse et que le répertoire des auteurs la lise.
 */
#[ORM\Table(name: 'forum_member_stats')]
#[ORM\Entity(readOnly: true)]
class MemberStatsEntity
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    // @phpstan-ignore property.onlyRead (Doctrine hydrates it from the row the repositories insert in SQL)
    private UuidInterface $userAccountId;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $postCount = 0;

    public function getUserAccountId(): UuidInterface
    {
        return $this->userAccountId;
    }

    public function getPostCount(): int
    {
        return $this->postCount;
    }
}
