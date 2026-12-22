<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\Messenger\Event\Domain\Handler\ContactForm;

use App\Domain\ContactForm\Event\ContactFormSubmittedEvent;
use App\Infrastructure\Adapter\Notification\ContactForm\ContactFormNotificationPublisherInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Transmet au service Notification un message du formulaire de contact, une fois sorti de l'outbox.
 *
 * Hors de toute transaction, comme toute réaction à un Domain Event : la requête HTTP a déjà rendu
 * son 204. Une transmission qui échoue lève, et Messenger la retente depuis l'outbox.
 */
#[AsMessageHandler(bus: 'event.bus', sign: true)]
final readonly class ForwardContactFormToNotificationHandler
{
    public function __construct(
        private ContactFormNotificationPublisherInterface $publisher,
    ) {
    }

    public function __invoke(ContactFormSubmittedEvent $event): void
    {
        $this->publisher->publish($event);
    }
}
