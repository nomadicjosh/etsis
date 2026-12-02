<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\Service\FederalExchangeService;
use Domain\Aid\Service\FederalTransportCatalog;
use Domain\Aid\Service\PellFederalFence;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Aid\Cod\CodSchemaCatalog;
use Infrastructure\Aid\Cod\CodXml;
use Infrastructure\Aid\Federal\PrivateFederalFiles;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;

final class FederalExchangeFixture
{
    public FederalOriginationFixture $f;
    public PrivateFederalFiles $files;
    public FederalExchangeService $service;
    public string $directory;
    public FederalTransportCatalog $transports;

    public function __construct()
    {
        require_once __DIR__ . "/FederalOriginationFixture.php";
        $this->f = new FederalOriginationFixture();
        $this->directory = '/tmp/etsis-federal-workflow-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->files = new PrivateFederalFiles(
            $this->f->sis->dropCipher,
            $this->directory,
        );
        $this->transports = new class implements FederalTransportCatalog {
            public array $names = ["saig"];
            public function available(): array
            {
                return $this->names;
            }
        };
        $this->service = $this->make();
    }

    public function make(?AuditTrail $audit = null): FederalExchangeService
    {
        $s = $this->f->sis;
        return new FederalExchangeService(
            $this->f->ledger,
            $this->f->pell->ledger,
            $this->f->pell->service,
            new PellFederalFence($this->f->ledger),
            $this->f->protocol($audit),
            $this->files,
            $this->transports,
            $this->f->pell->f->sap->sap->aid->g->roles,
            $s->access,
            $s->admissions,
            new SqlStudentRecordRepository($s->sql),
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock),
            new \Domain\Aid\Service\PellDisbursementSources(
                $s->accounts,
                $s->ledgerControl(),
                new \Domain\Aid\Service\PellCashPaymentLedger(
                    \EventStoreFixture::history($s->connection->queryBuilder())
                )
            ),
        );
    }

    public function reviewPrepare(int $version = 1): array
    {
        return $this->service->reviewPrepare(
            new EntityId($this->f->award["student_id"]),
            2026,
            $version,
            $this->f->facts(),
            "Fictional actual file preparation.",
        );
    }

    public function prepare(?array $review = null, int $version = 1): array
    {
        $review ??= $this->reviewPrepare($version);
        return $this->service->confirmPrepare(
            new EntityId($this->f->award["student_id"]),
            2026,
            $version,
            $this->f->facts(),
            "Fictional actual file preparation.",
            new EntityId($review["file_id"]),
            $review["document_id"],
            new EntityId($review["operation_id"]),
            $review["review_token"],
        );
    }

    public function action(EntityId $file, int $version, array $input): array
    {
        $r = $this->service->review(
            $file,
            $version,
            $input,
            "Fictional actual exchange action.",
        );
        return $this->service->confirm(
            $file,
            $version,
            $input,
            "Fictional actual exchange action.",
            new EntityId($r["operation_id"]),
            $r["review_token"],
        );
    }

    public function response(
        EntityId $file,
        string $outcome = "matched",
    ): string {
        $request = $this->files->read($file);
        $doc = CodXml::document($request->bytes());
        $x = new \DOMXPath($doc);
        $x->registerNamespace("c", CodSchemaCatalog::XML_NAMESPACE);
        $append = static function (
            \DOMElement $parent,
            string $name,
            string $value = "",
        ): \DOMElement {
            $node = $parent->ownerDocument->createElementNS(
                CodSchemaCatalog::XML_NAMESPACE,
                $name,
            );
            if ($value !== "") {
                $node->appendChild(
                    $parent->ownerDocument->createTextNode($value),
                );
            }
            $parent->appendChild($node);
            return $node;
        };
        $source = $x->query("//c:TransmissionData/c:Source")->item(0);
        $source->replaceChildren();
        $append($append($source, "COD"), "RoutingID", "00000001");
        $destination = $x->query("//c:TransmissionData/c:Destination")->item(0);
        $destination->replaceChildren();
        $append($append($destination, "School"), "RoutingID", "11111111");
        if ($outcome === "received") {
            $reporting = $x->query("//c:ReportingSchool")->item(0);
            $reporting->remove();
            $append($doc->documentElement, "Receipt", "2026-12-21T12:01:00Z");
        } else {
            foreach (
                ["ReportingSchool", "AttendedSchool", "Student", "Pell"] as $type
            ) {
                $code = $outcome === 'corrected' && $type === 'Pell' ? 'C' : 'A';
                $append(
                    $append($x->query("//c:" . $type)->item(0), "Response"),
                    "ResponseCode",
                    $code,
                );
            }
            $response = $append($doc->documentElement, "Response");
            $append($response, "DocumentTypeCode", "RS");
            $append(
                $response,
                "DocumentStatusCode",
                $outcome === "document_rejected" ? "R" : "A",
            );
            $append($response, "ProcessDate", "2026-12-21");
        }
        return $doc->saveXML();
    }

    public function disbursementResponse(EntityId $file, string $code = 'A', ?int $previous = null): string
    {
        $doc = \Infrastructure\Aid\Cod\CodXml::document($this->files->read($file)->bytes());
        $x = new \DOMXPath($doc);
        $x->registerNamespace('c', \Infrastructure\Aid\Cod\CodSchemaCatalog::XML_NAMESPACE);
        $append = static function (\DOMElement $parent, string $name, string $value = ''): \DOMElement {
            $element = $parent->ownerDocument->createElementNS(
                \Infrastructure\Aid\Cod\CodSchemaCatalog::XML_NAMESPACE,
                $name
            );
            if ($value !== '') {
                $element->appendChild($parent->ownerDocument->createTextNode($value));
            }
            $parent->appendChild($element);
            return $element;
        };
        $source = $x->query('//c:TransmissionData/c:Source')->item(0);
        $source->replaceChildren();
        $append($append($source, 'COD'), 'RoutingID', '00000001');
        $destination = $x->query('//c:TransmissionData/c:Destination')->item(0);
        $destination->replaceChildren();
        $append($append($destination, 'School'), 'RoutingID', '11111111');
        foreach (['ReportingSchool', 'AttendedSchool', 'Student', 'Pell', 'Disbursement'] as $type) {
            $parent = $x->query('//c:' . $type)->item(0);
            $response = $doc->createElementNS(\Infrastructure\Aid\Cod\CodSchemaCatalog::XML_NAMESPACE, 'Response');
            $parent->appendChild($response);
            if ($type === 'Pell') {
                $parent->insertBefore($response, $x->query('//c:Disbursement')->item(0));
            }
            $append($response, 'ResponseCode', $type === 'Disbursement' ? $code : 'A');
            if ($type === 'Disbursement' && $previous !== null) {
                $append($response, 'PreviousSequenceNumber', (string) $previous);
            }
        }
        $response = $append($doc->documentElement, 'Response');
        $append($response, 'DocumentTypeCode', 'RS');
        $append($response, 'DocumentStatusCode', 'A');
        $on = $this->f->sis->clock->now()->format('Y-m-d');
        $append($response, 'ProcessDate', $on);
        return $doc->saveXML();
    }

    public function responseFacts(): array
    {
        return [
            "received_on" => "2026-12-21",
            "reference" => "FICTIONAL.SAIG.RESPONSE",
            "source_qualified" => true,
            "qualified" => true,
        ];
    }

    public function release(): array
    {
        return [
            "kind" => "release",
            "reference" => "FICTIONAL.CONTROLLED.FILE",
            "not_transmitted_qualified" => true,
            "copies_controlled_qualified" => true,
            "qualified" => true,
        ];
    }

    public function close(): void
    {
        foreach (glob($this->directory . "/*") as $directory) {
            foreach (glob($directory . "/*") as $path) {
                unlink($path);
            }
            rmdir($directory);
        }
        rmdir($this->directory);
    }
}
