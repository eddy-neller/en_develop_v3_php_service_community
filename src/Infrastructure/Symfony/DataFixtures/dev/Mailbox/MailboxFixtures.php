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
use Faker\Factory;
use Faker\Generator;
use Ramsey\Uuid\Uuid;

/**
 * Une messagerie fournie, sur le modèle des fixtures de l'API en_develop_v2.
 *
 * D'abord quelques messages écrits à la main entre les trois comptes nommés, chaque état représenté :
 *
 * - venom invite marine et anna : marine l'a lu, anna pas encore ;
 * - marine lui répond, et venom a lu la réponse ;
 * - anna envoie des photos à venom, qui ne les a pas encore lues ;
 * - un vieux message d'anna, que marine a archivé ;
 * - une relance de marine, qu'anna a mise à la corbeille.
 *
 * Puis `GENERATED_MESSAGE_COUNT` messages tirés par Faker à chaque chargement, sur l'année écoulée,
 * dans l'ordre chronologique : un sur trois est envoyé par venom, marine ou anna, qui figurent aussi
 * souvent parmi les destinataires des autres, pour que leurs boîtes soient pleines ; à peu près un
 * sur quatre répond à un message plus ancien (« Re: … »), de l'un de ses destinataires à son auteur.
 * L'état d'une copie dépend de son âge : un message de la semaine est souvent non lu, un plus ancien
 * le plus souvent lu, parfois archivé ou à la corbeille.
 *
 * Les bornes du domaine tiennent comme en production : de 1 à `Message::MAX_RECIPIENTS`
 * destinataires, jamais l'auteur, et pas plus de `ReceivedMessage::MAX_UNREAD` non lus ni de
 * `ReceivedMessage::MAX_STORED` copies par boîte ; une copie de trop pour une boîte pleine arrive lue,
 * ou n'arrive pas.
 */
final class MailboxFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    private const int GENERATED_MESSAGE_COUNT = 150;

    /** Sur 100 : part des messages générés envoyés par l'un des trois comptes nommés. */
    private const int NAMED_SENDER_PERCENT = 33;

    /** Sur 100 : chance qu'un compte nommé figure parmi les destinataires d'un message généré. */
    private const int NAMED_RECIPIENT_PERCENT = 35;

    /** Sur 100 : part des messages générés qui répondent à un message plus ancien. */
    private const int REPLY_PERCENT = 25;

    private const string REPLY_PREFIX = 'Re: ';

    /** @var array<string, int> copies non lues, par destinataire */
    private array $unreadCounts = [];

    /** @var array<string, int> copies gardées, par destinataire */
    private array $storedCounts = [];

    public function __construct(
        private readonly DoctrineMessageRepository $messages,
        private readonly DoctrineReceivedMessageRepository $copies,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->unreadCounts = [];
        $this->storedCounts = [];

        $members = MemberFixtures::userAccountIds();
        [$venom, $marine, $anna] = $members;

        $this->send($venom, 'Game night on Saturday', 'Who is in for a game night on Saturday? Bring your controllers.', new DateTimeImmutable('-6 days'), [
            $marine => ReceivedMessageState::Read,
            $anna => ReceivedMessageState::Unread,
        ]);
        $this->send($marine, 'Re: Game night on Saturday', 'Count me in, I will bring snacks.', new DateTimeImmutable('-5 days'), [
            $venom => ReceivedMessageState::Read,
        ]);
        $this->send($anna, 'Photos from the trip', 'The photos from last weekend are in the gallery.', new DateTimeImmutable('-2 days'), [
            $venom => ReceivedMessageState::Unread,
        ]);
        $this->send($anna, 'Old tournament results', 'Here are the results of the spring tournament.', new DateTimeImmutable('-30 days'), [
            $marine => ReceivedMessageState::Archived,
        ]);
        $this->send($marine, 'Reminder', 'Did you see my last message?', new DateTimeImmutable('-1 day'), [
            $anna => ReceivedMessageState::Deleted,
        ]);

        $this->generate(Factory::create(), $members);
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
     * @param list<string> $members les trois comptes nommés d'abord
     */
    private function generate(Generator $faker, array $members): void
    {
        $named = array_slice($members, 0, 3);

        $dates = [];
        for ($index = 0; $index < self::GENERATED_MESSAGE_COUNT; ++$index) {
            $dates[] = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-1 year', 'now'));
        }
        sort($dates);

        /** @var list<array{sender: string, subject: string, recipients: list<string>}> $sent */
        $sent = [];

        foreach ($dates as $createdAt) {
            $original = [] !== $sent && $faker->boolean(self::REPLY_PERCENT) ? $faker->randomElement($sent) : null;

            if (null !== $original) {
                /** @var string $sender */
                $sender = $faker->randomElement($original['recipients']);
                $recipients = [$original['sender']];
                $subject = $this->replySubject($original['subject']);
            } else {
                /** @var string $sender */
                $sender = $faker->boolean(self::NAMED_SENDER_PERCENT) ? $faker->randomElement($named) : $faker->randomElement($members);
                $recipients = $this->recipients($faker, $members, $named, $sender);
                $subject = $this->subject($faker);
            }

            $states = [];
            foreach ($recipients as $recipient) {
                $state = $this->state($faker, $recipient, $createdAt);
                if ($state instanceof ReceivedMessageState) {
                    $states[$recipient] = $state;
                }
            }

            if ([] === $states) {
                continue;
            }

            $this->send($sender, $subject, $faker->realText($faker->numberBetween(40, 800)), $createdAt, $states, $faker);
            $sent[] = ['sender' => $sender, 'subject' => $subject, 'recipients' => array_keys($states)];
        }
    }

    /**
     * Un à trois destinataires le plus souvent, jusqu'à `Message::MAX_RECIPIENTS` parfois ; chaque
     * compte nommé autre que l'auteur a sa chance d'en être.
     *
     * @param list<string> $members
     * @param list<string> $named
     *
     * @return list<string>
     */
    private function recipients(Generator $faker, array $members, array $named, string $sender): array
    {
        $count = $faker->boolean(75) ? $faker->numberBetween(1, 3) : $faker->numberBetween(4, Message::MAX_RECIPIENTS);

        $recipients = [];
        foreach ($named as $member) {
            if ($member !== $sender && $faker->boolean(self::NAMED_RECIPIENT_PERCENT)) {
                $recipients[] = $member;
            }
        }

        $others = array_values(array_filter($members, static fn (string $member): bool => $member !== $sender && !in_array($member, $recipients, true)));
        shuffle($others);

        return array_slice([...$recipients, ...$others], 0, max($count, min(count($recipients), Message::MAX_RECIPIENTS)));
    }

    /**
     * Un extrait de texte, débarrassé de la ponctuation qui le coupe au milieu d'une réplique.
     */
    private function subject(Generator $faker): string
    {
        return ucfirst(trim($faker->realText(60), " \t\n'\"(),.;:-"));
    }

    private function replySubject(string $subject): string
    {
        $subject = str_starts_with($subject, self::REPLY_PREFIX) ? $subject : self::REPLY_PREFIX . $subject;

        return mb_substr($subject, 0, MessageSubject::MAX_LENGTH);
    }

    /**
     * L'état de la copie, selon son âge et la place qui reste dans la boîte ; null si elle est pleine.
     */
    private function state(Generator $faker, string $recipient, DateTimeImmutable $createdAt): ?ReceivedMessageState
    {
        if (($this->storedCounts[$recipient] ?? 0) >= ReceivedMessage::MAX_STORED) {
            return null;
        }

        $recent = $createdAt > new DateTimeImmutable('-7 days');
        /** @var ReceivedMessageState $state */
        $state = $faker->randomElement($recent
            ? [ReceivedMessageState::Unread, ReceivedMessageState::Unread, ReceivedMessageState::Unread, ReceivedMessageState::Read, ReceivedMessageState::Read]
            : [
                ReceivedMessageState::Unread, ReceivedMessageState::Unread,
                ReceivedMessageState::Read, ReceivedMessageState::Read, ReceivedMessageState::Read, ReceivedMessageState::Read,
                ReceivedMessageState::Read, ReceivedMessageState::Read, ReceivedMessageState::Read,
                ReceivedMessageState::Archived, ReceivedMessageState::Archived,
                ReceivedMessageState::Deleted,
            ]);

        if (ReceivedMessageState::Unread === $state && ($this->unreadCounts[$recipient] ?? 0) >= ReceivedMessage::MAX_UNREAD) {
            return ReceivedMessageState::Read;
        }

        return $state;
    }

    /**
     * @param array<string, ReceivedMessageState> $recipients l'état de la copie de chaque destinataire
     * @param Generator|null                      $faker      pour dater le dernier changement d'état d'une copie lue, archivée ou jetée ;
     *                                                        sans lui, la copie garde la date d'envoi
     */
    private function send(string $sender, string $subject, string $body, DateTimeImmutable $createdAt, array $recipients, ?Generator $faker = null): void
    {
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
            $updatedAt = !$faker instanceof Generator || ReceivedMessageState::Unread === $state
                ? $createdAt
                : DateTimeImmutable::createFromMutable($faker->dateTimeBetween($createdAt->format(DATE_ATOM), 'now'));

            $this->copies->add(ReceivedMessage::reconstitute(
                id: ReceivedMessageId::fromString(Uuid::uuid4()->toString()),
                messageId: $messageId,
                recipientId: MemberId::fromString($recipient),
                state: $state,
                createdAt: $createdAt,
                updatedAt: $updatedAt,
            ));

            $this->storedCounts[$recipient] = ($this->storedCounts[$recipient] ?? 0) + 1;
            if (ReceivedMessageState::Unread === $state) {
                $this->unreadCounts[$recipient] = ($this->unreadCounts[$recipient] ?? 0) + 1;
            }
        }
    }
}
