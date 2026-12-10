<?php

declare(strict_types=1);

use Application\Modules\Example\ExampleModule;

use function Codefy\Framework\Helpers\env;

$enabled = env('SIS_ENABLED_MODULES', '');

return [
    // Add the entry point for each trusted Composer package explicitly.
    'packages' => [ExampleModule::class],
    'enabled' => match (true) {
        $enabled === null || is_string($enabled) && trim($enabled) === '' => [],
        is_string($enabled) => array_map(trim(...), explode(',', $enabled)),
        default => [$enabled], // The catalog rejects invalid operator configuration.
    },
];
