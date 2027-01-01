<?php

declare(strict_types=1);

// Actual private providers/routes and framework CSRF; all records and accounts are fictional SQLite fixtures.
$student = $sis->student();
$section = $sis->section(25, 0);
$app->make(\Domain\Registration\Service\RegistrationService::class)->register($student->id, $section->id);
$source = $sis->sql->rows('sis_history_events');
$private = static function (\Psr\Http\Message\ResponseInterface $response, string $failure): array {
    if (
        $response->getStatusCode() !== 200 || !str_contains($response->getHeaderLine('Cache-Control'), 'no-store')
        || $response->hasHeader('phpdebugbar-id')
    ) {
        throw new RuntimeException($failure . ' (' . $response->getStatusCode() . ')');
    }
    return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
};
$settings = $private($app->router->match($get->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/portal/api/enrollment-verification/',
))), 'Enrollment verification settings lost their private response.');
if ($settings !== ['enabled' => true, 'note' => null]) {
    throw new RuntimeException('Enrollment verification letters were not on by default.');
}
$letterPath = '/portal/api/students/' . $student->id->value . '/enrollment-verification/';
foreach ([$letterPath . 'terms/' => ['search' => ''], $letterPath => ['term_id' => $sis->term->value]] as $path => $body) {
    $unsafe = $get->withMethod('POST')->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path))
        ->withParsedBody($body)->withHeader('Accept', 'application/json');
    if ($app->router->match($unsafe)->getStatusCode() !== 403) {
        throw new RuntimeException('An enrollment verification request bypassed framework CSRF.');
    }
}
$terms = $private($teachingPost($letterPath . 'terms/', ['search' => '']), 'Verification terms lost their private response.');
if (!in_array($sis->term->value, array_column($terms['items'], 'id'), true)) {
    throw new RuntimeException('Verification terms did not list the registered term.');
}
$letter = $private(
    $teachingPost($letterPath, ['term_id' => $sis->term->value]),
    'The verification letter lost its private response.',
);
if ($letter['student_id'] !== $student->id->value || $letter['credits_milli'] <= 0 || isset($letter['items'])) {
    throw new RuntimeException('The verification letter did not state the verified registrations alone.');
}
// The aid and SAP next-step source resolves through the actual providers (its rules: AidNextStepsTest).
$app->make(\Domain\Portal\Service\NextStepsService::class);
if ($sis->sql->rows('sis_history_events') !== $source) {
    throw new RuntimeException('An enrollment verification changed protected history.');
}
