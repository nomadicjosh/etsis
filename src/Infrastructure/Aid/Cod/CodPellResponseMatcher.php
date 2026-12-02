<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use DOMElement;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\FederalResponse;
use InvalidArgumentException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/** Correlates a direct response to exact retained wire identities. It neither posts money nor accepts corrections. */
final class CodPellResponseMatcher
{
    public function match(
        FederalFile $request,
        #[\SensitiveParameter] string $responseBytes,
    ): FederalResponse {
        try {
            return $this->compare($request, $responseBytes);
        } catch (Throwable) {
            throw new InvalidArgumentException(
                trans(
                    "The COD response cannot be matched to this retained submission.",
                ),
            );
        }
    }

    private function compare(
        FederalFile $request,
        #[\SensitiveParameter] string $responseBytes,
    ): FederalResponse {
        $schema = CodSchemaCatalog::forProtocol($request->protocol);
        $catalog = CodSchemaCatalog::pellClasses(2026, $schema['version']);
        if (
            $request->protocol !== "cod-" . $catalog["schema"] ||
            $request->direction !== "outbound" ||
            $request->messageClass !== $catalog["outbound"] ||
            $request->mailbox !== $catalog["destination"]
        ) {
            throw new InvalidArgumentException();
        }
        $root = CodXml::document($request->bytes(), $catalog['schema'])->documentElement;
        $header = self::one($root, "TransmissionData") ?? throw new InvalidArgumentException();
        $id = new CodDocumentId(self::value($header, "DocumentID") ?? "");
        $source = self::one($header, "Source") ?? throw new InvalidArgumentException();
        $parties = [
            ...self::all($source, "School"),
            ...self::all($source, "ThirdPartyServicer"),
        ];
        $destination = self::one(self::one($header, "Destination"), "COD");
        if (
            count($parties) !== 1 ||
            self::value($parties[0], "RoutingID") !== $id->source() ||
            $request->externalId !== $id->value ||
            self::value($destination, "RoutingID") !== "00000001" ||
            self::one($root, "Receipt") !== null ||
            self::one($root, "Response") !== null
        ) {
            throw new InvalidArgumentException();
        }
        $data = new CodPellCommonRecord()->response($responseBytes)->data();
        if (
            $data['schema'] !== $catalog['schema'] ||
            $data["document_id"] !== $id->value ||
            $data["recipient"]["routing_id"] !== $id->source() ||
            $data["recipient"]["kind"] !== $parties[0]->localName ||
            ($data["document_type"] !== null && $data["document_type"] !== "RS")
        ) {
            throw new InvalidArgumentException();
        }
        $expected = [];
        $positions = [];
        foreach (self::all($root, "ReportingSchool") as $ri => $reporting) {
            $rk = self::value($reporting, "RoutingID") ?? "";
            self::expect(
                $expected,
                $positions,
                ["reporting", $rk],
                "r" . $ri,
                "reporting_school",
            );
            foreach (
                self::all($reporting, "AttendedSchool") as $ai => $attended
            ) {
                $ak = self::value($attended, "RoutingID") ?? "";
                $ap = "r" . $ri . ".a" . $ai;
                self::expect(
                    $expected,
                    $positions,
                    ["attended", $rk, $ak],
                    $ap,
                    "attended_school",
                );
                foreach (self::all($attended, "Student") as $si => $student) {
                    $index = self::one($student, "Index") ?? throw new InvalidArgumentException();
                    $sk = self::identity([
                        "SSN" => self::value($index, "SSN"),
                        "BirthDate" => self::value($index, "BirthDate"),
                        "LastName" => self::value($index, "LastName"),
                    ]);
                    $sp = $ap . ".s" . $si;
                    self::expect(
                        $expected,
                        $positions,
                        ["student", $rk, $ak, $sk],
                        $sp,
                        "student",
                    );
                    $awards = self::all($student, "Pell");
                    if (count($awards) !== 1) {
                        throw new InvalidArgumentException();
                    }
                    foreach ($student->childNodes as $child) {
                        if (
                            $child instanceof DOMElement &&
                            in_array(
                                $child->localName,
                                [
                                    "DLSubsidized",
                                    "DLUnsubsidized",
                                    "DLPLUS",
                                    "TEACH",
                                    "ACG",
                                    "SMART",
                                    "IASG",
                                ],
                                true,
                            )
                        ) {
                            throw new InvalidArgumentException();
                        }
                    }
                    foreach ($awards as $pi => $pell) {
                        $year = (int) (self::value($pell, "FinancialAwardYear") ?? "0");
                        if ($year !== 2027) {
                            throw new InvalidArgumentException();
                        }
                        $pp = $sp . ".p" . $pi;
                        self::expect(
                            $expected,
                            $positions,
                            ["pell", $rk, $ak, $sk, $year],
                            $pp,
                            "pell_award",
                        );
                        foreach (
                            self::all($pell, "Disbursement") as $di => $disbursement
                        ) {
                            $sequence = (int) (self::value($disbursement, "DisbursementSequenceNumber",) ?? "0");
                            if ($sequence < 1 || $sequence > 65) {
                                throw new InvalidArgumentException();
                            }
                            self::expect(
                                $expected,
                                $positions,
                                [
                                    "disbursement",
                                    $rk,
                                    $ak,
                                    $sk,
                                    $year,
                                    (int) $disbursement->getAttribute("Number"),
                                    $sequence,
                                ],
                                $pp . ".d" . $di,
                                "pell_disbursement",
                            );
                        }
                    }
                }
            }
        }
        if (count($expected) < 4) {
            throw new InvalidArgumentException();
        }
        $unknown = (int) $data["other_program_count"];
        $seen = [];
        foreach ($data["schools"] as $reporting) {
            $rk = $reporting["routing_id"];
            self::received(
                $expected,
                $seen,
                $unknown,
                ["reporting", $rk],
                $reporting["response"]["code"],
            );
            foreach ($reporting["attended"] as $attended) {
                $ak = $attended["routing_id"];
                self::received(
                    $expected,
                    $seen,
                    $unknown,
                    ["attended", $rk, $ak],
                    $attended["response"]["code"],
                );
                foreach ($attended["students"] as $student) {
                    $sk = self::identity($student["index"]);
                    self::received(
                        $expected,
                        $seen,
                        $unknown,
                        ["student", $rk, $ak, $sk],
                        $student["response"]["code"],
                    );
                    foreach ($student["pell"] as $pell) {
                        $year = (int) ($pell["values"]["FinancialAwardYear"] ?? 0);
                        self::received(
                            $expected,
                            $seen,
                            $unknown,
                            ["pell", $rk, $ak, $sk, $year],
                            $pell["response"]["code"],
                        );
                        foreach ($pell["disbursements"] as $disbursement) {
                            self::received(
                                $expected,
                                $seen,
                                $unknown,
                                [
                                    "disbursement",
                                    $rk,
                                    $ak,
                                    $sk,
                                    $year,
                                    $disbursement["number"],
                                    (int) ($disbursement["values"][
                                        "DisbursementSequenceNumber"
                                    ] ?? 0),
                                ],
                                $disbursement["response"]["code"],
                                $disbursement['response']['previous_sequence'] === null ? null
                                    : (int) $disbursement['response']['previous_sequence'],
                            );
                        }
                    }
                }
            }
        }
        $records = array_values($expected);
        $correction = null;
        if ($unknown === 0 && count($records) === 5) {
            $submitted = $root->getElementsByTagNameNS($catalog['namespace'], 'Disbursement');
            $returned = CodXml::document($responseBytes, $catalog['schema'])->getElementsByTagNameNS(
                $catalog['namespace'],
                'Disbursement'
            );
            if ($submitted->length === 1 && $returned->length === 1) {
                $correction = (new CodPellCorrectedValues())->read(
                    $submitted->item(0),
                    $returned->item(0),
                    $data['process_on']
                );
            }
        }
        $documentEdits = array_values(array_unique(array_map(
            static fn(array $edit): string => $edit['code'] ?? '',
            $data['edits']
        ), SORT_STRING));
        sort($documentEdits, SORT_STRING);
        $status = "review_required";
        if ($data["document_status"] === "R") {
            $status = "document_rejected";
        } elseif (
            $data["document_status"] === null &&
            $data["receipt_at"] !== null &&
            $data["schools"] === []
        ) {
            $status = "received";
        } elseif (
            $data["document_status"] === "A" && !in_array('003', $documentEdits, true) &&
            $unknown === 0 && $correction === null &&
            count(
                array_filter(
                    $records,
                    static fn(array $record): bool => $record["code"] === "A",
                ),
            ) === count($records)
        ) {
            $status = "matched";
        }
        // Only typed allowlisted corrections leave custody; raw error values, identifiers and messages stay private.
        return new FederalResponse('cod-' . $data['schema'], [
            "file_id" => $request->id->value,
            "status" => $status,
            "document_status" => $data["document_status"],
            "document_edits" => $documentEdits,
            "unmatched_records" => $unknown,
            "records" => $records,
            "correction" => $correction,
        ]);
    }

    private static function identity(
        #[\SensitiveParameter] array $index,
    ): string {
        if (
            array_diff(["SSN", "BirthDate", "LastName"], array_keys($index)) !==
            []
        ) {
            throw new InvalidArgumentException();
        }
        return hash(
            "sha256",
            json_encode(
                [$index["SSN"], $index["BirthDate"], $index["LastName"]],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    private static function key(#[\SensitiveParameter] array $key): string
    {
        return hash("sha256", json_encode($key, JSON_THROW_ON_ERROR));
    }

    private static function expect(
        array &$expected,
        array &$positions,
        #[\SensitiveParameter] array $key,
        string $position,
        string $kind,
    ): void {
        $hash = self::key($key);
        if (
            isset($positions[$position]) ||
            isset($expected[$hash]) ||
            count($expected) >= 10000
        ) {
            throw new InvalidArgumentException();
        }
        $positions[$position] = true;
        $expected[$hash] = [
            "position" => $position,
            "kind" => $kind,
            "code" => null,
            ...($kind === 'pell_disbursement' ? ['previous_sequence' => null] : []),
        ];
    }

    private static function received(
        array &$expected,
        array &$seen,
        int &$unknown,
        #[\SensitiveParameter] array $key,
        ?string $code,
        ?int $previousSequence = null,
    ): void {
        $hash = self::key($key);
        if (!isset($expected[$hash]) || isset($seen[$hash])) {
            ++$unknown;
            return;
        }
        $seen[$hash] = true;
        $expected[$hash]["code"] = $code;
        if ($expected[$hash]['kind'] === 'pell_disbursement') {
            $expected[$hash]['previous_sequence'] = $previousSequence;
        }
    }

    private static function all(
        #[\SensitiveParameter] ?DOMElement $parent,
        string $name,
    ): array {
        $found = [];
        foreach ($parent?->childNodes ?? [] as $child) {
            if (
                $child instanceof DOMElement &&
                $child->namespaceURI === $parent->namespaceURI &&
                $child->localName === $name
            ) {
                $found[] = $child;
            }
        }
        return $found;
    }

    private static function one(
        #[\SensitiveParameter] ?DOMElement $parent,
        string $name,
    ): ?DOMElement {
        return self::all($parent, $name)[0] ?? null;
    }

    private static function value(
        #[\SensitiveParameter] ?DOMElement $parent,
        string $name,
    ): ?string {
        return self::one($parent, $name)?->textContent;
    }
}
