<?php

declare(strict_types=1);

namespace Domain\Person\ValueObject;

/** Largest accepted photo and photo-archive uploads, in bytes; read before any upload is processed. */
final readonly class PhotoUploadLimits
{
    public const int IMAGE = 5242880;
    public const int ARCHIVE = 10485760;
}
