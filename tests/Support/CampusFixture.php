<?php

declare(strict_types=1);

require_once __DIR__ . "/SisFixture.php";

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Service\StudentAccountService;
use Domain\Finance\ValueObject\Money;
use Domain\Gradebook\Service\GradebookService;
use Domain\Portal\Service\CampusContentService;
use Domain\Portal\Service\CampusService;
use Domain\Portal\Service\PaymentConfirmationService;
use Domain\Portal\Service\PaymentGateway;
use Domain\Portal\Service\PortalPaymentService;
use Domain\Portal\Service\PortalService;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\TransferService;
use Infrastructure\Communications\DefuseMessageCipher;
use Infrastructure\Persistence\Repository\SqlCampusRepository;
use Infrastructure\Persistence\Repository\SqlGradebookRepository;
use Infrastructure\Persistence\Repository\SqlPaymentRepository;
use Infrastructure\Persistence\Repository\SqlPortalRepository;
use Infrastructure\Persistence\Repository\SqlTransferRepository;

final class FixturePaymentGateway implements PaymentGateway
{
    public bool $available = true;
    public bool $failOnce = false;
    public array $calls = [];
    public ?array $confirmation = null;
    public array $states = [];
    public ?\Closure $onPerform = null;

    public function enabled(string $purpose = 'account', ?string $currency = null): bool
    {
        return $this->available;
    }

    public function methods(string $purpose, string $currency): array
    {
        return $this->available ? ['card'] : [];
    }

    public function assertCurrent(array $record): void
    {
    }

    public function prepare(EntityId $payment, array $record, ?string $collection = null): array
    {
        return $record;
    }

    public function checkpoint(array $record): ?string
    {
        return null;
    }

    public function collection(array $record): string
    {
        return 'card';
    }

    public function receipt(array $record): ?\Domain\Finance\ValueObject\GatewayReceipt
    {
        return new \Domain\Finance\ValueObject\GatewayReceipt(['connection_id' => '00000000000000000000000001',
            'version' => 1, 'provider' => 'stripe', 'merchant' => 'acct_fictional', 'live' => false,
            'asset' => ['id' => '00000000000000000000000002', 'code' => 'FAKE.CLEAR', 'title' => 'Fictional clearing',
                'currency' => $record['currency'], 'kind' => 'asset']]);
    }

    public function inspect(array $record): array
    {
        return $this->states[$record['id']] ?? ['state' => 'authorized', 'session' => $record['session_id'],
            'intent' => 'pi_test_' . $record['id'], 'authorized_minor' => (int) $record['amount_minor'],
            'currency' => $record['currency'], 'received_minor' => 0];
    }

    public function perform(array $record, array $plan): void
    {
        ($this->onPerform)?->__invoke($record, $plan);
        $this->states[$record['id']] = ['state' => $plan['minor'] === 0 ? 'cancelled' : 'paid',
            'session' => $record['session_id'], 'intent' => $plan['intent'],
            'authorized_minor' => (int) $record['amount_minor'],
            'currency' => $record['currency'], 'received_minor' => $plan['minor']];
    }

    public function checkout(EntityId $payment, Money $amount, int $expiresAt, string $purpose = 'account'): array
    {
        $this->calls[] = [$payment->value, $amount->minor, $amount->currency, $expiresAt];
        if ($this->failOnce) {
            $this->failOnce = false;
            throw new DomainException("Fictional provider failure.");
        }
        return [
            "session" => "cs_test_" . $payment->value,
            "url" => "https://checkout.stripe.com/c/pay/fictional-" . $payment->value,
        ];
    }

    public function verify(string $body, string $signature): ?array
    {
        if ($signature !== "fictional-valid-signature") {
            throw new InvalidArgumentException("Invalid notification.");
        }
        return $this->confirmation;
    }
}

final class CampusFixture
{
    public SisFixture $sis;
    public SqlCampusRepository $repository;
    public SqlPaymentRepository $payments;
    public CampusService $service;
    public \Domain\Person\Service\ContactChangeReceipts $contactReceipts;
    public \Domain\Person\Service\PersonContactService $contacts;
    public \Domain\Person\Service\EmergencyContactsService $emergency;
    public \Domain\Person\Service\EducationBackgroundService $education;
    public \Domain\Person\Service\PersonAddressService $addresses;
    public CampusContentService $content;
    public PortalService $posts;
    public DefuseMessageCipher $cipher;
    public FixturePaymentGateway $gateway;
    public PortalPaymentService $checkout;
    public PaymentConfirmationService $confirmation;
    public GradebookService $gradebook;

    public function publish(EntityId $id, bool $publish, int $version): array
    {
        $saved = $this->content->get($id);
        if ($saved['version'] !== $version) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException();
        }
        $window = new \Domain\Portal\ValueObject\PublicationWindow(null, null);
        $review = $this->content->review($id, $publish ? 'approve' : 'archive', $saved['revision'], $window, null);
        return $this->content->confirm(
            $id,
            new EntityId($review['operation_id']),
            $review['action'],
            $review['revision'],
            $window,
            null,
            $review['review_token'],
        );
    }

    public function worker(
        ?\Domain\Portal\Service\PaymentGateway $gateway = null,
        ?\Domain\Audit\Repository\AuditTrail $audit = null,
    ): \Domain\Payments\Service\CaptureWorker {
        $s = $this->sis;
        $gateway ??= $this->gateway;
        $ledger = $this->captureLedger($gateway, $audit);
        return new \Domain\Payments\Service\CaptureWorker(
            $this->payments,
            $gateway,
            $ledger,
            $s->transactions,
            $s->clock
        );
    }

    public function captureLedger(
        ?\Domain\Portal\Service\PaymentGateway $gateway = null,
        ?\Domain\Audit\Repository\AuditTrail $audit = null,
    ): \Domain\Payments\Service\CaptureLedger {
        $s = $this->sis;
        return new \Domain\Payments\Service\CaptureLedger(
            $s->accounts,
            $s->feeLedger(),
            new \Infrastructure\Persistence\Repository\SqlServiceFeeRepository($s->sql, $s->financeRecoveryCopies()),
            $s->feeProvider(),
            $s->admissions,
            $s->ledgerControl()->records,
            $this->payments,
            $gateway ?? $this->gateway,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            $s->paymentSharing(),
            $s->paymentReceipts()
        );
    }

    public function __construct(
        ?SisFixture $sis = null,
        ?\Closure $portalRepository = null,
        ?AuditTrail $profileAudit = null,
    ) {
        $f = $this->sis = $sis ?? new SisFixture();
        $this->repository = new SqlCampusRepository(
            $f->sql,
            $f->clock,
            new \Infrastructure\Portal\SymfonyContentMarkup(),
        );
        $this->payments = new SqlPaymentRepository($f->sql, $f->financeRecoveryCopies());
        $this->cipher = $f->dropCipher;
        $this->gradebook = new GradebookService(
            new SqlGradebookRepository($f->sql),
            $f->registration,
            $f->admissions,
            $f->access,
            $f->transactions,
            $f->audit,
            $f->academicCredits(),
            $f->comparisonPolicies(),
        );
        $transfers = new TransferService(
            new SqlTransferRepository($f->sql, $f->gradeCatalog()),
            $f->registration,
            $f->admissions,
            $f->access,
            $f->transactions,
            $f->audit,
            new \Infrastructure\Persistence\Repository\SqlTransferCatalogRepository(
                $f->sql,
                $f->gradeCatalog(),
            ),
            $f->transferCredits(),
        );
        $profileAccess = new \Domain\Person\Service\PersonProfileAccess(
            new \Infrastructure\Persistence\Repository\SqlPersonAccountRepository(
                $f->sql,
                $f->admissions,
                new \Infrastructure\Identity\RandomInstitutionalIdGenerator()
            ),
            $f->admissions,
            new \Infrastructure\Persistence\Repository\SqlAccessRepository($f->sql),
            $f->access
        );
        $addressBooks = new \Infrastructure\Persistence\Repository\SqlAddressBookRepository($f->sql, $this->cipher);
        $this->contactReceipts = new \Domain\Person\Service\ContactChangeReceipts(
            $profileAccess,
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository($f->sql),
            new \Infrastructure\Persistence\Repository\SqlPersonContactRepository($f->sql, $this->cipher),
            $addressBooks,
            new \Infrastructure\Persistence\Repository\SqlEmergencyContactsRepository($f->sql, $this->cipher),
            $f->profileLedger(),
            $f->transactions,
            $profileAudit ?? $f->audit,
        );
        $this->addresses = new \Domain\Person\Service\PersonAddressService(
            $addressBooks,
            new \Infrastructure\Persistence\Repository\SqlPersonContactRepository($f->sql, $this->cipher),
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository($f->sql),
            $f->profileLedger(),
            $profileAccess,
            $f->transactions,
            $profileAudit ?? $f->audit,
            $f->clock
        );
        $this->contacts = new \Domain\Person\Service\PersonContactService(
            new \Infrastructure\Persistence\Repository\SqlPersonContactRepository($f->sql, $this->cipher),
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository($f->sql),
            $f->profileLedger(),
            $profileAccess,
            $f->transactions,
            $profileAudit ?? $f->audit,
            $addressBooks,
            $f->clock
        );
        $this->emergency = new \Domain\Person\Service\EmergencyContactsService(
            new \Infrastructure\Persistence\Repository\SqlEmergencyContactsRepository($f->sql, $this->cipher),
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository($f->sql),
            $f->profileLedger(),
            $profileAccess,
            $f->transactions,
            $profileAudit ?? $f->audit
        );
        $this->education = new \Domain\Person\Service\EducationBackgroundService(
            new \Infrastructure\Persistence\Repository\SqlEducationBackgroundRepository($f->sql, $this->cipher),
            new \Infrastructure\Persistence\Repository\SqlPersonProfileRepository($f->sql),
            $f->profileLedger(),
            $profileAccess,
            $f->access,
            $f->transactions,
            $f->audit
        );
        $this->service = new CampusService(
            $portalRepository === null ? $this->repository : $portalRepository($this->repository),
            $f->access,
            $f->service,
            $transfers,
            $this->gradebook,
            $f->finance(),
            $this->cipher,
            $f->transactions,
            $f->audit,
            $f->clock,
            $this->contacts,
            $f->registrationBatches(),
            new \Domain\AcademicRecord\Service\CeuRecordService(
                $f->inputVerifier(),
                new \Infrastructure\Persistence\Repository\SqlAcademicCreditRepository($f->sql),
                $f->admissions,
                $f->access,
                $f->transactions,
            ),
            $f->feeClearance(),
            new \Domain\Transcript\Service\TranscriptOwnerHolds(
                $f->transcriptReleaseHolds(),
                new \Infrastructure\Persistence\Repository\SqlTranscriptReleasePolicyRepository($f->sql, $this->cipher),
                $f->admissions,
            ),
        );
        $posts = new SqlPortalRepository($f->sql, $f->clock);
        $this->posts = new PortalService(
            $posts,
            $f->access,
            $f->transactions,
            $f->audit,
            new \Infrastructure\Portal\SymfonyContentMarkup(),
        );
        $this->content = new CampusContentService(
            $posts,
            $this->repository,
            $this->posts,
            $f->access,
            $f->transactions,
            $f->audit,
            $f->clock,
            new \Domain\Shared\Service\ReviewProof($this->cipher, $f->clock),
            new \Infrastructure\Portal\SymfonyContentMarkup(),
            new \Infrastructure\Persistence\Repository\SqlContentAudienceRepository($f->sql),
        );
        $this->gateway = new FixturePaymentGateway();
        $this->checkout = new PortalPaymentService(
            $this->payments,
            $this->repository,
            $f->accounts,
            $f->access,
            $this->gateway,
            $f->transactions,
            $f->audit,
            $f->clock,
            new \Domain\Portal\Service\HostedCheckout(
                $this->payments,
                $this->gateway,
                $this->cipher,
                $f->transactions,
                $f->clock,
                $this->captureLedger()
            ),
            $f->payerLinks(),
            $f->paymentSharing(),
        );
        $this->confirmation = new PaymentConfirmationService(
            $this->gateway,
            $this->payments,
            $f->transactions,
            $f->clock,
        );
    }
}
