<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Forum;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le SQL des compteurs du forum, partagé par `DoctrineTopicRepository` et `DoctrinePostRepository`
 * (contrat interne à l'Infrastructure, pas un Port).
 *
 * Les pages affichent « 17 sujets, 240 messages, dernier message par Paul » : ces valeurs sont
 * **stockées**, et corrigées ici dans la transaction de chaque écriture, au lieu d'être recomptées
 * à chaque affichage. Trois règles les gardent justes :
 *
 * - **Incréments SQL** (`post_count = post_count + 1`), jamais une valeur relue dans un agrégat :
 *   deux écritures simultanées en comptent bien deux. Des `CHECK (… >= 0)` arrêtent un décrément de
 *   trop.
 * - **Dernier message recalculé**, toujours par la même question : « quel est le plus récent ? »
 *   (par date, puis par identifiant pour départager deux messages de la même seconde). Une seule
 *   règle pour l'ajout, la suppression et le déplacement, là où l'API en_develop_v2 avait une
 *   requête par cas.
 * - **Verrous de ligne, toujours dans le même ordre** : le sujet d'abord, puis ses catégories par
 *   identifiant croissant, puis ses auteurs, de même. Deux réponses simultanées au même sujet se
 *   suivent, et la seconde recalcule en voyant la première ; deux écritures ne s'attendent jamais en
 *   sens inverse.
 */
final readonly class ForumCounters
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    /**
     * Verrouille la ligne du sujet jusqu'au commit et rend sa catégorie, ou `null` s'il n'existe pas.
     */
    public function lockTopic(string $topicId): ?string
    {
        $categoryId = $this->em->getConnection()->fetchOne(
            'SELECT category_id FROM forum_topic WHERE id = :id FOR UPDATE',
            ['id' => $topicId],
        );

        return is_string($categoryId) ? $categoryId : null;
    }

    /**
     * Verrouille les lignes des catégories, par identifiant croissant.
     */
    public function lockCategories(string ...$categoryIds): void
    {
        $this->em->getConnection()->fetchFirstColumn(
            'SELECT id FROM forum_category WHERE id IN (:ids) ORDER BY id FOR UPDATE',
            ['ids' => array_values(array_unique($categoryIds))],
            ['ids' => ArrayParameterType::STRING],
        );
    }

    public function adjustTopic(string $topicId, int $postDelta): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE forum_topic SET post_count = post_count + :posts WHERE id = :id',
            ['posts' => $postDelta, 'id' => $topicId],
        );
    }

    public function adjustCategory(string $categoryId, int $topicDelta, int $postDelta): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE forum_category SET topic_count = topic_count + :topics, post_count = post_count + :posts WHERE id = :id',
            ['topics' => $topicDelta, 'posts' => $postDelta, 'id' => $categoryId],
        );
    }

    /**
     * La ligne de l'auteur naît à son premier message ; un décrément ne la crée jamais.
     */
    public function adjustMember(string $userAccountId, int $postDelta): void
    {
        if ($postDelta > 0) {
            $this->em->getConnection()->executeStatement(
                'INSERT INTO forum_member_stats (user_account_id, post_count) VALUES (:id, :posts)'
                . ' ON CONFLICT (user_account_id) DO UPDATE SET post_count = forum_member_stats.post_count + EXCLUDED.post_count',
                ['id' => $userAccountId, 'posts' => $postDelta],
            );

            return;
        }

        $this->em->getConnection()->executeStatement(
            'UPDATE forum_member_stats SET post_count = post_count + :posts WHERE user_account_id = :id',
            ['posts' => $postDelta, 'id' => $userAccountId],
        );
    }

    /**
     * Le message le plus récent du sujet, et sa date, recopiée pour trier la liste sur un index.
     */
    public function refreshTopicLastPost(string $topicId): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE forum_topic t SET (last_post_id, last_post_at) = ('
            . ' SELECT p.id, p.created_at FROM forum_post p WHERE p.topic_id = t.id'
            . ' ORDER BY p.created_at DESC, p.id DESC LIMIT 1'
            . ') WHERE t.id = :id',
            ['id' => $topicId],
        );
    }

    /**
     * Le plus récent des derniers messages de ses sujets : un message par sujet à comparer, pas
     * tous les messages de la catégorie. À appeler après `refreshTopicLastPost()`.
     */
    public function refreshCategoryLastPost(string $categoryId): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE forum_category c SET last_post_id = ('
            . ' SELECT t.last_post_id FROM forum_topic t WHERE t.category_id = c.id AND t.last_post_id IS NOT NULL'
            . ' ORDER BY t.last_post_at DESC, t.last_post_id DESC LIMIT 1'
            . ') WHERE c.id = :id',
            ['id' => $categoryId],
        );
    }

    /**
     * Les compteurs viennent d'être écrits en SQL, sous l'ORM : un sujet ou une catégorie déjà
     * chargés dans cette requête en garderaient l'ancienne valeur, et la réponse de la commande la
     * montrerait. Ils sont relus ; ceux que l'ORM n'a pas chargés n'ont rien à relire.
     *
     * @param class-string $class
     */
    public function reloadManaged(string $class, string ...$ids): void
    {
        foreach ($ids as $id) {
            $entity = $this->em->getUnitOfWork()->tryGetById($id, $class);

            if (is_object($entity)) {
                $this->em->refresh($entity);
            }
        }
    }
}
