<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\ApiPlatform\Encoder;

use App\Domain\SharedKernel\Exception\InvalidTextException;
use App\Infrastructure\ApiPlatform\Encoder\ControlCharacterSafeJsonEncoder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Encoder\JsonEncoder;

final class ControlCharacterSafeJsonEncoderTest extends TestCase
{
    private ControlCharacterSafeJsonEncoder $encoder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->encoder = new ControlCharacterSafeJsonEncoder(new JsonEncoder());
    }

    #[DataProvider('provideRefusedBodies')]
    public function testDecodeRefusesAControlCharacter(string $json): void
    {
        $this->expectException(InvalidTextException::class);

        $this->encoder->decode($json, 'json');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusedBodies(): iterable
    {
        yield 'null character' => ['{"auteur":"E\u0000ddy"}'];
        yield 'escape character' => ['{"auteur":"E\u001bddy"}'];
        yield 'delete character' => ['{"auteur":"E\u007fddy"}'];
        yield 'nested text' => ['{"titre":{"fr":["E\u0000ddy"]}}'];
        yield 'text alone' => ['"E\u0000ddy"'];
    }

    public function testDecodeKeepsLineBreaksTabsAndEveryOtherText(): void
    {
        self::assertSame(
            ['message' => "Bravo\r\n\tpour l'été 🎉", 'nb' => 3, 'ok' => true, 'rien' => null],
            $this->encoder->decode('{"message":"Bravo\r\n\tpour l\'été 🎉","nb":3,"ok":true,"rien":null}', 'json'),
        );
    }

    /**
     * Un texte stocké avant ce contrôle reste lisible.
     */
    public function testEncodeRefusesNothing(): void
    {
        self::assertSame('{"message":"a\u0007b"}', $this->encoder->encode(['message' => "a\x07b"], 'json'));
    }

    public function testSupportsTheSameFormatsAsSymfony(): void
    {
        self::assertTrue($this->encoder->supportsDecoding('json'));
        self::assertTrue($this->encoder->supportsEncoding('json'));
        self::assertFalse($this->encoder->supportsDecoding('xml'));
        self::assertFalse($this->encoder->supportsEncoding('xml'));
    }
}
