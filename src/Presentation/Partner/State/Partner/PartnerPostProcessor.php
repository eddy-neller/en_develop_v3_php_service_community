<?php

declare(strict_types=1);

namespace App\Presentation\Partner\State\Partner;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Partner\UseCase\Command\CreatePartner\CreatePartnerCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Partner\ApiResource\PartnerResource;
use App\Presentation\Partner\Dto\Partner\PartnerPostInput;
use App\Presentation\Partner\Presenter\PartnerResourcePresenter;
use App\Presentation\Partner\Security\PartnerReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;

/**
 * Un membre propose toujours en son nom, quel que soit le corps envoyé ; un administrateur désigne
 * le propriétaire, et le cas d'usage refuse s'il l'oublie (422).
 */
final readonly class PartnerPostProcessor implements ProcessorInterface
{
    use RequestLocaleTrait;

    public function __construct(
        private CommandBusInterface $commandBus,
        private PartnerResourcePresenter $presenter,
        private PartnerReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PartnerResource
    {
        if (!$data instanceof PartnerPostInput) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new CreatePartnerCommand(
            ownerId: $this->reader->isAdministrator() ? $data->userAccountId : $this->reader->userAccountId(),
            title: $data->title,
            url: $data->url,
            description: $data->description,
        ));

        return $this->presenter->toResource($output, $this->requestLocale($context));
    }
}
