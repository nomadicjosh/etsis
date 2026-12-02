<?php

declare(strict_types=1);

namespace Application\Aid;

use Application\Http\FormInput;
use Domain\Aid\ValueObject\PellDisbursementReportRules;

final class PellDisbursementReportForm
{
    public static function facts(#[\SensitiveParameter] FormInput $f): array
    {
        $ids = [];
        foreach ($f->requiredValues('credit_ids', 63) as $id) {
            if (!is_string($id)) {
                throw new \InvalidArgumentException();
            }
            $ids[] = new \Domain\Shared\ValueObject\EntityId($id)->value;
        }
        $p = $f;
        $input = ['purpose' => 'disbursement', 'origin_id' => $f->id('origin_id')->value,
            'previous_id' => $f->requiredNullableId('previous_id')?->value, 'number' => $f->integer('number', 1, 20),
            'credit_ids' => $ids, 'enrollment_school_code' => $f->text('enrollment_school_code', 8),
            'enrollment_status' => $f->text('enrollment_status', 1),
            'enrollment_intensity' => $f->integer('enrollment_intensity', 0, 100),
            'awareness_on' => $f->text('awareness_on', 10), 'reference' => $f->text('reference', 200),
            'program' => ['cip_code' => $p->text('cip_code', 7), 'cip_year' => $p->integer('cip_year', 2020, 2020),
                'credential' => $p->integer('credential', 1, 99), 'special' => $p->text('special', 1),
                    'length_unit' => $p->text('length_unit', 6),
                'length' => $p->text('length', 7), 'academic_weeks' => $p->text('academic_weeks', 7)]];
        foreach (PellDisbursementReportRules::FLAGS as $key) {
            $input[$key] = $f->requiredBoolean($key);
        }
        return $input;
    }
}
