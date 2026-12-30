<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// Tests compose the domain without the service providers; install the same externally funded posting kinds.
\Domain\Aid\Finance\AidAccountSources::install();
\Domain\ServiceFee\Finance\ServiceFeeAccountSources::install();
\Domain\Finance\Service\AccountSourceKinds::register(new \Domain\Finance\Service\BalanceForwardSource());
