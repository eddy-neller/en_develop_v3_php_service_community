<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Shared\Probe;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Route protegee qui n'existe qu'en environnement de test (`config/routes/test_probe.yaml`).
 *
 * Elle donne a `JwtAuthenticationTest` une cible `ROLE_ADMIN` sans dependre d'un bounded context :
 * le squelette du service n'expose encore aucune ressource protegee. Le jour ou une ressource
 * metier en offre une, le test peut la viser et cette sonde disparaitre.
 */
#[IsGranted('ROLE_ADMIN')]
final readonly class AdminProbeController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }
}
