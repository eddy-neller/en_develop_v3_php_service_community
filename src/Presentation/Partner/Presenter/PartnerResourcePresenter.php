<?php

declare(strict_types=1);

namespace App\Presentation\Partner\Presenter;

use App\Application\Partner\Port\PartnerImageUrlResolverInterface;
use App\Application\Partner\ReadModel\PartnerItem;
use App\Domain\SharedKernel\ValueObject\LocalizedText;
use App\Presentation\Partner\ApiResource\PartnerResource;
use App\Presentation\Partner\Security\PartnerReader;

/**
 * Choisit la langue des champs traduits : celle de la requête (`Accept-Language`, résolue par
 * Symfony parmi `enabled_locales`), sinon l'anglais. Le read model porte toutes les traductions,
 * la query reste ainsi indépendante de la langue, et son cache commun à tous les visiteurs.
 *
 * L'URL publique de l'image se construit ici pour la même raison : elle dépend du déploiement,
 * pas du partenaire.
 *
 * C'est aussi ici que se décident les champs réservés : un champ laissé à `null` n'apparaît pas
 * dans la réponse. Le propriétaire n'est montré qu'à un administrateur.
 */
final readonly class PartnerResourcePresenter
{
    public function __construct(
        private PartnerImageUrlResolverInterface $imageUrlResolver,
        private PartnerReader $reader,
    ) {
    }

    public function toResource(PartnerItem $partner, string $locale): PartnerResource
    {
        $resource = new PartnerResource();

        $resource->id = $partner->id;
        $resource->title = $partner->title;
        $resource->slug = $partner->slug;
        $resource->url = $partner->url;
        $resource->description = $this->translate($partner->description, $locale);
        $resource->nbClic = $partner->clickCount;
        $resource->imageUrl = $this->imageUrlResolver->resolve($partner->imageName);
        $resource->createdAt = $partner->createdAt;
        $resource->updatedAt = $partner->updatedAt;

        if ($this->reader->seesPublicationOf($partner)) {
            $resource->published = $partner->published;
        }

        if ($this->reader->isAdministrator()) {
            $resource->userAccountId = $partner->ownerId;
            $resource->translations = ['description' => $partner->description];
        }

        return $resource;
    }

    /**
     * @param array<string, string> $translations
     */
    private function translate(array $translations, string $locale): string
    {
        return $translations[$locale] ?? $translations[LocalizedText::DEFAULT_LOCALE] ?? '';
    }
}
