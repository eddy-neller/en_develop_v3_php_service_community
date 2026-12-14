<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\State\Site;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Portfolio\UseCase\Command\DeleteSite\DeleteSiteCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;

final readonly class SiteDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private CommandBusInterface $commandBus,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $siteId = $uriVariables['id'] ?? null;

        if (!is_string($siteId) || '' === $siteId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $this->commandBus->dispatch(new DeleteSiteCommand($siteId));
    }
}
