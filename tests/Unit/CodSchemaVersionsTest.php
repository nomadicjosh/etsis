<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Aid\ValueObject\FederalFile;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\Cod\CodDocumentId;
use Infrastructure\Aid\Cod\CodPellCommonRecord;
use Infrastructure\Aid\Cod\CodPellResponseMatcher;
use Infrastructure\Aid\Cod\CodPellWebMatcher;
use Infrastructure\Aid\Cod\CodSchemaCatalog;
use Infrastructure\Aid\Cod\CodXml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CodSchemaVersionsTest extends TestCase
{
    public static function versions(): array
    {
        return ['original 5.0d' => ['5.0d'], 'published 5.0e' => ['5.0e']];
    }

    private function packet(string $version): FederalFile
    {
        return (new CodPellCommonRecord())->packet(
            EntityId::generate(),
            new CodDocumentId('2027-01-07T12:00:00.0011111111'),
            '11111111',
            '22222222',
            [[
                'Index' => ['SSN' => '000000001', 'BirthDate' => '2000-01-01', 'LastName' => 'Fictional Schema'],
                'Pell' => [['FinancialAwardYear' => 2027, 'FinancialAwardAmount' => '200.00',
                    'VerificationStatusCode' => null, 'Disbursement' => [[
                        'Number' => 1, 'DisbursementAmount' => '200.00', 'DisbursementDate' => '2027-01-06',
                        'DisbursementReleaseIndicator' => true, 'DisbursementSequenceNumber' => 1,
                        'EnrollmentSchoolCode' => '00111111', 'EnrollmentStatus' => 'F', 'EnrollmentIntensity' => 100,
                        'PaymentPeriodStartDate' => '2027-01-05', 'PaymentPeriodEndDate' => '2027-05-20',
                        'ProgramCIPCodeYear' => 2020,
                        'CIP' => [['Number' => 1, 'ProgramCIPCode' => '11.0101', 'PublishedPgmLengthYears' => '4.000',
                            'WeeksProgramsAcademicYear' => '30.000', 'SpecialPrograms' => 'N',
                            'ProgramCredentialLevel' => 3]],
                    ]]]],
            ]],
            schemaVersion: $version
        );
    }

    private function response(string $version, bool $web = false, string $code = 'A'): string
    {
        $doc = CodXml::document($this->packet($version)->bytes(), $version);
        $namespace = $doc->documentElement->namespaceURI;
        $x = new \DOMXPath($doc);
        $x->registerNamespace('c', $namespace);
        $add = static function (\DOMElement $parent, string $name, string $text = '') use ($namespace): \DOMElement {
            $child = $parent->ownerDocument->createElementNS($namespace, $name);
            if ($text !== '') {
                $child->appendChild($parent->ownerDocument->createTextNode($text));
            }
            $parent->appendChild($child);
            return $child;
        };
        $source = $x->query('//c:TransmissionData/c:Source')->item(0);
        $source->replaceChildren();
        $add($add($source, 'COD'), 'RoutingID', '1');
        $destination = $x->query('//c:TransmissionData/c:Destination')->item(0);
        $destination->replaceChildren();
        $add($add($destination, 'School'), 'RoutingID', '11111111');
        if ($web) {
            $x->query('//c:DocumentID')->item(0)->textContent = '2027-01-07T12:00:01.0011111111';
            $x->query('//c:DisbursementSequenceNumber')->item(0)->textContent = '66';
        }
        foreach (['ReportingSchool', 'AttendedSchool', 'Student', 'Pell', 'Disbursement'] as $kind) {
            $parent = $x->query('//c:' . $kind)->item(0);
            $r = $add($parent, 'Response');
            if ($kind === 'Pell') {
                $parent->insertBefore($r, $x->query('//c:Disbursement')->item(0));
            }
            $add($r, 'ResponseCode', $kind === 'Disbursement' ? $code : 'A');
            if ($kind === 'Disbursement' && $code === 'C') {
                $edit = $add($r, 'EditProcessResult');
                $add($edit, 'ResponseErrorCode', '040');
                $add($edit, 'ResponseErrorField', 'DisbursementAmount');
                $add($edit, 'ResponseErrorValue', '100.00');
            }
            if ($kind === 'Disbursement' && $web) {
                $add($r, 'PreviousSequenceNumber', '1');
            }
        }
        $r = $add($doc->documentElement, 'Response');
        $add($r, 'DocumentTypeCode', $web ? 'WB' : 'RS');
        $add($r, 'DocumentStatusCode', 'A');
        $add($r, 'ProcessDate', '2027-01-07');
        return $doc->saveXML();
    }

    private function rejects(callable $work): void
    {
        try {
            $work();
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
            return;
        }
        self::fail('An unreviewed or mismatched schema was accepted.');
    }

    #[DataProvider('versions')]
    public function testExplicitWritersAndDirectMatchingRetainTheSelectedSchema(string $version): void
    {
        $definition = CodSchemaCatalog::definition($version);
        self::assertSame($definition['sha256'], hash('sha256', CodSchemaCatalog::schema($version)));
        $packet = $this->packet($version);
        self::assertSame('cod-' . $version, $packet->protocol);
        self::assertSame($definition['namespace'], CodXml::document($packet->bytes(), $version)
            ->documentElement->namespaceURI);
        $response = (new CodPellResponseMatcher())->match($packet, $this->response($version));
        self::assertSame($packet->protocol, $response->protocol);
        self::assertSame('matched', $response->result()['status']);
        self::assertSame(['A', 'A', 'A', 'A', 'A'], array_column($response->result()['records'], 'code'));
        $parsed = (new CodPellCommonRecord())->response($this->response($version))->data();
        $pell = $parsed['schools'][0]['attended'][0]['students'][0]['pell'][0];
        self::assertSame('200.00', $pell['disbursements'][0]['values']['DisbursementAmount']);
        self::assertSame(['federal_response' => '[protected]'], json_decode(json_encode($response), true));
        try {
            serialize($response);
            self::fail('Matched response payloads were ordinarily serializable.');
        } catch (\LogicException) {
            self::addToAssertionCount(1);
        }
    }

    #[DataProvider('versions')]
    public function testDirectResponsesRequireTheSubmittedSchemaAndRejectRelabelledMetadata(string $version): void
    {
        $other = $version === '5.0d' ? '5.0e' : '5.0d';
        $packet = $this->packet($version);
        $this->rejects(fn() => (new CodPellResponseMatcher())->match($packet, $this->response($other)));
        $this->rejects(fn() => CodXml::document($packet->bytes(), $other));
        $forged = new FederalFile(
            $packet->id,
            'cod-' . $other,
            'outbound',
            $packet->messageClass,
            $packet->mailbox,
            $packet->externalId,
            $packet->bytes()
        );
        $this->rejects(fn() => (new CodPellResponseMatcher())->match($forged, $this->response($other)));
    }

    #[DataProvider('versions')]
    public function testIndependentWebResponsesUseTheirOwnSchemaAndPreserveExplicitCorrectedValues(string $origin): void
    {
        foreach (['5.0d', '5.0e'] as $incoming) {
            $packet = $this->packet($origin);
            $response = (new CodPellWebMatcher())->match($packet, $this->response($incoming, true, 'C'));
            self::assertSame('cod-' . $incoming, $response->protocol);
            self::assertSame('review_required', $response->result()['status']);
            self::assertSame('C', $response->result()['records'][4]['code']);
            self::assertSame(10000, $response->result()['correction']['values']['amount_minor']);
            self::assertSame('complete', $response->result()['correction']['status']);
            self::assertSame('cod-' . $origin, $packet->protocol);
        }
    }

    #[DataProvider('versions')]
    public function testKnownSchemaValidationRejectsForeignAndMixedNamespacesDtdAndUnsafeInput(string $version): void
    {
        $xml = $this->packet($version)->bytes();
        $namespace = CodSchemaCatalog::definition($version)['namespace'];
        foreach (
            [str_replace($namespace, 'https://fictional.invalid/unreviewed', $xml),
            str_replace('<Student>', '<Student xmlns="http://fictional.invalid/foreign">', $xml),
            str_replace('<CommonRecord ', '<!DOCTYPE CommonRecord SYSTEM "file:///fictional-private">' .
                '<CommonRecord ', $xml), $xml . "\0"] as $bad
        ) {
            $this->rejects(fn() => CodXml::document($bad));
        }
        $this->rejects(fn() => CodSchemaCatalog::forProtocol('cod-../../private'));
        $this->rejects(fn() => CodSchemaCatalog::definition('5.0f'));
    }

    public function testUsingTheNewSchemaDoesNotChangeOriginalBytesOrQualifyFutureFunding(): void
    {
        $original = $this->packet('5.0d')->bytes();
        $this->packet('5.0e');
        self::assertSame($original, $this->packet('5.0d')->bytes());
        $this->rejects(fn() => CodSchemaCatalog::pellClasses(2027, '5.0e'));
        $this->rejects(fn() => \Domain\Aid\ValueObject\PellAwardYearCatalog::requireAuthorization(2027));
    }
}
