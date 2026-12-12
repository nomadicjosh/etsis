<?php

declare(strict_types=1);

$federalFiles = $app->make(\Domain\Aid\Service\FederalFileStorage::class);
$federalTransport = $app->make(\Domain\Aid\Service\FederalExchangeTransport::class);
if (
    !$federalFiles instanceof \Infrastructure\Aid\Federal\PrivateFederalFiles ||
    !$federalTransport instanceof \Infrastructure\Aid\Federal\InstitutionManagedSaig ||
    $app->make(\Application\Aid\FederalTransports::class)->select()->name() !== 'saig'
) {
    throw new RuntimeException('The federal file custody and default SAIG transport bindings failed.');
}

$decode = static function ($response): array {
    if (
        $response->getStatusCode() !== 200 ||
        !str_contains($response->getHeaderLine("Cache-Control"), "no-store") ||
        $response->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Eligibility route privacy or service bindings failed: " .
                $response->getStatusCode(),
        );
    }
    return json_decode(
        (string) $response->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
$read = static function (string $path) use ($app, $get) {
    $uri = new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path);
    parse_str($uri->getQuery(), $query);
    return $app->router->match($get->withUri($uri)->withQueryParams($query));
};
$student = $eligibilityFixture->sap->sap->aid->student->value;
$base = "/sis/aid-eligibility/";
$decode($read($base . "?student_id=" . $student));
foreach (["pursuits", "terms", "isir"] as $kind) {
    $decode(
        $read(
            $base .
                "choices/?" .
                http_build_query([
                    "student_id" => $student,
                    "kind" => $kind,
                    "year" => 2026,
                ]),
        ),
    );
}
$definition = $eligibilityFixture->input();
$decode(
    $read(
        $base .
            "context/?" .
            http_build_query([
                "student_id" => $student,
                "year" => 2026,
                "pursuit_id" => $definition["pursuit_id"],
                "period_id" => $definition["period_id"],
                "source_id" => $definition["source_id"],
            ]),
    ),
);
$input = array_diff_key($definition, ["findings" => true, 'pell_review' => true]) + [
    'include_pell' => false, 'include_pell_costs' => false, 'include_scheduled' => false,
    'include_pell_term' => false, 'include_pell_payment' => false,
    'remove_term_calculation' => false, 'remove_payment_review' => false, 'remove_payment_reconciliation' => false,
    "id" => null,
    "version" => 0,
    "student_id" => $student,
    "reason" => "FICTIONAL.PRIVATE.REASON",
];
foreach ($definition["findings"] as $code => $finding) {
    $input[$code . "_status"] = $finding["status"];
    $input[$code . "_date"] = $finding["reviewed_on"];
    $input[$code . "_reference"] = $finding["reference"];
}
$without = $get
    ->withUri(
        new \Laminas\Diactoros\Uri(
            "https://campus.example.invalid" . $base . "review/",
        ),
    )
    ->withMethod("POST")
    ->withParsedBody($input);
if ($app->router->match($without)->getStatusCode() !== 403) {
    throw new RuntimeException("Eligibility review lost CSRF.");
}
if (
    $app->router
        ->match(
            $without->withUri(
                new \Laminas\Diactoros\Uri(
                    "https://campus.example.invalid" . $base . "confirm/",
                ),
            ),
        )
        ->getStatusCode() !== 403
) {
    throw new RuntimeException("Eligibility confirmation lost CSRF.");
}
$review = $decode($teachingPost($base . "review/", $input));
$saved = $decode(
    $teachingPost(
        $base . "confirm/",
        array_replace($input, [
            "id" => $review["proposal"]["id"],
            "operation_id" => $review["operation_id"],
            "review_token" => $review["review_token"],
        ]),
    ),
);
$decode($read($base . $saved["id"] . "/?version=1&before=65"));
$pellInput = array_replace($input, [
    'id' => $saved['id'], 'version' => 1, 'include_pell' => true,
    'pell_leu' => '599.999', 'pell_outcome' => 'clear', 'pell_qualified' => true,
]);
foreach (\Domain\Aid\ValueObject\PellReview::CHECKS as $code) {
    $pellInput[$code . '_status'] = 'satisfied';
    $pellInput[$code . '_date'] = '2026-12-21';
    $pellInput[$code . '_reference'] = 'FICTIONAL.PRIVATE.PELL';
}
$pellProposal = $decode($teachingPost($base . 'review/', $pellInput));
$decode($teachingPost($base . 'confirm/', array_replace($pellInput, [
    'operation_id' => $pellProposal['operation_id'], 'review_token' => $pellProposal['review_token'],
])));
if ($decode($read($base . $saved['id'] . '/'))['definition']['pell_review']['leu_milli'] !== 599999) {
    throw new RuntimeException('The actual route changed the Pell percentage.');
}
$unknown = array_replace($pellInput, ['version' => 2, 'pell_outcome' => 'follow_up',
    'pell_leu' => null, 'pell_lifetime_status' => 'unknown',
    'pell_lifetime_date' => null, 'pell_lifetime_reference' => null]);
$decode($teachingPost($base . 'review/', $unknown));
foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
    $permission = $sis->sql->one('sis_access_permissions', ['name' => $duty]);
    $eligibilityFixture->sap->sap->aid->g->roles->assign(
        \Domain\Access\Enum\GrantKind::UserPermission,
        $sis->access->actor,
        new \Domain\Shared\ValueObject\EntityId($permission['id']),
        true
    );
}
$costInput = array_replace($pellInput, [
    'version' => 2, 'include_pell_costs' => true,
    'pell_cost_calendar' => 'semester', 'pell_cost_year_hours' => '24', 'pell_cost_period_hours' => '12',
    'pell_cost_year_weeks' => 30, 'pell_cost_period_weeks' => 15,
    'pell_cost_reference' => 'FICTIONAL.PRIVATE.ANNUAL.COST', 'pell_cost_qualified' => true,
    'pell_cost_scope' => 'ordinary_at_least_half_time', 'pell_cost_method' => 'total_lesser_fraction',
]);
foreach (\Domain\Aid\ValueObject\AttendanceCosts::COMPONENTS as $code) {
    $costInput['pell_cost_' . $code] = match ($code) {
        'tuition' => 900000, 'housing' => 100000, 'food' => 50000, default => 0,
    };
}
$costProposal = $decode($teachingPost($base . 'review/', $costInput));
$decode($teachingPost($base . 'confirm/', array_replace($costInput, [
    'operation_id' => $costProposal['operation_id'], 'review_token' => $costProposal['review_token'],
])));
$received = \Tests\Support\IsirFixture::source(2);
$received['pell'] = ['eligible' => 'Y', 'maximum' => '1', 'minimum' => '',
    'iasg' => '', 'cfh' => '', 'version' => '1'];
$eligibilityFixture->isir->receive($received);
$eligibilityFixture->decide('reviewed', 'reviewed');
$context = $decode($read($base . 'context/?' . http_build_query([
    'student_id' => $student, 'year' => 2026, 'pursuit_id' => $definition['pursuit_id'],
    'period_id' => $definition['period_id'], 'source_id' => $definition['source_id'],
])));
if ($context['scheduled_source']['sai'] !== -1500 || $context['scheduled_source']['pell']['maximum'] !== '1') {
    throw new RuntimeException('The calculation context lost its actual source.');
}
$scheduledInput = array_replace($costInput, [
    'version' => 3, 'include_scheduled' => true, 'scheduled_qualified' => true,
]);
$scheduledProposal = $decode($teachingPost($base . 'review/', $scheduledInput));
$decode($teachingPost($base . 'confirm/', array_replace($scheduledInput, [
    'operation_id' => $scheduledProposal['operation_id'], 'review_token' => $scheduledProposal['review_token'],
])));
$termInput = array_replace($scheduledInput, [
    'version' => 4, 'include_pell_term' => true, 'pell_term_scope' => 'traditional_formula_one',
    'pell_term_role' => 'spring', 'pell_term_fall_spring_weeks' => 30,
    'pell_term_full_time' => '12', 'pell_term_enrolled' => '9', 'pell_term_evidence_on' => '2026-12-21',
    'pell_term_reference' => 'FICTIONAL.PRIVATE.ENROLLMENT', 'pell_term_qualified' => true,
]);
$termProposal = $decode($teachingPost($base . 'review/', $termInput));
$decode($teachingPost($base . 'confirm/', array_replace($termInput, [
    'operation_id' => $termProposal['operation_id'], 'review_token' => $termProposal['review_token'],
])));
$paymentInput = array_replace($termInput, [
    'version' => 5, 'include_pell_payment' => true, 'pell_payment_scope' => 'settled_constant_formula_one',
    'pell_payment_annual_limit' => 100, 'pell_payment_annual_used' => '0',
    'pell_payment_year_round_qualified' => false, 'pell_payment_rounding' => 'cents',
    'pell_payment_previous_periods' => 0, 'pell_payment_previous_paid' => 0, 'pell_payment_current_paid' => 0,
    'pell_payment_reference' => 'FICTIONAL.PRIVATE.PAYMENT.HISTORY',
    'pell_payment_policy_reference' => 'FICTIONAL.PRIVATE.POLICY', 'pell_payment_qualified' => true,
]);
$paymentProposal = $decode($teachingPost($base . 'review/', $paymentInput));
$decode($teachingPost($base . 'confirm/', array_replace($paymentInput, [
    'operation_id' => $paymentProposal['operation_id'], 'review_token' => $paymentProposal['review_token'],
])));
$priorChoices = $decode($read($base . 'choices/?' . http_build_query([
    'student_id' => $student, 'year' => 2026, 'kind' => 'prior_terms',
])));
if (str_contains(json_encode($priorChoices, JSON_THROW_ON_ERROR), 'paid_minor')) {
    throw new RuntimeException('Prior choices exposed financial observations.');
}
$linkedInput = array_replace($paymentInput, ['version' => 6,
    'pell_payment_scope' => 'reviewed_formula_one_terms', 'pell_payment_prior_reviews' => [],
    'pell_payment_previous_periods' => null, 'pell_payment_previous_paid' => null]);
$linkedProposal = $decode($teachingPost($base . 'review/', $linkedInput));
$decode($teachingPost($base . 'confirm/', array_replace($linkedInput, [
    'operation_id' => $linkedProposal['operation_id'], 'review_token' => $linkedProposal['review_token'],
])));
$eligibilityFixture->sap->sap->aid->asOwner();
$owner = $decode($read("/portal/api/aid-eligibility/" . $saved["id"] . "/"));
if (
    isset($owner["definition"]) ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), "PRIVATE") ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'leu_milli') ||
    $owner['summary']['pell_outcome'] !== 'clear' ||
    $owner['pell_cost']['annual_display_minor'] !== 2100000 ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'year_hours_milli') ||
    $owner['pell_scheduled']['scheduled_display_minor'] !== 739500 ||
    $owner['pell_term']['annual_display_minor'] !== 554625 ||
    $owner['pell_term']['term_display_minor'] !== 277313 ||
    $owner['pell_payment']['additional_minor'] !== 7 ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'annual_used_units') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'previous_paid_minor') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'enrolled_credits_milli') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'evidence_on') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'iasg') ||
    str_contains(json_encode($owner, JSON_THROW_ON_ERROR), 'sai')
) {
    throw new RuntimeException(
        "Owner eligibility exposed private source evidence.",
    );
}
$decode($read("/portal/api/aid-eligibility/?student_id=" . $student));
$sis->access->actor = \Domain\Shared\ValueObject\EntityId::generate();
if (
    $read(
        "/portal/api/aid-eligibility/" . $saved["id"] . "/",
    )->getStatusCode() !== 403
) {
    throw new RuntimeException("Another owner read eligibility.");
}
$eligibilityFixture->sap->sap->aid->asStaff();
$recalculationInput = ['id' => $saved['id'], 'version' => 7, 'student_id' => $student,
    'kind' => 'recalculate_pell', 'source_id' => $definition['source_id'], 'qualified' => true,
    'reason' => 'FICTIONAL.PRIVATE.RECALCULATION'];
$recalculation = $decode($teachingPost($base . 'review/', $recalculationInput));
$decode($teachingPost($base . 'confirm/', $recalculationInput + [
    'operation_id' => $recalculation['operation_id'], 'review_token' => $recalculation['review_token'],
]));
$eligibilityFixture->sap->sap->aid->asOwner();
$recalculatedOwner = $decode($read('/portal/api/aid-eligibility/' . $saved['id'] . '/'));
$originalOwner = $decode($read('/portal/api/aid-eligibility/' . $saved['id'] . '/?version=7'));
if (
    isset($recalculatedOwner['pell_payment']) || !isset($recalculatedOwner['summary']['pell_recalculated_on']) ||
    str_contains(json_encode($recalculatedOwner, JSON_THROW_ON_ERROR), 'calculation_source') ||
    $originalOwner['pell_payment']['additional_minor'] !== 7
) {
    throw new RuntimeException('Recalculation route changed historical facts or exposed private source evidence.');
}
$eligibilityFixture->sap->sap->aid->asStaff();
$yearList = $decode($read($base . 'year/?' . http_build_query(['student_id' => $student, 'year' => 2026])));
$yearInput = ['student_id' => $student, 'year' => 2026, 'source_id' => $definition['source_id'],
    'anchor_id' => $yearList['anchor_id'], 'inventory_hash' => $yearList['inventory_hash'],
    'reference' => 'FICTIONAL.PRIVATE.YEAR.INVENTORY', 'complete_qualified' => true, 'qualified' => true,
    'reason' => 'FICTIONAL.PRIVATE.YEAR.RECALCULATION'];
foreach (['year/review/', 'year/confirm/'] as $path) {
    $unsafeYear = $without->withUri(new \Laminas\Diactoros\Uri(
        'https://campus.example.invalid' . $base . $path
    ));
    if ($app->router->match($unsafeYear)->getStatusCode() !== 403) {
        throw new RuntimeException('Award-year review lost CSRF protection.');
    }
}
$yearReview = $decode($teachingPost($base . 'year/review/', $yearInput));
$yearSaved = $decode($teachingPost($base . 'year/confirm/', $yearInput + [
    'operation_id' => $yearReview['operation_id'], 'review_token' => $yearReview['review_token'],
]));
if (count($yearSaved['items']) !== 1 || $yearSaved['items'][0]['version'] !== 9) {
    throw new RuntimeException('Award-year route did not retain its actual term decision.');
}
$eligibilityFixture->sap->sap->aid->asOwner();
$yearOwner = $decode($read('/portal/api/aid-eligibility/' . $saved['id'] . '/'));
if (str_contains(json_encode($yearOwner, JSON_THROW_ON_ERROR), 'year_review')) {
    throw new RuntimeException('Award-year route exposed private review inventory.');
}
$eligibilityFixture->sap->sap->aid->asStaff();
$noAwardSource = \Tests\Support\IsirFixture::source(3);
$noAwardSource['sai'] = 14790;
$noAwardSource['pell'] = ['eligible' => '', 'maximum' => '', 'minimum' => '',
    'iasg' => '', 'cfh' => '', 'version' => '1'];
$eligibilityFixture->isir->receive($noAwardSource);
$eligibilityFixture->decide('reviewed', 'reviewed');
$noAwardList = $decode($read($base . 'year/?' . http_build_query(['student_id' => $student, 'year' => 2026])));
$noAwardInput = array_replace($yearInput, ['inventory_hash' => $noAwardList['inventory_hash'],
    'anchor_id' => $noAwardList['anchor_id'], 'reference' => 'FICTIONAL.PRIVATE.NO.AWARD.INVENTORY']);
$noAwardReview = $decode($teachingPost($base . 'year/review/', $noAwardInput));
$decode($teachingPost($base . 'year/confirm/', $noAwardInput + [
    'operation_id' => $noAwardReview['operation_id'], 'review_token' => $noAwardReview['review_token'],
]));
$eligibilityFixture->sap->sap->aid->asOwner();
$noAwardOwner = $decode($read('/portal/api/aid-eligibility/' . $saved['id'] . '/'));
if (
    $noAwardOwner['summary']['pell_calculation_outcome'] !== 'no_award' ||
    $noAwardOwner['pell_scheduled']['scheduled_display_minor'] !== 0 ||
    $noAwardOwner['pell_term']['term_display_minor'] !== 0 ||
    str_contains(json_encode($noAwardOwner, JSON_THROW_ON_ERROR), 'annual_outcome') ||
    str_contains(json_encode($noAwardOwner, JSON_THROW_ON_ERROR), 'sai_ceiling')
) {
    throw new RuntimeException('No-award route failed to preserve its private source-bound result.');
}
$eligibilityFixture->sap->sap->aid->asStaff();
$paymentContext = $decode($read($base . $saved['id'] . '/payments/context/'));
if ($paymentContext['version'] !== 10 || count(array_unique($paymentContext['entry_ids'])) !== 20) {
    throw new RuntimeException('Payment reconciliation context did not retain the genuine current zero case.');
}
$paymentObservation = ['id' => $paymentContext['entry_ids'][0], 'kind' => 'payment', 'parent_id' => null,
    'occurred_on' => '2026-12-20', 'amount_minor' => 10000, 'source_reference' => 'FICTIONAL.PRIVATE.EXTERNAL.ID',
    'evidence_reference' => 'FICTIONAL.PRIVATE.SETTLED.CASH', 'cod_reference' => 'FICTIONAL.PRIVATE.ACCEPTED.COD',
    'voided' => false, 'void_reason' => null, 'replaces_id' => null];
$paymentInput = ['id' => $saved['id'], 'version' => 10, 'student_id' => $student, 'kind' => 'reconcile_pell',
    'entries' => [$paymentObservation], 'pending' => true, 'pending_reference' => 'FICTIONAL.PRIVATE.PENDING',
    'reference' => 'FICTIONAL.PRIVATE.COMPLETE.TERM', 'qualified' => true,
    'reason' => 'Fictional payment evidence review.'];
$paymentReview = $decode($teachingPost($base . 'review/', $paymentInput));
$paymentPayload = $paymentInput + [
    'operation_id' => $paymentReview['operation_id'], 'review_token' => $paymentReview['review_token'],
];
$paymentSaved = $decode($teachingPost($base . 'confirm/', $paymentPayload));
if ($paymentSaved['version'] !== 11 || $decode($teachingPost($base . 'confirm/', $paymentPayload)) !== $paymentSaved) {
    throw new RuntimeException('Payment reconciliation routes lost their original accepted retry.');
}
$eligibilityFixture->sap->sap->aid->asOwner();
$paymentOwner = $decode($read('/portal/api/aid-eligibility/' . $saved['id'] . '/'));
$encodedPaymentOwner = json_encode($paymentOwner, JSON_THROW_ON_ERROR);
if (
    $paymentOwner['summary']['pell_payment_status'] !== 'follow_up' ||
    str_contains($encodedPaymentOwner, 'PRIVATE') || str_contains($encodedPaymentOwner, 'net_minor') ||
    str_contains($encodedPaymentOwner, 'entries') ||
    $read($base . $saved['id'] . '/payments/context/')->getStatusCode() !== 403
) {
    throw new RuntimeException('Payment reconciliation routes exposed private financial evidence.');
}
$eligibilityFixture->sap->sap->aid->asStaff();
$schoolContext = $decode($read($base . $saved['id'] . '/institutional-correction/context/'));
if ($schoolContext['version'] !== 11) {
    throw new RuntimeException('School-error context did not retain the genuine reviewed payment position.');
}
$schoolInput = ['id' => $saved['id'], 'version' => 11, 'student_id' => $student, 'kind' => 'review_pell_error',
    'discovered_on' => '2026-12-20', 'reference' => 'FICTIONAL.PRIVATE.INSTITUTIONAL.ERROR',
    'error_qualified' => true, 'qualified' => true, 'completed' => false, 'completed_on' => null,
    'completion_reference' => null, 'completion_qualified' => false, 'reason' => 'Fictional school-error review.'];
$schoolReview = $decode($teachingPost($base . 'review/', $schoolInput));
$schoolPayload = $schoolInput + [
    'operation_id' => $schoolReview['operation_id'], 'review_token' => $schoolReview['review_token'],
];
$schoolSaved = $decode($teachingPost($base . 'confirm/', $schoolPayload));
if ($schoolSaved['version'] !== 12 || $decode($teachingPost($base . 'confirm/', $schoolPayload)) !== $schoolSaved) {
    throw new RuntimeException('School-error route lost its original receipt.');
}
$completedReturn = array_replace($paymentObservation, ['id' => $paymentContext['entry_ids'][1], 'kind' => 'return',
    'parent_id' => $paymentObservation['id'], 'source_reference' => 'FICTIONAL.PRIVATE.MATCHED.RETURN']);
$refreshedPayments = array_replace($paymentInput, [
    'version' => 12, 'entries' => [$paymentObservation, $completedReturn],
    'pending' => false, 'pending_reference' => null]);
$refreshedReview = $decode($teachingPost($base . 'review/', $refreshedPayments));
$decode($teachingPost($base . 'confirm/', $refreshedPayments + [
    'operation_id' => $refreshedReview['operation_id'], 'review_token' => $refreshedReview['review_token'],
]));
$schoolCompleted = array_replace($schoolInput, ['version' => 13, 'completed' => true, 'completed_on' => '2026-12-21',
    'completion_reference' => 'FICTIONAL.PRIVATE.COMPLETED.CASH.COD', 'completion_qualified' => true]);
$completedReview = $decode($teachingPost($base . 'review/', $schoolCompleted));
$decode($teachingPost($base . 'confirm/', $schoolCompleted + [
    'operation_id' => $completedReview['operation_id'], 'review_token' => $completedReview['review_token'],
]));
$eligibilityFixture->sap->sap->aid->asOwner();
$schoolOwner = $decode($read('/portal/api/aid-eligibility/' . $saved['id'] . '/'));
$encodedSchoolOwner = json_encode($schoolOwner, JSON_THROW_ON_ERROR);
if (
    $schoolOwner['summary']['pell_school_status'] !== 'completion_recorded' ||
    str_contains($encodedSchoolOwner, 'PRIVATE') || str_contains($encodedSchoolOwner, 'institutional_correction') ||
    str_contains($encodedSchoolOwner, 'remaining_minor') ||
    $read($base . $saved['id'] . '/institutional-correction/context/')->getStatusCode() !== 403
) {
    throw new RuntimeException('School-error route exposed private financial responsibility evidence.');
}
$eligibilityFixture->sap->sap->aid->asStaff();
$withdrawSchool = ['id' => $saved['id'], 'version' => 14, 'student_id' => $student,
    'kind' => 'withdraw_pell_error', 'qualified' => true, 'reason' => 'Fictional mistaken review withdrawal.'];
$withdrawReview = $decode($teachingPost($base . 'review/', $withdrawSchool));
$decode($teachingPost($base . 'confirm/', $withdrawSchool + [
    'operation_id' => $withdrawReview['operation_id'], 'review_token' => $withdrawReview['review_token'],
]));
$annualBase = '/sis/pell-overpayments/';
$annualQuery = '?' . http_build_query(['student_id' => $student, 'year' => 2026]);
$annualContext = $decode($read($annualBase . 'context/' . $annualQuery));
if ($annualContext['version'] !== 0 || $annualContext['result']['status'] !== 'no_balance') {
    throw new RuntimeException('Annual assessment context lost actual complete year payment evidence.');
}
$annualInput = ['student_id' => $student, 'year' => 2026, 'version' => 0, 'kind' => 'assess',
    'reference' => 'FICTIONAL.PRIVATE.COMPLETE.INITIAL.YEAR', 'complete_qualified' => true,
    'initial_qualified' => true, 'responsibility_qualified' => true, 'qualified' => true,
    'reason' => 'Fictional qualified student-data correction assessment.'];
$annualReview = $decode($teachingPost($annualBase . 'review/', $annualInput));
$annualPayload = $annualInput + [
    'operation_id' => $annualReview['operation_id'], 'review_token' => $annualReview['review_token'],
];
$annualSaved = $decode($teachingPost($annualBase . 'confirm/', $annualPayload));
if (
    $annualSaved['version'] !== 1 || $decode($teachingPost($annualBase . 'confirm/', $annualPayload)) !== $annualSaved
) {
    throw new RuntimeException('Annual assessment original receipt changed.');
}
$eligibilityFixture->sap->sap->aid->asOwner();
$annualOwner = $decode($read('/portal/api/pell-overpayments/' . $annualQuery));
$annualJson = json_encode($annualOwner, JSON_THROW_ON_ERROR);
if (
    $annualOwner['summary']['status'] !== 'no_balance' || str_contains($annualJson, 'PRIVATE') ||
    str_contains($annualJson, 'original_minor') || str_contains($annualJson, 'source_hash') ||
    $read($annualBase . 'context/' . $annualQuery)->getStatusCode() !== 403
) {
    throw new RuntimeException('Annual assessment owner privacy failed.');
}
$eligibilityFixture->sap->sap->aid->asStaff();
$annualWithdraw = ['student_id' => $student, 'year' => 2026, 'version' => 1, 'kind' => 'withdraw',
    'qualified' => true, 'reason' => 'Fictional withdrawn assessment.'];
$annualWithdrawReview = $decode($teachingPost($annualBase . 'review/', $annualWithdraw));
$decode($teachingPost($annualBase . 'confirm/', $annualWithdraw + [
    'operation_id' => $annualWithdrawReview['operation_id'], 'review_token' => $annualWithdrawReview['review_token'],
]));
$retainedReturn = array_replace($completedReturn, ['voided' => true,
    'void_reason' => 'Fictional corrected external return allocation.']);
$correctedReturn = array_replace($completedReturn, ['id' => $paymentContext['entry_ids'][2],
    'amount_minor' => 9999, 'replaces_id' => $completedReturn['id'],
    'source_reference' => 'FICTIONAL.PRIVATE.CORRECTED.RETURN']);
$correctedPayments = array_replace($refreshedPayments, ['version' => 15,
    'entries' => [$paymentObservation, $retainedReturn, $correctedReturn]]);
$correctedReview = $decode($teachingPost($base . 'review/', $correctedPayments));
$decode($teachingPost($base . 'confirm/', $correctedPayments + [
    'operation_id' => $correctedReview['operation_id'], 'review_token' => $correctedReview['review_token'],
]));
$positiveAnnual = array_replace($annualInput, ['version' => 2]);
$positiveReview = $decode($teachingPost($annualBase . 'review/', $positiveAnnual));
$decode($teachingPost($annualBase . 'confirm/', $positiveAnnual + [
    'operation_id' => $positiveReview['operation_id'], 'review_token' => $positiveReview['review_token'],
]));
$procedureContext = $decode($read($annualBase . 'procedures/context/' . $annualQuery));
$noticeInput = ['student_id' => $student, 'year' => 2026, 'version' => 3, 'kind' => 'notice',
    'id' => $procedureContext['action_id'], 'on' => $sis->clock->now()->format('Y-m-d'),
    'channel' => 'paper', 'reference' => 'FICTIONAL.PRIVATE.WRITTEN.NOTICE',
    'dispatch_reference' => 'FICTIONAL.PRIVATE.DISTINCT.DISPATCH', 'qualified' => true,
    'content_qualified' => true, 'reason' => 'Fictional actual written notice.'];
foreach (['review/', 'confirm/'] as $path) {
    if (
        $app->router->match($without->withUri(new \Laminas\Diactoros\Uri(
            'https://campus.example.invalid' . $annualBase . $path
        )))->getStatusCode() !== 403
    ) {
        throw new RuntimeException('Pell notice action lost CSRF protection.');
    }
}
$noticeReview = $decode($teachingPost($annualBase . 'review/', $noticeInput));
if ($noticeReview['proposal']['definition']['notices'][0]['amount_minor'] !== 1) {
    throw new RuntimeException('Notice did not retain the genuine one-cent remaining amount.');
}
$noticePayload = $noticeInput + ['operation_id' => $noticeReview['operation_id'],
    'review_token' => $noticeReview['review_token']];
$noticeSaved = $decode($teachingPost($annualBase . 'confirm/', $noticePayload));
if ($noticeSaved !== $decode($teachingPost($annualBase . 'confirm/', $noticePayload))) {
    throw new RuntimeException('Pell notice original receipt changed.');
}
$objectionInput = ['student_id' => $student, 'year' => 2026, 'version' => 4, 'kind' => 'objection',
    'id' => \Domain\Shared\ValueObject\EntityId::generate()->value, 'notice_id' => $noticeInput['id'],
    'on' => $noticeInput['on'], 'reference' => 'FICTIONAL.PRIVATE.RECEIVED.OBJECTION',
    'qualified' => true, 'reason' => 'Fictional objection receipt.'];
$objectionReview = $decode($teachingPost($annualBase . 'review/', $objectionInput));
$decode($teachingPost($annualBase . 'confirm/', $objectionInput + [
    'operation_id' => $objectionReview['operation_id'], 'review_token' => $objectionReview['review_token'],
]));
$considerInput = array_replace($objectionInput, ['version' => 5, 'kind' => 'consider',
    'id' => \Domain\Shared\ValueObject\EntityId::generate()->value, 'objection_id' => $objectionInput['id'],
    'outcome' => 'warranted', 'information_qualified' => true]);
$considerReview = $decode($teachingPost($annualBase . 'review/', $considerInput));
$decode($teachingPost($annualBase . 'confirm/', $considerInput + [
    'operation_id' => $considerReview['operation_id'], 'review_token' => $considerReview['review_token'],
]));
$eligibilityFixture->sap->sap->aid->asOwner();
$noticeOwner = $decode($read('/portal/api/pell-overpayments/' . $annualQuery));
$noticeOwnerJson = json_encode($noticeOwner, JSON_THROW_ON_ERROR);
if (
    $noticeOwner['notices'][0]['objections'][0]['outcome'] !== 'warranted' ||
    $noticeOwner['notices'][0]['deliveries'] !== [] || str_contains($noticeOwnerJson, 'PRIVATE') ||
    str_contains($noticeOwnerJson, 'amount_minor') || str_contains($noticeOwnerJson, 'source_hash') ||
    $read($annualBase . 'procedures/context/' . $annualQuery)->getStatusCode() !== 403
) {
    throw new RuntimeException('Pell notice owner status lost privacy or inferred delivery.');
}
$eligibilityFixture->sap->sap->aid->asStaff();
$reconsiderInput = array_replace($considerInput, ['version' => 6,
    'id' => \Domain\Shared\ValueObject\EntityId::generate()->value, 'outcome' => 'unwarranted']);
$reconsiderReview = $decode($teachingPost($annualBase . 'review/', $reconsiderInput));
$decode($teachingPost($annualBase . 'confirm/', $reconsiderInput + [
    'operation_id' => $reconsiderReview['operation_id'], 'review_token' => $reconsiderReview['review_token'],
]));
$repaymentContext = $decode($read($annualBase . 'procedures/context/' . $annualQuery));
$repaymentDue = $sis->clock->now()->modify('+1 month')->format('Y-m-d');
$repaymentInput = ['student_id' => $student, 'year' => 2026, 'version' => 7, 'kind' => 'repayment_plan',
    'id' => $repaymentContext['action_id'], 'on' => $sis->clock->now()->format('Y-m-d'),
    'reference' => 'FICTIONAL.PRIVATE.ACTUAL.REPAYMENT.AGREEMENT', 'qualified' => true,
    'principal_minor' => 1, 'resolution_start' => $sis->clock->now()->format('Y-m-d'),
    'resolve_by' => $repaymentDue, 'scope_qualified' => true, 'agreement_qualified' => true,
    'balance_qualified' => true, 'schedule' => json_encode([['due_on' => $repaymentDue, 'amount_minor' => 1]]),
    'reason' => 'Fictional actual student repayment agreement.'];
$repaymentReview = $decode($teachingPost($annualBase . 'review/', $repaymentInput));
$repaymentPayload = $repaymentInput + ['operation_id' => $repaymentReview['operation_id'],
    'review_token' => $repaymentReview['review_token']];
$repaymentSaved = $decode($teachingPost($annualBase . 'confirm/', $repaymentPayload));
$repaymentReceipt = ['student_id' => $student, 'year' => 2026, 'version' => 8, 'kind' => 'repayment_receipt',
    'id' => \Domain\Shared\ValueObject\EntityId::generate()->value, 'plan_id' => $repaymentInput['id'],
    'on' => $repaymentInput['on'], 'reference' => 'FICTIONAL.PRIVATE.RECEIPT', 'qualified' => true,
    'amount_minor' => 1, 'source_reference' => 'FICTIONAL.PRIVATE.ALLOCATION',
    'cash_reference' => 'FICTIONAL.PRIVATE.SETTLED.CASH', 'settled_qualified' => true, 'replaces_id' => null,
    'reason' => 'Fictional settled student repayment evidence.'];
$receiptReview = $decode($teachingPost($annualBase . 'review/', $repaymentReceipt));
$decode($teachingPost($annualBase . 'confirm/', $repaymentReceipt + [
    'operation_id' => $receiptReview['operation_id'], 'review_token' => $receiptReview['review_token'],
]));
if ($repaymentSaved !== $decode($teachingPost($annualBase . 'confirm/', $repaymentPayload))) {
    throw new RuntimeException('Repayment original receipt changed after cash evidence.');
}
$repaymentStaff = $decode($read($annualBase . $annualQuery));
if (
    $repaymentStaff['definition']['result']['review_minor'] !== 1 ||
    $repaymentStaff['repayment_state']['plans'][$repaymentInput['id']]['received_minor'] !== 1
) {
    throw new RuntimeException('Student cash evidence changed the independent program-return position.');
}
$eligibilityFixture->sap->sap->aid->asOwner();
$repaymentOwner = $decode($read('/portal/api/pell-overpayments/' . $annualQuery));
$repaymentOwnerJson = json_encode($repaymentOwner, JSON_THROW_ON_ERROR);
if (
    $repaymentOwner['repayments'][0]['status'] !== 'agreement_recorded' ||
    count($repaymentOwner['repayments'][0]['receipts']) !== 1 || str_contains($repaymentOwnerJson, 'PRIVATE') ||
    str_contains($repaymentOwnerJson, 'principal_minor') || str_contains($repaymentOwnerJson, 'received_minor')
) {
    throw new RuntimeException('Repayment owner status exposed private financial evidence.');
}
$eligibilityFixture->sap->sap->aid->asStaff();
$p = $sis->sql->one("sis_access_permissions", [
    "name" => \Domain\Aid\Service\EligibilityService::DECIDE,
]);
$eligibilityFixture->sap->sap->aid->g->roles->assign(
    \Domain\Access\Enum\GrantKind::UserPermission,
    $sis->access->actor,
    new \Domain\Shared\ValueObject\EntityId($p["id"]),
    false,
);
if ($teachingPost($base . "review/", $input)->getStatusCode() !== 403) {
    throw new RuntimeException("Eligibility ignored SQL duty revocation.");
}

$command = 'sis:projections:federal-aid';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$key = ['id' => $eligibilityFixture->source->value];
$original = $sis->sql->one('sis_isir_applications', $key);
$sis->sql->update('sis_isir_applications', ['people_indexed' => 0], $key);
$recover = static function (array $args, int $exit, string $status) use ($kernel, $command): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($args + ['command' => $command, '--json' => true]);
    if (
        $kernel->handle($input, $output) !== $exit ||
        json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('Federal aid recovery returned an unexpected status.');
    }
};
try {
    $scope = ['--isir' => $key['id']];
    $recover($scope + ['--eligibility' => $key['id']], 2, 'invalid_input');
    $recover($scope, 3, 'needs_reconciliation');
    $recover($scope + ['--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $recover($scope + ['--apply' => true], 0, 'applied');
    $recover($scope, 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($original !== $sis->sql->one('sis_isir_applications', $key)) {
    throw new RuntimeException('ISIR recovery changed the recorded application.');
}
