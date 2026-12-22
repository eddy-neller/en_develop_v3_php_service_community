<?php

declare(strict_types=1);

namespace App\Presentation\Partner\State\Partner;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Partner\UseCase\Command\UpdatePartner\UpdatePartnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Partner\ApiResource\PartnerResource;
use App\Presentation\Partner\Dto\Partner\PartnerPatchInput;
use App\Presentation\Partner\Presenter\PartnerResourcePresenter;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;

final readonly class PartnerPatchProcessor implements ProcessorInterface
{
    use RequestLocaleTrait;

    public function __construct(
        private CommandBusInterface $commandBus,
        private PartnerResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PartnerResource
    {
        if (!$data instanceof PartnerPatchInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $partnerId = $uriVariables['id'] ?? null;

        if (!is_string($partnerId) || '' === $partnerId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new UpdatePartnerCommand(
            partnerId: $partnerId,
            title: $data->title,
            url: $data->url,
            description: $data->description,
            published: $data->published,
            ownerId: $data->userAccountId,
        ));

        return $this->presenter->toResource($output, $this->requestLocale($context));
    }
}
