<?php

declare(strict_types=1);

namespace Infrastructure\Operations;

use Throwable;

final class PhpLogProbe
{
    /** @return array{status: 'submitted'|'unavailable', reference: ?string, delivery_confirmed: false,
     *     records_changed: false} */
    public static function submit(bool $web): array
    {
        $reference = null;
        try {
            $reference = bin2hex(random_bytes(16));
            $runtime = $web ? 'web' : 'cli';
            $accepted = @error_log('etsis.php_log_probe reference=' . $reference . ' runtime=' . $runtime);
        } catch (Throwable) {
            $accepted = false;
        }

        return [
            'status' => $accepted ? 'submitted' : 'unavailable',
            'reference' => $reference,
            'delivery_confirmed' => false,
            'records_changed' => false,
        ];
    }
}
