<?php

declare(strict_types=1);

namespace App\Domain\Gallery\Exception;

use App\Domain\SharedKernel\Exception\EntityNotFoundInterface;
use Throwable;

final class ImageNotFoundException extends GalleryDomainException implements EntityNotFoundInterface
{
    public function __construct(
        string $message = 'Gallery image not found.',
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
