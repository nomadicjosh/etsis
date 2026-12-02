<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use DateTimeImmutable;
use DateTimeZone;

use function Codefy\Framework\Helpers\trans;

/** COD's 30-character external identifier is separate from internal ULID identities. */
final readonly class CodDocumentId
{
    public function __construct(public string $value)
    {
        if (
            preg_match(
                '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{10}$/D',
                $value,
            ) !== 1
        ) {
            throw new \InvalidArgumentException(
                trans("A valid COD document identifier is required."),
            );
        }
        $date = DateTimeImmutable::createFromFormat(
            "!Y-m-d\TH:i:s.u",
            substr($value, 0, 22),
            new DateTimeZone("UTC"),
        );
        if (
            $date === false ||
            (int) $date->format("Y") < 1 ||
            substr($date->format("Y-m-d\TH:i:s.u"), 0, 22) !==
                substr($value, 0, 22)
        ) {
            throw new \InvalidArgumentException(
                trans("A valid COD document identifier is required."),
            );
        }
        self::routing(substr($value, 22));
    }

    /** The caller must atomically reserve uniqueness; timestamps alone do not serialize submissions. */
    public static function fromInstant(
        DateTimeImmutable $instant,
        string $routing,
    ): self {
        self::routing($routing);
        return new self(
            substr(
                $instant
                    ->setTimezone(new DateTimeZone("UTC"))
                    ->format("Y-m-d\TH:i:s.u"),
                0,
                22,
            ) . $routing,
        );
    }

    public static function routing(string $value): void
    {
        if (
            preg_match('/^[0-9]{8}$/D', $value) !== 1 ||
            $value === "00000000"
        ) {
            throw new \InvalidArgumentException(
                trans(
                    "A valid eight-digit COD routing identifier is required.",
                ),
            );
        }
    }

    public function source(): string
    {
        return substr($this->value, 22);
    }

    public function created(): string
    {
        return substr($this->value, 0, 22) . "Z";
    }
}
