<?php

declare(strict_types=1);

namespace App\Presentation\Guestbook\State\Signature;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Guestbook\UseCase\Command\ModerateSignature\ModerateSignatureCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Guestbook\ApiResource\SignatureResource;
use App\Presentation\Guestbook\Dto\Signature\SignaturePatchInput;
use App\Presentation\Guestbook\Presenter\SignatureResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class SignaturePatchProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private SignatureResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SignatureResource
    {
        if (!$data instanceof SignaturePatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $signatureId = $uriVariables['id'] ?? null;

        if (!is_string($signatureId) || '' === $signatureId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new ModerateSignatureCommand(
            signatureId: $signatureId,
            author: $data->auteur,
            message: $data->message,
        ));

        return $this->presenter->toResource($output);
    }
}
