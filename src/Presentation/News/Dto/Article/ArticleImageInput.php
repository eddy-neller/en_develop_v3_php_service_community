<?php

declare(strict_types=1);

namespace App\Presentation\News\Dto\Article;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Seule la présence du fichier est vérifiée ici : type, poids et dimensions relèvent du
 * `ArticleImageValidatorInterface`, qui relit le contenu.
 */
final class ArticleImageInput
{
    #[Groups(['news_article:write'])]
    #[Assert\NotNull(message: 'Please upload an image.')]
    public ?UploadedFile $imageFile = null;
}
