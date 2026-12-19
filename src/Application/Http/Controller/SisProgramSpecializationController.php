<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Catalog\Command\SaveInstitutionSpecializationPolicyCommand;
use Domain\Catalog\Command\SaveProgramSpecializationCommand;
use Domain\Catalog\Command\SaveProgramSpecializationPolicyCommand;
use Domain\Catalog\Query\ProgramSpecializationQuery;
use Domain\Catalog\Query\ProgramSpecializationsQuery;
use Domain\Catalog\Query\SpecializationPolicyQuery;
use Domain\Catalog\ValueObject\CurriculumComponentKind;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final readonly class SisProgramSpecializationController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function page(ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        return new JsonResponse(
            $this->queries->execute(new ProgramSpecializationsQuery(
                new EntityId($id),
                $input->search(),
                $input->optionalId("after"),
                $this->filterKind($input->optionalText("kind", 24)),
            )),
        );
    }

    public function show(string $id, string $specialization): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new ProgramSpecializationQuery(new EntityId($id), new EntityId($specialization))),
        );
    }

    public function policy(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SpecializationPolicyQuery(new EntityId($id))));
    }

    public function savePolicy(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) || !array_key_exists("maximum", $body)
            || !is_array($body['component_exclusions'] ?? null)
        ) {
            throw new InvalidArgumentException(
                trans('Provide an explicit maximum or null, and an incompatible-pair list.'),
            );
        }
        $input = FormInput::from($request);
        $this->commands->execute(new SaveProgramSpecializationPolicyCommand(
            new EntityId($id),
            $input->integer("revision"),
            $input->integer("minimum", 0, 100),
            $input->optionalInteger("maximum"),
            $input->text("component_sharing", 24),
            $this->kindLimits($body),
            $input->values('component_exclusions', 32),
        ));
        return new JsonResponse(["status" => "saved"]);
    }

    public function saveInstitutionPolicy(ServerRequest $request): ResponseInterface
    {
        $input = FormInput::from($request);
        $this->commands->execute(new SaveInstitutionSpecializationPolicyCommand(
            $input->integer("revision"),
            $input->integer("maximum", 1, 100),
            $input->integer("default_maximum", 1, 100),
        ));
        return new JsonResponse(["status" => "saved"]);
    }

    public function save(ServerRequest $request, string $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) ||
            !array_key_exists("id", $body) ||
            !array_key_exists("revision", $body) ||
            !array_key_exists("description", $body) ||
            !array_key_exists("parent_major_id", $body)
        ) {
            throw new InvalidArgumentException(
                trans("Provide the component identity, revision, description and explicit required-major choice."),
            );
        }
        $description = $body["description"];
        if (
            $description !== null &&
            (!is_string($description) || mb_strlen($description) > 10000)
        ) {
            throw new InvalidArgumentException(
                trans("Use a plain-text description up to 10000 characters."),
            );
        }
        $input = FormInput::from($request);
        $program = new EntityId($id);
        $component = $input->optionalId("id");
        $newId = EntityId::generate();
        $this->commands->execute(new SaveProgramSpecializationCommand(
            $program,
            $component,
            $input->optionalInteger("revision"),
            $input->text("code", 80),
            $input->text("title", 191),
            $description,
            $input->requiredBoolean("active"),
            CurriculumComponentKind::tryFrom($input->text("kind", 24))
                ?? throw new InvalidArgumentException(trans("Choose a supported curriculum component type.")),
            $input->optionalId("department_id"),
            $input->optionalId("parent_major_id"),
            array_map(
                static fn (mixed $id): EntityId => is_string($id) ? new EntityId($id)
                : throw new InvalidArgumentException(trans('Choose additional department identities.')),
                $input->values('additional_department_ids', 5)
            ),
            $newId,
        ));
        return new JsonResponse(
            $this->queries->execute(new ProgramSpecializationQuery($program, $component ?? $newId)),
        );
    }
    private function filterKind(?string $kind): ?CurriculumComponentKind
    {
        return $kind === null
        ? null
        : CurriculumComponentKind::tryFrom($kind) ??
        throw new InvalidArgumentException(trans("Choose a supported component filter."));
    }
    private function kindLimits(array $body): array
    {
        if (!is_array($body["kind_limits"] ?? null)) {
            throw new InvalidArgumentException(trans("Provide explicit curriculum type limits."));
        }
        return $body["kind_limits"];
    }
}
