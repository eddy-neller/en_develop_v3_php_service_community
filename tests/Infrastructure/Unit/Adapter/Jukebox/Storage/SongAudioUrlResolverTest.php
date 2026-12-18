<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\Adapter\Jukebox\Storage;

use App\Infrastructure\Adapter\Jukebox\Storage\SongAudioUrlResolver;
use PHPUnit\Framework\TestCase;

final class SongAudioUrlResolverTest extends TestCase
{
    public function testResolvePlacesTheSongUnderTheJukeboxPrefix(): void
    {
        $resolver = new SongAudioUrlResolver('/uploads/audio/community');

        $this->assertSame('/uploads/audio/community/jukebox/abc.mp3', $resolver->resolve('abc.mp3'));
    }

    public function testResolveAcceptsACdnBaseWithATrailingSlash(): void
    {
        $resolver = new SongAudioUrlResolver('https://cdn.example.com/community-audio/');

        $this->assertSame('https://cdn.example.com/community-audio/jukebox/abc.mp3', $resolver->resolve('abc.mp3'));
    }
}
