<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Domain\Transcript\ValueObject\TranscriptHoldRules;
use Domain\Transcript\ValueObject\TranscriptStandingPresentation;
use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Transcript\Command\SaveTranscriptReleasePolicyCommand;
use Domain\Transcript\Query\SavedTranscriptReleasePolicyQuery;
use Domain\Transcript\Query\TranscriptReleaseCheckIdQuery;
use Domain\Transcript\Query\TranscriptReleasePolicyQuery;
use Domain\Transcript\Query\TranscriptStandingChoicesQuery;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

final readonly class SisTranscriptReleasePolicyController
{
    public function __construct(private CommandBus $commands, private QueryBus $queries)
    {
    }

    public function checkId(): ResponseInterface
    {
        return new JsonResponse(["id" => $this->queries->execute(new TranscriptReleaseCheckIdQuery())->value]);
    }

    public function current(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptReleasePolicyQuery()));
    }

    public function standings(ServerRequest $request): ResponseInterface
    {
        $input = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new TranscriptStandingChoicesQuery(
            $input->optionalText('search', 80) ?? '',
            $input->optionalId('after'),
        )));
    }

    public function save(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (
            !is_array($body) || !array_key_exists("checks", $body)
            || !array_key_exists('standing_definitions', $body)
            || !is_array($body['standing_presentation'] ?? null)
        ) {
            throw new \InvalidArgumentException(
                \Codefy\Framework\Helpers\trans_html(
                    'Supply release checks, an explicit standing selection and its presentation choices.'
                ),
            );
        }
        $input = FormInput::from($request);
        $this->commands->execute(new SaveTranscriptReleasePolicyCommand(
            $input->integer("revision"),
            $input->values("checks", 12),
            $input->requiredBoolean("include_standing"),
            $body['standing_definitions'] === null ? null : $input->values('standing_definitions', 25),
            TranscriptStandingPresentation::fromArray($body['standing_presentation']),
            $this->holdRules($body),
        ));
        return new JsonResponse($this->queries->execute(new SavedTranscriptReleasePolicyQuery()));
    }

    /**
     * Hold codes that block official transcripts and an optional balance limit. A body without them keeps the saved
     * rules, so a client that doesn't know about them can't clear them.
     *
     * @param array<mixed> $body
     */
    private function holdRules(#[\SensitiveParameter] array $body): ?TranscriptHoldRules
    {
        if (!array_key_exists('hold_rules', $body)) {
            return null;
        }
        $rules = $body['hold_rules'];
        if (
            !is_array($rules) || !is_array($rules['hold_codes'] ?? null) || !array_is_list($rules['hold_codes'])
            || !array_key_exists('balance_limit', $rules)
        ) {
            throw new \InvalidArgumentException('Supply the hold codes and the balance limit, or no limit.');
        }
        $limit = $rules['balance_limit'];
        if ($limit !== null) {
            $amount = is_array($limit) ? filter_var($limit['amount_minor'] ?? null, FILTER_VALIDATE_INT) : false;
            if ($amount === false || !is_string($limit['currency'] ?? null)) {
                throw new \Domain\Shared\Exception\ValidationException([[
                    'field' => 'balance_limit',
                    'message' => \Codefy\Framework\Helpers\trans(
                        'Enter a balance limit of zero or more and a three-letter currency code.'
                    ),
                ]]);
            }
            $limit = ['amount_minor' => $amount, 'currency' => strtoupper(trim($limit['currency']))];
        }
        return new TranscriptHoldRules($rules['hold_codes'], $limit);
    }
}
