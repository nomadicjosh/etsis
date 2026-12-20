<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\Command\AddLedgerAccountCommand;
use Domain\Finance\Command\ConfirmBillingBatchCommand;
use Domain\Finance\Command\DefineBillingRuleCommand;
use Domain\Finance\Command\PostJournalCommand;
use Domain\Finance\Command\RetireBillingRuleCommand;
use Domain\Finance\Command\ReverseAccountEntryCommand;
use Domain\Finance\Command\ReverseJournalCommand;
use Domain\Finance\Enum\BillingBasis;
use Domain\Finance\Query\AccountEntryReversedQuery;
use Domain\Finance\Query\BillingBatchConfirmationQuery;
use Domain\Finance\Query\BillingBatchReceiptQuery;
use Domain\Finance\Query\BillingBatchReviewQuery;
use Domain\Finance\Query\BillingRuleQuery;
use Domain\Finance\Query\BillingRuleRetiredQuery;
use Domain\Finance\Query\JournalQuery;
use Domain\Finance\Query\JournalReversedQuery;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\BillingRuleId;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

/**
 * Commands return nothing, so a retry's "already_recorded" status is read just before the command is sent.
 */
final readonly class SisLedgerController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
    ) {
    }

    public function account(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $id = EntityId::generate();
        $this->commands->execute(new AddLedgerAccountCommand(
            $id,
            $f->text("code", 80),
            $f->text("title"),
            $f->text("currency", 3),
            $f->optionalText("kind", 16),
        ));

        return new JsonResponse(["id" => $id->value], 201);
    }

    public function post(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $currency = $f->text("currency", 3);
        $lines = array_map(
            static fn(FormInput $l): array => [
                "account_id" => $l->id("account_id"),
                "amount" => new Money(
                    $l->integer("amount_minor", -Money::MAX_MINOR, Money::MAX_MINOR),
                    $currency,
                ),
            ],
            $f->items("lines"),
        );
        // The operation is the journal's identifier.
        $operation = $f->id("operation_id");
        $this->commands->execute(new PostJournalCommand(
            $operation,
            $f->text("reference", 80),
            $f->date("posted_on"),
            $lines,
            $f->bodyText("reason"),
        ));

        return new JsonResponse(["id" => $operation->value], 201);
    }

    public function reverse(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $journal = new JournalId($id);
        $position = $f->integer("position", 1);
        $reason = $f->bodyText("reason");
        $reversed = $this->queries->execute(new JournalReversedQuery($journal));
        $this->commands->execute(new ReverseJournalCommand($journal, $position, $reason));

        return new JsonResponse(["status" => $reversed ? "already_recorded" : "reversed"]);
    }

    public function reverseEntry(
        ServerRequest $request,
        string $id,
        string $operation,
    ): ResponseInterface {
        $f = FormInput::from($request);
        $account = new AccountId($id);
        $entry = new EntityId($operation);
        $position = $f->integer("position", 1);
        $reason = $f->bodyText("reason");
        $reversed = $this->queries->execute(new AccountEntryReversedQuery($account, $entry));
        $this->commands->execute(new ReverseAccountEntryCommand($account, $entry, $position, $reason));

        return new JsonResponse(["status" => $reversed ? "already_recorded" : "reversed"]);
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new JournalQuery(new JournalId($id))));
    }

    public function defineBillingRule(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        if ($f->text("kind", 12) !== "fee") {
            throw new ValidationException([[
                "field" => "kind",
                "message" => trans("Use tuition schedules for tuition pricing."),
            ]]);
        }
        // The operation is the billing rule's identifier.
        $operation = $f->id("operation_id");
        $this->commands->execute(new DefineBillingRuleCommand(
            $operation,
            $f->id("term_id"),
            $f->optionalId("program_id"),
            $f->text("name"),
            $f->text("kind", 12),
            new Money($f->integer("amount_minor", 1), $f->text("currency", 3)),
            $f->bodyText("reason"),
            BillingBasis::tryFrom($f->optionalText("pricing_basis", 24) ?? "term") ??
                throw new ValidationException([
                    [
                        "field" => "pricing_basis",
                        "message" => trans("Choose flat per term or per registered credit."),
                    ],
                ]),
        ));

        return new JsonResponse(["id" => $operation->value], 201);
    }

    public function billingRule(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BillingRuleQuery(new BillingRuleId($id))));
    }

    public function retireBillingRule(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $rule = new BillingRuleId($id);
        $position = $f->integer("position", 1);
        $reason = $f->bodyText("reason");
        $retired = $this->queries->execute(new BillingRuleRetiredQuery($rule));
        $this->commands->execute(new RetireBillingRuleCommand($rule, $position, $reason));

        return new JsonResponse(["status" => $retired ? "already_recorded" : "retired"]);
    }

    public function reviewBills(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $students = array_map(
            static fn(FormInput $s): EntityId => $s->id("student_id"),
            $f->items("students", BillingBatchReviewQuery::MAX_STUDENTS),
        );
        return new JsonResponse(
            $this->queries->execute(new BillingBatchReviewQuery($f->id("term_id"), $students, $f->bodyText("reason"))),
        );
    }

    public function billingReceipt(string $reference): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new BillingBatchReceiptQuery(new EntityId($reference))));
    }

    public function confirmBills(#[\SensitiveParameter] ServerRequest $request): ResponseInterface
    {
        $token = FormInput::from($request)->text("review_token", 600000);
        $this->commands->execute(new ConfirmBillingBatchCommand($token));

        return new JsonResponse($this->queries->execute(new BillingBatchConfirmationQuery($token)));
    }
}
