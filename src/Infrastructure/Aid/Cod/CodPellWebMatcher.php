<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\FederalResponse;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A web transaction is an independent incoming fact; it is never invented as an earlier school submission. */
final class CodPellWebMatcher
{
    public function match(FederalFile $origin, #[\SensitiveParameter] string $bytes): FederalResponse
    {
        try {
            return $this->compare($origin, $bytes);
        } catch (\Throwable) {
            throw new InvalidArgumentException(trans('The COD web response cannot be matched to this retained ' .
                'Pell identity.'));
        }
    }

    private function compare(FederalFile $origin, #[\SensitiveParameter] string $bytes): FederalResponse
    {
        $schema = CodSchemaCatalog::forProtocol($origin->protocol);
        $catalog = CodSchemaCatalog::pellClasses(2026, $schema['version']);
        if (
            $origin->direction !== 'outbound' || $origin->protocol !== 'cod-' . $catalog['schema'] ||
            $origin->messageClass !== $catalog['outbound'] || $origin->mailbox !== $catalog['destination']
        ) {
            throw new InvalidArgumentException();
        }
        $doc = CodXml::document($origin->bytes(), $catalog['schema']);
        $x = new \DOMXPath($doc);
        $x->registerNamespace('c', $catalog['namespace']);
        $value = static function (string $path) use ($x): string {
            $items = $x->query($path);
            if ($items->length !== 1) {
                throw new InvalidArgumentException();
            }
            return $items->item(0)->textContent;
        };
        foreach (['ReportingSchool', 'AttendedSchool', 'Student', 'Pell'] as $name) {
            if ($x->query('//c:' . $name)->length !== 1) {
                throw new InvalidArgumentException();
            }
        }
        $source = $x->query('/c:CommonRecord/c:TransmissionData/c:Source/*');
        if ($source->length !== 1 || !in_array($source->item(0)->localName, ['School', 'ThirdPartyServicer'], true)) {
            throw new InvalidArgumentException();
        }
        $routing = $value('/c:CommonRecord/c:TransmissionData/c:Source/*/c:RoutingID');
        $id = new CodDocumentId($value('/c:CommonRecord/c:TransmissionData/c:DocumentID'));
        if ($id->source() !== $routing || $id->value !== $origin->externalId) {
            throw new InvalidArgumentException();
        }
        $data = (new CodPellCommonRecord())->response($bytes)->data();
        if (
            $data['document_type'] !== 'WB' || $data['document_id'] === $origin->externalId ||
            $data['recipient']['routing_id'] !== $routing ||
            $data['recipient']['kind'] !== $source->item(0)->localName ||
            $data['other_program_count'] !== 0 || count($data['schools']) !== 1
        ) {
            throw new InvalidArgumentException();
        }
        $reporting = $data['schools'][0];
        if (
            $reporting['routing_id'] !== $value('//c:ReportingSchool/c:RoutingID') ||
            count($reporting['attended']) !== 1
        ) {
            throw new InvalidArgumentException();
        }
        $attended = $reporting['attended'][0];
        if (
            $attended['routing_id'] !== $value('//c:AttendedSchool/c:RoutingID') ||
            count($attended['students']) !== 1
        ) {
            throw new InvalidArgumentException();
        }
        $student = $attended['students'][0];
        foreach (['SSN', 'BirthDate', 'LastName'] as $key) {
            if ($student['index'][$key] !== $value('//c:Student/c:Index/c:' . $key)) {
                throw new InvalidArgumentException();
            }
        }
        if (count($student['pell']) !== 1) {
            throw new InvalidArgumentException();
        }
        $pell = $student['pell'][0];
        if (
            ($pell['values']['FinancialAwardYear'] ?? null) !== $value('//c:Pell/c:FinancialAwardYear') ||
            $pell['values']['FinancialAwardYear'] !== '2027' || count($pell['disbursements']) !== 1
        ) {
            throw new InvalidArgumentException();
        }
        $disbursement = $pell['disbursements'][0];
        $v = $disbursement['values'];
        $sequence = isset($v['DisbursementSequenceNumber']) ? (int) $v['DisbursementSequenceNumber'] : null;
        $amount = $v['DisbursementAmount'] ?? null;
        if (
            $amount !== null &&
            (!is_string($amount) || preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D', $amount) !== 1)
        ) {
            throw new InvalidArgumentException();
        }
        $checkpoint = ['number' => $disbursement['number'], 'sequence' => $sequence,
            'previous_sequence' => $disbursement['response']['previous_sequence'] === null ? null :
                (int) $disbursement['response']['previous_sequence'],
            'amount_minor' => $amount === null ? null : (int) str_replace('.', '', $amount),
            'disbursed_on' => $v['DisbursementDate'] ?? null,
            'actual' => match ($v['DisbursementReleaseIndicator'] ?? null) {
                'true', '1' => true, 'false', '0' => false, default => null,
            },
            'period_starts_on' => $v['PaymentPeriodStartDate'] ?? null,
            'period_ends_on' => $v['PaymentPeriodEndDate'] ?? null];
        $responseSchema = CodSchemaCatalog::definition($data['schema']);
        $returned = CodXml::document($bytes, $data['schema'])->getElementsByTagNameNS(
            $responseSchema['namespace'],
            'Disbursement'
        );
        $correction = $returned->length === 1 ? (new CodPellCorrectedValues())->read(
            null,
            $returned->item(0),
            $data['process_on']
        ) : null;
        $records = [];
        foreach (
            ['reporting_school' => $reporting, 'attended_school' => $attended, 'student' => $student,
            'pell_award' => $pell, 'pell_disbursement' => $disbursement] as $kind => $record
        ) {
            $records[] = ['kind' => $kind, 'code' => $record['response']['code']];
        }
        $edits = array_values(array_unique(array_map(
            static fn(array $edit): string => $edit['code'] ?? '',
            $data['edits']
        ), SORT_STRING));
        sort($edits, SORT_STRING);
        $accepted = $data['document_status'] === 'A' && !in_array('003', $edits, true) && $correction === null &&
        array_column($records, 'code') === array_fill(0, 5, 'A');
        return new FederalResponse('cod-' . $data['schema'], [
            'origin_id' => $origin->id->value, 'document_id' => $data['document_id'],
            'document_type' => 'WB', 'document_status' => $data['document_status'], 'document_edits' => $edits,
            'process_on' => $data['process_on'], 'status' => $accepted ? 'accepted' : 'review_required',
            'records' => $records, 'checkpoint' => $checkpoint, 'correction' => $correction]);
    }
}
