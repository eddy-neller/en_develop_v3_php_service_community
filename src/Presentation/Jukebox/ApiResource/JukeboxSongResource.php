<?php

declare(strict_types=1);

namespace App\Presentation\Jukebox\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\Jukebox\Dto\Song\SongFileInput;
use App\Presentation\Jukebox\Dto\Song\SongPatchInput;
use App\Presentation\Jukebox\Dto\Song\SongUploadInput;
use App\Presentation\Jukebox\State\Song\SongCollectionProvider;
use App\Presentation\Jukebox\State\Song\SongDeleteProcessor;
use App\Presentation\Jukebox\State\Song\SongFileProcessor;
use App\Presentation\Jukebox\State\Song\SongGetProvider;
use App\Presentation\Jukebox\State\Song\SongListenProcessor;
use App\Presentation\Jukebox\State\Song\SongPatchProcessor;
use App\Presentation\Jukebox\State\Song\SongUploadProcessor;
use App\Presentation\Shared\RouteRequirements;
use ArrayObject;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Morceau du jukebox. Contrat repris de `/api/jukebox/songs` de l'API en_develop_v2, à ces écarts
 * près :
 *
 * - l'URL, sous `/api/community` ;
 * - `title` remplace `songName`, qui n'était que le nom du fichier : il vient du champ envoyé, sinon
 *   des tags ID3 du MP3 (« artiste - titre »), sinon du nom du fichier sans `.mp3` ; il se change par
 *   un PATCH, et la liste se trie dessus (`order[title]`) ;
 * - le morceau se dépose avec son fichier, en une requête multipart (`songFile`, `categoryId`,
 *   `title` facultatif) : l'ancienne API créait un morceau vide, puis attendait son fichier sur une
 *   seconde route, qui ne sert plus qu'à le remplacer ;
 * - `songUrl` pointe dans le bucket audio du service ;
 * - la catégorie est un identifiant (`categoryId`), plus une IRI ; la liste se filtre sur une
 *   catégorie (`category`), et sur toute sa branche avec `includeSubcategories=true` ; `q` cherche
 *   dans le titre, sans casse ni accents obligatoires ;
 * - l'auteur est un identifiant de compte (`userAccountId`), montré à l'administrateur seul et
 *   effacé quand le compte est supprimé : le morceau reste, et n'est plus qu'à l'administrateur ;
 * - le compteur d'écoutes répond 204 sans corps ; la liste est paginée pour tous.
 *
 * Déposer est réservé aux modérateurs ; renommer, déplacer, remplacer le fichier et supprimer, à
 * l'administrateur et au modérateur qui a déposé le morceau (403 pour les autres).
 */
#[ApiResource(
    shortName: 'JukeboxSong',
    operations: [
        new Get(
            uriTemplate: '/jukebox/songs/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            name: self::PREFIX_NAME . 'get',
            provider: SongGetProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/jukebox/songs',
            openapi: new Model\Operation(
                parameters: [
                    new Model\Parameter(
                        name: 'order',
                        in: 'query',
                        required: false,
                        schema: [
                            'type' => 'object',
                            'properties' => [
                                'title' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'nbListen' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'createdAt' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                                'category.title' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                            ],
                        ],
                        style: 'deepObject',
                        explode: true,
                    ),
                    new Model\Parameter(
                        name: 'category',
                        in: 'query',
                        description: 'Only the songs of this category.',
                        required: false,
                        schema: ['type' => 'string', 'format' => 'uuid'],
                    ),
                    new Model\Parameter(
                        name: 'includeSubcategories',
                        in: 'query',
                        description: 'With `category`: the songs of its whole branch.',
                        required: false,
                        schema: ['type' => 'boolean'],
                    ),
                    new Model\Parameter(
                        name: 'q',
                        in: 'query',
                        description: 'Searches the title, whatever the case and with or without accents.',
                        required: false,
                        schema: ['type' => 'string'],
                    ),
                ]
            ),
            paginationClientItemsPerPage: true,
            name: self::PREFIX_NAME . 'col',
            provider: SongCollectionProvider::class,
        ),
        new Post(
            uriTemplate: '/jukebox/songs',
            inputFormats: ['multipart' => ['multipart/form-data']],
            openapi: new Model\Operation(
                summary: 'Uploads a song into a category',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'songFile' => [
                                        'type' => 'string',
                                        'format' => 'binary',
                                        'description' => 'Song (MP3, max 10 MB)',
                                    ],
                                    'categoryId' => ['type' => 'string', 'format' => 'uuid'],
                                    'title' => [
                                        'type' => 'string',
                                        'description' => 'Optional: else the ID3 tags ("artist - title"), else the file name.',
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: SongUploadInput::class,
            name: self::PREFIX_NAME . 'post',
            processor: SongUploadProcessor::class,
        ),
        new Post(
            uriTemplate: '/jukebox/songs/{id}/audio',
            inputFormats: ['multipart' => ['multipart/form-data']],
            requirements: ['id' => RouteRequirements::UUID],
            status: 200,
            openapi: new Model\Operation(
                summary: 'Replaces the file of a song',
                description: 'The title is kept.',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'songFile' => [
                                        'type' => 'string',
                                        'format' => 'binary',
                                        'description' => 'Song (MP3, max 10 MB)',
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: SongFileInput::class,
            read: false,
            name: self::PREFIX_NAME . 'audio',
            processor: SongFileProcessor::class,
        ),
        new Patch(
            uriTemplate: '/jukebox/songs/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            openapi: new Model\Operation(
                summary: 'Renames a song and/or moves it to another category',
                description: 'An absent or null field is left unchanged.',
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            input: SongPatchInput::class,
            read: false,
            name: self::PREFIX_NAME . 'patch',
            processor: SongPatchProcessor::class,
        ),
        new Delete(
            uriTemplate: '/jukebox/songs/{id}',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                security: [['JWT' => []]]
            ),
            security: "is_granted('ROLE_MODERATEUR')",
            output: false,
            read: false,
            name: self::PREFIX_NAME . 'delete',
            processor: SongDeleteProcessor::class,
        ),
        new Patch(
            uriTemplate: '/jukebox/songs/{id}/increment',
            requirements: ['id' => RouteRequirements::UUID],
            status: 204,
            openapi: new Model\Operation(
                summary: 'Counts a listen of a song',
                requestBody: new Model\RequestBody(
                    content: new ArrayObject(['application/merge-patch+json' => []]),
                    required: false,
                ),
            ),
            input: false,
            output: false,
            read: false,
            deserialize: false,
            name: self::PREFIX_NAME . 'increment',
            processor: SongListenProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class JukeboxSongResource
{
    private const string PREFIX_NAME = 'community-jukebox-songs-';

    #[Groups(['jukebox_song:read'])]
    public string $id;

    #[Groups(['jukebox_song:read'])]
    public string $categoryId;

    #[Groups(['jukebox_song:read'])]
    public string $title;

    #[Groups(['jukebox_song:read'])]
    public string $songUrl;

    /** « MM:SS », comme l'ancienne API : les minutes ne s'arrêtent pas à 59. */
    #[Groups(['jukebox_song:read'])]
    public string $duration;

    #[Groups(['jukebox_song:read'])]
    public int $msDuration;

    /** Poids du fichier, en octets. */
    #[Groups(['jukebox_song:read'])]
    public int $weight;

    #[Groups(['jukebox_song:read'])]
    public int $nbListen;

    /** Compte de l'auteur, pour l'administrateur seulement ; absent si le compte a été supprimé. */
    #[Groups(['jukebox_song:read'])]
    public ?string $userAccountId = null;

    #[Groups(['jukebox_song:read'])]
    public DateTimeImmutable $createdAt;

    #[Groups(['jukebox_song:item:read'])]
    public DateTimeImmutable $updatedAt;
}
