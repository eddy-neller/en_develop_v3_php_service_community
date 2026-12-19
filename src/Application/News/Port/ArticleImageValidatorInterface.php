<?php

declare(strict_types=1);

namespace App\Application\News\Port;

use App\Application\Shared\Port\FileInterface;
use App\Domain\News\Exception\InvalidArticleImageException;

interface ArticleImageValidatorInterface
{
    /**
     * @throws InvalidArticleImageException
     */
    public function validate(FileInterface $file): void;
}
