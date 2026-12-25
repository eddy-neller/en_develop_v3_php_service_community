<?php

declare(strict_types=1);

namespace App\Application\Guestbook\Port;

use App\Domain\Guestbook\Model\Signature;
use App\Domain\Guestbook\ValueObject\SignatureId;

interface SignatureRepositoryInterface
{
    public function nextIdentity(): SignatureId;

    /**
     * @param string|null                 $search  dans l'auteur ou le message, sans casse ni accents obligatoires
     * @param array<string, 'ASC'|'DESC'> $orderBy
     *
     * @return array{items: list<Signature>, totalItems: int, totalPages: int}
     */
    public function list(?string $search, array $orderBy, int $page, int $itemsPerPage): array;

    public function add(Signature $signature): void;

    public function save(Signature $signature): void;

    public function delete(Signature $signature): void;

    public function findById(SignatureId $id): ?Signature;
}
