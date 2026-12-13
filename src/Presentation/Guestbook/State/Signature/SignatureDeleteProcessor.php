<?php

declare(strict_types=1);

namespace App\Presentation\Guestbook\State\Signature;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Guestbook\UseCase\Command\DeleteSignature\DeleteSignatureCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class SignatureDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $signatureId = $uriVariables['id'] ?? null;

        if (!is_string($signatureId) || '' === $signatureId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteSignatureCommand($signatureId));
    }
}
