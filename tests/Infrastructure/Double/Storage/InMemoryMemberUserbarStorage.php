<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Double\Storage;

use App\Application\Member\Port\MemberUserbarStorageInterface;
use App\Application\Shared\Port\FileInterface;

final class InMemoryMemberUserbarStorage implements MemberUserbarStorageInterface
{
    /** @var array<string, true> */
    private static array $stored = [];

    public function store(FileInterface $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/png' => '.png',
            'image/gif' => '.gif',
            default => '.jpg',
        };
        $userbarName = bin2hex(random_bytes(16)) . $extension;
        self::$stored[$userbarName] = true;

        return $userbarName;
    }

    public function remove(string $userbarName): void
    {
        unset(self::$stored[$userbarName]);
    }

    public static function reset(): void
    {
        self::$stored = [];
    }

    public static function count(): int
    {
        return count(self::$stored);
    }

    public static function has(string $userbarName): bool
    {
        return isset(self::$stored[$userbarName]);
    }
}
