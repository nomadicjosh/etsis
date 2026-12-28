<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;

/**
 * Official transcript requests still in progress, from the owner's own request list (the newest 50). A transcript
 * prepared for registrar pickup asks the student to contact the registrar, as the request page does; prepared mail
 * and earlier electronic deliveries and requests still being prepared are for information. Requests of each kind are
 * counted into one item. Delivered and cancelled requests are left out.
 */
final readonly class TranscriptNextSteps
{
    public function __construct(private CampusService $campus)
    {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        if ($context->students === []) {
            return [];
        }
        $page = $this->campus->ownerTranscripts();
        $owned = array_map(static fn($id): string => $id->value, $context->students);
        $counts = ['ready_pickup' => 0, 'ready_mail' => 0, 'ready_electronic' => 0, 'pending' => 0];
        if ($page['person_id'] !== $context->person->value) {
            throw new AccessDeniedException();
        }
        foreach ($page['items'] as $request) {
            if (!in_array($request['student_id'], $owned, true)) {
                throw new AccessDeniedException();
            }
            $kind = match ([$request['status'], $request['delivery']]) {
                ['ready', 'pickup'] => 'ready_pickup',
                ['ready', 'mail'] => 'ready_mail',
                ['ready', 'electronic'] => 'ready_electronic',
                ['pending', 'pickup'], ['pending', 'mail'], ['pending', 'electronic'] => 'pending',
                default => null,
            };
            if ($kind !== null) {
                $counts[$kind]++;
            }
        }
        $items = [];
        foreach ($counts as $kind => $count) {
            if ($count === 0) {
                continue;
            }
            $items[] = NextSteps::item(
                'transcripts',
                'transcript_' . $kind . ($count > 1 ? '_many' : ''),
                $kind === 'ready_pickup' ? NextSteps::ACTION : NextSteps::INFO,
                ['count' => $count],
            );
        }
        return $items;
    }
}
