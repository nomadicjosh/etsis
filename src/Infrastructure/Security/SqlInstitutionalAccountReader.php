<?php

declare(strict_types=1);

namespace Infrastructure\Security;

use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\InstitutionalAccountReader;
use Domain\User\Repository\LoginAccountStateReader;
use Domain\User\ValueObject\InstitutionalAccount;
use Infrastructure\Persistence\SqlRecords;

/** Bounded read only; the sign-in coordinator must lock/recheck sources before accepting a session. */
final readonly class SqlInstitutionalAccountReader implements InstitutionalAccountReader
{
    public function __construct(private SqlRecords $sql, private LoginAccountStateReader $credentials)
    {
    }

    public function current(EntityId $user): ?InstitutionalAccount
    {
        $q = $this->sql->quote(...);
        $accounts = $this->sql->fetch('SELECT ' . $q('email') . ', ' . $q('sign_in_enabled')
            . ' FROM ' . $q('users') . ' WHERE ' . $q('user_id') . ' = ?', [$user->value], 1);
        $people = $this->sql->rows('sis_persons', ['owner_user_id' => $user->value], 2);
        if ($accounts === [] || count($people) !== 1) {
            return null;
        }
        $account = $accounts[0];
        $enabled = (int) $account['sign_in_enabled'] === 1;
        $credentials = $this->credentials->current($user);
        if ($enabled && $credentials === null) {
            return null;
        }
        $roles = $this->sql->fetch(
            'SELECT a.' . $q('id') . ' AS ' . $q('assignment_id')
            . ', r.' . $q('id') . ' AS ' . $q('role_id') . ', r.' . $q('name') . ' AS ' . $q('role_name')
            . ' FROM ' . $q('sis_access_user_roles') . ' a INNER JOIN ' . $q('sis_access_roles') . ' r ON r.'
            . $q('id') . ' = a.' . $q('role_id') . ' WHERE a.' . $q('user_id') . ' = ? ORDER BY a.' . $q('id'),
            [$user->value],
            101
        );
        if (count($roles) > 100) {
            throw new HistoryReadLimitException();
        }
        $person = new EntityId($people[0]['id']);
        $students = $this->sql->fetch('SELECT ' . $q('id') . ', ' . $q('active') . ' FROM ' . $q('sis_students')
            . ' WHERE ' . $q('person_id') . ' = ? ORDER BY ' . $q('id'), [$person->value], 1);
        $email = strtolower(trim($account['email']));
        $reference = hash('sha256', json_encode([$user->value, $person->value, $email, $enabled,
            $roles, $students, $credentials?->revision], JSON_THROW_ON_ERROR));
        return new InstitutionalAccount(
            $user,
            $person,
            $email,
            $enabled,
            array_column($roles, 'role_name'),
            $students !== [],
            $reference
        );
    }
}
