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
 * - venom invite marine et anna : marine l'a lu, anna pas encore ;
 * - marine lui répond, et venom a lu la réponse ;
 * - anna envoie des photos à venom, qui ne les a pas encore lues ;
 * - un vieux message d'anna, que marine a archivé ;
 * - une relance de marine, qu'anna a mise à la corbeille.
 *
 * Connecté en venom, on voit donc un message non lu sur deux ; en anna, un non lu et un à la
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
        [$venom, $marine, $anna] = MemberFixtures::userAccountIds();

        $this->send($venom, 'Game night on Saturday', 'Who is in for a game night on Saturday? Bring your controllers.', '-6 days', [
            $marine => ReceivedMessageState::Read,
            $anna => ReceivedMessageState::Unread,
        ]);
        $this->send($marine, 'Re: Game night on Saturday', 'Count me in, I will bring snacks.', '-5 days', [
            $venom => ReceivedMessageState::Read,
        ]);
        $this->send($anna, 'Photos from the trip', 'The photos from last weekend are in the gallery.', '-2 days', [
            $venom => ReceivedMessageState::Unread,
        ]);
        $this->send($anna, 'Old tournament results', 'Here are the results of the spring tournament.', '-30 days', [
            $marine => ReceivedMessageState::Archived,
        ]);
        $this->send($marine, 'Reminder', 'Did you see my last message?', '-1 day', [
            $anna => ReceivedMessageState::Deleted,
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
