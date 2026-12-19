<?php

declare(strict_types=1);

namespace App\Presentation\News\State\Article;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\News\UseCase\Command\CreateArticle\CreateArticleCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\News\ApiResource\ArticleResource;
use App\Presentation\News\Dto\Article\ArticlePostInput;
use App\Presentation\News\Presenter\NewsResourcePresenter;
use App\Presentation\News\Security\NewsReader;
use App\Presentation\Shared\State\PresentationErrorCode;
use App\Presentation\Shared\State\RequestLocaleTrait;
use LogicException;

/**
 * L'auteur est celui qui écrit, modérateur ou administrateur (`security` de l'opération).
 */
final readonly class ArticlePostProcessor implements ProcessorInterface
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
        $authorId = $this->reader->userAccountId();

        if (!$data instanceof ArticlePostInput || null === $authorId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new CreateArticleCommand(
            authorId: $authorId,
            title: $data->title,
            content: $data->content,
        ));

        return $this->presenter->toArticleResource($output, $this->requestLocale($context));
    }
}
