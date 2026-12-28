<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptDocumentRenderer;
use Domain\Transcript\Service\TranscriptUpdatesService;
use Domain\Transcript\ValueObject\MailingAddress;
use Infrastructure\Identity\RandomInstitutionalIdGenerator;
use Infrastructure\Persistence\Repository\SqlPersonAccountRepository;
use Infrastructure\Persistence\Repository\SqlTranscriptUpdatesRepository;
use PHPUnit\Framework\TestCase;
use TranscriptFixture;

/** Official transcripts are printed and either picked up sealed or mailed; electronic delivery is not offered. */
final class TranscriptMailDeliveryTest extends TestCase
{
    private const array ADDRESS = [
        'name' => 'Fictional Admissions Reader',
        'organization' => 'Office of Admissions, Example Graduate College',
        'line1' => '100 Fictional Way',
        'line2' => 'Suite 5',
        'city' => 'Exampleton',
        'region' => 'Example Province',
        'postal_code' => 'EX1 2MP',
        'country' => 'Fictionland',
    ];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/TranscriptFixture.php';
    }

    private static function address(array $changes = []): string
    {
        return json_encode($changes + self::ADDRESS, JSON_THROW_ON_ERROR);
    }

    private function renderer(): TranscriptDocumentRenderer
    {
        $renderer = $this->createStub(TranscriptDocumentRenderer::class);
        $renderer->method('html')->willReturn('<p>Fictional protected transcript</p>');
        $renderer->method('pdf')->willReturn('%PDF-1.4 Fictional protected transcript');
        return $renderer;
    }

    private function updates(TranscriptFixture $t): TranscriptUpdatesService
    {
        $f = $t->sis;
        return new TranscriptUpdatesService(
            new SqlTranscriptUpdatesRepository($f->sql),
            $t->repository,
            new SqlPersonAccountRepository($f->sql, $f->admissions, new RandomInstitutionalIdGenerator()),
            $f->access,
            $f->transactions,
            $f->audit,
            $f->clock,
            $f->admissions,
            new \Domain\Transcript\Service\TranscriptArtifactReader($t->campus->cipher),
            $f->feeClearance(),
            new \Domain\Transcript\Service\TranscriptOwnerHolds(
                $f->transcriptReleaseHolds(),
                new \Infrastructure\Persistence\Repository\SqlTranscriptReleasePolicyRepository(
                    $f->sql,
                    $t->campus->cipher,
                ),
                $f->admissions,
            ),
            $t->campus->cipher,
        );
    }

    /** @return array{0: EntityId, 1: array<string, mixed>} The document and its delivery receipt. */
    private function prepareAndRecord(TranscriptFixture $t, EntityId $request, string $evidence): array
    {
        $service = $t->service($this->renderer());
        $review = $service->review($request);
        $document = new EntityId($review['operation_id']);
        $service->prepare($request, $document, $review['revision'], true, $review['review_token']);
        $on = $t->sis->clock->now()->modify('-1 minute');
        $delivery = $service->reviewDelivery($request, $document, 1, $on, $evidence);
        $receipt = $service->deliver(
            $request,
            $document,
            new EntityId($delivery['operation_id']),
            1,
            $on,
            $evidence,
            $delivery['review_token'],
        );
        return [$document, $receipt];
    }

    public function testAMailRequestIsSealedPreparedMailedAndShownToItsOwnerWithoutTheStreet(): void
    {
        $t = new TranscriptFixture();
        $f = $t->sis;
        // Spacing differences are normalized, so the same address always seals and matches the same way.
        $entered = self::address(['name' => '  Fictional   Admissions Reader ']);
        $request = $t->request('mail', $entered);
        $row = $f->sql->one('sis_transcript_requests', ['id' => $request->value]);
        self::assertSame('mail', $row['delivery']);
        foreach (self::ADDRESS as $value) {
            self::assertStringNotContainsString($value, $row['encrypted_recipient']);
        }
        self::assertSame(MailingAddress::fromJson(self::address())->toJson(), $t->campus->cipher->open(
            $row['encrypted_recipient'],
        ));
        // Staff see the whole address to print the envelope.
        $staffView = $t->campus->service->transcriptRequest($request);
        self::assertSame(self::ADDRESS, $staffView['mailing_address']);
        self::assertSame('', $staffView['recipient']);
        [, $receipt] = $this->prepareAndRecord($t, $request, 'Fictional first-class postage receipt');
        $owner = new EntityId($row['owner_user_id']);
        $f->access->actor = $owner;
        $f->access->staff = false;
        $student = new EntityId($row['student_id']);
        self::assertSame(
            ['request_id' => $request->value, 'student_id' => $student->value, 'delivery' => 'mail'],
            $t->campus->service->transcriptReceipt($request, $student, 'mail', self::address()),
        );
        self::assertNull($t->campus->service->transcriptReceipt(
            $request,
            $student,
            'mail',
            self::address(['line1' => '200 Other Fictional Road']),
        ));
        $status = $this->updates($t)->ownerRequestStatus($request);
        self::assertSame('fulfilled', $status['status']);
        self::assertSame('mail', $status['delivery']);
        self::assertSame($receipt['delivered_at'], $status['delivered_at']);
        self::assertSame([
            'name' => self::ADDRESS['name'],
            'organization' => self::ADDRESS['organization'],
            'city' => self::ADDRESS['city'],
            'country' => self::ADDRESS['country'],
        ], $status['mailed_to']);
        self::assertStringNotContainsString(self::ADDRESS['line1'], json_encode($status, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString(self::ADDRESS['postal_code'], json_encode($status, JSON_THROW_ON_ERROR));
        // The owner's request list never carries the address.
        self::assertStringNotContainsString(
            self::ADDRESS['city'],
            json_encode($t->campus->service->ownerTranscripts(), JSON_THROW_ON_ERROR),
        );
    }

    public function testPickupKeepsNoRecipientAndNoMailingDetails(): void
    {
        $t = new TranscriptFixture();
        $request = $t->request();
        $row = $t->sis->sql->one('sis_transcript_requests', ['id' => $request->value]);
        self::assertSame('pickup', $row['delivery']);
        self::assertSame('', $t->campus->cipher->open($row['encrypted_recipient']));
        self::assertArrayNotHasKey('mailing_address', $t->campus->service->transcriptRequest($request));
        $this->prepareAndRecord($t, $request, 'Fictional sealed envelope handed to the student');
        $t->sis->access->actor = new EntityId($row['owner_user_id']);
        $t->sis->access->staff = false;
        $status = $this->updates($t)->ownerRequestStatus($request);
        self::assertSame('fulfilled', $status['status']);
        self::assertArrayNotHasKey('mailed_to', $status);
    }

    public function testElectronicIsRefusedForNewRequestsWithoutSavingAnything(): void
    {
        $t = new TranscriptFixture();
        $existing = $t->request();
        $row = $t->sis->sql->one('sis_transcript_requests', ['id' => $existing->value]);
        $t->sis->access->actor = new EntityId($row['owner_user_id']);
        $t->sis->access->staff = false;
        $before = $t->sis->sql->rows('sis_transcript_requests');
        foreach (['electronic', 'email', ''] as $delivery) {
            try {
                $t->campus->service->requestTranscript(
                    EntityId::generate(),
                    new EntityId($row['student_id']),
                    $delivery,
                    'fictional.records@example.invalid',
                );
                self::fail('A transcript request was accepted for ' . $delivery . ' delivery.');
            } catch (ValidationException $error) {
                self::assertSame('delivery', $error->errors[0]['field']);
            }
        }
        self::assertSame($before, $t->sis->sql->rows('sis_transcript_requests'));
    }

    public function testAnEarlierElectronicRequestStaysReadableAndStaffCanStillCompleteIt(): void
    {
        $t = new TranscriptFixture();
        $f = $t->sis;
        $request = $t->request();
        // An electronic request saved before electronic delivery was withdrawn.
        $f->sql->update('sis_transcript_requests', [
            'delivery' => 'electronic',
            'encrypted_recipient' => $t->campus->cipher->seal('fictional.records@example.invalid'),
        ], ['id' => $request->value]);
        $row = $f->sql->one('sis_transcript_requests', ['id' => $request->value]);
        $view = $t->campus->service->transcriptRequest($request);
        self::assertSame('electronic', $view['delivery']);
        self::assertSame('fictional.records@example.invalid', $view['recipient']);
        $this->prepareAndRecord($t, $request, 'Fictional record of the earlier electronic send');
        $f->access->actor = new EntityId($row['owner_user_id']);
        $f->access->staff = false;
        $status = $this->updates($t)->ownerRequestStatus($request);
        self::assertSame('fulfilled', $status['status']);
        self::assertSame('electronic', $status['delivery']);
        self::assertSame(
            ['request_id' => $request->value, 'student_id' => $row['student_id'], 'delivery' => 'electronic'],
            $t->campus->service->transcriptReceipt(
                $request,
                new EntityId($row['student_id']),
                'electronic',
                'fictional.records@example.invalid',
            ),
        );
    }

    public function testAMailRequestNeedsAValidInternationalAddress(): void
    {
        $t = new TranscriptFixture();
        $existing = $t->request();
        $row = $t->sis->sql->one('sis_transcript_requests', ['id' => $existing->value]);
        $t->sis->access->actor = new EntityId($row['owner_user_id']);
        $t->sis->access->staff = false;
        $student = new EntityId($row['student_id']);
        $before = $t->sis->sql->rows('sis_transcript_requests');
        $cases = [
            'missing name' => [self::address(['name' => '   ']), 'address_name'],
            'missing street' => [self::address(['line1' => '']), 'address_line1'],
            'missing city' => [self::address(['city' => '']), 'address_city'],
            'missing country' => [self::address(['country' => '']), 'address_country'],
            'long name' => [self::address(['name' => str_repeat('n', 121)]), 'address_name'],
            'long postal code' => [self::address(['postal_code' => str_repeat('1', 21)]), 'address_postal_code'],
            'postal punctuation' => [self::address(['postal_code' => '12<34']), 'address_postal_code'],
            'control character' => [self::address(['line2' => "Suite\u{0007}5"]), 'address_line2'],
            'not text' => [self::address(['city' => 12]), 'address_city'],
            'nested value' => [self::address(['city' => ['Exampleton']]), 'recipient'],
            'extra field' => [self::address(['email' => 'fictional@example.invalid']), 'recipient'],
            'not an object' => ['"100 Fictional Way"', 'recipient'],
            'not JSON' => ['100 Fictional Way, Exampleton', 'recipient'],
        ];
        foreach ($cases as $case => [$recipient, $field]) {
            try {
                $t->campus->service->requestTranscript(EntityId::generate(), $student, 'mail', $recipient);
                self::fail('A mail request was accepted with ' . $case . '.');
            } catch (ValidationException $error) {
                self::assertContains($field, array_column($error->errors, 'field'), $case);
            }
        }
        self::assertSame($before, $t->sis->sql->rows('sis_transcript_requests'));
        // Many countries have no region or postal code; only name, street, city and country are required.
        $minimal = json_encode([
            'name' => 'Fictional Registrar',
            'line1' => '1 Fictional Road',
            'city' => 'Sampleville',
            'country' => 'Fictionland',
        ], JSON_THROW_ON_ERROR);
        $id = EntityId::generate();
        $t->campus->service->requestTranscript($id, $student, 'mail', $minimal);
        self::assertSame([
            'name' => 'Fictional Registrar',
            'organization' => '',
            'line1' => '1 Fictional Road',
            'line2' => '',
            'city' => 'Sampleville',
            'region' => '',
            'postal_code' => '',
            'country' => 'Fictionland',
        ], $t->campus->service->transcriptRequest($id)['mailing_address']);
    }
}
