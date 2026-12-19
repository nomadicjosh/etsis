<?php

declare(strict_types=1);

namespace Domain\Aid\Finance;

use Domain\Finance\Service\AccountSourceKind;
use Domain\Finance\Service\AccountSourceKinds;

/** Composition entry point that installs Aid's meanings for externally funded account postings. */
final class AidAccountSources
{
    /** @return list<AccountSourceKind> */
    public static function kinds(): array
    {
        return [new InstitutionalAidSource(), new PellCreditSource(), new PellCashSource()];
    }

    public static function install(): void
    {
        AccountSourceKinds::register(...self::kinds());
    }
}
