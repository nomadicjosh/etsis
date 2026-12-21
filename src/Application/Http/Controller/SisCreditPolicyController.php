<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\SaveCourseCreditPolicyCommand;
use Domain\Catalog\Command\SaveSectionCreditsCommand;
use Domain\Catalog\Query\CreditSettingsQuery;
use Domain\Catalog\ValueObject\CreditPolicy;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisCreditPolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function show(string $kind, string $id): ResponseInterface
    {
        $this->kind($kind);
        return new JsonResponse($this->queries->execute(new CreditSettingsQuery($kind, new EntityId($id))));
    }

    public function save(ServerRequest $request, string $kind, string $id): ResponseInterface
    {
        $this->kind($kind);
        $f = FormInput::from($request);
        $key = new EntityId($id);
        $revision = $f->text('revision', 64);
        if ($kind === 'courses') {
            $this->commands->execute(new SaveCourseCreditPolicyCommand(
                $key,
                $f->integer('credits_milli', 0, 999999),
                new CreditPolicy(
                    $f->integer('minimum_milli', 0, 999999),
                    $f->integer('maximum_milli', 0, 999999),
                    $f->integer('increment_milli', 0, 999999),
                ),
                $revision,
            ));
        } else {
            $this->commands->execute(new SaveSectionCreditsCommand(
                $key,
                $f->requiredBoolean('use_default') ? null
                : $f->integer('offering_credits_milli', 0, 999999),
                $revision,
                $f->boolean('student_selectable'),
            ));
        }
        return new JsonResponse($this->queries->execute(new CreditSettingsQuery($kind, $key)));
    }

    private function kind(string $kind): void
    {
        if (!in_array($kind, ['courses', 'sections'], true)) {
            throw new InvalidArgumentException(trans('Choose a course or section.'));
        }
    }
}
