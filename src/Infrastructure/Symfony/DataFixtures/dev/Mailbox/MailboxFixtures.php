<?php

declare(strict_types=1);

namespace App\Infrastructure\Symfony\DataFixtures\dev\Mailbox;

use App\Domain\Mailbox\Model\Message;
use App\Domain\Mailbox\Model\ReceivedMessage;
use App\Domain\Mailbox\ValueObject\MemberId;
use App\Domain\Mailbox\ValueObject\MessageBody;
use App\Domain\Mailbox\ValueObject\MessageId;
use App\Domain\Mailbox\ValueObject\MessageSubject;
use App\Domain\Mailbox\ValueObject\ReceivedMessageId;
use App\Domain\Mailbox\ValueObject\ReceivedMessageState;
use App\Infrastructure\Persistence\Doctrine\Mailbox\DoctrineMessageRepository;
use App\Infrastructure\Persistence\Doctrine\Mailbox\DoctrineReceivedMessageRepository;
use App\Infrastructure\Symfony\DataFixtures\dev\Member\MemberFixtures;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Ramsey\Uuid\Uuid;

/**
 * Quelques messages entre les trois membres de démonstration, chaque état représenté :
 *
 * - alice invite bob et charlie : bob l'a lu, charlie pas encore ;
 * - bob lui répond, et alice a lu la réponse ;
 * - charlie envoie des photos à alice, qui ne les a pas encore lues ;
 * - un vieux message de charlie, que bob a archivé ;
 * - une relance de bob, que charlie a mise à la corbeille.
 *
 * Connecté en alice, on voit donc un message non lu sur deux ; en charlie, un non lu et un à la
 * corbeille.
 */
final class MailboxFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    public function __construct(
        private readonly DoctrineMessageRepository $messages,
        private readonly DoctrineReceivedMessageRepository $copies,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        [$alice, $bob, $charlie] = MemberFixtures::userAccountIds();

        $this->send($alice, 'Game night on Saturday', 'Who is in for a game night on Saturday? Bring your controllers.', '-6 days', [
            $bob => ReceivedMessageState::Read,
            $charlie => ReceivedMessageState::Unread,
        ]);
        $this->send($bob, 'Re: Game night on Saturday', 'Count me in, I will bring snacks.', '-5 days', [
            $alice => ReceivedMessageState::Read,
        ]);
        $this->send($charlie, 'Photos from the trip', 'The photos from last weekend are in the gallery.', '-2 days', [
            $alice => ReceivedMessageState::Unread,
        ]);
        $this->send($charlie, 'Old tournament results', 'Here are the results of the spring tournament.', '-30 days', [
            $bob => ReceivedMessageState::Archived,
        ]);
        $this->send($bob, 'Reminder', 'Did you see my last message?', '-1 day', [
            $charlie => ReceivedMessageState::Deleted,
        ]);
    }

    public function getDependencies(): array
    {
        return [MemberFixtures::class];
    }

    public static function getGroups(): array
    {
        return ['dev'];
    }

    /**
     * @param array<string, ReceivedMessageState> $recipients l'état de la copie de chaque destinataire
     */
    private function send(string $sender, string $subject, string $body, string $when, array $recipients): void
    {
        $createdAt = new DateTimeImmutable($when);
        $messageId = MessageId::fromString(Uuid::uuid4()->toString());

        $this->messages->add(Message::reconstitute(
            id: $messageId,
            senderId: MemberId::fromString($sender),
            subject: MessageSubject::fromString($subject),
            body: MessageBody::fromString($body),
            recipientIds: array_map(MemberId::fromString(...), array_keys($recipients)),
            createdAt: $createdAt,
        ));

        foreach ($recipients as $recipient => $state) {
            $this->copies->add(ReceivedMessage::reconstitute(
                id: ReceivedMessageId::fromString(Uuid::uuid4()->toString()),
                messageId: $messageId,
                recipientId: MemberId::fromString($recipient),
                state: $state,
                createdAt: $createdAt,
                updatedAt: $createdAt,
            ));
        }
    }
}
