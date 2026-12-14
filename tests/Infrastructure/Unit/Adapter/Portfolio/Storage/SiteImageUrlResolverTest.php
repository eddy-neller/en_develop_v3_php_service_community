<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Portfolio\Storage;

use App\Infrastructure\Adapter\Portfolio\Storage\SiteImageUrlResolver;
use PHPUnit\Framework\TestCase;

final class SiteImageUrlResolverTest extends TestCase
{
    public function testResolveReturnsNullWhenImageNameIsMissing(): void
    {
        $resolver = new SiteImageUrlResolver('/uploads/images/community');

        $this->assertNull($resolver->resolve(null));
        $this->assertNull($resolver->resolve(''));
    }

    public function testResolvePlacesTheImageUnderTheSitePrefix(): void
    {
        $resolver = new SiteImageUrlResolver('/uploads/images/community');

        $this->assertSame('/uploads/images/community/site/abc.png', $resolver->resolve('abc.png'));
    }

    public function testResolveAcceptsACdnBaseWithATrailingSlash(): void
    {
        $resolver = new SiteImageUrlResolver('https://cdn.example.com/community/');

        $this->assertSame('https://cdn.example.com/community/site/abc.png', $resolver->resolve('abc.png'));
    }
}
