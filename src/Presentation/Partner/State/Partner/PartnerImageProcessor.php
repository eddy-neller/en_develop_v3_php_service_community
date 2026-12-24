<?php

declare(strict_types=1);

namespace App\Presentation\Partner\State\Partner;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Partner\UseCase\Command\ReplacePartnerImage\ReplacePartnerImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Partner\ApiResource\PartnerResource;
use App\Presentation\Partner\Dto\Partner\PartnerImageInput;
use App\Presentation\Partner\Presenter\PartnerResourcePresenter;
use App\Presentation\Partner\Security\PartnerReader;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class PartnerImageProcessor implements ProcessorInterface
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
        if (!$data instanceof PartnerImageInput || !$data->imageFile instanceof UploadedFile) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $partnerId = $uriVariables['id'] ?? null;

        if (!is_string($partnerId) || '' === $partnerId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new ReplacePartnerImageCommand(
            partnerId: $partnerId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
            imageFile: new SymfonyFileAdapter($data->imageFile),
        ));

        return $this->presenter->toResource($output, $this->requestLocale($context));
    }
}
