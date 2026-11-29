<?php

declare(strict_types=1);

namespace Domain\Payments\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

final class PayerSchema
{
    public static function digest(mixed $v): void
    {
        if (!is_string($v) || preg_match('/^[a-f0-9]{64}$/D', $v) !== 1) {
            throw new \InvalidArgumentException(
                "Retain the exact payment authorization.",
            );
        }
    }
    public static function email(mixed $value): void
    {
        if (
            $value !== null &&
            (!is_string($value) ||
                strlen($value) > 254 ||
                filter_var($value, FILTER_VALIDATE_EMAIL) === false)
        ) {
            throw new \InvalidArgumentException(
                "Enter a valid receipt email address.",
            );
        }
    }
    public static function link(array $d): void
    {
        LedgerSchema::keys($d, [
            "account_id",
            "student_id",
            "person_id",
            "owner_id",
            "term_id",
            "status",
            "token_hash",
        ]);
        foreach (
            ["account_id", "student_id", "person_id", "owner_id", "term_id"] as $key
        ) {
            new EntityId($d[$key]);
        }
        if (!in_array($d["status"], ["active", "revoked"], true)) {
            throw new \InvalidArgumentException();
        }
        self::digest($d["token_hash"]);
    }
    public static function checkout(array $d): void
    {
        LedgerSchema::keys($d, [
            "payment_id",
            "account_id",
            "student_id",
            "person_id",
            "owner_id",
            "term_id",
            "origin",
            "link_id",
            "link_event_id",
            "session_hash",
            "minor",
            "currency",
            "student_email",
            "payer_email",
            "email_student",
            "email_payer",
            ...(array_key_exists('collection', $d) ? ['collection'] : []),
        ]);
        if (
            array_key_exists('collection', $d) && (!in_array($d['collection'], ['card', 'ach'], true)
            || ($d['collection'] === 'ach' && $d['currency'] !== 'USD'))
        ) {
            throw new \InvalidArgumentException();
        }
        foreach (
            [
                "payment_id",
                "account_id",
                "student_id",
                "person_id",
                "owner_id",
                "term_id",
            ] as $key
        ) {
            new EntityId($d[$key]);
        }
        if (
            !in_array($d["origin"], ["owner", "payer"], true) ||
            !is_int($d["minor"]) ||
            $d["minor"] < 1 ||
            !is_bool($d["email_student"]) ||
            !is_bool($d["email_payer"]) ||
            ($d["origin"] === "payer") !== ($d["link_id"] !== null) ||
            ($d["link_id"] === null) !== ($d["link_event_id"] === null) ||
            ($d["origin"] === "payer") !== ($d["session_hash"] !== null) ||
            $d["email_student"] !== ($d["student_email"] !== null) ||
            $d["email_payer"] !== ($d["payer_email"] !== null)
        ) {
            throw new \InvalidArgumentException(
                "Retain the exact checkout and requested receipt recipients.",
            );
        }
        new Money($d["minor"], $d["currency"]);
        self::email($d["student_email"]);
        self::email($d["payer_email"]);
        if ($d["link_id"] !== null) {
            new EntityId($d["link_id"]);
            new EntityId($d["link_event_id"]);
            self::digest($d["session_hash"]);
        }
    }
    public static function reference(array $r): void
    {
        LedgerSchema::keys($r, [
            "event_id",
            "payment_id",
            "account_id",
            "owner_id",
            "origin",
            "link_id",
            "link_event_id",
        ]);
        foreach (["event_id", "payment_id", "account_id", "owner_id"] as $key) {
            new EntityId($r[$key]);
        }
        if (
            !in_array($r["origin"], ["owner", "payer"], true) ||
            ($r["origin"] === "payer") !== ($r["link_id"] !== null) ||
            ($r["link_id"] === null) !== ($r["link_event_id"] === null)
        ) {
            throw new \InvalidArgumentException();
        }
        if ($r["link_id"] !== null) {
            new EntityId($r["link_id"]);
            new EntityId($r["link_event_id"]);
        }
    }
}
