<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\env;

return [
    'enabled' => env('SIS_OPERATIONS_CONSOLE_ENABLED', false) === true,
    // An operator-selected CLI interpreter, never the web/FPM binary or a browser-supplied path.
    'php_binary' => env('SIS_OPERATIONS_PHP_BINARY', ''),
];
