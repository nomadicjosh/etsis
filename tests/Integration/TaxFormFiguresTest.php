<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\PaymentMethod;
use Domain\Finance\Service\TaxFormFiguresService;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Person\Service\PersonSsnReader;
use Domain\Person\ValueObject\AddressBook;
use Domain\Person\ValueObject\SocialSecurityNumber;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\InstitutionIdentity;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlAddressBookRepository;
use Infrastructure\Persistence\Repository\SqlPersonSsnRepository;
use Infrastructure\Persistence\Repository\SqlTaxFormFigureRepository;
use Application\Http\Controller\TaxFormFiguresController;
use PHPUnit\Framework\TestCase;
use Qubus\Http\ServerRequest;
use SisFixture;
use Tests\Support\PersonSsnFixture;

final class TaxFormFiguresTest extends TestCase
{
    private PersonSsnFixture $ssn;
    private SisFixture $sis;
    private EntityId $student;
    private EntityId $person;
    private AccountId $account;
    private int $year;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/PersonSsnFixture.php';
        require_once dirname(__DIR__) . '/Support/ServiceBuses.php';
        $this->ssn = new PersonSsnFixture();
        $this->sis = $this->ssn->sis;
        $this->sis->access->staff = true;
        $student = $this->sis->student($this->sis->user());
        $this->student = $student->id;
        $this->person = $student->personId;
        $this->account = $this->sis->finance()->open($this->student, $this->sis->term, 'USD')->aggregateId();
    }

    private function service(?AuditTrail $audit = null): TaxFormFiguresService
    {
        $s = $this->sis;
        return new TaxFormFiguresService(
            new SqlTaxFormFigureRepository($s->sql, $s->dropCipher),
            new SqlAddressBookRepository($s->sql, $s->dropCipher),
            new PersonSsnReader(
                new SqlPersonSsnRepository($s->sql),
                EventStoreFixture::history($s->connection->queryBuilder()),
                $s->dropCipher,
            ),
            new class implements InstitutionIdentity {
                public function name(): ?string
                {
                    return 'Fictional Example College';
                }
            },
            $s->access,
            $audit ?? $s->audit,
            $s->transactions,
            $s->clock,
        );
    }

    private function accountId(): EntityId
    {
        return new EntityId((string) $this->account);
    }

    private function post(EntryType $type, int $minor, ?string $method = null): EntityId
    {
        $operation = EntityId::generate();
        $this->sis->finance()->post(
            $this->account,
            $operation,
            $type,
            new Money($minor, 'USD'),
            $this->sis->accounts->get($this->account)->playhead(),
            'Fictional posting.',
            $method === null ? null : new PaymentDetails(PaymentMethod::from($method), 'FICT-' . $operation->value),
        );
        $row = $this->sis->sql->one('sis_account_entries', ['operation_id' => $operation->value]);
        // The tax year is the institution's calendar year: at 00:00-08:00 UTC on New Year's Day it is still the
        // previous year on the clock this test sets, so the stored UTC year is not the tax year.
        $this->year = (int) new \DateTimeImmutable($row['recorded_at'], new \DateTimeZone('UTC'))
            ->setTimezone(new \DateTimeZone('-08:00'))->format('Y');
        $this->sis->clock->time = new \DateTimeImmutable(sprintf('%04d-12-30T12:00:00-08:00', $this->year));
        return $operation;
    }

    private function recordAddressAndTin(): void
    {
        new SqlAddressBookRepository($this->sis->sql, $this->sis->dropCipher)->save(
            $this->person,
            AddressBook::fromInput([[
                'id' => EntityId::generate()->value, 'purpose' => 'home', 'lines' => "12 Fictional Way\nUnit 3",
                'locality' => 'Exampleton', 'region' => 'OR', 'postal_code' => '97000', 'country_code' => 'US',
                'valid_from' => '2000-01-01', 'valid_until' => null,
            ]], 1, false),
            0,
        );
        $service = $this->ssn->service();
        $number = new SocialSecurityNumber('000001234');
        $review = $service->review($this->person, 0, $number, 'Fictional verified correction.');
        $service->confirm(
            $this->person,
            new EntityId($review['operation_id']),
            $review['version'],
            $number,
            $review['reason'],
            $review['review_token'],
        );
    }

    private function filer(): void
    {
        $this->service()->saveFiler(0, [
            'ein' => '00-0000001', 'contact_phone' => '555-0100', 'address_line1' => '1 College Road',
            'address_line2' => '', 'city' => 'Exampleton', 'region' => 'OR', 'postal_code' => '97000',
            'country_code' => 'US', 'half_time_bands' => '', 'graduate_levels' => '',
        ]);
    }

    private function item(array $page): array
    {
        $items = array_values(array_filter(
            $page['items'],
            fn(array $item): bool => $item['student_id'] === $this->student->value,
        ));
        self::assertCount(1, $items);
        return $items[0];
    }

    public function testAManualChargeCountsOnlyOnceStaffClassifyItAndEveryDecisionStaysRecorded(): void
    {
        $charge = $this->post(EntryType::Charge, 120000);
        $this->post(EntryType::Payment, 50000, 'card');
        $this->post(EntryType::Payment, 30000, 'scholarship');
        $service = $this->service();
        $before = $this->item($service->page($this->year));
        self::assertSame(0, $before['box1_minor'], 'An unclassified manual charge is not qualified tuition.');
        self::assertSame(30000, $before['box5_minor']);
        self::assertSame('form', $before['status']);
        self::assertTrue($before['address_missing']);

        $service->classify($this->accountId(), $charge, 1, true, 'Required laboratory fee.');
        self::assertSame(80000, $this->item($service->page($this->year))['box1_minor']);
        try {
            $service->classify($this->accountId(), $charge, 1, false, 'A stale form.');
            self::fail('A stale classification must be refused.');
        } catch (ConcurrentModificationException) {
        }
        $service->classify($this->accountId(), $charge, 2, false, 'Recorded in error; this was a parking fine.');
        self::assertSame(0, $this->item($service->page($this->year))['box1_minor']);
        $decisions = $this->sis->sql->rows('sis_tax_charge_classifications', ['operation_id' => $charge->value]);
        self::assertCount(2, $decisions);
        foreach ($decisions as $decision) {
            self::assertStringNotContainsString('parking', $decision['sealed_reason']);
        }

        $payment = $this->post(EntryType::Payment, 1000, 'cash');
        $this->expectException(ValidationException::class);
        $service->classify($this->accountId(), $payment, 1, true, 'Only charges can be classified.');
    }

    public function testTheCopyTruncatesTheTinWhichOnlyTheReasonedExportCarriesWhole(): void
    {
        $charge = $this->post(EntryType::Charge, 90000);
        $this->post(EntryType::Payment, 90000, 'card');
        $service = $this->service();
        $service->classify($this->accountId(), $charge, 1, true, 'Tuition entered by hand.');
        $this->recordAddressAndTin();

        try {
            $service->copy($this->year, $this->student);
            self::fail('A copy needs the filer details.');
        } catch (ValidationException) {
        }
        $this->filer();
        self::assertSame('**-***0001', $service->filer()['details']['ein_masked']);
        self::assertStringNotContainsString('000000001', json_encode($service->filer(), JSON_THROW_ON_ERROR));

        $copy = $service->copy($this->year, $this->student);
        self::assertSame('***-**-1234', $copy['student']['tin_masked']);
        self::assertSame('00-0000001', $copy['filer']['ein_formatted']);
        self::assertSame(90000, $copy['boxes']['box1_minor']);
        self::assertSame('Exampleton', $copy['student']['address']['city']);
        foreach (
            [$copy, $service->page($this->year), $service->student($this->year, $this->student)] as $response
        ) {
            self::assertStringNotContainsString('000001234', json_encode($response, JSON_THROW_ON_ERROR));
        }

        try {
            $service->export($this->year, 'Filer upload 123-45-6789');
            self::fail('A reason with a nine-digit number is refused.');
        } catch (ValidationException) {
        }
        $this->sis->access->staff = false;
        $this->sis->access->grants = TaxFormFiguresService::READ;
        try {
            $service->export($this->year, 'Annual filing.');
            self::fail('The export needs the separate TIN duty.');
        } catch (AccessDeniedException) {
        }
        self::assertSame([], $this->sis->sql->rows('sis_tax_form_exports'));
        $this->sis->access->grants[] = TaxFormFiguresService::TIN;
        $export = $service->export($this->year, 'Annual filing for the tax vendor.');
        self::assertSame(1, $export['forms']);
        $row = array_combine(TaxFormFiguresService::EXPORT_COLUMNS, $export['rows'][1]);
        self::assertSame('000001234', $row['student_tin']);
        self::assertSame('000000001', $row['filer_ein']);
        self::assertSame('900.00', $row['box1']);
        self::assertSame('12 Fictional Way, Unit 3', $row['student_address']);
        self::assertSame('no', $row['address_missing']);
        $buses = new \ServiceBuses($service);
        $controller = new TaxFormFiguresController($buses->commands(), $buses->queries());
        try {
            $controller->export(new ServerRequest([], [], '/fixture/', 'POST')->withParsedBody([
                'year' => (string) $this->year, 'reason' => 'Annual filing.', 'confirmed' => false,
            ]));
            self::fail('The download needs a confirmation.');
        } catch (ValidationException) {
        }
        $response = $controller->export(new ServerRequest([], [], '/fixture/', 'POST')->withParsedBody([
            'year' => (string) $this->year, 'reason' => 'Annual filing for the tax vendor.', 'confirmed' => true,
        ]));
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertStringStartsWith('text/csv', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('"000001234"', (string) $response->getBody());
        $json = $controller->student(
            new ServerRequest([], [], '/fixture/', 'GET')->withQueryParams(['year' => (string) $this->year]),
            $this->student->value,
        );
        self::assertSame('private, no-store', $json->getHeaderLine('Cache-Control'));
        self::assertStringNotContainsString('000001234', (string) $json->getBody());
        self::assertSame('"\'=1+1"', TaxFormFiguresController::cell('=1+1'));
        $saved = $this->sis->sql->rows('sis_tax_form_exports');
        self::assertCount(2, $saved);
        self::assertSame(1, (int) $saved[0]['form_count']);
        self::assertStringNotContainsString('vendor', $saved[0]['sealed_reason']);
    }

    public function testStaffCannotWorkOnTheirOwnFormAndAnExceptionRemovesTheStudentFromTheExport(): void
    {
        $charge = $this->post(EntryType::Charge, 40000);
        $this->post(EntryType::Payment, 40000, 'card');
        $service = $this->service();
        $service->classify($this->accountId(), $charge, 1, true, 'Tuition entered by hand.');
        $this->filer();
        $service->adjust($this->student, $this->year, 1, null, true, true, 'Registrar confirmed half-time graduate.');
        $item = $this->item($service->page($this->year));
        self::assertTrue($item['box8']);
        self::assertTrue($item['box9']);
        self::assertSame('staff', $item['box8_source']);
        $service->adjust($this->student, $this->year, 2, 'nonresident_alien', null, null, 'Form W-8 on file.');
        $item = $this->item($service->page($this->year));
        self::assertSame('excluded', $item['status']);
        self::assertFalse($item['box8'], 'Clearing the answer returns to the records.');
        self::assertSame(0, $service->export($this->year, 'Annual filing.')['forms']);
        try {
            $service->adjust($this->student, $this->year, 3, 'invented', null, null, 'Not an IRS exception.');
            self::fail('Only IRS exceptions are accepted.');
        } catch (ValidationException) {
        }

        $owner = new EntityId($this->sis->sql->one('sis_persons', ['id' => $this->person->value])['owner_user_id']);
        $this->sis->access->actor = $owner;
        self::assertTrue($this->item($service->page($this->year))['own']);
        foreach (
            [
                fn() => $service->student($this->year, $this->student),
                fn() => $service->copy($this->year, $this->student),
                fn() => $service->classify($this->accountId(), $charge, 2, false, 'My own charge.'),
                fn() => $service->adjust($this->student, $this->year, 3, null, null, null, 'My own form.'),
            ] as $operation
        ) {
            try {
                $operation();
                self::fail('Staff never work on their own form.');
            } catch (AccessDeniedException) {
            }
        }
        $this->sis->access->staff = false;
        $this->sis->access->grants = ['sis:student:read', 'sis:finance:read'];
        $this->expectException(AccessDeniedException::class);
        $service->page($this->year);
    }
}
