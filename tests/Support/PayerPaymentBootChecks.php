<?php

declare(strict_types=1);

use Domain\Shared\ValueObject\EntityId;
use Application\Http\Controller\PayerPaymentController;

$config = \Qubus\Config\Collection::factory([]);
$config->setConfigKey("app", [
    "crypto_key" => str_repeat("fictional-payer-key-", 4),
]);
$throttle = new \Application\Http\Middleware\PayerThrottleMiddleware(
    $config,
    new \Qubus\Cache\InMemoryCache(),
    new class implements \Application\Http\Security\RegistrationCounterLock {
        public function run(string $identifier, callable $increment): void
        {
            $increment();
        }
    },
);
$app->delegate("payer.throttle", static fn() => $throttle);
$app->delegate(
    \Application\Http\Middleware\PayerThrottleMiddleware::class,
    static fn() => $throttle,
);
$app->delegate(
    \Domain\Payments\Service\GatewayPolicy::class,
    static fn() => $payerFixture->policy,
);
$app->delegate(
    \Domain\Portal\Service\PaymentGateway::class,
    static fn() => $payerFixture->gateway,
);
$decode = static function (\Psr\Http\Message\ResponseInterface $r): array {
    if (
        $r->getStatusCode() !== 200 ||
        !str_contains($r->getHeaderLine("Cache-Control"), "no-store") ||
        $r->hasHeader("phpdebugbar-id")
    ) {
        throw new RuntimeException(
            "Payer HTTP boundary failed: " .
                $r->getStatusCode() .
                " " .
                (string) $r->getBody(),
        );
    }
    return json_decode(
        (string) $r->getBody(),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
};
[$account] = $payerFixture->charged();
$sis->sql->update(
    "users",
    ["email" => "student@example.invalid"],
    ["user_id" => $sis->access->actor->value],
);
$read = static fn(string $path) => $app->router->match(
    $get->withUri(
        new \Laminas\Diactoros\Uri("https://campus.example.invalid" . $path),
    ),
);
$path = "/portal/api/accounts/" . $account->value . "/payer-link/";
$r = $decode(
    $teachingPost($path . "review/", [
        "version" => 0,
        "action" => "regenerate",
        "consent" => true,
    ]),
);
$decode(
    $teachingPost("/portal/api/payer-link/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
$link = $decode($read($path));
$token = parse_url($link["url"], PHP_URL_FRAGMENT);
$response = $teachingPost("/payer/api/session/", ["token" => $token]);
$decode($response);
if (
    !str_contains(
        $response->getHeaderLine("Set-Cookie"),
        "Secure; HttpOnly; SameSite=Lax",
    ) ||
    !str_contains($response->getHeaderLine("Set-Cookie"), "Path=/payer/")
) {
    throw new RuntimeException("Payer sessions lost their cookie boundary.");
}
preg_match("/^[^=]+=([^;]+)/", $response->getHeaderLine("Set-Cookie"), $match);
$cookie = rawurldecode($match[1]);
$publicGet = $get->withCookieParams([
    PayerPaymentController::COOKIE => $cookie,
]);
$publicPost = static function (
    string $path,
    array $data,
    bool $csrf = true,
) use (
    $app,
    $publicGet
): \Psr\Http\Message\ResponseInterface {
    $request = $publicGet
        ->withMethod("POST")
        ->withUri(
            new \Laminas\Diactoros\Uri(
                "https://campus.example.invalid" . $path,
            ),
        )
        ->withHeader("Content-Type", "application/x-www-form-urlencoded")
        ->withBody(new \Laminas\Diactoros\Stream("php://temp", "w+"));
    $request
        ->getBody()
        ->write(
            http_build_query([
                "_workspace_json" => json_encode($data, JSON_THROW_ON_ERROR),
            ]),
        );
    $request->getBody()->rewind();
    return $app->router->match(
        $csrf
            ? $request->withHeader("X-CSRF-Token", "fictionalcsrftoken")
            : $request,
    );
};
$checkout = [
    "amount_minor" => 1000,
    "email_student" => true,
    "email_payer" => true,
    "payer_email" => "payer@example.invalid",
];
$bank = $payerFixture->save('connection', array_replace($payerFixture->input, [
    'name' => 'Fictional shared-payer bank', 'collection' => 'ach',
]));
$payerFixture->save('route', ['purpose' => 'account', 'currency' => 'USD', 'version' => 1,
    'connection_id' => $payerFixture->connection->value, 'alternate_connection_id' => $bank['id']]);
$offered = $decode($app->router->match($publicGet->withUri(new \Laminas\Diactoros\Uri(
    'https://campus.example.invalid/payer/api/state/'
))));
if (
    $offered['methods'] !== ['card', 'ach']
    || $publicPost('/payer/api/checkout/', $checkout)->getStatusCode() !== 422
) {
    throw new RuntimeException('Public payer methods were incomplete or silently chosen.');
}
$checkout['collection'] = 'card';
if (
    $publicPost("/payer/api/checkout/", $checkout, false)->getStatusCode() !==
    403
) {
    throw new RuntimeException("Anonymous payment lost CSRF.");
}
$sis->access->actor = $sis->user();
if ($read($path)->getStatusCode() !== 403) {
    throw new RuntimeException("Staff bypassed actual link ownership.");
}
$original = $decode($publicPost("/payer/api/checkout/", $checkout));
if ($decode($publicPost("/payer/api/checkout/", ["resume" => true])) !== $original) {
    throw new RuntimeException("An original checkout could not resume privately.");
}
$state = $decode(
    $app->router->match(
        $publicGet->withUri(
            new \Laminas\Diactoros\Uri(
                "https://campus.example.invalid/payer/api/state/",
            ),
        ),
    ),
);
if (
    $state["payment"]["state"] !== "open" ||
    isset($state["student_id"]) ||
    isset($state["owner_user_id"]) ||
    str_contains(json_encode($state), "payer@example.invalid")
) {
    throw new RuntimeException(
        "Public checkout exposed private account or receipt data.",
    );
}
$payerFixture->campus->worker($payerFixture->gateway)->run();
$state = $decode(
    $app->router->match(
        $publicGet->withUri(
            new \Laminas\Diactoros\Uri(
                "https://campus.example.invalid/payer/api/state/",
            ),
        ),
    ),
);
if (
    $state["payment"]["state"] !== "paid" ||
    count($state["receipts"]) !== 1 ||
    $state["receipts"][0]["role"] !== "payer"
) {
    throw new RuntimeException(
        "Payer status lost its own verified payment or receipt choice.",
    );
}
$sis->access->actor = $originalSubmissionActor;
$ownerCheckout = $decode($teachingPost("/portal/api/payments/checkout/", [
    "account_id" => $account->value,
    "payment_id" => EntityId::generate()->value,
    "amount_minor" => 1234,
    'collection' => 'ach',
]));
$pending = $decode($app->router->match(
    $get->withUri(new \Laminas\Diactoros\Uri(
        "https://campus.example.invalid/portal/api/payments/status/"
    ))->withQueryParams(["account_id" => $account->value])
));
if (
    ($pending["pending"]["amount_minor"] ?? null) !== 1234
    || ($pending['pending']['collection'] ?? null) !== 'ach'
    || $decode($teachingPost("/portal/api/payments/checkout/", [
        "account_id" => $account->value, "resume" => true,
    ])) !== $ownerCheckout
) {
    throw new RuntimeException("Owner checkout recovery changed its original intent.");
}
$job = $sis->sql->rows("sis_payment_receipts")[0];
$sis->paymentSharing()->records->saveReceipt(
    new EntityId($job["id"]),
    ["status" => "uncertain"],
    (int) $job["version"],
);
$r = $decode(
    $teachingPost("/sis/payment-receipts/" . $job["id"] . "/review/", [
        "version" => 1,
        "reason" => "Fictional reviewed email resend.",
    ]),
);
$decode(
    $teachingPost("/sis/payment-receipts/confirm/", [
        "review_token" => $r["review_token"],
    ]),
);
$sis->access->staff = false;
$sis->access->grants = ["sis:finance:read"];
if (
    $teachingPost("/sis/payment-receipts/confirm/", [
        "review_token" => $r["review_token"],
    ])->getStatusCode() !== 403
) {
    throw new RuntimeException("Lost duties still permitted receipt resend.");
}

$paymentKey = ['id' => $job['payment_id']];
$checkoutRow = $sis->sql->one('sis_payment_checkouts', $paymentKey);
$sis->sql->execute('DELETE FROM sis_payment_checkouts WHERE id = ?', [$job['payment_id']]);
$command = 'sis:projections:fee-payment';
$console = $kernel->all()[$command]->getApplication();
$autoExit = $console->isAutoExitEnabled();
$console->setAutoExit(false);
$mode = \Application\Provider\MaintenanceServiceProvider::mode($app);
$recover = static function (array $flags, int $exit, string $status) use ($kernel, $command): void {
    $output = new \Symfony\Component\Console\Output\BufferedOutput();
    $input = new \Symfony\Component\Console\Input\ArrayInput($flags + ['command' => $command, '--json' => true]);
    if (
        $kernel->handle($input, $output) !== $exit ||
        json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
    ) {
        throw new RuntimeException('Fee and payment recovery returned an unexpected status.');
    }
};
try {
    $scope = ['--checkout' => $job['payment_id']];
    $recover($scope + ['--fee' => $job['payment_id']], 2, 'invalid_input');
    $recover($scope, 3, 'needs_reconciliation');
    $recover($scope + ['--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $recover($scope + ['--apply' => true], 0, 'applied');
    $recover($scope, 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
$paymentRow = $sis->sql->one('sis_portal_payments', $paymentKey);
$sis->sql->execute('DELETE FROM sis_portal_payments WHERE id = ?', [$job['payment_id']]);
$command = 'sis:recovery:finance-record';
$console->setAutoExit(false);
try {
    $run = static function (array $flags, int $exit, string $status) use ($kernel, $command): void {
        $output = new \Symfony\Component\Console\Output\BufferedOutput();
        $input = new \Symfony\Component\Console\Input\ArrayInput($flags + ['command' => $command, '--json' => true]);
        if (
            $kernel->handle($input, $output) !== $exit ||
            json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR) !== ['status' => $status]
        ) {
            throw new RuntimeException('Retained finance record recovery returned an unexpected status.');
        }
    };
    $scope = ['--payment' => $job['payment_id']];
    $run($scope, 3, 'needs_reconciliation');
    $run($scope + ['--apply' => true], 1, 'maintenance_required');
    $mode->down();
    $run($scope + ['--apply' => true], 0, 'applied');
    $run($scope, 0, 'ready');
    $run($scope + ['--recipient' => $job['recipient_kind']], 0, 'ready');
} finally {
    $mode->up();
    $console->setAutoExit($autoExit);
}
if ($paymentRow !== $sis->sql->one('sis_portal_payments', $paymentKey)) {
    throw new RuntimeException('Finance recovery changed the retained payment.');
}
if ($checkoutRow !== $sis->sql->one('sis_payment_checkouts', $paymentKey)) {
    throw new RuntimeException('Checkout recovery changed the recorded context.');
}
