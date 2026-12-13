<?php

declare(strict_types=1);

namespace App\Presentation\Guestbook\State\Signature;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Guestbook\UseCase\Query\DisplaySignature\DisplaySignatureQuery;
use App\Application\Shared\CQRS\Query\QueryBusInterface;
use App\Presentation\Guestbook\ApiResource\SignatureResource;
use App\Presentation\Guestbook\Presenter\SignatureResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class SignatureGetProvider implements ProviderInterface
{
    public function __construct(
        private QueryBusInterface $queryBus,
        private SignatureResourcePresenter $presenter,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SignatureResource
    {
        $signatureId = $uriVariables['id'] ?? null;

        if (!is_string($signatureId) || '' === $signatureId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $this->presenter->toResource($this->queryBus->dispatch(new DisplaySignatureQuery($signatureId)));
    }
}
