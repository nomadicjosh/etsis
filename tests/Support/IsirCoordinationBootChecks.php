<?php

declare(strict_types=1);

$personBase = '/sis/isir/people/' . $isirFixture->person->id->value . '/conflicts/';
$futureBase = '/sis/isir/' . $futureId . '/';
$futureCase = $isirDecode($isirRead($futureBase));
$match = ['version' => $futureCase['version'], 'action' => 'matched',
    'choice' => $isirFixture->person->institutionalId->value,
    'reason' => 'Fictional independently verified next-year match.',
    'verified' => true];
$review = $isirDecode($teachingPost($futureBase . 'review/', $match));
$isirDecode($teachingPost($futureBase . 'confirm/', $match + [
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]));
$case = $isirDecode($isirRead($resolutionBase));
$open = ['version' => $case['version'], 'action' => 'conflict_opened', 'acted_on' => '2026-08-10',
    'reference' => 'FICTIONAL.HTTP.CROSS.YEAR', 'title' => 'Fictional earlier-year investigation',
    'affected_years' => [2024, 2026], 'reason' => 'Fictional documented multi-year discrepancy.', 'confirmed' => true];
$empty = $teachingPost($resolutionBase . 'review/', array_replace($open, ['affected_years' => []]));
if ($empty->getStatusCode() === 200) {
    throw new RuntimeException('An explicitly empty year list was replaced with an inferred scope.');
}
$review = $isirDecode($teachingPost($resolutionBase . 'review/', $open));
$isirDecode($teachingPost($resolutionBase . 'confirm/', $open + [
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]));
$case = $isirDecode($isirRead($resolutionBase));
$issues = $case['resolution_summary']['issues'];
$issue = $issues[count($issues) - 1];
$futureCase = $isirDecode($isirRead($futureBase));
if (!in_array('cross_year_conflicts', $futureCase['resolution_summary']['blockers'], true)) {
    throw new RuntimeException('The HTTP next-year intake ignored the original person conflict.');
}
$yearAction = static function (
    string $action,
    array $extra
) use (
    $isirRead,
    $isirDecode,
    $teachingPost,
    $resolutionBase,
    $issue
): void {
    $r = $isirDecode($isirRead($resolutionBase));
    $input = ['version' => $r['version'], 'action' => $action, 'issue_id' => $issue['issue_id'],
        'acted_on' => '2026-08-10', 'reference' => 'FICTIONAL.HTTP.YEAR.DECISION',
        'reason' => 'Fictional separately reviewed annual findings.', 'confirmed' => true] + $extra;
    $review = $isirDecode($teachingPost($resolutionBase . 'review/', $input));
    $isirDecode($teachingPost($resolutionBase . 'confirm/', $input + [
        'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]));
};
$yearAction('conflict_decided', ['decision' => 'resolved', 'review_year' => 2024]);
$yearAction('conflict_decided', ['decision' => 'not_affected', 'review_year' => 2026]);
$yearAction('conflict_year_added', ['review_year' => 2025]);
$yearAction('conflict_decided', ['decision' => 'resolved', 'review_year' => 2025]);
$futureCase = $isirDecode($isirRead($futureBase . 'resolution/'));
$complete = ['version' => $futureCase['version'], 'action' => 'source_clearance', 'acted_on' => '2026-08-10',
    'reference' => 'FICTIONAL.HTTP.COORDINATED.REVIEW', 'reason' => 'Fictional review of all linked case decisions.',
    'c_resolved' => false, 'confirmed' => true];
$review = $isirDecode($teachingPost($futureBase . 'resolution/review/', $complete));
$isirDecode($teachingPost($futureBase . 'resolution/confirm/', $complete + [
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]));
$personCases = $isirDecode($isirRead($personBase));
if (
    count($personCases['applications']) !== 2 || count($personCases['issues']) !== 2 ||
    !$isirDecode($isirRead($futureBase))['resolution_summary']['intake_ready']
) {
    throw new RuntimeException('The private person workbench lost its coordinated sources or decisions.');
}
$case = $isirDecode($isirRead($resolutionBase));
$unmatch = ['version' => $case['version'], 'action' => 'unmatched', 'choice' => 'remove',
    'reason' => 'Fictional reasoned match correction.', 'verified' => false];
$review = $isirDecode($teachingPost($base . 'review/', $unmatch));
$isirDecode($teachingPost($base . 'confirm/', $unmatch + [
    'operation_id' => $review['operation_id'], 'review_token' => $review['review_token']]));
$personCases = $isirDecode($isirRead($personBase));
$historical = array_values(array_filter($personCases['applications'], static fn(array $source): bool =>
    !$source['currently_matched']));
if (count($historical) !== 1 || count($personCases['issues']) !== 2) {
    throw new RuntimeException('Unmatching hid the original person lineage and annual findings.');
}
$case = $isirDecode($isirRead($resolutionBase));
