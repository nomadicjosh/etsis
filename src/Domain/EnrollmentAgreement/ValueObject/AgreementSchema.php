<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\ValueObject;

use DateTimeImmutable;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

final class AgreementSchema
{
    public const array FIELDS = ['action', 'definition', 'operation_id', 'intent', 'request_hash'];

    public static function text(mixed $value, int $maximum): string
    {
        if (
            !is_string($value) || !mb_check_encoding($value, 'UTF-8') || trim($value) === ''
            || mb_strlen($value) > $maximum || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)
        ) {
            throw new InvalidArgumentException(trans('Enter complete agreement text within its displayed limit.'));
        }
        return $value;
    }

    public static function date(?string $value): void
    {
        $date = $value === null ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($value !== null && ($date === false || $date->format('Y-m-d') !== $value)) {
            throw new InvalidArgumentException(trans('Use an actual agreement date.'));
        }
    }

    public static function template(array $d): void
    {
        LedgerSchema::keys($d, ['title', 'body', 'consent', 'paper_instructions', 'active']);
        foreach (['title' => 191, 'body' => 30000, 'consent' => 4000, 'paper_instructions' => 4000] as $key => $limit) {
            self::text($d[$key], $limit);
        }
        if (!is_bool($d['active'])) {
            throw new InvalidArgumentException(trans('Choose the agreement publication availability.'));
        }
    }

    public static function agreement(array $d): void
    {
        LedgerSchema::keys($d, ['student_id', 'person_id', 'owner_id', 'term_id', 'term_label', 'recipient',
            'template', 'deadline', 'replaces_id', 'status', 'signature']);
        foreach (['student_id', 'person_id', 'owner_id', 'term_id'] as $key) {
            new EntityId($d[$key]);
        }
        if ($d['replaces_id'] !== null) {
            new EntityId($d['replaces_id']);
        }
        self::date($d['deadline']);
        self::text($d['recipient'], 500);
        self::text($d['term_label'], 300);
        LedgerSchema::keys($d['template'], ['id', 'version', 'event_id', 'definition']);
        new EntityId($d['template']['id']);
        new EntityId($d['template']['event_id']);
        if (
            !is_int($d['template']['version']) || $d['template']['version'] < 1
            || !in_array($d['status'], ['pending', 'signed', 'declined', 'withdrawn'], true)
        ) {
            throw new InvalidArgumentException(trans('Retain the published agreement and actual decision.'));
        }
        self::template($d['template']['definition']);
        if ($d['signature'] !== null) {
            $s = $d['signature'];
            LedgerSchema::keys($s, ['name', 'owner_id', 'recorded_at', 'consented', 'intended', 'copy_acknowledged',
                'html', 'pdf']);
            self::text($s['name'], 200);
            new EntityId($s['owner_id']);
            if (
                $s['owner_id'] !== $d['owner_id'] || $s['consented'] !== true || $s['intended'] !== true
                || $s['copy_acknowledged'] !== true || !is_string($s['recorded_at'])
                || DateTimeImmutable::createFromFormat('Y-m-d\TH:i:sP', $s['recorded_at']) === false
                || !in_array($d['status'], ['signed', 'withdrawn'], true)
            ) {
                throw new InvalidArgumentException(trans('Retain the actual owner signature and electronic consent.'));
            }
            foreach (['html', 'pdf'] as $kind) {
                LedgerSchema::keys($s[$kind], ['sha256', 'bytes']);
                if (
                    !is_string($s[$kind]['sha256']) || preg_match('/^[a-f0-9]{64}$/D', $s[$kind]['sha256']) !== 1
                    || !is_int($s[$kind]['bytes']) || $s[$kind]['bytes'] < 1 || $s[$kind]['bytes'] > 1048576
                ) {
                    throw new InvalidArgumentException(trans('Retain the original signed agreement copy references.'));
                }
            }
        } elseif ($d['status'] === 'signed') {
            throw new InvalidArgumentException(trans('A signed agreement requires its original signature.'));
        }
    }

    public static function event(array $p, bool $template): void
    {
        LedgerSchema::keys($p, self::FIELDS);
        new EntityId($p['operation_id']);
        foreach (['intent', 'request_hash'] as $key) {
            if (!is_string($p[$key]) || preg_match('/^[a-f0-9]{64}$/D', $p[$key]) !== 1) {
                throw new InvalidArgumentException(trans('Retain the exact reviewed agreement instruction.'));
            }
        }
        if (!in_array($p['action'], $template ? ['publish'] : ['assign', 'sign', 'decline', 'withdraw'], true)) {
            throw new InvalidArgumentException(trans('Choose a supported agreement decision.'));
        }
        $template ? self::template($p['definition']) : self::agreement($p['definition']);
    }

    public static function transition(?array $before, array $after, string $action): void
    {
        if ($action === 'publish') {
            return;
        }
        if ($before === null) {
            if ($action !== 'assign' || $after['status'] !== 'pending' || $after['signature'] !== null) {
                throw new InvalidArgumentException(trans('Begin with an actual assigned agreement.'));
            }
            return;
        }
        $old = $before;
        $new = $after;
        unset($old['status'], $old['signature'], $new['status'], $new['signature']);
        if (
            $old !== $new || ($action !== 'withdraw' && $before['status'] !== 'pending')
            || $before['status'] === 'withdrawn'
            || $after['status'] !== match ($action) {
            'sign' => 'signed', 'decline' => 'declined',
                'withdraw' => 'withdrawn', default => ''
            }
            || ($action === 'sign' ? $after['signature'] === null : $after['signature'] !== $before['signature'])
        ) {
        throw new InvalidArgumentException(trans('Preserve the original terms and earlier agreement decisions.'));
        }
    }
}
