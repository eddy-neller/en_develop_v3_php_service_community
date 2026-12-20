<?php

declare(strict_types=1);

namespace App\Tests\Presentation\Api\Contact;

use App\Application\Contact\Port\ContactRepositoryInterface;
use App\Domain\Contact\Model\Contact;
use App\Domain\Contact\ValueObject\ContactId;
use App\Domain\Contact\ValueObject\ContactStatus;
use App\Domain\Contact\ValueObject\MemberId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;

/**
 * Quatre demandes, de la plus ancienne à la plus récente :
 *
 * | Demande   | Auteur          | Destinataire  | État     |
 * |-----------|-----------------|---------------|----------|
 * | ACCEPTED  | `user_member`   | `user_moder`  | accepted |
 * | PENDING   | `user_member_1` | `user_member` | asked    |
 * | IGNORED   | `user_member`   | `user_admin`  | ignored  |
 * | STRANGERS | `user_moder_1`  | `user_moder`  | asked    |
 *
 * Trois membres sont connus ici, comme s'ils étaient arrivés par le bus : `user_member` (« member »),
 * `user_member_1` (« member1 ») et `user_moder` (« moder »). `user_admin` et `user_moder_1` ne le sont
 * pas : on ne peut pas leur écrire.
 */
final readonly class ContactTestDataSeeder
{
    public const string ACCEPTED_ID = '7b3e52b4-d65d-4c5d-8c42-1e2f4c9b6a11';

    public const string PENDING_ID = '8c4f63c5-e76e-4d6e-9d53-2f305dac7b22';

    public const string IGNORED_ID = '9d5074d6-f87f-4e7f-ae64-30416ebd8c33';

    public const string STRANGERS_ID = 'ae6185e7-0980-4f80-bf75-41527fce9d44';

    public function __construct(
        private ContactRepositoryInterface $contacts,
        private Connection $connection,
    ) {
    }

    /**
     * @param array<string, string> $userIds identifiant de compte de chaque utilisateur de test
     */
    public function seed(array $userIds): void
    {
        $this->contact(self::ACCEPTED_ID, $userIds['user_member'], $userIds['user_moder'], ContactStatus::Accepted, 1);
        $this->contact(self::PENDING_ID, $userIds['user_member_1'], $userIds['user_member'], ContactStatus::Asked, 2);
        $this->contact(self::IGNORED_ID, $userIds['user_member'], $userIds['user_admin'], ContactStatus::Ignored, 3);
        $this->contact(self::STRANGERS_ID, $userIds['user_moder_1'], $userIds['user_moder'], ContactStatus::Asked, 4);

        $this->member($userIds['user_member'], 'member');
        $this->member($userIds['user_member_1'], 'member1');
        $this->member($userIds['user_moder'], 'moder');
    }

    private function contact(string $id, string $requester, string $recipient, ContactStatus $status, int $day): void
    {
        $createdAt = new DateTimeImmutable(sprintf('2026-01-%02d 10:00:00', $day));

        $this->contacts->add(Contact::reconstitute(
            id: ContactId::fromString($id),
            requesterId: MemberId::fromString($requester),
            recipientId: MemberId::fromString($recipient),
            status: $status,
            createdAt: $createdAt,
            updatedAt: $createdAt,
        ));
    }

    /**
     * En SQL : Contact lit la table des membres sans dépendre de leur domaine, et ce jeu de données
     * non plus.
     */
    private function member(string $userAccountId, string $username): void
    {
        $this->connection->insert('member', [
            'user_account_id' => $userAccountId,
            'username' => $username,
            'username_as_of' => '2026-01-01 10:00:00',
            'status' => 'active',
            'profile' => '{}',
            'userbar_name' => null,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);
    }
}
