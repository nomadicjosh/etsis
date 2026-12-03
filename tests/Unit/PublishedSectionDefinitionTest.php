<?php

declare(strict_types=1);

namespace Tests\Unit;

use Domain\Registration\ValueObject\ContactHours;
use Domain\Registration\ValueObject\PublishedSectionDefinition;
use Domain\Registration\ValueObject\SectionDefinitionV1;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;

final class PublishedSectionDefinitionTest extends TestCase
{
    private function facts(): array
    {
        return [
            'course_id' => '00000000000000000000000001',
            'course_version_id' => '00000000000000000000000002',
            'term_id' => '00000000000000000000000003',
            'term_code' => 'FICT/FA', 'term_starts_on' => '2027-08-01', 'term_ends_on' => '2027-12-20',
            'code' => 'FICT.101.A', 'capacity' => 20, 'faculty_user_id' => null, 'faculty_person_id' => null,
            'delivery_mode' => 'online', 'fee_minor' => 0, 'currency' => 'USD',
            'instruction_starts_on' => '2027-08-01', 'instruction_ends_on' => '2027-12-20',
            'contact_hours' => [
                'weekly_instruction_minutes' => 150, 'unit_minutes' => 50, 'rounding' => 'nearest',
                'weekly_contact_milli' => 3000, 'policy_publication_id' => null, 'policy_version' => 0,
            ],
        ];
    }

    private function definition(array $facts): PublishedSectionDefinition
    {
        return new PublishedSectionDefinition(
            new EntityId('00000000000000000000000004'),
            new EntityId('00000000000000000000000005'),
            1,
            new SectionDefinitionV1($facts),
        );
    }

    public function testNestedMapOrderDoesNotChangeTheCurrentFingerprintOrContactComparison(): void
    {
        $facts = $this->facts();
        $reordered = array_reverse($facts, true);
        $reordered['contact_hours'] = array_reverse($reordered['contact_hours'], true);
        self::assertSame($this->definition($facts)->fingerprint(), $this->definition($reordered)->fingerprint());
        self::assertTrue(ContactHours::same($facts['contact_hours'], $reordered['contact_hours']));
        $reordered['contact_hours']['unit_minutes'] = '50';
        self::assertFalse(ContactHours::same($facts['contact_hours'], $reordered['contact_hours']));
    }

    public function testAbsenceNullAndARecordedContactCalculationRemainDifferentFacts(): void
    {
        $recorded = $this->facts();
        $unknown = $recorded;
        $unknown['contact_hours'] = null;
        $absent = $recorded;
        unset($absent['contact_hours']);
        self::assertNotSame($this->definition($recorded)->fingerprint(), $this->definition($unknown)->fingerprint());
        self::assertNotSame($this->definition($unknown)->fingerprint(), $this->definition($absent)->fingerprint());
        self::assertFalse(ContactHours::same(null, $recorded['contact_hours']));
        self::assertTrue(ContactHours::same(null, null));
    }

    public function testTheFingerprintBindsPolicyIdentityAndRequiresTheDeclaredProgramOrder(): void
    {
        $facts = $this->facts();
        $changed = $facts;
        $changed['contact_hours']['policy_publication_id'] = '00000000000000000000000006';
        $changed['contact_hours']['policy_version'] = 1;
        self::assertNotSame($this->definition($facts)->fingerprint(), $this->definition($changed)->fingerprint());
        $facts['eligible_program_ids'] = ['00000000000000000000000007', '00000000000000000000000008'];
        $changed = $facts;
        $changed['eligible_program_ids'] = array_reverse($changed['eligible_program_ids']);
        $this->expectException(\InvalidArgumentException::class);
        $this->definition($changed);
    }
}
