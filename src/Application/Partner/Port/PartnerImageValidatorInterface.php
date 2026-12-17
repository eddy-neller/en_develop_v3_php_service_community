<?php

declare(strict_types=1);

namespace App\Application\Partner\Port;

use App\Application\Shared\Port\FileInterface;
use App\Domain\Partner\Exception\InvalidPartnerImageException;

interface PartnerImageValidatorInterface
{
    /**
     * @throws InvalidPartnerImageException
     */
    public function validate(FileInterface $file): void;
}
