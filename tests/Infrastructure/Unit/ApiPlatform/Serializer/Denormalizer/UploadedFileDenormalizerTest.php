<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\ApiPlatform\Serializer\Denormalizer;

use App\Infrastructure\ApiPlatform\Serializer\Denormalizer\UploadedFileDenormalizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\File;

final class UploadedFileDenormalizerTest extends TestCase
{
    public function testDenormalizeReturnsTheFileUntouched(): void
    {
        $file = new File(__FILE__);

        $this->assertSame($file, new UploadedFileDenormalizer()->denormalize($file, File::class));
    }

    public function testSupportsOnlyFiles(): void
    {
        $denormalizer = new UploadedFileDenormalizer();

        $this->assertTrue($denormalizer->supportsDenormalization(new File(__FILE__), File::class));
        $this->assertFalse($denormalizer->supportsDenormalization('a string', File::class));
    }
}
