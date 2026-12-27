<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\NotificationEmailService;
use Domain\Communications\Service\NotificationEmailWorker;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\VerifiedEmailRecipient;
use Infrastructure\Persistence\Repository\SqlAdmissionUpdatesRepository;
use Infrastructure\Persistence\Repository\SqlNotificationEmailRepository;

final class NotificationEmailFixture
{
    public EmailVerificationFixture $email;
    public \SisFixture $sis;
    public SqlNotificationEmailRepository $records;
    public EntityId $application;
    public \Domain\Student\Student $student;

    public function __construct(bool $verified = true)
    {
        require_once __DIR__ . '/EmailVerificationFixture.php';
        $this->email = $e = new EmailVerificationFixture();
        $this->sis = $s = $e->sis;
        $s->access->staff = true;
        $a = $s->legacyApplication($e->person, $s->program, $s->term);
        $this->application = $a->id;
        $s->legacyAdmissionDecision($a->id, true);
        $this->student = $s->legacyStudent($a->id);
        $s->access->staff = false;
        $this->records = new SqlNotificationEmailRepository($s->sql);
        if ($verified) {
            $e->service()->request(0);
            $e->service()->confirm($e->token());
        }
    }

    public function service(
        ?AuditTrail $audit = null,
        ?VerifiedEmailRecipient $verification = null,
    ): NotificationEmailService {
        $s = $this->sis;
        return new NotificationEmailService(
            $this->records,
            $s->admissions,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->dropCipher,
            $verification ?? $this->email->service(),
            $this->email,
            $s->clock,
        );
    }

    public function worker(
        ?NotificationEmailService $service = null,
        ?\Domain\Shared\Service\InstitutionIdentity $institution = null,
    ): NotificationEmailWorker {
        $s = $this->sis;
        return new NotificationEmailWorker(
            $this->records,
            $service ?? $this->service(),
            $this->email,
            $s->transactions,
            $s->clock,
            $this->email,
            $institution,
        );
    }

    public function enable(): array
    {
        return $this->service()->save($this->email->person, 0, true);
    }

    public function notice(): array
    {
        $this->sis->transactions->run(fn () => (new SqlAdmissionUpdatesRepository($this->sis->sql))->record(
            $this->application,
            $this->email->owner,
            $this->sis->clock->now()->format('Y-m-d\TH:i:s\Z'),
        ));
        return $this->sis->sql->rows('sis_admission_updates')[0];
    }

    public function job(): array
    {
        return $this->sis->sql->rows('sis_notification_emails')[0];
    }
}
