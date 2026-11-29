<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptDesign;
use Domain\Transcript\ValueObject\TranscriptLayout;
use Domain\Finance\ValueObject\LedgerSchema;

/** Deliberately fictional preview. No student lookup or release authority. */
final class TranscriptDesignPreview
{
    public static function document(array $d): array
    {
        TranscriptDesign::validate($d);
        $layout = new TranscriptLayout(
            $d["code"],
            $d["label"],
            $d["paper"],
            LedgerSchema::hash($d),
            $d["purpose"],
            [
                "id" => EntityId::generate()->value,
                "version" => 1,
                "event_id" => EntityId::generate()->value,
                "definition" => $d,
            ],
        );
        $ceu = $d["purpose"] === "continuing_education";
        return [
            "issuer" => [
                "name" => "Example University",
                "address" => "Fictional campus address",
            ],
            "student" => [
                "name" => "Alex Example",
                "institutional_id" => "SAMPLE-0001",
            ],
            "program" => [
                "code" => "ARTS-UG",
                "title" => "Arts undergraduate program",
            ],
            "catalog" => ["year_code" => "2026–27"],
            "purpose" => $d["purpose"],
            "presentation" => $layout->describe(),
            "preview" => true,
            "design_preview" => true,
            "copy" => $d["copies"] === "unofficial" ? "unofficial" : "official",
            "academic_verification" => ["status" => "verified"],
            "credits" => [
                [
                    "term_code" => "FALL",
                    "course_code" => $ceu ? "CE-101" : "HIST 101",
                    "course_title" => $ceu
                        ? "Professional development"
                        : "Introduction to history",
                    "credit_type" => "institutional",
                    "attempted_milli" => 3000,
                    "completed_milli" => 3000,
                    "grade_code" => "A",
                    "completed_on" => "2026-11-20",
                    "academic_on" => "2026-09-01",
                    "earned_ceus" => [
                        "completed_on" => "2026-11-20",
                        "earned_milli" => 1500,
                    ],
                ],
            ],
            "totals" => $ceu
                ? ["earned_ceu_milli" => 1500]
                : [
                    "attempted_milli" => 3000,
                    "completed_milli" => 3000,
                    "gpa_milli" => 4000,
                ],
        ];
    }
}
