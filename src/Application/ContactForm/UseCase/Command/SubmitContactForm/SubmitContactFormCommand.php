<?php

declare(strict_types=1);

namespace App\Application\ContactForm\UseCase\Command\SubmitContactForm;

use App\Application\Shared\CQRS\Command\CommandInterface;

final readonly class SubmitContactFormCommand implements CommandInterface
{
    public function __construct(
        public string $name,
        public string $email,
        public string $subject,
        public string $message,
    ) {
    }
}
