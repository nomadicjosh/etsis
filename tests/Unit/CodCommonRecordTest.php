<?php

declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use Application\Aid\FederalTransports;
use Defuse\Crypto\Key;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Domain\Shared\ValueObject\EntityId;
use Domain\Aid\ValueObject\FederalFile;
use Infrastructure\Aid\Cod\CodDocumentId;
use Infrastructure\Aid\Cod\CodPellCommonRecord;
use Infrastructure\Aid\Cod\CodPellResponseMatcher;
use Infrastructure\Aid\Cod\CodSchemaCatalog;
use Infrastructure\Aid\Cod\CodXml;
use Infrastructure\Aid\Federal\InstitutionManagedSaig;
use Infrastructure\Aid\Federal\PrivateFederalFiles;
use Infrastructure\Communications\DefuseMessageCipher;
use PHPUnit\Framework\TestCase;
use Qubus\Config\Collection;

final class CodCommonRecordTest extends TestCase
{
    private function students(): array
    {
        return [
            [
                "Index" => [
                    "SSN" => "000000001",
                    "BirthDate" => "2000-01-01",
                    "LastName" => "Fiction & Example",
                ],
                "Name" => [
                    "FirstName" => "Fiction",
                    "LastName" => "Fiction & Example",
                ],
                "Pell" => [
                    [
                        "FinancialAwardYear" => 2027,
                        "FPSTransactionNumber" => 2,
                        "FinancialAwardAmount" => "7395.00",
                        "FinancialAwardNumber" => 1,
                        "AttendanceCost" => "15000.00",
                        "VerificationStatusCode" => null,
                        "EnrollmentDate" => "2026-08-15",
                        "AdditionalEligibilityIndicator" => false,
                        "Disbursement" => [
                            [
                                "Number" => 1,
                                "DisbursementAmount" => "3697.50",
                                "DisbursementDate" => "2026-08-15",
                                "DisbursementReleaseIndicator" => true,
                                "DisbursementSequenceNumber" => 1,
                                "EnrollmentSchoolCode" => "00111111",
                                "PaymentPeriodStartDate" => "2026-08-15",
                                "PaymentPeriodEndDate" => "2026-12-15",
                                "EnrollmentIntensity" => 100,
                                "CIP" => [
                                    [
                                        "Number" => 1,
                                        "ProgramCIPCode" => "11.0101",
                                        "PublishedPgmLengthYears" => "4.000",
                                        "WeeksProgramsAcademicYear" => "30.000",
                                        "SpecialPrograms" => "N",
                                        "ProgramCredentialLevel" => 3,
                                    ],
                                ],
                                "ProgramCIPCodeYear" => 2020,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function submission(?array $students = null): string
    {
        return new CodPellCommonRecord()->submission(
            CodDocumentId::fromInstant(
                new DateTimeImmutable("2026-12-01T12:34:56.129999Z"),
                "11111111",
            ),
            "11111111",
            "22222222",
            $students ?? $this->students(),
        );
    }

    public function testCurrentPellDisbursementsRejectRetiredFieldsAndOutOfRangeSchoolNumbers(): void
    {
        foreach (['retired', 'number'] as $mode) {
            $students = $this->students();
            $row = &$students[0]['Pell'][0]['Disbursement'][0];
            if ($mode === 'retired') {
                $row['ProgramAttendanceBeginDate'] = '2026-08-15';
            }
            if ($mode === 'number') {
                $row['Number'] = 21;
            }
            unset($row);
            try {
                $this->submission($students);
                self::fail('An invalid current Pell disbursement was encoded.');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        $students = $this->students();
        $students[0]['Pell'][0]['Disbursement'][0]['Number'] = 20;
        $students[0]['Pell'][0]['Disbursement'][0]['DisbursementSequenceNumber'] = 2;
        $students[0]['Pell'][0]['Disbursement'][0]['DisbursementAmount'] = '0.00';
        $wire = $this->submission($students);
        self::assertStringContainsString('<DisbursementAmount>0.00</DisbursementAmount>', $wire);
        self::assertStringNotContainsString('ProgramAttendanceBeginDate', $wire);
        // Anticipated maintenance still uses sequence 1. The wire alone cannot prove initial submission.
        $students[0]['Pell'][0]['Disbursement'][0]['DisbursementSequenceNumber'] = 1;
        $students[0]['Pell'][0]['Disbursement'][0]['DisbursementReleaseIndicator'] = false;
        self::assertStringContainsString('<DisbursementAmount>0.00</DisbursementAmount>', $this->submission($students));
    }

    public function testEarlierResponseRetainsAnActualRetiredFieldWithoutReencodingIt(): void
    {
        $doc = $this->acceptedResponse();
        $entry = $this->xpath($doc)->query('//c:Disbursement')->item(0);
        $before = $this->xpath($doc)->query('//c:Disbursement/c:Response')->item(0);
        $field = $doc->createElementNS(CodSchemaCatalog::XML_NAMESPACE, 'ProgramAttendanceBeginDate', '2026-08-15');
        $entry->insertBefore($field, $before);
        $result = new CodPellCommonRecord()->response($doc->saveXML())->data();
        self::assertSame('2026-08-15', $result['schools'][0]['attended'][0]['students'][0]['pell'][0]
            ['disbursements'][0]['values']['ProgramAttendanceBeginDate']);
    }

    private function xpath(DOMDocument $doc): DOMXPath
    {
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace("c", CodSchemaCatalog::XML_NAMESPACE);
        return $xpath;
    }

    private function append(
        DOMElement $parent,
        string $name,
        string $text,
    ): DOMElement {
        $node = $parent->ownerDocument->createElementNS(
            CodSchemaCatalog::XML_NAMESPACE,
            $name,
        );
        $node->appendChild($parent->ownerDocument->createTextNode($text));
        $parent->appendChild($node);
        return $node;
    }

    private function response(bool $receiptOnly = false): string
    {
        $doc = CodXml::document($this->submission());
        $x = $this->xpath($doc);
        $source = $x->query("//c:TransmissionData/c:Source")->item(0);
        $source->replaceChildren();
        $cod = $this->append($source, "COD", "");
        $this->append($cod, "RoutingID", "00000001");
        $destination = $x->query("//c:TransmissionData/c:Destination")->item(0);
        $destination->replaceChildren();
        $school = $this->append($destination, "School", "");
        $this->append($school, "RoutingID", "11111111");
        if ($receiptOnly) {
            $reporting = $x->query("//c:ReportingSchool")->item(0);
            $reporting->parentNode->removeChild($reporting);
            $this->append(
                $doc->documentElement,
                "Receipt",
                "2026-12-01T12:35:00Z",
            );
        } else {
            $student = $x->query("//c:Student")->item(0);
            $r = $this->append($student, "Response", "");
            $this->append($r, "ResponseCode", "A");
            $pell = $x->query("//c:Pell")->item(0);
            $r = $doc->createElementNS(
                CodSchemaCatalog::XML_NAMESPACE,
                "Response",
            );
            $pell->insertBefore($r, $x->query("//c:Disbursement")->item(0));
            $this->append($r, "ResponseCode", "C");
            $edit = $this->append($r, "EditProcessResult", "");
            $this->append($edit, "ResponseErrorCode", "040");
            $this->append(
                $edit,
                "ResponseMessage",
                "FICTIONAL.PRIVATE.UPSTREAM.MESSAGE",
            );
            $this->append($edit, "ResponseErrorField", "FinancialAwardAmount");
            $this->append(
                $edit,
                "ResponseErrorValue",
                "FICTIONAL.PRIVATE.ORIGINAL.VALUE",
            );
            $this->append($r, "YTDDisbursementAmount", "3697.50");
            $this->append($r, "WorkforcePellEligible", "false");
            $this->append($r, "FSACode", "PO");
            $this->append($r, "LifetimeEligibilityUsed", "50.001");
            $entry = $x->query("//c:Disbursement")->item(0);
            $r = $this->append($entry, "Response", "");
            $this->append($r, "ResponseCode", "R");
            $edit = $this->append($r, "EditProcessResult", "");
            $this->append($edit, "ResponseErrorCode", "038");
            $this->append($edit, "ResponseErrorField", "DisbursementAmount");
            $this->append($r, "PreviousSequenceNumber", "01");
            $r = $this->append($doc->documentElement, "Response", "");
            $this->append($r, "DocumentTypeCode", "RS");
            $this->append($r, "DocumentStatusCode", "A");
            $this->append($r, "ProcessDate", "2026-12-01");
        }
        return $doc->saveXML();
    }

    private function packet(): FederalFile
    {
        return new CodPellCommonRecord()->packet(
            EntityId::generate(),
            CodDocumentId::fromInstant(
                new DateTimeImmutable("2026-12-01T12:34:56.129999Z"),
                "11111111",
            ),
            "11111111",
            "22222222",
            $this->students(),
        );
    }

    private function acceptedResponse(): DOMDocument
    {
        $doc = CodXml::document($this->response());
        $x = $this->xpath($doc);
        foreach ($x->query("//c:ResponseCode") as $code) {
            $code->textContent = "A";
        }
        foreach (
            $x->query("//c:EditProcessResult|//c:PreviousSequenceNumber") as $node
        ) {
            $node->parentNode->removeChild($node);
        }
        foreach (["ReportingSchool", "AttendedSchool"] as $kind) {
            $r = $this->append(
                $x->query("//c:" . $kind)->item(0),
                "Response",
                "",
            );
            $this->append($r, "ResponseCode", "A");
        }
        return $doc;
    }

    private function rejects(callable $action): void
    {
        try {
            $action();
        } catch (\InvalidArgumentException $e) {
            self::assertStringNotContainsString("000000001", $e->getMessage());
            self::assertStringNotContainsString("PRIVATE", $e->getMessage());
            return;
        }
        self::fail("An invalid COD document was accepted.");
    }

    public function testReviewedSchemaAndMessageCatalogAreTheActualPublishedEdition(): void
    {
        self::assertSame(
            CodSchemaCatalog::SHA256,
            hash("sha256", CodSchemaCatalog::schema()),
        );
        $catalog = CodSchemaCatalog::pellClasses(2026);
        self::assertSame("CRPG27IN", $catalog["outbound"]);
        self::assertSame("CRPG27OP", $catalog["response"]);
        self::assertSame("TG71900", $catalog["destination"]);
        self::assertSame("5.0d", $catalog["schema"]);
        $this->rejects(fn() => CodSchemaCatalog::pellClasses(2027));
    }

    public function testExternalDocumentIdentifierUsesActualCentisecondsAndSourceRatherThanAnInternalUlid(): void
    {
        $id = CodDocumentId::fromInstant(
            new DateTimeImmutable("2026-12-01T04:34:56.129999-08:00"),
            "11111111",
        );
        self::assertSame("2026-12-01T12:34:56.1211111111", $id->value);
        self::assertSame("2026-12-01T12:34:56.12Z", $id->created());
        self::assertSame("11111111", $id->source());
        foreach (
            [
                "2026-02-30T12:00:00.0011111111",
                "2026-12-01T25:00:00.0011111111",
                "2026-12-01T12:00:00.0000000000",
                "01ARZ3NDEKTSV4RRFFQ69G5FAV",
            ] as $value
        ) {
            $this->rejects(fn() => new CodDocumentId($value));
        }
    }

    public function testPellSubmissionValidatesAgainstTheCompleteOfficialSchemaAndPreservesNilAndExactAmounts(): void
    {
        $xml = $this->submission();
        $doc = CodXml::document($xml);
        $x = $this->xpath($doc);
        self::assertSame(
            "7395.00",
            $x->evaluate("string(//c:FinancialAwardAmount)"),
        );
        self::assertSame(
            "3697.50",
            $x->evaluate("string(//c:DisbursementAmount)"),
        );
        self::assertSame(
            "Fiction & Example",
            $x->evaluate("string(//c:Index/c:LastName)"),
        );
        self::assertSame("S", $x->evaluate("string(//c:FullResponseCode)"));
        self::assertSame(
            "true",
            $x->evaluate("string(//c:DisbursementReleaseIndicator)"),
        );
        self::assertSame(
            "false",
            $x->evaluate("string(//c:AdditionalEligibilityIndicator)"),
        );
        self::assertTrue(
            $x
                ->query("//c:VerificationStatusCode")
                ->item(0)
                ->hasAttributeNS(
                    "http://www.w3.org/2001/XMLSchema-instance",
                    "nil",
                ),
        );
        self::assertStringContainsString("Fiction &amp; Example", $xml);
    }

    public function testResponsePreservesIndependentCodesAndCorrectedValuesWithoutLeakingMessages(): void
    {
        $response = new CodPellCommonRecord()->response($this->response());
        $data = $response->data();
        $student = $data["schools"][0]["attended"][0]["students"][0];
        self::assertSame("A", $data["document_status"]);
        self::assertSame("A", $student["response"]["code"]);
        self::assertSame("C", $student["pell"][0]["response"]["code"]);
        self::assertSame(
            "R",
            $student["pell"][0]["disbursements"][0]["response"]["code"],
        );
        self::assertSame(
            "01",
            $student["pell"][0]["disbursements"][0]["response"][
                "previous_sequence"
            ],
        );
        self::assertSame(
            "50.001",
            $student["pell"][0]["response_values"]["LifetimeEligibilityUsed"],
        );
        self::assertSame(
            "false",
            $student["pell"][0]["response_values"]["WorkforcePellEligible"],
        );
        self::assertSame(
            ["PO"],
            $student["pell"][0]["response_values"]["FSACode"],
        );
        self::assertStringNotContainsString(
            "PRIVATE",
            json_encode($data, JSON_THROW_ON_ERROR),
        );
        self::assertSame(
            ["COD" => "[protected response]"],
            json_decode(json_encode($response), true),
        );
        ob_start();
        var_dump($response);
        $debug = ob_get_clean();
        self::assertStringNotContainsString("000000001", $debug);
        self::assertStringNotContainsString("PRIVATE", $debug);
        $this->expectException(\LogicException::class);
        serialize($response);
    }

    public function testAReceiptIsNotAnAwardOrDisbursementAcceptance(): void
    {
        $data = new CodPellCommonRecord()
            ->response($this->response(true))
            ->data();
        self::assertSame("2026-12-01T12:35:00Z", $data["receipt_at"]);
        self::assertNull($data["document_status"]);
        self::assertSame([], $data["schools"]);
    }

    public function testDocumentRejectWithoutStudentDetailsRemainsARejection(): void
    {
        $doc = CodXml::document($this->response(true));
        $receipt = $this->xpath($doc)->query("//c:Receipt")->item(0);
        $receipt->parentNode->removeChild($receipt);
        $r = $this->append($doc->documentElement, "Response", "");
        $this->append($r, "DocumentTypeCode", "RS");
        $this->append($r, "DocumentStatusCode", "R");
        $edit = $this->append($r, "EditProcessResult", "");
        $this->append($edit, "ResponseErrorCode", "210");
        $this->append($edit, "ResponseErrorField", "DocumentID");
        $data = new CodPellCommonRecord()->response($doc->saveXML())->data();
        self::assertSame("R", $data["document_status"]);
        self::assertSame("210", $data["edits"][0]["code"]);
        self::assertSame([], $data["schools"]);
    }

    public function testMalformedOversizedExternalEntityAndWrongNamespaceInputsHaveNoPayloadDiagnostics(): void
    {
        $base = $this->response(true);
        foreach (
            [
                "<CommonRecord>FICTIONAL.PRIVATE.BROKEN",
                str_repeat(" ", CodXml::MAX_BYTES + 1),
                str_replace("5.0d", "5.0c", $base),
                str_replace(
                    "<CommonRecord ",
                    '<!DOCTYPE CommonRecord [<!ENTITY bad SYSTEM "file:///etc/passwd">]><CommonRecord ',
                    $base,
                ),
                str_replace(
                    "<CommonRecord ",
                    '<!DOCTYPE CommonRecord [<!ENTITY bad SYSTEM "https://example.invalid/private">]><CommonRecord ',
                    $base,
                ),
                str_replace("UTF-8", "UTF-16", $base),
                str_replace("00000001", "11111111", $base),
                str_replace(
                    "<Receipt>",
                    "<Unexpected>PRIVATE</Unexpected><Receipt>",
                    $base,
                ),
            ] as $xml
        ) {
            $this->rejects(fn() => new CodPellCommonRecord()->response($xml));
        }
    }

    public function testNoEntityXincludeOrSchemaHintCanFetchAnExternalResource(): void
    {
        $previous = libxml_get_external_entity_loader();
        $calls = 0;
        libxml_set_external_entity_loader(static function () use (&$calls) {
            $calls++;
            return null;
        });
        try {
            $base = $this->response(true);
            $hint = '<CommonRecord xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" ';
            $hint .= 'xsi:schemaLocation="' . CodSchemaCatalog::XML_NAMESPACE;
            $hint .= ' https://example.invalid/private.xsd" ';
            $hinted = str_replace('<CommonRecord ', $hint, $base);
            self::assertSame([], new CodPellCommonRecord()->response($hinted)->data()['schools']);
            $external = '<!DOCTYPE CommonRecord SYSTEM "file:///etc/passwd"><CommonRecord ';
            $attempts = [
                str_replace('<CommonRecord ', $external, $base),
                str_replace('<Receipt>', '<xi:include xmlns:xi="http://www.w3.org/2001/XInclude" '
                    . 'href="https://example.invalid/private"/><Receipt>', $base),
                str_replace('<Receipt>', str_repeat('<a>', 34) . str_repeat('</a>', 34) . '<Receipt>', $base),
                str_replace('<Receipt>', str_repeat('<a/>', 100001) . '<Receipt>', $base),
            ];
            foreach ($attempts as $bytes) {
                $this->rejects(fn() => new CodPellCommonRecord()->response($bytes));
            }
            self::assertSame(0, $calls);
        } finally {
            libxml_set_external_entity_loader($previous);
        }
    }

    public function testSchemaOrderUnknownFieldsDuplicatesAndUnreviewedYearsCannotProduceASubmission(): void
    {
        $good = $this->students();
        $changes = [];
        $value = $good;
        $value[0]["Pell"][0]["FinancialAwardAmount"] = 7395.0;
        $changes[] = $value;
        $value = $good;
        $value[0]["Pell"][0]["FinancialAwardYear"] = 2028;
        $changes[] = $value;
        $value = $good;
        $value[0]["Pell"][0]["Unexpected"] = "PRIVATE";
        $changes[] = $value;
        $changes[] = [$good[0], $good[0]];
        $value = $good;
        $value[0]["Pell"][] = $good[0]["Pell"][0];
        $value[0]["Pell"][1]["FinancialAwardNumber"] = "001";
        $changes[] = $value;
        $value = $good;
        $value[0]["Pell"][0]["Disbursement"][] = $good[0]["Pell"][0]["Disbursement"][0];
        $changes[] = $value;
        foreach ([66, 91, null] as $sequence) {
            $value = $good;
            $value[0]["Pell"][0]["Disbursement"][0][
            "DisbursementSequenceNumber"
            ] = $sequence;
            $changes[] = $value;
        }
        $value = $good;
        $value[0]["Pell"][0]["Disbursement"][0][
        "DisbursementSequenceNumber"
        ] = 2;
        $value[0]["Pell"][0]["Disbursement"][0][
        "DisbursementReleaseIndicator"
        ] = false;
        $changes[] = $value;
        $value = $good;
        $value[0]["Pell"][] = $good[0]["Pell"][0];
        $value[0]["Pell"][1]["FinancialAwardNumber"] = 2;
        $changes[] = $value;
        foreach ($changes as $students) {
            $this->rejects(fn() => $this->submission($students));
        }
        $xml = $this->response(true);
        $this->rejects(
            fn() => CodXml::document(
                str_replace(
                    "<Receipt>2026-12-01T12:35:00Z</Receipt>",
                    "<Response/><Receipt>2026-12-01T12:35:00Z</Receipt>",
                    $xml,
                ),
            ),
        );
    }

    public function testCodecProducesAProtectedPortPacketWithoutLosingTheWireIdentity(): void
    {
        $id = EntityId::generate();
        $doc = CodDocumentId::fromInstant(
            new DateTimeImmutable("2026-12-01T12:34:56.129999Z"),
            "11111111",
        );
        $packet = new CodPellCommonRecord()->packet(
            $id,
            $doc,
            "11111111",
            "22222222",
            $this->students(),
        );
        self::assertSame($id, $packet->id);
        self::assertSame("cod-5.0d", $packet->protocol);
        self::assertSame("CRPG27IN", $packet->messageClass);
        self::assertSame("TG71900", $packet->mailbox);
        self::assertSame($doc->value, $packet->externalId);
        self::assertSame($this->submission(), $packet->bytes());
    }

    public function testAnExactResponseMatchesEverySubmittedLevelAndExposesOnlyPositionsAndEnumeratedCodes(): void
    {
        $packet = $this->packet();
        $result = new CodPellResponseMatcher()->match(
            $packet,
            $this->acceptedResponse()->saveXML(),
        )->result();
        self::assertSame("matched", $result["status"]);
        self::assertSame($packet->id->value, $result["file_id"]);
        self::assertSame(0, $result["unmatched_records"]);
        self::assertSame(
            ["r0", "r0.a0", "r0.a0.s0", "r0.a0.s0.p0", "r0.a0.s0.p0.d0"],
            array_column($result["records"], "position"),
        );
        self::assertSame(
            ["A", "A", "A", "A", "A"],
            array_column($result["records"], "code"),
        );
        $safe = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (
            [
                "000000001",
                "Example",
                "2000-01-01",
                "7395",
                "50.001",
                "11111111",
                "PRIVATE",
            ] as $private
        ) {
            self::assertStringNotContainsString($private, $safe);
        }
    }

    public function testMatchingPreservesIndependentCorrectionRejectionAndMissingParentCodes(): void
    {
        $result = new CodPellResponseMatcher()->match(
            $this->packet(),
            $this->response(),
        )->result();
        self::assertSame("review_required", $result["status"]);
        self::assertSame(0, $result["unmatched_records"]);
        self::assertSame(
            [null, null, "A", "C", "R"],
            array_column($result["records"], "code"),
        );
    }

    public function testAStandardResponseMatchesKeysWithoutEchoingPrivateFinancialValues(): void
    {
        $doc = $this->acceptedResponse();
        $x = $this->xpath($doc);
        foreach ($x->query('//c:Student/c:Name|//c:Pell/*|//c:Disbursement/*') as $node) {
            if (
                !in_array(
                    $node->localName,
                    ['FinancialAwardYear', 'Disbursement', 'DisbursementSequenceNumber', 'Response'],
                    true
                )
            ) {
                $node->parentNode->removeChild($node);
            }
        }
        $xml = $doc->saveXML();
        self::assertStringNotContainsString('<FinancialAwardAmount>', $xml);
        self::assertStringNotContainsString('<DisbursementAmount>', $xml);
        $result = new CodPellResponseMatcher()->match($this->packet(), $xml)->result();
        self::assertSame('matched', $result['status']);
        self::assertSame(['A', 'A', 'A', 'A', 'A'], array_column($result['records'], 'code'));
    }

    public function testMatchingNeverUsesAnAcceptedParentForMissingOrDifferentlySequencedDisbursements(): void
    {
        foreach (["remove", "sequence", "nil_sequence"] as $change) {
            $doc = $this->acceptedResponse();
            $x = $this->xpath($doc);
            if ($change === "remove") {
                $disbursement = $x->query("//c:Disbursement")->item(0);
                $disbursement->parentNode->removeChild($disbursement);
            } else {
                $sequence = $x
                    ->query("//c:DisbursementSequenceNumber")
                    ->item(0);
                if ($change === "nil_sequence") {
                    $sequence->textContent = "";
                    $sequence->setAttributeNS(
                        "http://www.w3.org/2001/XMLSchema-instance",
                        "xsi:nil",
                        "true",
                    );
                } else {
                    $sequence->textContent = "2";
                }
            }
            $result = new CodPellResponseMatcher()->match(
                $this->packet(),
                $doc->saveXML(),
            )->result();
            self::assertSame("review_required", $result["status"]);
            self::assertSame(
                ["A", "A", "A", "A", null],
                array_column($result["records"], "code"),
            );
            self::assertSame(
                $change === "remove" ? 0 : 1,
                $result["unmatched_records"],
            );
        }
    }

    public function testWrongPersonYearOrDuplicateWireIdentityRequiresReviewWithoutCrossMatching(): void
    {
        foreach (["person", "year", "duplicate"] as $change) {
            $doc = $this->acceptedResponse();
            $x = $this->xpath($doc);
            if ($change === "person") {
                $x->query("//c:Index/c:SSN")->item(0)->textContent = "000000002";
            } elseif ($change === "year") {
                $x->query("//c:Pell/c:FinancialAwardYear")->item(0)->textContent = "2028";
            } else {
                $pell = $x->query("//c:Pell")->item(0);
                $pell->parentNode->insertBefore($pell->cloneNode(true), $pell);
            }
            $result = new CodPellResponseMatcher()->match(
                $this->packet(),
                $doc->saveXML(),
            )->result();
            self::assertSame("review_required", $result["status"]);
            self::assertGreaterThan(0, $result["unmatched_records"]);
            if ($change !== "duplicate") {
                self::assertNull($result["records"][3]["code"]);
                self::assertNull($result["records"][4]["code"]);
            }
        }
    }

    public function testWrongDocumentRecipientOrResponseFamilyCannotMatchAnOriginalSubmission(): void
    {
        $good = $this->acceptedResponse()->saveXML();
        foreach (
            [
                str_replace(
                    "2026-12-01T12:34:56.1211111111",
                    "2026-12-01T12:34:56.1311111111",
                    $good,
                ),
                str_replace(
                    "<RoutingID>11111111</RoutingID>",
                    "<RoutingID>33333333</RoutingID>",
                    $good,
                ),
                str_replace(
                    "<DocumentTypeCode>RS</DocumentTypeCode>",
                    "<DocumentTypeCode>WB</DocumentTypeCode>",
                    $good,
                ),
            ] as $bytes
        ) {
            $this->rejects(
                fn() => new CodPellResponseMatcher()->match(
                    $this->packet(),
                    $bytes,
                )->result(),
            );
        }
    }

    public function testReceiptDocumentRejectionAndReservedDuplicateStatusCannotImplyRecordAcceptance(): void
    {
        $matcher = new CodPellResponseMatcher();
        $packet = $this->packet();
        $received = $matcher->match($packet, $this->response(true))->result();
        self::assertSame("received", $received["status"]);
        self::assertSame(
            [null, null, null, null, null],
            array_column($received["records"], "code"),
        );
        $good = $this->acceptedResponse()->saveXML();
        foreach (
            ["R" => "document_rejected", "D" => "review_required"] as $code => $status
        ) {
            $result = $matcher->match(
                $packet,
                str_replace(
                    "<DocumentStatusCode>A</DocumentStatusCode>",
                    "<DocumentStatusCode>" . $code . "</DocumentStatusCode>",
                    $good,
                ),
            )->result();
            self::assertSame($status, $result["status"]);
            self::assertSame(
                ["A", "A", "A", "A", "A"],
                array_column($result["records"], "code"),
            );
        }
    }

    public function testRealCodWireBytesPassThroughEncryptedSaigCustodyAndExactResponseCorrelation(): void
    {
        $root = '/tmp/etsis-cod-exchange-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $config = Collection::factory([]);
        $config->setConfigKey('app', ['crypto_key' => Key::createNewRandomKey()->saveToAsciiSafeString()]);
        $files = new PrivateFederalFiles(new DefuseMessageCipher($config), $root);
        $routes = new FederalTransports(new InstitutionManagedSaig($files));
        $packet = $this->packet();
        try {
            $handoff = $routes->select()->dispatch($packet);
            self::assertSame('ready_for_transfer', $handoff->status);
            self::assertSame($packet->id->value, $handoff->file->value);
            $retained = $files->read($handoff->file);
            self::assertSame($packet->bytes(), $retained->bytes());
            self::assertSame($packet->metadata(), $retained->metadata());
            self::assertStringNotContainsString(
                '000000001',
                file_get_contents($root . '/' . $packet->id->value . '/file.protected')
            );
            $result = new CodPellResponseMatcher()->match($retained, $this->acceptedResponse()->saveXML())->result();
            self::assertSame('matched', $result['status']);
            self::assertSame($handoff->file->value, $result['file_id']);
        } finally {
            foreach (glob($root . '/' . $packet->id->value . '/*') as $path) {
                unlink($path);
            }
            if (is_dir($root . '/' . $packet->id->value)) {
                rmdir($root . '/' . $packet->id->value);
            }
            rmdir($root);
        }
    }
}
