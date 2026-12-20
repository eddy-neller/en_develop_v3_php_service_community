<?php

declare(strict_types=1);

namespace App\Presentation\Gallery\Presenter;

use App\Application\Gallery\Port\GalleryImageUrlResolverInterface;
use App\Application\Gallery\ReadModel\CategoryItem;
use App\Application\Gallery\ReadModel\CategoryRef;
use App\Application\Gallery\ReadModel\ImageItem;
use App\Presentation\Gallery\ApiResource\GalleryCategoryResource;
use App\Presentation\Gallery\ApiResource\GalleryImageResource;
use App\Presentation\Gallery\Security\GalleryReader;

/**
 * L'URL publique d'une image se construit ici : elle dépend du déploiement, pas de l'image, et le
 * read model mis en cache n'en porte que le nom. L'auteur, lui, n'est montré qu'à l'administrateur :
 * un champ laissé à `null` n'apparaît pas dans la réponse.
 */
final readonly class GalleryResourcePresenter
{
    public function __construct(
        private GalleryImageUrlResolverInterface $imageUrlResolver,
        private GalleryReader $reader,
    ) {
    }

    public function toCategoryResource(CategoryItem $category): GalleryCategoryResource
    {
        $resource = new GalleryCategoryResource();
        $resource->id = $category->id;
        $resource->title = $category->title;
        $resource->slug = $category->slug;
        $resource->description = $category->description;
        $resource->parentId = $category->parentId;
        $resource->level = $category->level;
        $resource->nbImage = $category->imageCount;
        $resource->nbImageTotal = $category->totalImageCount;
        $resource->hasChildren = [] !== $category->children;
        $resource->nbChildren = count($category->children);
        $resource->ancestors = array_map($this->ref(...), $category->ancestors);
        $resource->children = array_map($this->ref(...), $category->children);
        $resource->createdAt = $category->createdAt;
        $resource->updatedAt = $category->updatedAt;

        return $resource;
    }

    public function toImageResource(ImageItem $image): GalleryImageResource
    {
        $resource = new GalleryImageResource();
        $resource->id = $image->id;
        $resource->categoryId = $image->categoryId;
        $resource->imageUrl = $this->imageUrlResolver->resolve($image->imageName);
        $resource->width = $image->width;
        $resource->height = $image->height;
        $resource->weight = $image->weight;
        $resource->nbView = $image->viewCount;
        $resource->createdAt = $image->createdAt;
        $resource->updatedAt = $image->updatedAt;

        if ($this->reader->isAdministrator()) {
            $resource->userAccountId = $image->ownerId;
        }

        return $resource;
    }

    /**
     * @return array{id: string, title: string, slug: string}
     */
    private function ref(CategoryRef $ref): array
    {
        return ['id' => $ref->id, 'title' => $ref->title, 'slug' => $ref->slug];
    }
}
