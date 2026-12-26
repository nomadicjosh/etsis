<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\Person\ProfileUpdateRequest;
use Domain\Person\Repository\ProfileUpdateRequestRepository;
use Domain\Portal\ValueObject\NextStepContext;
use Domain\Portal\ValueObject\NextSteps;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\User\Service\OwnerEmailState;

/**
 * Profile next steps: an office request to update part of the profile that is waiting for the owner's reply, and an
 * unverified sign-in email when the institution requires verification before applications are submitted. Requests
 * come from the bounded owner page of the request records, not the audited profile read, so only the area is used;
 * staff instructions and replies stay on the Profile page. A reply already sent waits on the office, so it is left out.
 */
final readonly class ProfileNextSteps
{
    /** Areas named per read; there is at most one open request per area. */
    public const int MAXIMUM_REQUESTS = 3;
    private const array SENT = ['queued', 'sending', 'sent'];

    public function __construct(
        private ProfileUpdateRequestRepository $requests,
        private OwnerEmailState $email,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function collect(NextStepContext $context): array
    {
        $items = [];
        $email = $this->email->status();
        if ($email['verified'] !== true && $email['required'] === true) {
            $code = in_array($email['state'], self::SENT, true) ? 'email_verify_sent' : 'email_verify';
            $items[] = NextSteps::item('profile', $code, NextSteps::ACTION, [], null, '/portal/verify-email/');
        }
        $areas = [];
        foreach ($this->requests->page($context->person, $context->actor, false, null) as $request) {
            $facts = $request->facts();
            if ($facts['person_id'] !== $context->person->value || $facts['owner_user_id'] !== $context->actor->value) {
                throw new AccessDeniedException();
            }
            if ($facts['status'] === 'requested' && isset(ProfileUpdateRequest::AREAS[$facts['area']])) {
                $areas[$facts['area']] = true;
            }
        }
        foreach (array_slice(array_keys($areas), 0, self::MAXIMUM_REQUESTS) as $area) {
            $items[] = NextSteps::item('profile', 'profile_request', NextSteps::ACTION, ['area' => $area]);
        }
        return $items;
    }
}
