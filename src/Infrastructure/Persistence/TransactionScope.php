<?php

declare(strict_types=1);

namespace Infrastructure\Persistence;

final class TransactionScope
{
    public bool $rollbackOnly = false;
    /** @var array<string, true> Rows this transaction holds only a shared lock on, keyed by table, column and id. */
    public array $shared = [];
    /** @var array<string, true> Rows this transaction holds an exclusive lock on. */
    public array $exclusive = [];
}
