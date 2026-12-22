<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Codefy\QueryBus\QueryBus;
use Domain\Audit\Query\SubjectAuditEventsQuery;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;

final readonly class SisAuditController
{
    public function __construct(private QueryBus $queries)
    {
    }

    public function subject(string $id): ResponseInterface
    {
        return new JsonResponse(['events' => $this->queries->execute(new SubjectAuditEventsQuery(new EntityId($id)))]);
    }
}
