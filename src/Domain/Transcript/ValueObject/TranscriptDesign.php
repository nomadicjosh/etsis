<?php

declare(strict_types=1);

namespace Domain\Transcript\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A complete presentation definition. Academic values and copy/release authority are never editable. */
final class TranscriptDesign
{
    public const array SECTIONS = [
        "identity",
        "credentials",
        "standing",
        "coursework",
        "totals",
        "notes",
    ];
    public const int MAX_BYTES = 32768;

    public static function defaults(): array
    {
        return [
            "code" => "",
            "label" => "",
            "purpose" => "academic",
            "paper" => "letter",
            "copies" => "both",
            "levels" => [],
            "active" => true,
            "default" => false,
            "heading" => "",
            "notes" => "",
            "footer" => "",
            "sections" => self::SECTIONS,
            "style" => [
                "font" => "sans",
                "size" => 11,
                "accent" => "#235b93",
                "alignment" => "left",
                "density" => "comfortable",
                "margin" => 15,
            ],
        ];
    }

    private static function text(
        mixed $value,
        int $maximum,
        bool $empty = true,
    ): void {
        if (
            !is_string($value) ||
            !mb_check_encoding($value, "UTF-8") ||
            trim($value) !== $value ||
            mb_strlen($value) > $maximum ||
            (!$empty && $value === "") ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)
        ) {
            throw new InvalidArgumentException(
                trans("Use bounded plain text for the transcript layout."),
            );
        }
    }

    public static function validate(array $d): void
    {
        LedgerSchema::keys($d, array_keys(self::defaults()));
        if (
            strlen(json_encode($d, JSON_THROW_ON_ERROR)) > self::MAX_BYTES ||
            !is_string($d["code"]) ||
            preg_match(
                '/^institution-[a-z0-9][a-z0-9-]{0,26}$/D',
                $d["code"],
            ) !== 1 ||
            !in_array(
                $d["purpose"],
                ["academic", "continuing_education"],
                true,
            ) ||
            !in_array($d["paper"], ["letter", "a4"], true) ||
            !in_array($d["copies"], ["both", "official", "unofficial"], true) ||
            !is_bool($d["active"]) ||
            !is_bool($d["default"]) ||
            !is_array($d["levels"]) ||
            !array_is_list($d["levels"]) ||
            count($d["levels"]) > 32
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Choose a complete transcript layout and its applicability.",
                ),
            );
        }
        self::text($d["label"], 80, false);
        if (preg_match('/[\x00-\x1f\x7f]/', $d["label"])) {
            throw new InvalidArgumentException(
                trans("Use a single line layout name."),
            );
        }
        self::text($d["heading"], 120);
        self::text($d["notes"], 2000);
        self::text($d["footer"], 1000);
        $ids = [];
        foreach ($d["levels"] as $level) {
            if (!is_array($level)) {
                throw new InvalidArgumentException(
                    trans("Choose a complete academic level."),
                );
            }
            \Domain\Catalog\ValueObject\ClassificationSnapshot::fromArray(
                $level,
            );
            $ids[] = $level["id"];
        }
        if (
            count(array_unique($ids)) !== count($ids) ||
            !is_array($d["sections"]) ||
            !array_is_list($d["sections"]) ||
            !array_all(
                $d["sections"],
                static fn(mixed $v): bool => is_string($v),
            ) ||
            count($d["sections"]) !== count(self::SECTIONS) ||
            array_diff(self::SECTIONS, $d["sections"]) !== []
        ) {
            throw new InvalidArgumentException(
                trans("Keep every required transcript section exactly once."),
            );
        }
        if (!is_array($d["style"])) {
            throw new InvalidArgumentException(
                trans("Choose complete transcript typography."),
            );
        }
        LedgerSchema::keys($d["style"], [
            "font",
            "size",
            "accent",
            "alignment",
            "density",
            "margin",
        ]);
        $s = $d["style"];
        if (
            !in_array($s["font"], ["sans", "serif", "mono"], true) ||
            !is_int($s["size"]) ||
            $s["size"] < 10 ||
            $s["size"] > 14 ||
            !in_array($s["alignment"], ["left", "center"], true) ||
            !in_array($s["density"], ["compact", "comfortable"], true) ||
            !in_array($s["margin"], [12, 15, 18, 22], true) ||
            !is_string($s["accent"]) ||
            preg_match('/^#[0-9a-f]{6}$/D', $s["accent"]) !== 1 ||
            self::contrast($s["accent"]) < 4.5
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Use readable typography and an accent with 4.5:1 contrast on white.",
                ),
            );
        }
    }

    public static function contrast(string $hex): float
    {
        $rgb = array_map(static function (string $v): float {
            $c = hexdec($v) / 255;
            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));
        return 1.05 /
        (0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2] + 0.05);
    }

    public static function applies(
        array $d,
        array $document,
        bool $official,
    ): bool {
        if (
            !$d["active"] ||
            $d["purpose"] !== ($document["purpose"] ?? "academic") ||
            !in_array(
                $d["copies"],
                ["both", $official ? "official" : "unofficial"],
                true,
            )
        ) {
            return false;
        }
        return $d["levels"] === [] ||
        in_array(
            $document["academic_level"]["id"] ?? null,
            array_column($d["levels"], "id"),
            true,
        );
    }
}
