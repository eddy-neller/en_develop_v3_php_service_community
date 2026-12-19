<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Article;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\News\UseCase\Command\ReplaceArticleImage\ReplaceArticleImageCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\ApiResource\ArticleResource;
use App\Presentation\News\Dto\Article\ArticleImageInput;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class ArticleImageProcessor implements ProcessorInterface
{
    use RequestLocaleTrait;

    public function __construct(
        private CommandBusInterface $commandBus,
        private NewsResourcePresenter $presenter,
        private NewsReader $reader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ArticleResource
    {
        if (!$data instanceof ArticleImageInput || !$data->imageFile instanceof UploadedFile) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $articleId = $uriVariables['id'] ?? null;

        if (!is_string($articleId) || '' === $articleId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new ReplaceArticleImageCommand(
            articleId: $articleId,
            editorId: $this->reader->userAccountId(),
            isAdministrator: $this->reader->isAdministrator(),
            imageFile: new SymfonyFileAdapter($data->imageFile),
        ));

        return $this->presenter->toArticleResource($output, $this->requestLocale($context));
    }
}
