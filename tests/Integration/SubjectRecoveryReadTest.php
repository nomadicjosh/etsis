<?php

declare(strict_types=1);

namespace Tests\Integration;

use CatalogWorkflowFixture;
use Domain\Catalog\Service\SubjectService;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlCatalogRevisionRepository;
use Infrastructure\Persistence\Repository\SqlSubjectRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SubjectRecoveryReadTest extends TestCase
{
    private CatalogWorkflowFixture $c;
    private SubjectService $subjects;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . "/Support/CatalogWorkflowFixture.php";
        $this->c = new CatalogWorkflowFixture();
        $sis = $this->c->sis;
        $this->subjects = new SubjectService(
            new SqlSubjectRepository($sis->sql),
            new SqlCatalogRevisionRepository($sis->sql),
            $sis->access,
            $sis->transactions,
            $sis->audit
        );
    }

    public function testCurrentSubjectLookupIsExactBoundedAndPreservesRetiredIdentity(): void
    {
        $row = $this->subjects->save(null, "MATH", "Fictional mathematics", true, null);
        $this->subjects->save(null, "MATHS", "Another fictional subject", true, null);
        self::assertSame($row, $this->subjects->current(null, " math ")["subject"]);
        self::assertNull($this->subjects->current(null, "MAT")["subject"]);
        $later = $this->subjects->save(new EntityId($row["id"]), "MTH", "Later mathematics", false, $row["revision"]);
        self::assertSame($later, $this->subjects->current(new EntityId($row["id"]), null)["subject"]);
        self::assertNull($this->subjects->current(null, "MATH")["subject"]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider("invalidCurrentLookups")]
    public function testCurrentLookupRejectsAmbiguousOrMalformedInputs(?string $id, ?string $code): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->subjects->current($id === null ? null : new EntityId($id), $code);
    }

    public static function invalidCurrentLookups(): array
    {
        return [
            [null, null],
            ["00000000000000000000000001", "MATH"],
            [null, "%"],
            [null, ""],
            [null, str_repeat("A", 41)],
        ];
    }

    public function testCurrentLookupRequiresCatalogDutyBeforeDisclosingReferences(): void
    {
        $row = $this->subjects->save(null, "MATH", "Private reference", true, null);
        $this->c->sis->access->staff = false;
        $this->c->sis->access->grants = ["sis:registration:manage"];
        $this->expectException(\Domain\Shared\Exception\AccessDeniedException::class);
        $this->subjects->current(new EntityId($row["id"]), null);
    }
}
