<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use function Codefy\Framework\Helpers\trans;

final class CodSchemaCatalog
{
    public const string VERSION = "5.0d";
    public const string XML_NAMESPACE = "http://www.ed.gov/FSA/COD/2025/v5.0d";
    public const string SHA256 = "ea2499bd68a4c5fe50e93e90992b6cc20c6c35b16fa7dcce819d28b3a3622954";

    private const array SCHEMAS = [
        '5.0d' => ['namespace' => self::XML_NAMESPACE, 'sha256' => self::SHA256],
        '5.0e' => ['namespace' => 'http://www.ed.gov/FSA/COD/2026/v5.0e',
            'sha256' => '7dc5723dd19afc7b4115f52037e48e11ad3f505c809bcccc7aaa2e7f427d6b49'],
    ];

    public static function definition(string $version): array
    {
        return (self::SCHEMAS[$version] ?? throw new \InvalidArgumentException(
            trans('No reviewed COD schema exists for this version.')
        )) + ['version' => $version];
    }

    public static function forNamespace(string $namespace): array
    {
        foreach (self::SCHEMAS as $version => $definition) {
            if ($definition['namespace'] === $namespace) {
                return self::definition($version);
            }
        }
        throw new \InvalidArgumentException(trans('The COD document uses an unreviewed namespace.'));
    }

    public static function forProtocol(string $protocol): array
    {
        if (!str_starts_with($protocol, 'cod-')) {
            throw new \InvalidArgumentException(trans('The COD file protocol is unreviewed.'));
        }
        return self::definition(substr($protocol, 4));
    }

    public static function schema(string $version = self::VERSION): string
    {
        $definition = self::definition($version);
        $path = dirname(__DIR__, 4) . '/resources/federal/cod/CommonRecord' . $version . '.xsd';
        $bytes = file_get_contents($path);
        if (
            $bytes === false ||
            !hash_equals($definition['sha256'], hash("sha256", $bytes))
        ) {
            throw new \RuntimeException(
                trans(
                    "The reviewed local COD schema is unavailable or has changed.",
                ),
            );
        }
        return $bytes;
    }

    public static function pellClasses(int $year, string $version = self::VERSION): array
    {
        if ($year !== 2026) {
            throw new \InvalidArgumentException(
                trans(
                    "No reviewed Pell exchange catalog exists for this award year.",
                ),
            );
        }
        $definition = self::definition($version);
        return [
            "schema" => $version,
            "namespace" => $definition['namespace'],
            "destination" => "TG71900",
            "outbound" => "CRPG27IN",
            "response" => "CRPG27OP",
            "multi_year_outbound" => "CRPGMYIN",
            "multi_year_response" => "CRPGMYOP",
            "common_outbound" => "COMRECIN",
            "common_response" => "COMRECOP",
        ];
    }
}
