<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use DOMDocument;
use DOMElement;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Restricted wire adapter; authorization, genuine award sources and transport are separate ports. */
final class CodPellCommonRecord
{
    public const string SOFTWARE_PROVIDER = 'etsis';
    public const string SOFTWARE_VERSION = 'alpha';

    public function packet(
        EntityId $fileId,
        CodDocumentId $id,
        string $reportingSchool,
        string $attendedSchool,
        #[\SensitiveParameter] array $students,
        string $sourceKind = "School",
        string $responseMode = "S",
        string $schemaVersion = CodSchemaCatalog::VERSION,
    ): FederalFile {
        $catalog = CodSchemaCatalog::pellClasses(2026, $schemaVersion);
        return new FederalFile(
            id: $fileId,
            protocol: "cod-" . $catalog["schema"],
            direction: "outbound",
            messageClass: $catalog["outbound"],
            mailbox: $catalog["destination"],
            externalId: $id->value,
            bytes: $this->submission(
                $id,
                $reportingSchool,
                $attendedSchool,
                $students,
                $sourceKind,
                $responseMode,
                $schemaVersion,
            ),
        );
    }

    /** Reuse the exact accepted origination identity; the source protocol qualifies its agency checkpoint. */
    public function disbursementPacket(
        #[\SensitiveParameter] FederalFile $origin,
        EntityId $file,
        CodDocumentId $document,
        #[\SensitiveParameter] array $disbursement,
        string $sourceKind,
        ?string $schemaVersion = null
    ): FederalFile {
        try {
            $schema = CodSchemaCatalog::forProtocol($origin->protocol);
            $root = CodXml::document($origin->bytes(), $schema['version'])->documentElement;
            $reporting = self::all($root, 'ReportingSchool');
            $attended = count($reporting) === 1 ? self::all($reporting[0], 'AttendedSchool') : [];
            $students = count($attended) === 1 ? self::all($attended[0], 'Student') : [];
            $pell = count($students) === 1 ? self::all($students[0], 'Pell') : [];
            if (
                $origin->direction !== 'outbound' || count($pell) !== 1 ||
                self::all($pell[0], 'Disbursement') !== [] || self::one($root, 'Response') !== null ||
                self::one($root, 'Receipt') !== null
            ) {
                throw self::invalid();
            }
            $index = self::one($students[0], 'Index') ?? throw self::invalid();
            $name = self::one($students[0], 'Name');
            $award = self::values($pell[0], self::PELL);
            $award['Disbursement'] = [$disbursement];
            $student = ['Index' => self::values($index, ['SSN', 'BirthDate', 'LastName']), 'Pell' => [$award]];
            if ($name !== null) {
                $student['Name'] = self::values($name, ['FirstName', 'MiddleName', 'LastName']);
            }
            return $this->packet(
                $file,
                $document,
                self::value($reporting[0], 'RoutingID') ?? '',
                self::value($attended[0], 'RoutingID') ?? '',
                [$student],
                $sourceKind,
                schemaVersion: $schemaVersion ?? $schema['version']
            );
        } catch (\Throwable) {
            throw self::invalid();
        }
    }

    private const array PELL = [
        "AwardKey",
        "FinancialAwardYear",
        "FPSTransactionNumber",
        "FinancialAwardAmount",
        "FinancialAwardNumber",
        "FinancialAwardID",
        "AttendanceCost",
        "LowTuitionFeesCode",
        "IncarceratedIndicator",
        "VerificationStatusCode",
        "EnrollmentDate",
        "AdditionalEligibilityIndicator",
        "StudentEligibilityCode",
        "AbilityToBenefitTestAdministratorCode",
        "AbilityToBenefitTestCode",
        "AbilityToBenefitStateCode",
        "AbilityToBenefitCompletionDate",
    ];
    private const array DISBURSEMENT = [
        "DisbursementAmount",
        "DisbursementDate",
        "DisbursementReleaseIndicator",
        "DisbursementSequenceNumber",
        "EnrollmentSchoolCode",
        "PaymentPeriodStartDate",
        "PaymentPeriodEndDate",
        "EnrollmentStatus",
        "EnrollmentIntensity",
        "ProgramCIPCode",
        "PublishedPgmLengthYears",
        "PublishedPgmLengthMonths",
        "PublishedPgmLengthWeeks",
        "WeeksProgramsAcademicYear",
        "SpecialPrograms",
        "ProgramCredentialLevel",
    ];
    private const array DISBURSEMENT_END = [
        "ProgramCIPCodeYear",
        "EnrollmentStatusEffectiveDate",
        "IncarceratedStudentIndicator",
    ];
    private const array CIP = [
        "ProgramCIPCode",
        "PublishedPgmLengthYears",
        "PublishedPgmLengthMonths",
        "PublishedPgmLengthWeeks",
        "WeeksProgramsAcademicYear",
        "SpecialPrograms",
        "ProgramCredentialLevel",
        "WorkforcePellTuitionAndFees",
    ];
    private const array CURRENCY = [
        "FinancialAwardAmount",
        "AttendanceCost",
        "DisbursementAmount",
        "WorkforcePellTuitionAndFees",
    ];
    private const string XSI = "http://www.w3.org/2001/XMLSchema-instance";

    public function submission(
        CodDocumentId $id,
        string $reportingSchool,
        string $attendedSchool,
        #[\SensitiveParameter] array $students,
        string $sourceKind = "School",
        string $responseMode = "S",
        string $schemaVersion = CodSchemaCatalog::VERSION,
    ): string {
        try {
            return $this->build(
                $id,
                $reportingSchool,
                $attendedSchool,
                $students,
                $sourceKind,
                $responseMode,
                $schemaVersion
            );
        } catch (\Throwable) {
            throw self::invalid();
        }
    }

    private function build(
        CodDocumentId $id,
        string $reportingSchool,
        string $attendedSchool,
        #[\SensitiveParameter] array $students,
        string $sourceKind,
        string $responseMode,
        string $schemaVersion,
    ): string {
        CodDocumentId::routing($reportingSchool);
        CodDocumentId::routing($attendedSchool);
        if (
            !in_array($sourceKind, ["School", "ThirdPartyServicer"], true) ||
            !in_array($responseMode, ["S", "F"], true) ||
            !array_is_list($students)
        ) {
            throw self::invalid();
        }
        if (count($students) < 1 || count($students) > 100) {
            throw self::invalid();
        }
        $doc = new DOMDocument("1.0", "UTF-8");
        $root = $doc->createElementNS(
            CodSchemaCatalog::definition($schemaVersion)['namespace'],
            "CommonRecord",
        );
        $doc->appendChild($root);
        $header = self::element($root, "TransmissionData");
        self::scalar($header, "DocumentID", $id->value);
        self::scalar($header, "CreatedDateTime", $id->created());
        self::scalar(
            self::element(self::element($header, "Source"), $sourceKind),
            "RoutingID",
            $id->source(),
        );
        self::scalar(
            self::element(self::element($header, "Destination"), "COD"),
            "RoutingID",
            "00000001",
        );
        $software = self::element($header, 'Software');
        self::scalar($software, 'SoftwareProvider', self::SOFTWARE_PROVIDER);
        self::scalar($software, 'SoftwareVersion', self::SOFTWARE_VERSION);
        self::scalar($header, "FullResponseCode", $responseMode);
        $reporting = self::element($root, "ReportingSchool");
        self::scalar($reporting, "RoutingID", $reportingSchool);
        $attended = self::element($reporting, "AttendedSchool");
        self::scalar($attended, "RoutingID", $attendedSchool);
        $seen = [];
        $awardCount = 0;
        $awardTotal = 0;
        $completeAwardTotal = true;
        $disbursementCount = 0;
        $disbursementTotal = 0;
        foreach ($students as $data) {
            if (
                !is_array($data) ||
                !isset($data["Index"], $data["Pell"]) ||
                !is_array($data["Index"])
            ) {
                throw self::invalid();
            }
            self::keys($data, [
                "Index",
                "PersonIdentifiers",
                "Birth",
                "Name",
                "Citizenship",
                "Pell",
            ]);
            $index = $data["Index"];
            if (
                array_diff(
                    ["SSN", "BirthDate", "LastName"],
                    array_keys($index),
                ) !== [] ||
                !is_string($index["SSN"]) ||
                preg_match('/^[0-9]{9}$/D', $index["SSN"]) !== 1 ||
                !is_string($index["BirthDate"]) ||
                !is_string($index["LastName"]) ||
                trim($index["LastName"]) === ""
            ) {
                throw self::invalid();
            }
            $key = $index["SSN"] . ":" . $index["BirthDate"] . ":" . mb_strtoupper(trim($index["LastName"]));
            if (isset($seen[$key])) {
                throw self::invalid();
            }
            $seen[$key] = true;
            $student = self::element($attended, "Student");
            self::fields(self::element($student, "Index"), $index, [
                "SSN",
                "BirthDate",
                "LastName",
            ]);
            foreach (
                [
                    "PersonIdentifiers" => ["SSN", "SchoolAssignedPersonID"],
                    "Birth" => ["BirthDate"],
                    "Name" => ["FirstName", "MiddleName", "LastName", "Suffix"],
                    "Citizenship" => ["CitizenshipStatusCode"],
                ] as $name => $fields
            ) {
                if (array_key_exists($name, $data)) {
                    if (!is_array($data[$name])) {
                        throw self::invalid();
                    }
                    self::fields(
                        self::element($student, $name),
                        $data[$name],
                        $fields,
                    );
                }
            }
            if (
                !is_array($data["Pell"]) ||
                !array_is_list($data["Pell"]) ||
                count($data["Pell"]) < 1 ||
                count($data["Pell"]) > 10
            ) {
                throw self::invalid();
            }
            $awards = [];
            foreach ($data["Pell"] as $award) {
                if (!is_array($award) || !isset($award["FinancialAwardYear"])) {
                    throw self::invalid();
                }
                if (
                    !in_array(
                        $award["FinancialAwardYear"],
                        [2027, "2027"],
                        true,
                    )
                ) {
                    throw self::invalid();
                }
                CodSchemaCatalog::pellClasses(
                    (int) $award["FinancialAwardYear"] - 1,
                );
                if (isset($award["FinancialAwardNumber"])) {
                    self::wireNumber($award["FinancialAwardNumber"], 999);
                }
                // COD establishes one Pell award per attended school/student/year, regardless of an optional number.
                $awardKey = (string) $award["FinancialAwardYear"];
                if (isset($awards[$awardKey])) {
                    throw self::invalid();
                }
                $awards[$awardKey] = true;
                ++$awardCount;
                if (isset($award['FinancialAwardAmount'])) {
                    $awardTotal += self::minor($award['FinancialAwardAmount']);
                } else {
                    $completeAwardTotal = false;
                }
                self::keys($award, [...self::PELL, "Disbursement"]);
                $pell = self::element($student, "Pell");
                self::fields(
                    $pell,
                    array_diff_key($award, ["Disbursement" => true]),
                    self::PELL,
                );
                $disbursements = $award["Disbursement"] ?? [];
                if (
                    !is_array($disbursements) ||
                    !array_is_list($disbursements) ||
                    count($disbursements) > 2000
                ) {
                    throw self::invalid();
                }
                $numbers = [];
                foreach ($disbursements as $disbursement) {
                    if (
                        !is_array($disbursement) ||
                        !isset(
                            $disbursement["Number"],
                            $disbursement["DisbursementAmount"],
                            $disbursement["DisbursementDate"],
                            $disbursement["DisbursementSequenceNumber"],
                            $disbursement["DisbursementReleaseIndicator"],
                        ) ||
                        !is_bool($disbursement["DisbursementReleaseIndicator"])
                    ) {
                        throw self::invalid();
                    }
                    ++$disbursementCount;
                    $disbursementTotal += self::minor($disbursement['DisbursementAmount']);
                    $number = self::wireNumber($disbursement["Number"], 20);
                    $sequence = self::wireNumber(
                        $disbursement["DisbursementSequenceNumber"],
                        65,
                    );
                    if (
                        !$disbursement["DisbursementReleaseIndicator"] &&
                        $sequence !== 1
                    ) {
                        throw self::invalid();
                    }
                    $identity = $number . ":" . $sequence;
                    if (isset($numbers[$identity])) {
                        throw self::invalid();
                    }
                    $numbers[$identity] = true;
                    self::keys($disbursement, [
                        "Number",
                        ...self::DISBURSEMENT,
                        "CIP",
                        ...self::DISBURSEMENT_END,
                    ]);
                    $entry = self::element($pell, "Disbursement");
                    $entry->setAttribute("Number", (string) $number);
                    self::fields(
                        $entry,
                        array_intersect_key(
                            $disbursement,
                            array_flip(self::DISBURSEMENT),
                        ),
                        self::DISBURSEMENT,
                    );
                    $cips = $disbursement["CIP"] ?? [];
                    if (
                        !is_array($cips) ||
                        !array_is_list($cips) ||
                        count($cips) > 3
                    ) {
                        throw self::invalid();
                    }
                    $cipNumbers = [];
                    foreach ($cips as $cip) {
                        if (!is_array($cip) || !isset($cip["Number"])) {
                            throw self::invalid();
                        }
                        $cipNumber = self::wireNumber($cip["Number"], 3);
                        if (isset($cipNumbers[$cipNumber])) {
                            throw self::invalid();
                        }
                        $cipNumbers[$cipNumber] = true;
                        $element = self::element($entry, "CIP");
                        $element->setAttribute("Number", (string) $cipNumber);
                        self::fields(
                            $element,
                            array_diff_key($cip, ["Number" => true]),
                            self::CIP,
                        );
                    }
                    self::fields(
                        $entry,
                        array_intersect_key(
                            $disbursement,
                            array_flip(self::DISBURSEMENT_END),
                        ),
                        self::DISBURSEMENT_END,
                    );
                }
            }
        }
        $summary = self::element($reporting, 'ReportedFinancialSummary');
        $reporting->insertBefore($summary, $attended);
        self::scalar($summary, 'FinancialAwardType', 'Pell');
        self::scalar($summary, 'FinancialAwardYear', 2027);
        self::scalar($summary, 'TotalCount', $awardCount);
        if ($completeAwardTotal) {
            self::scalar($summary, 'TotalReportedAward', self::money($awardTotal));
        }
        if ($disbursementCount > 0) {
            self::scalar($summary, 'TotalReportedDisbursement', self::money($disbursementTotal));
        }
        $xml = $doc->saveXML();
        if ($xml === false) {
            throw self::invalid();
        }
        CodXml::document($xml, $schemaVersion);
        return $xml;
    }

    public function response(#[\SensitiveParameter] string $bytes): CodResponse
    {
        try {
            return $this->parse($bytes);
        } catch (\Throwable) {
            throw self::invalid();
        }
    }

    private function parse(#[\SensitiveParameter] string $bytes): CodResponse
    {
        $root = CodXml::document($bytes)->documentElement;
        $header = self::one($root, "TransmissionData") ?? throw self::invalid();
        $source = self::one($header, "Source") ?? throw self::invalid();
        $cod = self::one($source, "COD") ?? throw self::invalid();
        if (self::routing(self::value($cod, "RoutingID")) !== "00000001") {
            throw self::invalid();
        }
        $id = new CodDocumentId(self::value($header, "DocumentID") ?? "");
        $documentResponse = self::one($root, "Response");
        $receipt = self::value($root, "Receipt");
        if ($documentResponse === null && $receipt === null) {
            throw self::invalid();
        }
        $destination = self::one($header, "Destination") ?? throw self::invalid();
        $recipients = [];
        foreach (["School", "ThirdPartyServicer"] as $kind) {
            if (($party = self::one($destination, $kind)) !== null) {
                $routing = self::routing(self::value($party, "RoutingID"));
                CodDocumentId::routing($routing);
                $recipients[] = ["kind" => $kind, "routing_id" => $routing];
            }
        }
        if (count($recipients) !== 1) {
            throw self::invalid();
        }
        $schools = [];
        $otherPrograms = 0;
        $studentCount = 0;
        foreach (self::all($root, "ReportingSchool") as $reporting) {
            $attendedSchools = [];
            foreach (self::all($reporting, "AttendedSchool") as $attended) {
                $students = [];
                foreach (self::all($attended, "Student") as $student) {
                    if (++$studentCount > 1000) {
                        throw self::invalid();
                    }
                    $index = self::one($student, "Index") ?? throw self::invalid();
                    $awards = [];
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
                            ++$otherPrograms;
                        }
                    }
                    foreach (self::all($student, "Pell") as $pell) {
                        $disbursements = [];
                        foreach (
                            self::all($pell, "Disbursement") as $disbursement
                        ) {
                            $disbursements[] = [
                                "number" => (int) $disbursement->getAttribute(
                                    "Number",
                                ),
                                "values" => self::values($disbursement, [
                                    ...self::DISBURSEMENT,
                                    ...self::DISBURSEMENT_END,
                                    // Preserve an actual earlier response without sending this retired field again.
                                    'ProgramAttendanceBeginDate',
                                ]),
                                "cips" => array_map(
                                    static fn(DOMElement $cip): array => [
                                        "number" => (int) $cip->getAttribute(
                                            "Number",
                                        ),
                                        "values" => self::values(
                                            $cip,
                                            self::CIP,
                                        ),
                                    ],
                                    self::all($disbursement, "CIP"),
                                ),
                                "response" => self::result(
                                    self::one($disbursement, "Response"),
                                ),
                            ];
                        }
                        $awards[] = [
                            "values" => self::values($pell, self::PELL),
                            "response" => self::result(
                                self::one($pell, "Response"),
                            ),
                            "response_values" => self::values(
                                self::one($pell, "Response"),
                                [
                                    "YTDDisbursementAmount",
                                    "IASGEligible",
                                    "CFHEligible",
                                    "WorkforcePellEligible",
                                    "TotalEligibilityUsed",
                                    "ScheduledGrant",
                                    "NegativePendingAmount",
                                    "FSACode",
                                    "FPSVerificationIndicator",
                                    "HighestFPSTransactionNumber",
                                    "LifetimeEligibilityUsed",
                                    "NewFPSTransactionNumber",
                                    "ProfessionalJudgmentFlag",
                                ],
                            ),
                            "disbursements" => $disbursements,
                        ];
                    }
                    $students[] = [
                        "index" => self::values($index, [
                            "SSN",
                            "BirthDate",
                            "LastName",
                        ]),
                        "response" => self::result(
                            self::one($student, "Response"),
                        ),
                        "pell" => $awards,
                    ];
                }
                $attendedSchools[] = [
                    "routing_id" => self::routing(self::value($attended, "RoutingID")),
                    "response" => self::result(
                        self::one($attended, "Response"),
                    ),
                    "students" => $students,
                ];
            }
            $schools[] = [
                "routing_id" => self::routing(self::value($reporting, "RoutingID")),
                "response" => self::result(self::one($reporting, "Response")),
                "attended" => $attendedSchools,
            ];
        }
        return new CodResponse([
            'schema' => CodSchemaCatalog::forNamespace($root->namespaceURI)['version'],
            "document_id" => $id->value,
            "created_at" => self::value($header, "CreatedDateTime"),
            "recipient" => $recipients[0],
            "receipt_at" => $receipt,
            "document_type" => self::value(
                $documentResponse,
                "DocumentTypeCode",
            ),
            "document_status" => self::value(
                $documentResponse,
                "DocumentStatusCode",
            ),
            "process_on" => self::value($documentResponse, "ProcessDate"),
            "edits" => self::edits($documentResponse),
            "schools" => $schools,
            "other_program_count" => $otherPrograms,
        ]);
    }

    private static function routing(?string $value): string
    {
        if ($value === null || preg_match('/^[0-9]{1,8}$/D', $value) !== 1) {
            throw self::invalid();
        }
        return str_pad($value, 8, '0', STR_PAD_LEFT);
    }

    private static function minor(mixed $amount): int
    {
        if (!is_string($amount) || preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $amount) !== 1) {
            throw self::invalid();
        }
        return (int) str_replace('.', '', $amount);
    }

    private static function money(int $minor): string
    {
        return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function element(
        DOMElement $parent,
        string $name,
    ): DOMElement {
        $element = $parent->ownerDocument->createElementNS(
            $parent->namespaceURI,
            $name,
        );
        $parent->appendChild($element);
        return $element;
    }

    private static function scalar(
        DOMElement $parent,
        string $name,
        mixed $value,
    ): void {
        if (
            $value !== null &&
            !is_string($value) &&
            !is_int($value) &&
            !is_bool($value)
        ) {
            throw self::invalid();
        }
        $element = self::element($parent, $name);
        if ($value === null) {
            $element->setAttributeNS(self::XSI, "xsi:nil", "true");
            return;
        }
        if (
            in_array($name, self::CURRENCY, true) &&
            (!is_string($value) ||
                preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $value) !== 1)
        ) {
            throw self::invalid();
        }
        $text = is_bool($value) ? ($value ? "true" : "false") : (string) $value;
        if (
            !mb_check_encoding($text, "UTF-8") ||
            strlen($text) > 10000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)
        ) {
            throw self::invalid();
        }
        $element->appendChild($parent->ownerDocument->createTextNode($text));
    }

    private static function fields(
        DOMElement $parent,
        array $data,
        array $order,
    ): void {
        self::keys($data, $order);
        foreach ($order as $name) {
            if (!array_key_exists($name, $data)) {
                continue;
            }
            if ($name === "ProgramCIPCode" && is_array($data[$name])) {
                if (!array_is_list($data[$name]) || count($data[$name]) > 3) {
                    throw self::invalid();
                }
                foreach ($data[$name] as $value) {
                    self::scalar($parent, $name, $value);
                }
            } else {
                self::scalar($parent, $name, $data[$name]);
            }
        }
    }

    private static function keys(array $data, array $allowed): void
    {
        if (array_diff(array_keys($data), $allowed) !== []) {
            throw self::invalid();
        }
    }

    private static function wireNumber(mixed $number, int $max): int
    {
        if (
            (!is_int($number) && !is_string($number)) ||
            preg_match('/^[0-9]{1,3}$/D', (string) $number) !== 1
        ) {
            throw self::invalid();
        }
        $number = (int) $number;
        if ($number < 1 || $number > $max) {
            throw self::invalid();
        }
        return $number;
    }

    private static function all(DOMElement $parent, string $name): array
    {
        $result = [];
        foreach ($parent->childNodes as $child) {
            if (
                $child instanceof DOMElement &&
                $child->localName === $name &&
                $child->namespaceURI === $parent->namespaceURI
            ) {
                $result[] = $child;
            }
        }
        return $result;
    }

    private static function one(DOMElement $parent, string $name): ?DOMElement
    {
        return self::all($parent, $name)[0] ?? null;
    }

    private static function value(?DOMElement $parent, string $name): ?string
    {
        return $parent === null ? null : self::one($parent, $name)?->textContent;
    }

    private static function values(?DOMElement $parent, array $names): array
    {
        $result = [];
        if ($parent === null) {
            return $result;
        }
        foreach ($names as $name) {
            $nodes = self::all($parent, $name);
            if ($nodes === []) {
                continue;
            }
            $values = array_map(static function (DOMElement $element): ?string {
                $nil = in_array($element->getAttributeNS(self::XSI, "nil"), ["true", "1"], true);
                return $nil ? null : $element->textContent;
            }, $nodes);
            $single = count($values) === 1 && !in_array($name, ["FSACode", "ProgramCIPCode"], true);
            $result[$name] = $single ? $values[0] : $values;
        }
        return $result;
    }

    private static function result(?DOMElement $element): array
    {
        return [
            "code" => self::value($element, "ResponseCode"),
            "edits" => self::edits($element),
            "previous_sequence" => self::value(
                $element,
                "PreviousSequenceNumber",
            ),
        ];
    }

    private static function edits(?DOMElement $parent): array
    {
        if ($parent === null) {
            return [];
        }
        return array_map(
            static fn(DOMElement $edit): array => [
                "code" => self::value($edit, "ResponseErrorCode"),
                "field" => self::value($edit, "ResponseErrorField"),
            ],
            self::all($parent, "EditProcessResult"),
        );
    }

    private static function invalid(): \InvalidArgumentException
    {
        return new \InvalidArgumentException(
            trans(
                "The COD document did not pass protected protocol validation.",
            ),
        );
    }
}
