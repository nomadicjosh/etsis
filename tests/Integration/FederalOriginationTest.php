<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\FederalExchangeRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\Cod\CodXml;
use PHPUnit\Framework\TestCase;
use Tests\Support\FederalOriginationFixture;

final class FederalOriginationTest extends TestCase
{
    private function fixture(bool $identity = true): FederalOriginationFixture
    {
        require_once dirname(__DIR__) .
        "/Support/FederalOriginationFixture.php";
        return new FederalOriginationFixture($identity);
    }

    private function refuses(
        callable $action,
        string $type = \InvalidArgumentException::class,
    ): void {
        try {
            $action();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail("An invalid federal operation succeeded.");
    }

    public function testOriginationUsesTheActualApprovedAmountAndProtectedIdentityWithoutCreatingADisbursement(): void
    {
        $f = $this->fixture();
        $money = $f->sis->sql->rows("sis_journals");
        $submission = $f->build();
        $xml = $submission->file->bytes();
        self::assertStringContainsString("<SSN>000001234</SSN>", $xml);
        self::assertStringContainsString(
            "<BirthDate>2005-03-19</BirthDate>",
            $xml,
        );
        self::assertStringContainsString(
            "<FinancialAwardAmount>3697.50</FinancialAwardAmount>",
            $xml,
        );
        self::assertStringContainsString(
            "<TotalReportedAward>3697.50</TotalReportedAward>",
            $xml,
        );
        self::assertStringContainsString(
            "<AttendanceCost>19000.00</AttendanceCost>",
            $xml,
        );
        self::assertStringContainsString(
            "<StudentEligibilityCode>06</StudentEligibilityCode>",
            $xml,
        );
        self::assertStringContainsString(
            "<SoftwareProvider>etsis</SoftwareProvider>",
            $xml,
        );
        self::assertStringNotContainsString("<Disbursement", $xml);
        self::assertSame(369750, $submission->preview["amount_minor"]);
        self::assertSame("1234", $submission->preview["ssn_last_four"]);
        self::assertSame($money, $f->sis->sql->rows("sis_journals"));
        self::assertSame([], $f->sis->sql->rows("sis_federal_exchanges"));
        foreach (
            [
                json_encode($submission),
                print_r($submission, true),
                json_encode($submission->preview),
            ] as $safe
        ) {
            self::assertStringNotContainsString("000001234", $safe);
            self::assertStringNotContainsString("2005-03-19", $safe);
        }
        FederalExchangeRules::action($f->action($submission));
        self::assertNotNull(CodXml::document($xml));
    }

    public function testMissingRemovedOrChangedIdentityAndForgedAwardReferencesFailClosed(): void
    {
        $f = $this->fixture(false);
        $this->refuses(fn() => $f->build());
        $f->identity("000001234", 0);
        $original = $f->build();
        $f->identity("000005678", 1);
        $changed = $f->build();
        self::assertNotSame(
            $original->file->metadata()["sha256"],
            $changed->file->metadata()["sha256"],
        );
        self::assertNotSame(
            $original->basis["ssn"]["event_id"],
            $changed->basis["ssn"]["event_id"],
        );
        $f->identity(null, 2);
        $this->refuses(
            fn() => $f->build(),
            ConcurrentModificationException::class,
        );
        $f->award["source_hash"] = str_repeat("0", 64);
        $this->refuses(
            fn() => $f->build(),
            ConcurrentModificationException::class,
        );
    }

    public function testCurrentIndependentDutiesAndActualSourceFreshnessAreRequired(): void
    {
        $f = $this->fixture();
        foreach (
            [
                "sis:aid:exchange:read",
                "sis:aid:exchange:submit",
                "sis:person:ssn:read",
            ] as $duty
        ) {
            $f->grant($duty, false);
            $this->refuses(fn() => $f->build(), AccessDeniedException::class);
            $f->grant($duty, true);
        }
        $f->grant('sis:aid:award', false);
        self::assertNotNull($f->build());
        $f->sis->clock->time = $f->sis->clock->time->modify("+1 day");
        $this->refuses(
            fn() => $f->build(),
            ConcurrentModificationException::class,
        );
    }

    public function testEveryHumanQualificationIsRequiredAndAnAuditTimeAuthorityChangeRollsBack(): void
    {
        $f = $this->fixture();
        foreach (
            [
                "identity_qualified",
                "address_qualified",
                "origination_basis_qualified",
                "new_award_qualified",
                "qualified",
            ] as $flag
        ) {
            $facts = $f->facts();
            $facts[$flag] = false;
            $this->refuses(
                fn() => $f
                    ->protocol()
                    ->build($f->file, $f->document, $f->award, $facts),
            );
        }
        $audit = new class ($f) implements AuditTrail {
            public function __construct(
                private FederalOriginationFixture $fixture,
            ) {
            }
            public function record(
                EntityId $actor,
                string $action,
                EntityId $subject,
            ): void {
                $this->fixture->grant("sis:aid:exchange:submit", false);
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $f->sis->sql->rows("sis_history_events");
        $this->refuses(
            fn() => $f
                ->protocol($audit)
                ->build($f->file, $f->document, $f->award, $f->facts()),
            AccessDeniedException::class,
        );
        self::assertSame($before, $f->sis->sql->rows("sis_history_events"));
        self::assertNotNull($f->build());
    }

    public function testTheJournalReconstructsActualCustodyAndTransferTimestampsAndDoesNotStorePlaintext(): void
    {
        $f = $this->fixture();
        $action = $f->action();
        $write = function (array $action, int $version) use ($f): array {
            return $f->sis->transactions->run(
                fn() => $f->ledger->record(
                    $f->file,
                    $action,
                    $version,
                    str_repeat("a", 64),
                    str_repeat("b", 64),
                    new EventContext(
                        $f->sis->access->actor,
                        $f->sis->clock->now(),
                        EntityId::generate(),
                        reason: "Fictional actual exchange.",
                    ),
                ),
            );
        };
        $write($action, 0);
        self::assertSame(
            "prepared",
            $f->ledger->load($f->file)["state"]["status"],
        );
        $write(["kind" => "handoff", "qualified" => true], 1);
        self::assertSame(
            "handed_off",
            $f->ledger->load($f->file)["state"]["status"],
        );
        $write(
            [
                "kind" => "transfer",
                "occurred_on" => "2026-12-21",
                "reference" => "FICTIONAL.SAIG.RECEIPT",
                "qualified" => true,
            ],
            2,
        );
        $record = $f->ledger->load($f->file);
        self::assertSame("transferred", $record["state"]["status"]);
        self::assertNotSame(
            $f->sis->clock->now()->format(DATE_ATOM),
            $record["state"]["transfers"][0]["recorded_at"],
        );
        self::assertSame(
            $action["request"]["wire"],
            $record["state"]["request"]["wire"],
        );
        self::assertStringNotContainsString(
            "000001234",
            json_encode($f->sis->sql->rows("sis_history_events")),
        );
        $this->refuses(
            fn() => $write(
                [
                    "kind" => "release",
                    "reference" => "FICTIONAL.CUSTODY",
                    "not_transmitted_qualified" => true,
                    "copies_controlled_qualified" => true,
                    "qualified" => true,
                ],
                3,
            ),
        );
        self::assertSame(3, $f->ledger->load($f->file)["version"]);
    }

    public function testDuplicateDocumentIdsAndRoutingTamperingCannotCreateOrChangeFederalHistory(): void
    {
        $f = $this->fixture();
        $action = $f->action();
        $write = fn(EntityId $id, array $value) => $f->sis->transactions->run(
            fn() => $f->ledger->record(
                $id,
                $value,
                0,
                str_repeat("a", 64),
                str_repeat("b", 64),
                new EventContext(
                    $f->sis->access->actor,
                    $f->sis->clock->now(),
                    EntityId::generate(),
                    reason: "Fictional unique document.",
                ),
            ),
        );
        $write($f->file, $action);
        $duplicate = EntityId::generate();
        $changed = $action;
        $changed["request"]["file"]["id"] = $duplicate->value;
        $before = $f->sis->sql->rows("sis_history_events");
        $this->refuses(
            fn() => $write($duplicate, $changed),
            ConcurrentModificationException::class,
        );
        self::assertSame($before, $f->sis->sql->rows("sis_history_events"));
        $f->sis->sql->update(
            "sis_federal_exchanges",
            ["status" => "accepted"],
            ["id" => $f->file->value],
        );
        $this->refuses(
            fn() => $f->ledger->load($f->file),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class,
        );
    }
}
