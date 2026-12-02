<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\Cod\CodDocumentId;
use Infrastructure\Aid\Cod\CodPellCommonRecord;
use Infrastructure\Aid\Cod\CodSchemaCatalog;
use Infrastructure\Aid\Cod\CodXml;

final class PellWebCheckpointFixture
{
    public FederalExchangeFixture $exchange;
    public EntityId $origin;
    public string $bytes;

    public function __construct(bool $accepted = true, private string $schemaVersion = CodSchemaCatalog::VERSION)
    {
        require_once __DIR__ . '/FederalExchangeFixture.php';
        $this->exchange = new FederalExchangeFixture();
        $e = $this->exchange;
        $this->origin = new EntityId($e->prepare()['id']);
        if ($accepted) {
            $e->action($this->origin, 1, ['kind' => 'handoff', 'qualified' => true]);
            $r = $e->service->reviewResponse(
                $this->origin,
                2,
                $e->response($this->origin),
                $e->responseFacts(),
                'Fictional genuine original origination response.'
            );
            $e->service->confirm(
                $this->origin,
                2,
                $r['input'],
                'Fictional genuine original origination response.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
        }
        $e->f->sis->clock->time = $e->f->sis->clock->time->modify('+17 days');
        $this->bytes = $this->response();
    }

    public function response(int $minor = 0, int $sequence = 66, ?int $previous = 1, string $code = 'A'): string
    {
        return self::responseFor(
            $this->exchange,
            $this->origin,
            $minor,
            $sequence,
            $previous,
            $code,
            schemaVersion: $this->schemaVersion
        );
    }

    public static function responseFor(
        FederalExchangeFixture $e,
        EntityId $origin,
        int $minor = 0,
        int $sequence = 66,
        ?int $previous = 1,
        string $code = 'A',
        string $schemaVersion = CodSchemaCatalog::VERSION
    ): string {
        $wire = ['Number' => 1, 'DisbursementAmount' => intdiv($minor, 100) . '.' .
            str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT), 'DisbursementDate' => '2027-01-06',
            'DisbursementReleaseIndicator' => true, 'DisbursementSequenceNumber' => 1,
            'EnrollmentSchoolCode' => '00111111', 'PaymentPeriodStartDate' => '2027-01-05',
            'PaymentPeriodEndDate' => '2027-05-20', 'EnrollmentStatus' => 'F', 'EnrollmentIntensity' => 100,
            'CIP' => [['Number' => 1, 'ProgramCIPCode' => '24.0101', 'PublishedPgmLengthYears' => '4.000',
                'WeeksProgramsAcademicYear' => '30.000', 'SpecialPrograms' => 'N', 'ProgramCredentialLevel' => 3]],
            'ProgramCIPCodeYear' => 2020];
        // Build only a fictional response template; this packet is never persisted as an outgoing submission.
        $packet = (new CodPellCommonRecord())->disbursementPacket(
            $e->files->read($origin),
            EntityId::generate(),
            CodDocumentId::fromInstant($e->f->sis->clock->now(), '11111111'),
            $wire,
            'School',
            schemaVersion: $schemaVersion
        );
        $doc = CodXml::document($packet->bytes());
        $x = new \DOMXPath($doc);
        $namespace = CodSchemaCatalog::definition($schemaVersion)['namespace'];
        $x->registerNamespace('c', $namespace);
        $append = static function (
            \DOMElement $parent,
            string $name,
            string $value = ''
        ) use ($namespace): \DOMElement {
            $child = $parent->ownerDocument->createElementNS($namespace, $name);
            if ($value !== '') {
                $child->appendChild($parent->ownerDocument->createTextNode($value));
            }
            $parent->appendChild($child);
            return $child;
        };
        $source = $x->query('//c:TransmissionData/c:Source')->item(0);
        $source->replaceChildren();
        $append($append($source, 'COD'), 'RoutingID', '1');
        $destination = $x->query('//c:TransmissionData/c:Destination')->item(0);
        $destination->replaceChildren();
        $append($append($destination, 'School'), 'RoutingID', '11111111');
        $x->query('//c:DisbursementSequenceNumber')->item(0)->textContent = (string) $sequence;
        foreach (['ReportingSchool', 'AttendedSchool', 'Student', 'Pell', 'Disbursement'] as $name) {
            $parent = $x->query('//c:' . $name)->item(0);
            $response = $append($parent, 'Response');
            if ($name === 'Pell') {
                $parent->insertBefore($response, $x->query('//c:Disbursement')->item(0));
            }
            $append($response, 'ResponseCode', $name === 'Disbursement' ? $code : 'A');
            if ($name === 'Disbursement' && $previous !== null) {
                $append($response, 'PreviousSequenceNumber', (string) $previous);
            }
        }
        $response = $append($doc->documentElement, 'Response');
        $append($response, 'DocumentTypeCode', 'WB');
        $append($response, 'DocumentStatusCode', 'A');
        $append($response, 'ProcessDate', $e->f->sis->clock->now()->format('Y-m-d'));
        return $doc->saveXML();
    }

    public function review(?string $bytes = null): array
    {
        $e = $this->exchange;
        return $e->service->reviewResponse(
            $this->origin,
            $e->f->ledger->load($this->origin)['version'],
            $bytes ?? $this->bytes,
            ['received_on' => $e->f->sis->clock->now()->format('Y-m-d'),
                'reference' => 'FICTIONAL.PRIVATE.WEB.SOURCE', 'source_qualified' => true, 'qualified' => true],
            'Fictional actual independent COD web response.',
            web: true
        );
    }

    public function confirm(array $r, int $version): array
    {
        return $this->exchange->service->confirm(
            $this->origin,
            $version,
            $r['input'],
            'Fictional actual independent COD web response.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
    }
}
