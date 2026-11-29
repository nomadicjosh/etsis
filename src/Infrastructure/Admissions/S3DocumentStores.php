<?php

declare(strict_types=1);

namespace Infrastructure\Admissions;

use Aws\S3\S3Client;
use Aws\S3\S3ClientInterface;
use Closure;
use RuntimeException;

/** Deployment-owned named destinations. No custom endpoints, public URLs or stored credentials. */
final class S3DocumentStores
{
    private array $clients = [];
    private array $definitions;
    public readonly string $default;

    public function __construct(
        array $settings = [],
        private readonly ?Closure $factory = null,
    ) {
        if (array_diff(array_keys($settings), ["default", "stores"]) !== []) {
            throw new RuntimeException(
                "Invalid private document storage configuration.",
            );
        }
        $this->default = $settings["default"] ?? "local";
        $this->definitions = $settings["stores"] ?? [];
        if (
            !is_array($this->definitions) ||
            count($this->definitions) > 8 ||
            !is_string($this->default) ||
            ($this->default !== "local" &&
                !array_key_exists($this->default, $this->definitions))
        ) {
            throw new RuntimeException(
                "Select a configured private document store.",
            );
        }
        foreach ($this->definitions as $name => $d) {
            if (
                !is_string($name) ||
                preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $name) !== 1 ||
                $name === "local" ||
                !is_array($d) ||
                array_diff(array_keys($d), [
                    "region",
                    "bucket",
                    "prefix",
                    "owner",
                    "encryption",
                    "kms_key",
                ]) !== [] ||
                array_diff(
                    ["region", "bucket", "prefix", "owner", "encryption"],
                    array_keys($d),
                ) !== [] ||
                !is_string($d["region"]) ||
                preg_match(
                    '/^[a-z]{2}(?:-[a-z0-9]+){1,3}-[1-9][0-9]?$/D',
                    $d["region"],
                ) !== 1 ||
                !is_string($d["bucket"]) ||
                preg_match(
                    '/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D',
                    $d["bucket"],
                ) !== 1 ||
                !is_string($d["prefix"]) ||
                preg_match(
                    '~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+){0,7}$~D',
                    $d["prefix"],
                ) !== 1 ||
                strlen($d["prefix"]) > 160 ||
                !is_string($d["owner"]) ||
                preg_match('/^[0-9]{12}$/D', $d["owner"]) !== 1 ||
                !in_array($d["encryption"], ["AES256", "aws:kms"], true)
            ) {
                throw new RuntimeException(
                    "Use a named AWS bucket, region, private prefix and expected owner.",
                );
            }
            $kms = $d["kms_key"] ?? null;
            if (
                ($d["encryption"] === "AES256" && $kms !== null) ||
                ($d["encryption"] === "aws:kms" &&
                    (!is_string($kms) ||
                        preg_match(
                            "~^arn:aws(?:-us-gov|-cn)?:kms:" .
                                preg_quote($d["region"], "~") .
                                ":" .
                                $d["owner"] .
                                ':key/[a-f0-9-]{36}$~D',
                            $kms,
                        ) !== 1))
            ) {
                throw new RuntimeException(
                    "Use an explicit same-region and same-owner KMS key ARN.",
                );
            }
        }
    }

    public function fingerprint(string $name): string
    {
        $d =
        $this->definitions[$name] ??
        throw new RuntimeException(
            "The original document store is unavailable.",
        );
        ksort($d);
        return hash("sha256", json_encode($d, JSON_THROW_ON_ERROR));
    }

    public function get(string $name, ?string $expected = null): S3DocumentStore
    {
        if (
            $expected !== null &&
            !hash_equals($expected, $this->fingerprint($name))
        ) {
            throw new RuntimeException(
                "Restore the original document destination configuration.",
            );
        }
        if (!isset($this->clients[$name])) {
            $d =
            $this->definitions[$name] ??
            throw new RuntimeException(
                "The document store is unavailable.",
            );
            $client =
            $this->factory === null
            ? new S3Client([
                        "version" => "2006-03-01",
                        "region" => $d["region"],
                        "scheme" => "https",
                        "retries" => 0,
                        "debug" => false,
                        "http" => ["connect_timeout" => 1, "timeout" => 3],
                        "use_arn_region" => false,
                        "use_accelerate_endpoint" => false,
                        "ignore_configured_endpoint_urls" => true,
                    ])
            : ($this->factory)($name, $d);
            if (!($client instanceof S3ClientInterface)) {
                throw new RuntimeException(
                    "The AWS document client is unavailable.",
                );
            }
            $this->clients[$name] = new S3DocumentStore($client, $d);
        }
        return $this->clients[$name];
    }
    public function __debugInfo(): array
    {
        return ['storage' => '[private encrypted document storage]'];
    }
}
