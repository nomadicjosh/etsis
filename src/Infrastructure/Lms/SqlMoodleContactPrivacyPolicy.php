<?php

declare(strict_types=1);

namespace Infrastructure\Lms;

use Domain\Lms\Service\MoodleContactPrivacyPolicy;
use Domain\Workspace\Repository\InstitutionProfileRepository;
use Infrastructure\Persistence\SqlRecords;

/** A missing institution profile row or column keeps contact details hidden. */
final readonly class SqlMoodleContactPrivacyPolicy implements MoodleContactPrivacyPolicy
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function hideRestrictedContact(): bool
    {
        $row = $this->sql->rows('sis_institution_profile', ['id' => InstitutionProfileRepository::ID], 1)[0] ?? null;
        return !is_array($row) || !array_key_exists('moodle_hide_restricted_contact', $row)
        || (int) $row['moodle_hide_restricted_contact'] !== 0;
    }
}
