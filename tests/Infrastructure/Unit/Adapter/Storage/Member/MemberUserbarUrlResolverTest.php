<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Storage\Member;

use App\Infrastructure\Adapter\Storage\Member\MemberUserbarUrlResolver;
use PHPUnit\Framework\TestCase;

final class MemberUserbarUrlResolverTest extends TestCase
{
    public function testResolveReturnsNullWithoutUserbar(): void
    {
        $resolver = new MemberUserbarUrlResolver('/uploads/images/community');

        $this->assertNull($resolver->resolve(null));
        $this->assertNull($resolver->resolve(''));
    }

    public function testResolvePlacesTheUserbarUnderItsPrefix(): void
    {
        $this->assertSame(
            '/uploads/images/community/userbar/abc.gif',
            new MemberUserbarUrlResolver('/uploads/images/community')->resolve('abc.gif'),
        );
        $this->assertSame(
            'https://cdn.example.com/community/userbar/abc.gif',
            new MemberUserbarUrlResolver('https://cdn.example.com/community/')->resolve('abc.gif'),
        );
    }
}
