<?php

declare(strict_types=1);

namespace App\Presentation\ContactForm\Dto;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bornes de l'ancien `SendMailInput` de service_identity. Le Domain les revérifie
 * (`SenderName`, `SenderEmail`, `Subject`, `MessageBody`) : ce DTO ne fait que répondre plus tôt,
 * avec la liste de tous les champs en défaut. Comme lui, il ne compte pas les espaces autour.
 */
final class ContactFormInput
{
    #[Groups(['contact_form:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 2,
        max: 50,
        normalizer: 'trim',
        minMessage: 'The name must be at least {{ limit }} characters long.',
        maxMessage: 'The name must be at most {{ limit }} characters long.'
    )]
    public string $name;

    #[Groups(['contact_form:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Email(normalizer: 'trim')]
    #[Assert\Length(
        max: 100,
        normalizer: 'trim',
        maxMessage: 'The email must be at most {{ limit }} characters long.'
    )]
    public string $email;

    #[Groups(['contact_form:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 5,
        max: 100,
        normalizer: 'trim',
        minMessage: 'The subject must be at least {{ limit }} characters long.',
        maxMessage: 'The subject must be at most {{ limit }} characters long.'
    )]
    public string $subject;

    #[Groups(['contact_form:write'])]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(
        min: 10,
        max: 1000,
        normalizer: 'trim',
        minMessage: 'The message must be at least {{ limit }} characters long.',
        maxMessage: 'The message must be at most {{ limit }} characters long.'
    )]
    public string $message;
}
