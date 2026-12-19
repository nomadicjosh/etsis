<?php

declare(strict_types=1);

namespace Domain\Catalog\Service;

use Domain\Catalog\Program;
use Domain\Catalog\Repository\CatalogRepository;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;

final readonly class CatalogService
{
    public function __construct(private CatalogRepository $repository, private StudentAccess $access)
    {
    }

    /** The caller may supply the new program's identity, so a command can name the record it creates. */
    public function createProgram(string $code, string $title, ?EntityId $id = null): Program
    {
        $this->access->requirePermission("sis:catalog:manage");
        $program = new Program($id ?? EntityId::generate(), $code, $title);
        $this->repository->addProgram($program);

        return $program;
    }
}
