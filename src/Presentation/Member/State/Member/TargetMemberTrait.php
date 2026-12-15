<?php

declare(strict_types=1);

namespace App\Presentation\Member\State\Member;

use App\Presentation\Shared\State\PresentationErrorCode;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Désigne le membre visé : celui de l'URL, ou, sur `/members/me`, le porteur du jeton, dont
 * l'identifiant est le `sub` (`JwtAuthenticatedUser::getUserIdentifier()`).
 *
 * `AccessDeniedException` laisse le firewall répondre 401 à un anonyme, par l'entry point JWT ; la
 * règle `security` de l'opération l'a déjà écarté, ceci n'est qu'un filet.
 */
trait TargetMemberTrait
{
    abstract protected function getSecurity(): Security;

    /**
     * @param array<string, mixed> $uriVariables
     */
    private function targetUserAccountId(array $uriVariables): string
    {
        if (!array_key_exists('userAccountId', $uriVariables)) {
            $user = $this->getSecurity()->getUser();

            if (!$user instanceof UserInterface) {
                throw new AccessDeniedException('Authentication required.');
            }

            return $user->getUserIdentifier();
        }

        $userAccountId = $uriVariables['userAccountId'];

        if (!is_string($userAccountId) || '' === $userAccountId) {
            throw new LogicException(PresentationErrorCode::INVALID_INPUT->value);
        }

        return $userAccountId;
    }
}
