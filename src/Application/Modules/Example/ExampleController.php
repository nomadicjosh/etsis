<?php

declare(strict_types=1);

namespace Application\Modules\Example;

use Application\Modules\ModuleHooks;
use Application\Modules\ModuleRuntime;
use Domain\Shared\Exception\RecordNotFoundException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;

use function Codefy\Framework\Helpers\trans;
use function Codefy\Framework\Helpers\view;

final readonly class ExampleController
{
    public function __construct(private ExampleStatus $module, private ModuleHooks $hooks)
    {
    }

    public function page(): ResponseInterface
    {
        return view('module-example::index', [
            'message' => $this->hooks->applyFilters('module.example.message', trans('The example module is enabled.')),
            'style' => ModuleRuntime::assetUrl('example', 'example.css'),
        ]);
    }

    public function preview(string $selection): ResponseInterface
    {
        if ($selection !== 'status') {
            throw new RecordNotFoundException();
        }
        return $this->status();
    }

    public function status(): ResponseInterface
    {
        return new JsonResponse(['enabled' => $this->module->enabled()]);
    }
}
