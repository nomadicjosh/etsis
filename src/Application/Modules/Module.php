<?php

declare(strict_types=1);

namespace Application\Modules;

/** Trusted Composer-installed application extension. Discovery must not perform I/O or resolve services. */
interface Module
{
    public static function manifest(): ModuleManifest;

    /** Declare contributions. Do not run commands, migrations or request handlers here. */
    public function register(ModuleContext $context): void;
}
