<?php

declare(strict_types=1);

namespace App\Presentation\Portfolio\State\Site;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Portfolio\UseCase\Command\ReplaceSiteImage\ReplaceSiteImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Portfolio\ApiResource\SiteResource;
use App\Presentation\Portfolio\Dto\Site\SiteImageInput;
use App\Presentation\Portfolio\Presenter\SiteResourcePresenter;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;

final readonly class SiteImageProcessor implements ProcessorInterface
{
    use RequestLocaleTrait;

    public function __construct(
        private CommandBusInterface $commandBus,
        private SiteResourcePresenter $presenter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SiteResource
    {
        if (!$data instanceof SiteImageInput || !$data->imageFile instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $siteId = $uriVariables['id'] ?? null;

        if (!is_string($siteId) || '' === $siteId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new ReplaceSiteImageCommand(
            siteId: $siteId,
            imageFile: new SymfonyFileAdapter($data->imageFile),
        ));

        return $this->presenter->toResource($output, $this->requestLocale($context));
    }
}
