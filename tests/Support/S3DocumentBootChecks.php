<?php

declare(strict_types=1);

require_once __DIR__ . "/S3DocumentFixture.php";
$cloudAws = new \Tests\Support\S3DocumentFixture();
$app->delegate(
    \Domain\Communications\Service\MessageCipher::class,
    static fn() => $cloudDocuments->campus->cipher,
);
$app->delegate(
    \Infrastructure\Admissions\S3DocumentStores::class,
    static fn() => $cloudAws->config(),
);
if (
    !str_starts_with(\Codefy\Framework\Helpers\storage_path(), $fixture . "/")
) {
    throw new RuntimeException("The storage fixture must remain isolated.");
}
$storage = $app->make(
    \Domain\Admissions\Service\AdmissionDocumentStorage::class,
);
if (
    !(
        $storage instanceof
        \Infrastructure\Admissions\PrivateAdmissionDocumentStorage
    )
) {
    throw new RuntimeException("Configured document storage did not resolve.");
}
$command = $kernel->all()["sis:admissions:storage"];
if (!($command instanceof \Codefy\Framework\Console\ConsoleCommand)) {
    throw new RuntimeException("Document storage must use ConsoleCommand.");
}
$test = new \Symfony\Component\Console\Tester\CommandTester($command);
if ($test->execute(["--mode" => "offload"]) !== 0 || $cloudAws->calls !== []) {
    throw new RuntimeException(
        "Unconfirmed console work accessed cloud storage.",
    );
}
if (
    $test->execute(["--apply" => true, "--mode" => "invalid"]) !== 2 ||
    $cloudAws->calls !== []
) {
    throw new RuntimeException("An invalid mode accessed cloud storage.");
}
$local = new \Infrastructure\Admissions\PrivateAdmissionDocumentStorage(
    $cloudDocuments->campus->cipher,
);
$id = \Domain\Shared\ValueObject\EntityId::generate();
$service = $cloudDocuments->documents($local);
$service->upload(
    $cloudDocuments->application,
    $id,
    "FICTIONAL.PRIVATE.FILENAME.pdf",
    "%PDF-1.4\nFictional CLI storage source.\n%%EOF",
    true,
);
$repo = new \Infrastructure\Persistence\Repository\SqlAdmissionDocumentRepository(
    $sis->sql,
);
$scanner = new \Domain\Admissions\Service\AdmissionDocumentWorker(
    $repo,
    $sis->admissions,
    $local,
    new class implements \Domain\Admissions\Service\AdmissionDocumentScanner {
        public function scan(string $bytes): string
        {
            return "clean";
        }
    },
    new \Domain\Admissions\Service\AdmissionDocumentPolicy(true, 365, true),
    $cloudDocuments->campus->cipher,
    $sis->transactions,
    $sis->clock,
    $cloudDocuments->documentHolds(),
);
$scanner->run(1);
$original = $repo->find($id);
$events = \EventStoreFixture::historyDigest($sis->sql);
if (
    $test->execute(["--apply" => true, "--mode" => "offload"]) !== 0 ||
    !str_contains($test->getDisplay(), "changed 1") ||
    $repo->find($id) !== $original
) {
    throw new RuntimeException(
        "The real document storage command failed or rewrote its source.",
    );
}
if ($test->execute(["--apply" => true, "--mode" => "verify"]) !== 1) {
    throw new RuntimeException(
        "A backup readiness command accepted missing cloud bytes.",
    );
}
if (
    $test->execute(["--apply" => true, "--mode" => "cache"]) !== 0 ||
    $test->execute(["--apply" => true, "--mode" => "verify"]) !== 0
) {
    throw new RuntimeException(
        "Actual encrypted document cache or verification failed.",
    );
}
if (
    str_contains($test->getDisplay(), "FILENAME") ||
    str_contains($test->getDisplay(), "fictional-secret") ||
    \EventStoreFixture::historyDigest($sis->sql) !== $events ||
    $repo->find($id) !== $original
) {
    throw new RuntimeException(
        "Storage diagnostics exposed private data or changed protected facts.",
    );
}
// Resolve the production scan-worker factory, including its optional archive port.
$app->delegate(
    \Domain\Admissions\Service\AdmissionDocumentPolicy::class,
    static fn() => new \Domain\Admissions\Service\AdmissionDocumentPolicy(true, 365, true),
);
$app->delegate(
    \Domain\Admissions\Service\AdmissionDocumentScanner::class,
    static fn() => new class implements \Domain\Admissions\Service\AdmissionDocumentScanner {
        public function scan(string $bytes): string
        {
            return "clean";
        }
    },
);
$staged = \Domain\Shared\ValueObject\EntityId::generate();
$beforeStage = count($cloudAws->calls);
$cloudDocuments->documents($storage)->upload(
    $cloudDocuments->application,
    $staged,
    "FICTIONAL.STAGED.pdf",
    "%PDF-1.4\nFictional staged source.\n%%EOF",
    true,
);
if (count($cloudAws->calls) !== $beforeStage) {
    throw new RuntimeException("A configured upload called the cloud inside its transaction.");
}
$scan = $app->make(\Domain\Admissions\Service\AdmissionDocumentWorker::class)->run(1);
if ($scan["ready"] !== 1 || isset($scan["archive_pending"]) || $cloudAws->sequence !== 2) {
    throw new RuntimeException("The configured scanner did not complete clean cloud placement.");
}
$storage->remove($cloudDocuments->application, $staged);
$app->make(\Domain\Shared\Operations\MaintenanceMode::class)->down();
$before = count($cloudAws->calls);
if (
    $test->execute(["--apply" => true, "--mode" => "offload"]) !== 1 ||
    count($cloudAws->calls) !== $before
) {
    throw new RuntimeException(
        "Document movement bypassed the maintenance pause.",
    );
}
if ($test->execute(["--apply" => true, "--mode" => "verify"]) !== 0) {
    throw new RuntimeException(
        "Offline backup readiness failed during maintenance.",
    );
}
$storage->remove($cloudDocuments->application, $id);
