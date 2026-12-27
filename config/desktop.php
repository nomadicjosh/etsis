<?php

declare(strict_types=1);

return [
    // Public metadata for etSIS Desktop. Set these per installation (or resolve them from your SaaS tenant context).
    // Leave null to use the institution name saved in etSIS, then PORTAL_NAME.
    'institution_name' => null,
    'accent_color' => '#426b97',
    // Same-origin path to a PNG or JPEG of up to 128 KiB, such as /assets/images/logo.png.
    'logo_path' => null,
    // Exact HTTPS origins used by the institution's embedded sign-in flow.
    'sso_origins' => [],
];
