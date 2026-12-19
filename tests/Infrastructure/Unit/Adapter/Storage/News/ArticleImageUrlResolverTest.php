<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Storage\News;

use App\Infrastructure\Adapter\Storage\News\ArticleImageUrlResolver;
use PHPUnit\Framework\TestCase;

final class ArticleImageUrlResolverTest extends TestCase
{
    public function testResolveReturnsNullWhenImageNameIsMissing(): void
    {
        $resolver = new ArticleImageUrlResolver('/uploads/images/community');

        $this->assertNull($resolver->resolve(null));
        $this->assertNull($resolver->resolve(''));
    }

    public function testResolvePlacesTheImageUnderTheNewsPrefix(): void
    {
        $resolver = new ArticleImageUrlResolver('/uploads/images/community');

        $this->assertSame('/uploads/images/community/news/abc.png', $resolver->resolve('abc.png'));
    }

    public function testResolveAcceptsACdnBaseWithATrailingSlash(): void
    {
        $resolver = new ArticleImageUrlResolver('https://cdn.example.com/community/');

        $this->assertSame('https://cdn.example.com/community/news/abc.png', $resolver->resolve('abc.png'));
    }
}
