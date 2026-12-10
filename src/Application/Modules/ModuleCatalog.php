<?php

declare(strict_types=1);

namespace Application\Modules;

use Composer\Semver\Semver;
use LogicException;
use Qubus\Config\ConfigContainer;

final class ModuleCatalog
{
    public const string API_VERSION = '1.0.0';

    /** @var array<string, array{class:class-string<Module>,manifest:ModuleManifest}> */
    private array $installed = [];
    /** @var array<string, true> */
    private array $enabled = [];

    public function __construct(array $packages, array $enabled)
    {
        if (!array_is_list($packages) || !array_is_list($enabled) || count($packages) > 100) {
            throw new LogicException('Invalid installed or enabled module list.');
        }
        foreach ($packages as $class) {
            if (!is_string($class) || !is_subclass_of($class, Module::class)) {
                throw new LogicException('An installed module class could not be loaded.');
            }
            $manifest = $class::manifest();
            if (isset($this->installed[$manifest->id])) {
                throw new LogicException('Duplicate module ID: ' . $manifest->id);
            }
            $this->installed[$manifest->id] = ['class' => $class, 'manifest' => $manifest];
        }
        foreach ($enabled as $id) {
            if (!is_string($id) || !isset($this->installed[$id]) || isset($this->enabled[$id])) {
                throw new LogicException('The enabled module list contains an unknown or duplicate module.');
            }
            $this->enabled[$id] = true;
        }
    }

    public static function fromConfig(ConfigContainer $config): self
    {
        return new self($config->array('modules.packages'), $config->array('modules.enabled'));
    }

    /** @return list<array{class:class-string<Module>,manifest:ModuleManifest}> */
    public function active(): array
    {
        $ordered = $visiting = [];
        $visit = function (string $id) use (&$visit, &$ordered, &$visiting): void {
            if (isset($ordered[$id])) {
                return;
            }
            if (isset($visiting[$id])) {
                throw new LogicException('Circular module dependency at: ' . $id);
            }
            $visiting[$id] = true;
            $module = $this->installed[$id];
            $manifest = $module['manifest'];
            if (!Semver::satisfies(self::API_VERSION, $manifest->api)) {
                throw new LogicException('Unsupported module API version for: ' . $id);
            }
            foreach ($manifest->requires as $dependency => $constraint) {
                if (
                    !isset($this->enabled[$dependency])
                    || !Semver::satisfies($this->installed[$dependency]['manifest']->version, $constraint)
                ) {
                    throw new LogicException('Missing, disabled or incompatible dependency for: ' . $id);
                }
                $visit($dependency);
            }
            unset($visiting[$id]);
            $ordered[$id] = $module;
        };
        foreach (array_keys($this->enabled) as $id) {
            $visit($id);
        }
        return array_values($ordered);
    }

    public function inventory(): array
    {
        $active = array_map(static fn(array $module): string => $module['manifest']->id, $this->active());
        return array_map(static function (array $module) use ($active): array {
            $manifest = $module['manifest'];
            return [
                'id' => $manifest->id,
                'version' => $manifest->version,
                'enabled' => in_array($manifest->id, $active, true),
                'requires' => $manifest->requires,
            ];
        }, array_values($this->installed));
    }

    /** Installed migrations remain visible when a module is disabled. @return list<string> */
    public function migrations(string $publicPath): array
    {
        $public = realpath($publicPath);
        $publicPath = $public === false ? $publicPath : $public;
        $files = [];
        foreach ($this->installed as $module) {
            foreach ($module['manifest']->migrations as $path) {
                $real = is_string($path) ? realpath($path) : false;
                if (
                    $real === false || !is_file($real) || !is_readable($real)
                    || !str_starts_with($path, DIRECTORY_SEPARATOR)
                    || str_starts_with($real, $publicPath . DIRECTORY_SEPARATOR)
                    || !preg_match('/^[0-9]{14}_[A-Za-z][A-Za-z0-9]*\.php$/D', basename($real))
                    || isset($files[$real])
                ) {
                    throw new LogicException('Invalid migration path for module: ' . $module['manifest']->id);
                }
                $files[$real] = $real;
            }
        }
        return array_values($files);
    }
}
