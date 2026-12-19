<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\Presenter;

use App\Application\Jukebox\Port\SongAudioUrlResolverInterface;
use App\Application\Jukebox\ReadModel\CategoryItem;
use App\Application\Jukebox\ReadModel\CategoryRef;
use App\Application\Jukebox\ReadModel\SongItem;
use App\Presentation\Jukebox\ApiResource\JukeboxCategoryResource;
use App\Presentation\Jukebox\ApiResource\JukeboxSongResource;
use App\Presentation\Jukebox\Security\JukeboxReader;

/**
 * L'URL publique d'un morceau se construit ici : elle dépend du déploiement, pas du morceau, et le
 * read model mis en cache n'en porte que le nom. La durée « MM:SS » aussi : seule `msDuration` est
 * stockée. L'auteur, lui, n'est montré qu'à l'administrateur : un champ laissé à `null` n'apparaît
 * pas dans la réponse.
 */
final readonly class JukeboxResourcePresenter
{
    public function __construct(
        private SongAudioUrlResolverInterface $audioUrlResolver,
        private JukeboxReader $reader,
    ) {
    }

    public function toCategoryResource(CategoryItem $category): JukeboxCategoryResource
    {
        $resource = new JukeboxCategoryResource();
        $resource->id = $category->id;
        $resource->title = $category->title;
        $resource->slug = $category->slug;
        $resource->description = $category->description;
        $resource->parentId = $category->parentId;
        $resource->level = $category->level;
        $resource->nbSong = $category->songCount;
        $resource->nbSongTotal = $category->totalSongCount;
        $resource->hasChildren = [] !== $category->children;
        $resource->nbChildren = count($category->children);
        $resource->ancestors = array_map($this->ref(...), $category->ancestors);
        $resource->children = array_map($this->ref(...), $category->children);
        $resource->createdAt = $category->createdAt;
        $resource->updatedAt = $category->updatedAt;

        return $resource;
    }

    public function toSongResource(SongItem $song): JukeboxSongResource
    {
        $resource = new JukeboxSongResource();
        $resource->id = $song->id;
        $resource->categoryId = $song->categoryId;
        $resource->title = $song->title;
        $resource->songUrl = $this->audioUrlResolver->resolve($song->fileName);
        $resource->duration = $this->duration($song->msDuration);
        $resource->msDuration = $song->msDuration;
        $resource->weight = $song->weight;
        $resource->nbListen = $song->listenCount;
        $resource->createdAt = $song->createdAt;
        $resource->updatedAt = $song->updatedAt;

        if ($this->reader->isAdministrator()) {
            $resource->userAccountId = $song->ownerId;
        }

        return $resource;
    }

    /**
     * Secondes entières, tronquées comme le faisait l'ancienne API : 238,8 s donnent « 03:58 ».
     */
    private function duration(int $msDuration): string
    {
        $seconds = intdiv($msDuration, 1000);

        return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /**
     * @return array{id: string, title: string, slug: string}
     */
    private function ref(CategoryRef $ref): array
    {
        return ['id' => $ref->id, 'title' => $ref->title, 'slug' => $ref->slug];
    }
}
