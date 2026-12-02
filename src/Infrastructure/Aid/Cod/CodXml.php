<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use DOMDocument;
use XMLReader;

use function Codefy\Framework\Helpers\trans;

/** Offline validation only: no external entities, DTD, XInclude, schema fetches or payload diagnostics. */
final class CodXml
{
    public const int MAX_BYTES = 2097152;

    public static function document(
        #[\SensitiveParameter] string $bytes,
        ?string $expectedVersion = null,
    ): DOMDocument {
        if (
            $bytes === "" ||
            strlen($bytes) > self::MAX_BYTES ||
            !mb_check_encoding($bytes, "UTF-8") ||
            str_contains($bytes, "\0") ||
            preg_match("/<!\s*(DOCTYPE|ENTITY)\b/i", $bytes) === 1 ||
            (preg_match(
                '/<\?xml[^>]*encoding\s*=\s*["\']([^"\']+)["\']/i',
                $bytes,
                $m,
            ) === 1 &&
                !in_array(
                    strtoupper($m[1]),
                    ["UTF-8", "UTF8", "US-ASCII"],
                    true,
                ))
        ) {
            throw self::invalid();
        }
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = new XMLReader();
        try {
            if (!$reader->XML($bytes, null, LIBXML_NONET | LIBXML_COMPACT)) {
                throw self::invalid();
            }
            $reader->setParserProperty(XMLReader::LOADDTD, false);
            $reader->setParserProperty(XMLReader::SUBST_ENTITIES, false);
            $count = 0;
            $start = hrtime(true);
            while ($reader->read()) {
                if (
                    ++$count > 100000 ||
                    $reader->depth > 32 ||
                    in_array(
                        $reader->nodeType,
                        [
                            XMLReader::DOC_TYPE,
                            XMLReader::ENTITY,
                            XMLReader::ENTITY_REF,
                        ],
                        true,
                    ) ||
                    hrtime(true) - $start > 1500000000
                ) {
                    throw self::invalid();
                }
            }
            if (libxml_get_errors() !== []) {
                throw self::invalid();
            }
            $doc = new DOMDocument();
            $doc->resolveExternals = false;
            $doc->substituteEntities = false;
            if (
                !$doc->loadXML($bytes, LIBXML_NONET | LIBXML_COMPACT) ||
                $doc->doctype !== null ||
                $doc->documentElement?->localName !== "CommonRecord"
            ) {
                throw self::invalid();
            }
            $definition = CodSchemaCatalog::forNamespace($doc->documentElement->namespaceURI ?? '');
            if (
                ($expectedVersion !== null && $definition['version'] !== $expectedVersion) ||
                !$doc->schemaValidateSource(CodSchemaCatalog::schema($definition['version']), LIBXML_NONET)
            ) {
                throw self::invalid();
            }
            return $doc;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function invalid(): \InvalidArgumentException
    {
        return new \InvalidArgumentException(
            trans(
                "The COD document did not pass protected protocol validation.",
            ),
        );
    }
}
