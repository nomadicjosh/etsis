<?php

declare(strict_types=1);

namespace Domain\Lms\Service;

use Domain\Lms\ValueObject\MoodleBinding;

interface MoodleContactPrivacyGateway
{
    /**
     * Asks the connector to hide one linked account's email from other participants and remove its phone numbers
     * and profile picture. Sends only references and a version, never the restriction itself.
     * @param array{person:string,user:string,version:int} $member
     */
    public function hideContact(MoodleBinding $binding, #[\SensitiveParameter] array $member): void;
}
