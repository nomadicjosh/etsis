<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Audit\Repository\AuditTrail;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\ValueObject\EntityId;
use SisFixture;

/** Ordinary protected services only; private fictional commands never enter worker output. */
final readonly class PrivacyAgreementRecoveryServices
{
    public function __construct(private SisFixture $sis)
    {
        require_once __DIR__ . '/DirectoryPrivacyFixture.php';
    }

    public function run(string $action, #[\SensitiveParameter] array $command, ?AuditTrail $audit = null): array
    {
        return match ($action) {
            'confirm_agreement' => $this->sis->agreements($audit)->confirm($command['command'], $command['mode']),
            'choose_directory_privacy' => DirectoryPrivacyFixture::owner($this->sis, $audit)->choose(
                self::choice($command)
            ),
            'confirm_received_privacy' => DirectoryPrivacyFixture::staff($this->sis, $audit)->confirm(
                new EntityId($command['student_id']),
                ReceivedDirectoryPrivacyRequest::from($command['command']),
                $command['review_token']
            ),
            default => throw new \LogicException('Unsupported fictional privacy or agreement recovery action.'),
        };
    }

    public static function choice(#[\SensitiveParameter] array $command): DirectoryPrivacyChoice
    {
        return new DirectoryPrivacyChoice(
            new EntityId($command['person_id']),
            new EntityId($command['student_id']),
            new EntityId($command['operation_id']),
            $command['identity_version'],
            $command['version'],
            $command['legacy_revision'],
            $command['action'],
            $command['confirmed'],
        );
    }
}
