<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Encoder;

use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\Serializer\Encoder\DecoderInterface;
use Symfony\Component\Serializer\Encoder\EncoderInterface;

/**
 * Le JSON de Symfony, qui refuse en plus les caractères de contrôle à la lecture
 * (`ControlCharacterGuard`). L'écriture ne change pas.
 */
#[AsDecorator(decorates: 'serializer.encoder.json')]
final readonly class ControlCharacterSafeJsonEncoder implements EncoderInterface, DecoderInterface
{
    public function __construct(
        #[AutowireDecorated]
        private EncoderInterface&DecoderInterface $decorated,
    ) {
    }

    public function decode(string $data, string $format, array $context = []): mixed
    {
        $decoded = $this->decorated->decode($data, $format, $context);
        ControlCharacterGuard::check($decoded);

        return $decoded;
    }

    public function supportsDecoding(string $format): bool
    {
        return $this->decorated->supportsDecoding($format);
    }

    public function encode(mixed $data, string $format, array $context = []): string
    {
        return $this->decorated->encode($data, $format, $context);
    }

    public function supportsEncoding(string $format): bool
    {
        return $this->decorated->supportsEncoding($format);
    }
}
