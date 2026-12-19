<?php

declare(strict_types=1);

namespace App\Domain\News\Event;

use App\Domain\News\ValueObject\ArticleId;

interface ArticleDomainEventInterface extends NewsDomainEventInterface
{
    public function getArticleId(): ArticleId;
}
