<?php

declare(strict_types=1);

namespace Infrastructure\Lms;

use Domain\Lms\Service\MoodleContactPrivacyGateway;
use Domain\Lms\ValueObject\MoodleBinding;

/** Uses the shared REST client, its approved-site check and its fixed-reply validation. */
final readonly class RestMoodleContactPrivacyGateway implements MoodleContactPrivacyGateway
{
    public function __construct(private RestMoodleGateway $rest)
    {
    }

    public function hideContact(MoodleBinding $binding, #[\SensitiveParameter] array $member): void
    {
        $this->rest->hideContact($binding, $member);
    }
}
