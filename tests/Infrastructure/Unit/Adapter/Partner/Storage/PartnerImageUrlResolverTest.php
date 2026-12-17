<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Partner\Storage;

use App\Infrastructure\Adapter\Partner\Storage\PartnerImageUrlResolver;
use PHPUnit\Framework\TestCase;

final class PartnerImageUrlResolverTest extends TestCase
{
    public function testResolveReturnsNullWhenImageNameIsMissing(): void
    {
        $resolver = new PartnerImageUrlResolver('/uploads/images/community');

        $this->assertNull($resolver->resolve(null));
        $this->assertNull($resolver->resolve(''));
    }

    public function testResolvePlacesTheImageUnderThePartnerPrefix(): void
    {
        $resolver = new PartnerImageUrlResolver('/uploads/images/community');

        $this->assertSame('/uploads/images/community/partner/abc.png', $resolver->resolve('abc.png'));
    }

    public function testResolveAcceptsACdnBaseWithATrailingSlash(): void
    {
        $resolver = new PartnerImageUrlResolver('https://cdn.example.com/community/');

        $this->assertSame('https://cdn.example.com/community/partner/abc.png', $resolver->resolve('abc.png'));
    }
}
