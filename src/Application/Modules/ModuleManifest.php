<?php

declare(strict_types=1);

namespace Application\Modules;

use Composer\Semver\VersionParser;
use InvalidArgumentException;

final readonly class ModuleManifest
{
    /**
     * @param array<string, string> $requires Module ID to Composer version constraint.
     * @param list<string> $migrations Absolute paths to ordinary Codefy migrations.
     */
    public function __construct(
        public string $id,
        public string $version,
        public string $api = '^1.0',
        public array $requires = [],
        public array $migrations = [],
    ) {
        if (!self::validId($id) || count($requires) > 32 || !array_is_list($migrations) || count($migrations) > 100) {
            throw new InvalidArgumentException('Invalid module manifest.');
        }
        $parser = new VersionParser();
        $parser->normalize($version);
        $parser->parseConstraints($api);
        foreach ($requires as $dependency => $constraint) {
            if (!is_string($dependency) || !self::validId($dependency) || !is_string($constraint)) {
                throw new InvalidArgumentException('Invalid module dependency.');
            }
            $parser->parseConstraints($constraint);
        }
    }

    public static function validId(string $id): bool
    {
        return preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $id) === 1 && strlen($id) <= 48;
    }
}
