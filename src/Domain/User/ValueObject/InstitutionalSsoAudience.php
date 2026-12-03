<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

/** Current SIS roles/capabilities, supplied by the account boundary; never ID-token role claims. */
final readonly class InstitutionalSsoAudience
{
    public function __construct(
        public bool $studentsEnabled = false,
        public array $staffRoles = ['super', 'admin', 'staff', 'faculty'],
    ) {
        if (
            !self::roles($staffRoles) || $staffRoles === []
            || array_intersect($staffRoles, ['student', 'parent', 'user']) !== []
        ) {
            throw new \InvalidArgumentException('Choose a bounded explicit staff audience.');
        }
    }

    public function permits(array $currentRoles, bool $hasOwnStudentRecord, bool $signInEnabled): bool
    {
        if (!$signInEnabled || !self::roles($currentRoles)) {
            return false;
        }
        return array_intersect($currentRoles, $this->staffRoles) !== []
        || ($this->studentsEnabled && $hasOwnStudentRecord);
    }

    private static function roles(array $roles): bool
    {
        if (!array_is_list($roles) || count($roles) > 100) {
            return false;
        }
        foreach ($roles as $role) {
            if (
                !is_string($role) || trim($role) !== $role || $role === '' || strlen($role) > 191
                || preg_match('/[\x00-\x1f\x7f]/', $role)
            ) {
                return false;
            }
        }
        return true;
    }
}
