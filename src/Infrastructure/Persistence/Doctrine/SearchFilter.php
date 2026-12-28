<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Member\ValueObject\MemberStatus;
use App\Domain\SharedKernel\ValueObject\LocalizedText;
use App\Infrastructure\Persistence\Doctrine\Member\MemberEntity;
use Doctrine\ORM\QueryBuilder;

/**
 * La recherche `q` d'une liste : garde les lignes dont l'un des textes contient ce qui est cherché,
 * sans casse ni accents obligatoires. Chaque repository choisit les textes qu'il fouille.
 */
final readonly class SearchFilter
{
    /**
     * @param string ...$conditions l'une d'elles suffit ; à construire avec les méthodes ci-dessous
     */
    public static function apply(QueryBuilder $qb, string $search, string ...$conditions): void
    {
        // PostgreSQL refuse un texte qui n'est pas de l'UTF-8 (`?q=%FF`) : rien de lisible à chercher.
        if (!mb_check_encoding($search, 'UTF-8')) {
            return;
        }

        // `%` et `_` cherchés tels quels : PostgreSQL échappe par l'antislash dans un LIKE.
        $qb->andWhere(implode(' OR ', $conditions))
            ->setParameter('search', '%' . addcslashes($search, '%_\\') . '%');
    }

    public static function text(string $field): string
    {
        return sprintf('SEARCHABLE(%s) LIKE SEARCHABLE(:search)', $field);
    }

    /**
     * La valeur d'une clé d'un champ JSONB, `null` quand elle n'y est pas.
     */
    public static function jsonText(string $field, string $key): string
    {
        return self::text(sprintf("JSON_TEXT(%s, '%s')", $field, $key));
    }

    /**
     * Un texte traduit, dans chacune de ses langues.
     */
    public static function translatedText(string $field): string
    {
        return implode(' OR ', array_map(
            static fn (string $locale): string => self::jsonText($field, $locale),
            LocalizedText::SUPPORTED_LOCALES,
        ));
    }

    /**
     * Le pseudo du membre que désigne cet `userAccountId`, lu dans la table des membres. Un membre
     * supprimé n'est pas trouvé : il n'est plus l'auteur de rien.
     */
    public static function username(string $userAccountIdField): string
    {
        return sprintf(
            "%s IN (SELECT searched.userAccountId FROM %s searched WHERE searched.status = '%s' AND %s)",
            $userAccountIdField,
            MemberEntity::class,
            MemberStatus::Active->value,
            self::text('searched.username'),
        );
    }
}
