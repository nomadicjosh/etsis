<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\StudentDirectoryPrivacy;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;

final readonly class SisStudentPrivacyController
{
    public function __construct(private StudentDirectoryPrivacy $privacy)
    {
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->privacy->read(new EntityId($id)));
    }
}
