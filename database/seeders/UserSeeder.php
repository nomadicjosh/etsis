<?php

declare(strict_types=1);

namespace Database\Seeders;

use Qubus\Expressive\Migration\Seeder\BaseSeeder;
use Qubus\Expressive\Migration\Seeder\SeederContext;
use RuntimeException;

final class UserSeeder extends BaseSeeder
{
    public function run(SeederContext $context): void
    {
        throw new RuntimeException(
            'Demonstration user seeding is unavailable. Run php codex sis:access:bootstrap --create '
            . 'interactively to create the first administrator, or sis:access:bootstrap for an existing account.'
        );
    }
}
