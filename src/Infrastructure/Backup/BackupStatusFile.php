<?php

declare(strict_types=1);

namespace Infrastructure\Backup;

/** The last capture attempt, kept privately in the operator work directory: result category and time only. */
final readonly class BackupStatusFile
{
    private const array RESULTS = ["captured", "not_completed", "skipped_maintenance"];

    public function __construct(private string $workDirectory)
    {
    }

    public function write(string $mode, string $result, \DateTimeImmutable $at): void
    {
        if (!in_array($result, self::RESULTS, true) || !in_array($mode, ["online", "quiesced"], true)) {
            throw new \InvalidArgumentException("Unsupported backup status.");
        }
        $temporary = tempnam($this->workDirectory, ".status-");
        if ($temporary === false) {
            return;
        }
        chmod($temporary, 0600);
        file_put_contents($temporary, json_encode([
            "mode" => $mode,
            "result" => $result,
            "at" => $at->setTimezone(new \DateTimeZone("UTC"))->format("Y-m-d\TH:i:s\Z"),
        ], JSON_THROW_ON_ERROR));
        rename($temporary, $this->workDirectory . "/last-capture.json");
    }

    /** @return array{mode:string,result:string,at:string}|null */
    public function read(): ?array
    {
        $path = $this->workDirectory . "/last-capture.json";
        if (!is_file($path) || is_link($path) || filesize($path) > 4096) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (
            !is_array($data) || !in_array($data["result"] ?? null, self::RESULTS, true) ||
            !in_array($data["mode"] ?? null, ["online", "quiesced"], true) ||
            preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', (string) ($data["at"] ?? "")) !== 1
        ) {
            return null;
        }
        return ["mode" => $data["mode"], "result" => $data["result"], "at" => $data["at"]];
    }
}
