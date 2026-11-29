<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Communications\Service\MessageCipher;
use RuntimeException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/** Authenticate operational routing/state as well as encrypted content. */
final readonly class OnlineMeetingData
{
    public function __construct(private MessageCipher $cipher)
    {
    }

    private function header(array $row): array
    {
        unset($row["protected_data"]);
        foreach (["version"] as $field) {
            if (isset($row[$field])) {
                $row[$field] = (int) $row[$field];
            }
        }
        ksort($row);
        return $row;
    }

    public function seal(array $row, #[\SensitiveParameter] array $data): string
    {
        $json = json_encode(
            ["header" => $this->header($row), "data" => $data],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
        );
        if (strlen($json) > 30000) {
            throw new RuntimeException(
                trans(
                    "The online meeting record exceeds its bound.",
                ),
            );
        }
        return $this->cipher->seal($json);
    }

    public function open(array $row): array
    {
        try {
            if (strlen($row["protected_data"]) > 131072) {
                throw new RuntimeException();
            }
            $value = json_decode(
                $this->cipher->open($row["protected_data"]),
                true,
                16,
                JSON_THROW_ON_ERROR,
            );
            if (
                !is_array($value) ||
                count($value) !== 2 ||
                ($value["header"] ?? null) !== $this->header($row) ||
                !is_array($value["data"] ?? null)
            ) {
                throw new RuntimeException();
            }
            return $value["data"];
        } catch (Throwable) {
            throw new RuntimeException(
                trans(
                    "This protected online meeting record needs review.",
                ),
            );
        }
    }

    public function proof(#[\SensitiveParameter] array $data): string
    {
        return $this->cipher->seal(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    public function unseal(#[\SensitiveParameter] string $token): array
    {
        try {
            if (strlen($token) > 16384) {
                throw new RuntimeException();
            }
            $data = json_decode(
                $this->cipher->open($token),
                true,
                10,
                JSON_THROW_ON_ERROR,
            );
            if (!is_array($data)) {
                throw new RuntimeException();
            }
            return $data;
        } catch (Throwable) {
            throw new \Domain\Shared\Exception\AccessDeniedException();
        }
    }

    public function __debugInfo(): array
    {
        return ["meeting" => "[private online meeting state]"];
    }
}
