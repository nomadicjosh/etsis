<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Finance;

use Domain\Finance\Service\AccountSourceKind;
use Domain\Finance\Service\AccountSourceKinds;

/** Composition entry point that installs the service-fee meaning of account credit postings. */
final class ServiceFeeAccountSources
{
    /** @return list<AccountSourceKind> */
    public static function kinds(): array
    {
        return [new FeeCreditSource()];
    }

    public static function install(): void
    {
        AccountSourceKinds::register(...self::kinds());
    }
}
