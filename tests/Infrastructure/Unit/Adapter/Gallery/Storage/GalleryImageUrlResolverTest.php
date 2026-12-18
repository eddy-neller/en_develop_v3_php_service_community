<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Gallery\Storage;

use App\Infrastructure\Adapter\Gallery\Storage\GalleryImageUrlResolver;
use PHPUnit\Framework\TestCase;

final class GalleryImageUrlResolverTest extends TestCase
{
    public function testResolvePlacesTheImageUnderTheGalleryPrefix(): void
    {
        $resolver = new GalleryImageUrlResolver('/uploads/images/community');

        $this->assertSame('/uploads/images/community/gallery/abc.png', $resolver->resolve('abc.png'));
    }

    public function testResolveAcceptsACdnBaseWithATrailingSlash(): void
    {
        $resolver = new GalleryImageUrlResolver('https://cdn.example.com/community/');

        $this->assertSame('https://cdn.example.com/community/gallery/abc.png', $resolver->resolve('abc.png'));
    }
}
