<?php

declare(strict_types=1);

namespace Infrastructure\Admissions;

use Aws\Exception\AwsException;
use Aws\ResultInterface;
use Aws\S3\S3ClientInterface;
use Domain\Admissions\Service\AdmissionDocumentPolicy;
use RuntimeException;
use Throwable;

/** Only encrypted, immutable object versions cross this boundary. Never return upstream exceptions. */
final readonly class S3DocumentStore
{
    public const int MAX_BYTES = AdmissionDocumentPolicy::MAX_BYTES * 3 + 8192;

    public function __construct(
        private S3ClientInterface $client,
        private array $d,
    ) {
        if (
            !$client
                ->getApi()
                ->getOperation("PutObject")
                ->getInput()
                ->hasMember("IfNoneMatch")
        ) {
            throw new RuntimeException(
                "The AWS SDK must support conditional object creation.",
            );
        }
    }

    private function call(
        string $operation,
        #[\SensitiveParameter] array $args = [],
    ): ResultInterface {
        return $this->client->execute(
            $this->client->getCommand(
                $operation,
                [
                    "Bucket" => $this->d["bucket"],
                    "ExpectedBucketOwner" => $this->d["owner"],
                ] + $args,
            ),
        );
    }

    private function privateBucket(bool $requireVersioning = true): void
    {
        $public = $this->call("GetPublicAccessBlock")[
        "PublicAccessBlockConfiguration"
        ];
        foreach (
            [
                "BlockPublicAcls",
                "IgnorePublicAcls",
                "BlockPublicPolicy",
                "RestrictPublicBuckets",
            ] as $flag
        ) {
            if (($public[$flag] ?? null) !== true) {
                throw new RuntimeException();
            }
        }
        if (
            $requireVersioning &&
            $this->call("GetBucketVersioning")["Status"] !== "Enabled"
        ) {
            throw new RuntimeException();
        }
    }

    private function key(string $relative): string
    {
        if (
            preg_match(
                '~^[0-9A-HJKMNP-TV-Z]{26}/[0-9A-HJKMNP-TV-Z]{26}\.protected$~D',
                $relative,
            ) !== 1
        ) {
            throw new RuntimeException();
        }
        return $this->d["prefix"] . "/" . $relative;
    }

    private function decode(#[\SensitiveParameter] ResultInterface $r): array
    {
        $body = $r["Body"] ?? null;
        try {
            $length = $r["ContentLength"] ?? null;
            $version = $r["VersionId"] ?? null;
            if (
                !is_int($length) ||
                $length < 1 ||
                $length > self::MAX_BYTES ||
                !is_string($version) ||
                $version === "" ||
                $version === "null" ||
                strlen($version) > 1024 ||
                preg_match('/[\x00-\x20\x7f]/', $version) ||
                ($r["ServerSideEncryption"] ?? null) !==
                    $this->d["encryption"] ||
                ($this->d["encryption"] === "aws:kms" &&
                    ($r["SSEKMSKeyId"] ?? null) !== $this->d["kms_key"]) ||
                !($body instanceof \Psr\Http\Message\StreamInterface)
            ) {
                throw new RuntimeException();
            }
            if (
                isset($r["ContentRange"]) &&
                (!is_string($r["ContentRange"]) ||
                    preg_match(
                        '~^bytes 0-[0-9]+/([0-9]+)$~D',
                        $r["ContentRange"],
                        $range,
                    ) !== 1 ||
                    strlen($r["ContentRange"]) > 80 ||
                    (int) $range[1] !== $length)
            ) {
                throw new RuntimeException();
            }
            $bytes = "";
            while (!$body->eof()) {
                $chunk = $body->read(
                    min(65536, self::MAX_BYTES + 1 - strlen($bytes)),
                );
                if ($chunk === "" && !$body->eof()) {
                    throw new RuntimeException();
                }
                $bytes .= $chunk;
                if (strlen($bytes) > self::MAX_BYTES) {
                    throw new RuntimeException();
                }
            }
            if (strlen($bytes) !== $length) {
                throw new RuntimeException();
            }
            return ["bytes" => $bytes, "version_id" => $version];
        } finally {
            if ($body instanceof \Psr\Http\Message\StreamInterface) {
                $body->close();
            }
        }
    }

    public function put(
        string $key,
        #[\SensitiveParameter] string $bytes,
    ): string {
        try {
            if ($bytes === "" || strlen($bytes) > self::MAX_BYTES) {
                throw new RuntimeException();
            }
            $this->privateBucket();
            $key = $this->key($key);
            $args = [
                "Key" => $key,
                "Body" => $bytes,
                "IfNoneMatch" => "*",
                "ContentType" => "application/octet-stream",
                "CacheControl" => "private, no-store",
                "ChecksumSHA256" => base64_encode(hash("sha256", $bytes, true)),
                "ServerSideEncryption" => $this->d["encryption"],
            ];
            if ($this->d["encryption"] === "aws:kms") {
                $args["SSEKMSKeyId"] = $this->d["kms_key"];
            }
            $version = null;
            try {
                $version = $this->call("PutObject", $args)["VersionId"] ?? null;
            } catch (AwsException $e) {
                if (
                    !in_array($e->getStatusCode(), [409, 412], true) &&
                    $e->isConnectionError() !== true
                ) {
                    throw new RuntimeException();
                }
                // Resolve an existing original or uncertain send; never overwrite it.
            }
            $read = $this->decode(
                $this->call(
                    "GetObject",
                    ["Key" => $key, "Range" => "bytes=0-" . self::MAX_BYTES] +
                        (is_string($version) && $version !== ""
                            ? ["VersionId" => $version]
                            : []),
                ),
            );
            if (
                !hash_equals($bytes, $read["bytes"]) ||
                (is_string($version) && $version !== "" && $version !== $read["version_id"])
            ) {
                throw new RuntimeException();
            }
            return $read["version_id"];
        } catch (Throwable) {
            throw new RuntimeException(
                "Private cloud document storage is unavailable.",
            );
        }
    }

    public function read(string $key, string $version): string
    {
        try {
            $this->privateBucket(false);
            $r = $this->decode(
                $this->call("GetObject", [
                    "Key" => $this->key($key),
                    "VersionId" => $version,
                    "Range" => "bytes=0-" . self::MAX_BYTES,
                ]),
            );
            if ($r["version_id"] !== $version) {
                throw new RuntimeException();
            }
            return $r["bytes"];
        } catch (Throwable) {
            throw new RuntimeException(
                "Private cloud document storage is unavailable.",
            );
        }
    }

    public function remove(string $key, string $version): void
    {
        try {
            $args = ["Key" => $this->key($key), "VersionId" => $version];
            $this->call("DeleteObject", $args);
            try {
                $this->call("HeadObject", $args);
            } catch (AwsException $e) {
                if (
                    $e->getStatusCode() === 404 &&
                    in_array(
                        $e->getAwsErrorCode(),
                        ["NoSuchVersion", "NoSuchKey", "NotFound"],
                        true,
                    )
                ) {
                    return;
                }
                throw new RuntimeException();
            }
            throw new RuntimeException();
        } catch (Throwable) {
            throw new RuntimeException(
                "Private cloud document removal is not confirmed.",
            );
        }
    }

    /** Resolve an uncertain unaccepted placement without creating or overwriting an object. */
    public function find(string $key): ?array
    {
        try {
            return $this->decode(
                $this->call("GetObject", [
                    "Key" => $this->key($key),
                    "Range" => "bytes=0-" . self::MAX_BYTES,
                ]),
            );
        } catch (AwsException $e) {
            if (
                $e->getStatusCode() === 404 &&
                in_array(
                    $e->getAwsErrorCode(),
                    ["NoSuchKey", "NoSuchVersion"],
                    true,
                )
            ) {
                return null;
            }
        } catch (Throwable) {
        }
        throw new RuntimeException(
            "Private cloud document placement could not be resolved.",
        );
    }
    public function __debugInfo(): array
    {
        return ['storage' => '[private encrypted document storage]'];
    }
}
