<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use DateTimeImmutable;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Explicit non-FTI allowlist. Adding a field requires reviewing its federal data classification. */
final class IsirSchema
{
    public static function id(array $source): EntityId
    {
        return DerivedIdentity::from(
            new EntityId('00000000000000000000000000'),
            'sis.isir:' . $source['year'] . ':' . $source['application_uuid']
        );
    }

    public static function text(#[\SensitiveParameter] mixed $value, int $maximum): void
    {
        if (
            !is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum ||
            !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $value)
        ) {
            throw new InvalidArgumentException('Invalid ISIR text.');
        }
    }

    public static function source(#[\SensitiveParameter] array $s): void
    {
        LedgerSchema::keys($s, ['year', 'application_uuid', 'transaction_uuid', 'person_uuid', 'number',
            'processed_on', 'given_name', 'family_name', 'birth_date', 'sai', 'verification', 'c_flag',
            'rejects', 'status', 'school_code', 'source_reference',
            ...(array_key_exists('processed_at', $s) ? ['processed_at'] : []),
            ...(array_key_exists('pell', $s) ? ['pell'] : []),
        ]);
        if (!is_int($s['year'])) {
            throw new InvalidArgumentException('Invalid ISIR award year.');
        }
        new AwardYear($s['year']);
        if (array_key_exists('pell', $s)) {
            self::pell($s['pell'], $s['year']);
        }
        if (!is_int($s['number']) || $s['number'] < 1 || $s['number'] > 99) {
            throw new InvalidArgumentException('Invalid ISIR transaction.');
        }
        foreach (['application_uuid', 'transaction_uuid', 'person_uuid'] as $key) {
            if (
                !is_string($s[$key]) ||
                preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $s[$key]) !== 1
            ) {
                throw new InvalidArgumentException('Invalid ISIR identity.');
            }
        }
        foreach (['processed_on', 'birth_date'] as $key) {
            $date = is_string($s[$key]) ? DateTimeImmutable::createFromFormat('!Y-m-d', $s[$key]) : false;
            if ($date === false || $date->format('Y-m-d') !== $s[$key]) {
                throw new InvalidArgumentException('Invalid ISIR date.');
            }
        }
        if (array_key_exists('processed_at', $s)) {
            $instant = is_string($s['processed_at'])
            ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $s['processed_at']) : false;
            if (
                $instant === false || $instant->format('Y-m-d\TH:i:sP') !== $s['processed_at'] ||
                substr($s['processed_at'], 0, 10) !== $s['processed_on'] || abs($instant->getOffset()) > 50400
            ) {
                throw new InvalidArgumentException('Invalid ISIR processed timestamp.');
            }
        }
        self::text($s['given_name'], 35);
        self::text($s['family_name'], 35);
        self::text($s['source_reference'], 100);
        if (
            ($s['sai'] !== null && (!is_int($s['sai']) || $s['sai'] < -1500 || $s['sai'] > 999999)) ||
            !in_array($s['verification'], ['', 'V1', 'V2', 'V3', 'V4', 'V5', 'V6'], true) ||
            !is_bool($s['c_flag']) || !in_array($s['status'], ['Processed', 'Processed with Action Required'], true) ||
            !is_string($s['school_code']) || preg_match('/^[0BEG][0-9]{5}$/D', $s['school_code']) !== 1 ||
            !is_array($s['rejects']) || !array_is_list($s['rejects']) || count($s['rejects']) > 55
        ) {
            throw new InvalidArgumentException('Invalid ISIR source.');
        }
        foreach ($s['rejects'] as $code) {
            if (!is_string($code) || preg_match('/^(?:[A-Z]|[1-9][0-9]?)$/D', $code) !== 1) {
                throw new InvalidArgumentException('Invalid ISIR reject code.');
            }
        }
    }

    public static function pell(#[\SensitiveParameter] array $flags, int $year): void
    {
        LedgerSchema::keys($flags, ['eligible', 'maximum', 'minimum', 'iasg', 'cfh', 'version']);
        foreach (
            [
            'eligible' => ['', 'Y'], 'maximum' => ['', '1', '2', '3'],
            'minimum' => ['', '1', '2', '3', '4', '5'],
                    'iasg' => ['', '1', '2', '3'], 'cfh' => ['', '1', '2', '3'],
            ] as $key => $values
        ) {
            if (!in_array($flags[$key], $values, true)) {
                throw new InvalidArgumentException(trans('Invalid retained Pell processing indicator.'));
            }
        }
        if (
            !in_array($year, [2026, 2027], true) || !is_string($flags['version']) ||
            ($year === 2026 ? !in_array($flags['version'], ['', '1'], true)
                : $flags['version'] !== '1.0')
        ) {
            throw new InvalidArgumentException(trans('Invalid observed ISIR version for this award year.'));
        }
    }

    public static function action(string $action, #[\SensitiveParameter] array $data): void
    {
        if (in_array($action, IsirExclusion::ACTIONS, true)) {
            IsirExclusion::schema($action, $data);
            return;
        }
        if (in_array($action, IsirResolution::ACTIONS, true)) {
            IsirResolution::schema($action, $data);
            return;
        }
        if (in_array($action, IsirVerification::ACTIONS, true)) {
            IsirVerification::schema($action, $data);
            return;
        }
        if ($action === 'unmatched') {
            LedgerSchema::keys($data, []);
            return;
        }
        if ($action === 'received') {
            self::source($data);
            return;
        }
        if ($action === 'matched') {
            LedgerSchema::keys($data, [
                'person_id', 'identity_version', 'identity_verified', 'institutional_id', 'given_name', 'family_name',
            ]);
            new EntityId($data['person_id']);
            if (
                $data['identity_verified'] !== true ||
                !is_int($data['identity_version']) || $data['identity_version'] < 0
            ) {
                throw new InvalidArgumentException();
            }
            foreach (['institutional_id', 'given_name', 'family_name'] as $key) {
                self::text($data[$key], 191);
            }
            return;
        }
        if ($action === 'reviewed') {
            LedgerSchema::keys($data, ['transaction_uuid', 'disposition',
                ...(array_key_exists('coordination', $data) ? ['coordination'] : [])]);
            if (array_key_exists('coordination', $data)) {
                if (!is_array($data['coordination'])) {
                    throw new InvalidArgumentException();
                }
                IsirCoordinationSnapshot::schema($data['coordination']);
                if ($data['disposition'] !== 'reviewed') {
                    throw new InvalidArgumentException();
                }
            }
            if (
                !in_array($data['disposition'], ['reviewed', 'needs_followup', 'excluded'], true) ||
                !is_string($data['transaction_uuid']) || strlen($data['transaction_uuid']) !== 36
            ) {
                throw new InvalidArgumentException();
            }
            return;
        }
        throw new InvalidArgumentException('Invalid ISIR action.');
    }
}
