<?php

declare(strict_types=1);

namespace App\Presentation\ContactForm\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\Presentation\ContactForm\Dto\ContactFormInput;
use App\Presentation\ContactForm\State\ContactFormSubmitProcessor;

/**
 * Formulaire de contact du site, repris de `POST /api/util/send-mail` de service_identity.
 *
 * Ouvert à tous, sans compte, sous quota Kong par IP. Répond 204 dès que le message est dans
 * l'outbox ; aucun e-mail n'est envoyé tant que le service Notification n'existe pas
 * (`docs/contact_form.md`).
 */
#[ApiResource(
    shortName: 'ContactForm',
    operations: [
        new Post(
            uriTemplate: '/send-mail',
            status: 204,
            openapi: new Model\Operation(
                summary: 'Send a message to the site administrator',
                description: 'Accepts the message of the contact form. No e-mail is sent until the notification service exists.',
            ),
            input: ContactFormInput::class,
            output: false,
            name: 'community-contact-form-send',
            processor: ContactFormSubmitProcessor::class,
        ),
    ],
    routePrefix: '/community',
)]
final class ContactFormResource
{
}
