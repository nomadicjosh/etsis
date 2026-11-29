<?php

declare(strict_types=1);

namespace Tests\Unit;

use Aws\S3\S3Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Infrastructure\Admissions\S3DocumentStores;
use PHPUnit\Framework\TestCase;

final class S3DocumentSdkTest extends TestCase
{
    public function testActualSdkSignsPrivateConditionalEncryptedAndRangeBoundRequestsWithoutNetwork(): void
    {
        $seen = [];
        $stored = null;
        $http = static function ($request) use (&$seen, &$stored) {
            $seen[] = [
                "method" => $request->getMethod(),
                "scheme" => $request->getUri()->getScheme(),
                "owner" => $request->getHeaderLine(
                    "x-amz-expected-bucket-owner",
                ),
                "condition" => $request->getHeaderLine("If-None-Match"),
                "sse" => $request->getHeaderLine(
                    "x-amz-server-side-encryption",
                ),
                "acl" => $request->getHeaderLine("x-amz-acl"),
                "range" => $request->getHeaderLine("Range"),
                "signed" => str_starts_with(
                    $request->getHeaderLine("Authorization"),
                    "AWS4-HMAC-SHA256",
                ),
            ];
            $query = $request->getUri()->getQuery();
            if (str_contains($query, "publicAccessBlock")) {
                $body =
                '<PublicAccessBlockConfiguration xmlns="http://s3.amazonaws.com/doc/2006-03-01/">';
                foreach (
                    [
                        "BlockPublicAcls",
                        "IgnorePublicAcls",
                        "BlockPublicPolicy",
                        "RestrictPublicBuckets",
                    ] as $flag
                ) {
                    $body .= "<" . $flag . ">true</" . $flag . ">";
                }
                $body .= "</PublicAccessBlockConfiguration>";
                return Create::promiseFor(new Response(200, [], $body));
            }
            if (str_contains($query, "versioning")) {
                return Create::promiseFor(
                    new Response(
                        200,
                        [],
                        "<VersioningConfiguration " .
                            'xmlns="http://s3.amazonaws.com/doc/2006-03-01/">'
                            . '<Status>Enabled</Status></VersioningConfiguration>',
                    ),
                );
            }
            if ($request->getMethod() === "DELETE") {
                return Create::promiseFor(new Response(204));
            }
            if ($request->getMethod() === "HEAD") {
                return Create::rejectionFor([
                    "response" => new Response(404),
                    "exception" => new \RuntimeException("Fictional HTTP 404."),
                    "connection_error" => false,
                ]);
            }
            if ($request->getMethod() === "PUT") {
                $stored = (string) $request->getBody();
                return Create::promiseFor(
                    new Response(200, [
                        "x-amz-version-id" => "fictional-http-version",
                    ]),
                );
            }
            return Create::promiseFor(
                new Response(
                    206,
                    [
                        "x-amz-version-id" => "fictional-http-version",
                        "x-amz-server-side-encryption" => "AES256",
                        "Content-Length" => (string) strlen($stored),
                        "Content-Range" =>
                            "bytes 0-" .
                            (strlen($stored) - 1) .
                            "/" .
                            strlen($stored),
                    ],
                    $stored,
                ),
            );
        };
        $config = [
            "default" => "primary",
            "stores" => [
                "primary" => [
                    "region" => "us-east-1",
                    "bucket" => "fictional-documents",
                    "prefix" => "private-campus",
                    "owner" => "123456789012",
                    "encryption" => "AES256",
                ],
            ],
        ];
        $stores = new S3DocumentStores(
            $config,
            static fn() => new S3Client([
                "version" => "2006-03-01",
                "region" => "us-east-1",
                "http_handler" => $http,
                "credentials" => [
                    "key" => "fictional-access",
                    "secret" => "fictional-secret",
                ],
                "retries" => 0,
                "debug" => false,
            ]),
        );
        $key =
        "01K00000000000000000000001/01K00000000000000000000002.protected";
        $bytes = "FICTIONAL.ENCRYPTED.CIPHERTEXT";
        self::assertSame(
            "fictional-http-version",
            $stores->get("primary")->put($key, $bytes),
        );
        self::assertSame(
            $bytes,
            $stores->get("primary")->read($key, "fictional-http-version"),
        );
        $stores->get("primary")->remove($key, "fictional-http-version");
        self::assertTrue(
            array_all(
                $seen,
                static fn(array $r): bool => $r["scheme"] === "https" &&
                    $r["signed"] &&
                    $r["owner"] === "123456789012" &&
                    $r["acl"] === "",
            ),
        );
        $puts = array_values(
            array_filter(
                $seen,
                static fn(array $r): bool => $r["method"] === "PUT",
            ),
        );
        self::assertCount(1, $puts);
        self::assertSame("*", $puts[0]["condition"]);
        self::assertSame("AES256", $puts[0]["sse"]);
        self::assertCount(
            2,
            array_filter(
                $seen,
                static fn(array $r): bool => str_starts_with(
                    $r["range"],
                    "bytes=0-",
                ),
            ),
        );
    }
}
