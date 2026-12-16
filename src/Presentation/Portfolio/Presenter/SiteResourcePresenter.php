<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\Presenter;

use App\Application\Portfolio\Port\SiteImageUrlResolverInterface;
use App\Application\Portfolio\ReadModel\SiteItem;
use App\Domain\SharedKernel\ValueObject\LocalizedText;
use App\Presentation\Portfolio\ApiResource\SiteResource;

/**
 * Choisit la langue des champs traduits : celle de la requête (`Accept-Language`, résolue par
 * Symfony parmi `enabled_locales`), sinon l'anglais. Le read model porte toutes les traductions,
 * la query reste ainsi indépendante de la langue, et son cache commun à tous les visiteurs.
 *
 * L'URL publique de l'image se construit ici pour la même raison : elle dépend du déploiement,
 * pas du site.
 */
final readonly class SiteResourcePresenter
{
    public function __construct(
        private SiteImageUrlResolverInterface $imageUrlResolver,
    ) {
    }

    public function toResource(SiteItem $site, string $locale): SiteResource
    {
        $resource = new SiteResource();

        $resource->id = $site->id;
        $resource->title = $site->title;
        $resource->slug = $site->slug;
        $resource->url = $site->url;
        $resource->date = $site->date;
        $resource->role = $this->translate($site->role, $locale);
        $resource->technologie = $site->technology;
        $resource->description = $this->translate($site->description, $locale);
        $resource->nbClic = $site->clickCount;
        $resource->imageUrl = $this->imageUrlResolver->resolve($site->imageName);
        $resource->published = $site->published;
        $resource->translations = [
            'role' => $site->role,
            'description' => $site->description,
        ];
        $resource->createdAt = $site->createdAt;
        $resource->updatedAt = $site->updatedAt;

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
