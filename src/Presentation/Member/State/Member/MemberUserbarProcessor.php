<?php

declare(strict_types=1);

namespace App\Presentation\Member\State\Member;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Member\UseCase\Command\ReplaceMemberUserbar\ReplaceMemberUserbarCommand;
use App\Application\Shared\CQRS\Command\CommandBusInterface;
use App\Presentation\Member\ApiResource\MemberResource;
use App\Presentation\Member\Dto\Member\MemberUserbarInput;
use App\Presentation\Member\Presenter\MemberResourcePresenter;
use App\Presentation\Shared\Adapter\SymfonyFileAdapter;
use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * @implements ProcessorInterface<mixed, MemberResource>
 */
final readonly class MemberUserbarProcessor implements ProcessorInterface
{
    use TargetMemberTrait;

    public function __construct(
        private CommandBusInterface $commandBus,
        private MemberResourcePresenter $presenter,
        private Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MemberResource
    {
        if (!$data instanceof MemberUserbarInput || !$data->userbarFile instanceof UploadedFile) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        $output = $this->commandBus->dispatch(new ReplaceMemberUserbarCommand(
            userAccountId: $this->targetUserAccountId($uriVariables),
            userbarFile: new SymfonyFileAdapter($data->userbarFile),
        ));

        return $this->presenter->toResource($output);
    }

    protected function getSecurity(): Security
    {
        return $this->security;
    }
}
