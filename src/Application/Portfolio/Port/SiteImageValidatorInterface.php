<?php

declare(strict_types=1);

namespace App\Application\Portfolio\Port;

use App\Application\Shared\Port\FileInterface;
use App\Domain\Portfolio\Exception\InvalidSiteImageException;

interface SiteImageValidatorInterface
{
    /**
     * @throws InvalidSiteImageException
     */
    public function validate(FileInterface $file): void;
}
