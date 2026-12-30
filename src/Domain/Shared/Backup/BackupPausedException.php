<?php

declare(strict_types=1);

namespace Domain\Shared\Backup;

/** Scheduled online capture skips while maintenance is active; operators use the quiesced capture then. */
final class BackupPausedException extends \RuntimeException
{
}
