<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;

$student = $sis->student();
$path = '/sis/students/' . $student->id->value . '/directory-privacy/';
$read = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $path));
$before = $sis->sql->rows('sis_history_events');
$response = $app->router->match($read);
$body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $response->getStatusCode() !== 200 || $response->hasHeader('phpdebugbar-id')
    || !str_contains($response->getHeaderLine('Cache-Control'), 'private, no-store')
    || $body['student_id'] !== $student->id->value || $body['status'] !== 'none_recorded'
    || !$body['directory_sharing_restricted'] || $before !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('The directory privacy read lost its provider, private or no-fabrication boundary.');
}
$hold = new Restriction(
    EntityId::generate(),
    $student->personId,
    'FERPA',
    0,
    new DateRange(new DateTimeImmutable('2026-08-01'))
);
$privateNote = 'Fictional private registrar request evidence.';
$sis->restrictions()->create($hold, $privateNote);
$before = $sis->sql->rows('sis_history_events');
$response = $app->router->match($read);
$body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $response->getStatusCode() !== 200 || $body['status'] !== 'restricted'
    || str_contains((string) $response->getBody(), $privateNote)
    || str_contains((string) $response->getBody(), $hold->id->value)
    || $before !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('The directory privacy read changed facts or disclosed private restriction evidence.');
}
$sis->access->staff = false;
$denied = $app->router->match($read);
if (
    $denied->getStatusCode() !== 403 || $denied->hasHeader('phpdebugbar-id')
    || str_contains((string) $denied->getBody(), $body['name'])
    || $before !== $sis->sql->rows('sis_history_events')
) {
    throw new RuntimeException('The directory privacy route retained access without the current staff duty.');
}

// The owner route has no target-person selector; posted context must still match the signed-in owner.
$sis->access->actor = $sis->admissions->person($student->personId)->ownerUserId;
$ownerPath = '/portal/api/directory-privacy/';
$ownerRead = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $ownerPath));
$ownerResponse = $app->router->match($ownerRead);
$view = json_decode((string) $ownerResponse->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $ownerResponse->getStatusCode() !== 200 || $ownerResponse->hasHeader('phpdebugbar-id')
    || !str_contains($ownerResponse->getHeaderLine('Cache-Control'), 'private, no-store')
    || $view['choice'] !== 'none_recorded' || $view['legacy_status'] !== 'restricted'
) {
    throw new RuntimeException('The owner directory choice lost its source distinction or private boundary.');
}
$command = array_intersect_key($view, array_flip([
    'person_id', 'student_id', 'operation_id', 'identity_version', 'version', 'legacy_revision',
])) + ['action' => 'requested', 'confirmed' => true, 'owner_user_id' => EntityId::generate()->value];
$notConfirmed = $command;
$notConfirmed['confirmed'] = false;
if ($teachingPost($ownerPath, $notConfirmed)->getStatusCode() !== 422) {
    throw new RuntimeException('An unconfirmed owner privacy choice was accepted.');
}
$response = $teachingPost($ownerPath, $command);
$receipt = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($response->getStatusCode() !== 200 || $receipt['action'] !== 'requested' || $receipt['version'] !== 1) {
    throw new RuntimeException('The actual owner privacy request did not record one protected decision.');
}
$after = $sis->sql->rows('sis_history_events');
$retry = $teachingPost($ownerPath, $command);
if ((string) $retry->getBody() !== (string) $response->getBody() || $after !== $sis->sql->rows('sis_history_events')) {
    throw new RuntimeException('An owner privacy retry changed its original receipt or duplicated history.');
}
$view = json_decode((string) $app->router->match($ownerRead)->getBody(), true, flags: JSON_THROW_ON_ERROR);
$command = array_intersect_key($view, array_flip([
    'person_id', 'student_id', 'operation_id', 'identity_version', 'version', 'legacy_revision',
])) + ['action' => 'rescinded', 'confirmed' => true];
$response = $teachingPost($ownerPath, $command);
if ($response->getStatusCode() !== 200) {
    throw new RuntimeException('The actual owner privacy rescission failed.');
}
$view = json_decode((string) $app->router->match($ownerRead)->getBody(), true, flags: JSON_THROW_ON_ERROR);
if ($view['choice'] !== 'rescinded' || $view['legacy_status'] !== 'restricted') {
    throw new RuntimeException('An online rescission incorrectly removed a separate registrar restriction.');
}
$sis->access->actor = $sis->user();
if (
    $app->router->match($ownerRead)->getStatusCode() !== 403
    || $teachingPost($ownerPath, $command)->getStatusCode() !== 403
) {
    throw new RuntimeException('A different account adopted the private owner choice.');
}

$sis->access->staff = true;
$receivedStudent = $sis->student();
$receivedPath = '/sis/students/' . $receivedStudent->id->value . '/directory-privacy/received/';
$contextRead = $get->withUri(new \Laminas\Diactoros\Uri('https://campus.example.invalid' . $receivedPath));
$receivedContext = $app->router->match($contextRead);
$context = json_decode((string) $receivedContext->getBody(), true, flags: JSON_THROW_ON_ERROR);
if (
    $receivedContext->getStatusCode() !== 200 || $context['external'] !== null
    || !str_contains($receivedContext->getHeaderLine('Cache-Control'), 'private, no-store')
    || $receivedContext->hasHeader('phpdebugbar-id')
) {
    throw new RuntimeException('The staff received-request context lost its private provider boundary.');
}
foreach (['requested', 'rescinded', 'voided', 'voided'] as $action) {
    $context = json_decode((string) $app->router->match($contextRead)->getBody(), true, flags: JSON_THROW_ON_ERROR);
    $command = array_intersect_key($context, array_flip([
        'person_id', 'student_id', 'identity_version', 'operation_id', 'version', 'revision',
    ])) + ['action' => $action, 'received_on' => $action === 'voided' ? null : '2026-08-09',
        'target_operation_id' => $action === 'voided' ? $context['external']['operation_id'] : null,
        'method' => 'paper', 'evidence_reference' => 'Fictional private custody reference.',
        'policy_reference' => 'Fictional policy edition 2026', 'reason' => 'Fictional actual student evidence.',
        'verified' => true];
    $reviewed = $teachingPost($receivedPath . 'review/', $command);
    $review = json_decode((string) $reviewed->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if ($reviewed->getStatusCode() !== 200 || $review['command']['action'] !== $action) {
        throw new RuntimeException('The actual received-request review failed.');
    }
    $confirmation = $review['command'] + ['review_token' => $review['review_token']];
    $accepted = $teachingPost($receivedPath . 'confirm/', $confirmation);
    $acceptedData = json_decode((string) $accepted->getBody(), true, flags: JSON_THROW_ON_ERROR);
    if ($accepted->getStatusCode() !== 200 || $acceptedData['action'] !== $action) {
        throw new RuntimeException('The actual received-request confirmation failed.');
    }
    $before = $sis->sql->rows('sis_history_events');
    $retry = $teachingPost($receivedPath . 'confirm/', $confirmation);
    if (
        (string) $retry->getBody() !== (string) $accepted->getBody()
        || $before !== $sis->sql->rows('sis_history_events')
    ) {
        throw new RuntimeException('The actual received-request retry changed its receipt or original history.');
    }
}
$sis->access->staff = false;
if (
    $app->router->match($contextRead)->getStatusCode() !== 403
    || $teachingPost($receivedPath . 'review/', $command)->getStatusCode() !== 403
) {
    throw new RuntimeException('Staff-only received request evidence escaped its independent authority boundary.');
}
