<?php

declare(strict_types=1);

namespace Domain\Import\Repository;

use Domain\Import\ValueObject\CatalogImportRow;
use Domain\Import\Enum\CatalogImportTarget;
use Domain\Shared\ValueObject\EntityId;

interface CatalogImportRepository
{
    /** @param list<CatalogImportRow> $rows
     * @return array{
     *     mappings:array<string,array<string,mixed>>,records:array<string,list<array<string,mixed>>>,
     *     references:array<string,list<array<string,mixed>>>
     * } */
    public function inspect(string $source, array $rows): array;
    /** @param list<string> $ids
     * @return list<array<string,mixed>> */
    public function lockRecords(
        array $ids,
        bool $withReferences = false,
        CatalogImportTarget $target = CatalogImportTarget::Course,
    ): array;
    /** @param list<array<string,mixed>> $references
     * @return list<array<string,mixed>> */
    public function lockReferences(array $references): array;
    /** @param array<string,array{id:string,code:string,title:string}> $references */
    public function create(string $source, CatalogImportRow $row, array $references): EntityId;
    public function link(string $source, CatalogImportRow $row, EntityId $course): void;

    /** Current records by id for "update from this source", each with whether it was published or activated.
     * @param list<string> $ids
     * @return array<string,array<string,mixed>> */
    public function current(CatalogImportTarget $target, array $ids): array;

    /** Applies reviewed working-definition changes and records the row's new source fingerprint. */
    public function update(string $source, CatalogImportRow $row, EntityId $id): void;
}
