<?php

declare(strict_types=1);

namespace App\Presentation\Guestbook\Presenter;

use App\Application\Guestbook\ReadModel\SignatureItem;
use App\Presentation\Guestbook\ApiResource\SignatureResource;

final readonly class SignatureResourcePresenter
{
    public function toResource(SignatureItem $signature): SignatureResource
    {
        $resource = new SignatureResource();

        $resource->id = $signature->id;
        $resource->auteur = $signature->author;
        $resource->message = $signature->message;
        $resource->createdAt = $signature->createdAt;
        $resource->updatedAt = $signature->updatedAt;

        return $resource;
    }
}
