<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Codefy\CommandBus\CommandBus;
use Codefy\Framework\Http\BaseController;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\Command\ConfirmAccountEntryDecisionCommand;
use Domain\Finance\Command\OpenStudentAccountCommand;
use Domain\Finance\Command\PostAccountEntryCommand;
use Domain\Finance\Enum\AccountEntryAction;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\PaymentMethod;
use Domain\Finance\Query\AccountDecisionReceiptQuery;
use Domain\Finance\Query\AccountEntryDecisionQuery;
use Domain\Finance\Query\AccountEntryHistoryQuery;
use Domain\Finance\Query\AccountEntryReceiptQuery;
use Domain\Finance\Query\AccountEntryRecordedQuery;
use Domain\Finance\Query\AccountEntryReviewQuery;
use Domain\Finance\Query\StudentAccountQuery;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Finance\ValueObject\RefundAllocation;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;

use function Codefy\Framework\Helpers\trans;

final class SisFinanceController extends BaseController
{
    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
    ) {
    }

    public function open(ServerRequest $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            throw new InvalidArgumentException(trans("A parsed form body is required."));
        }
        $id = new AccountId();
        $this->commands->execute(new OpenStudentAccountCommand(
            $id,
            new EntityId($this->text($data, "student_id")),
            new EntityId($this->text($data, "term_id")),
            $this->text($data, "currency"),
        ));

        return new JsonResponse(["id" => (string) $id], 201);
    }

    public function show(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StudentAccountQuery(new AccountId($id))));
    }

    public function post(ServerRequest $request, string $id): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            throw new InvalidArgumentException(trans("A parsed form body is required."));
        }
        $type = EntryType::tryFrom($this->text($data, "type"));
        $minor = $this->text($data, "amount_minor");
        if ($type === null || preg_match('/^[1-9][0-9]{0,9}$/D', $minor) !== 1) {
            throw new InvalidArgumentException(
                trans("A supported entry type and positive minor-unit amount are required."),
            );
        }
        $account = new AccountId($id);
        $operation = new EntityId($this->text($data, "operation_id"));
        $amount = new Money((int) $minor, $this->text($data, "currency"));
        $f = FormInput::from($request);
        $position = $f->integer("position", 1);
        $reason = $f->bodyText("reason");
        $details = $this->paymentDetails($f);
        // A command returns nothing, so whether this posting is new is read before it is sent.
        $recorded = $this->queries->execute(new AccountEntryRecordedQuery($account, $operation));
        $this->commands->execute(new PostAccountEntryCommand(
            $account,
            $operation,
            $type,
            $amount,
            $position,
            $reason,
            $details,
        ));

        return new JsonResponse(["status" => $recorded ? "already_recorded" : "posted"]);
    }

    public function reviewCorrection(ServerRequest $request, string $id, string $operation): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AccountEntryReviewQuery(
            AccountEntryAction::Correction,
            new AccountId($id),
            new EntityId($operation),
            amount: new Money($f->integer("amount_minor", 1, Money::MAX_MINOR), $f->text("currency", 3)),
            position: $f->integer("position", 1),
            reason: $f->bodyText("reason"),
            allocation: $this->refundAllocation($f),
        )));
    }

    public function reviewPosting(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $type =
        EntryType::tryFrom($f->text("type", 24)) ??
        throw new ValidationException([["field" => "type", "message" => trans("Choose charge, payment or refund.")]]);
        return new JsonResponse($this->queries->execute(new AccountEntryReviewQuery(
            AccountEntryAction::Posting,
            new AccountId($id),
            null,
            type: $type,
            amount: new Money($f->integer("amount_minor", 1, Money::MAX_MINOR), $f->text("currency", 3)),
            position: $f->integer("position", 1),
            reason: $f->bodyText("reason"),
            details: $this->paymentDetails($f),
            allocation: $this->refundAllocation($f),
        )));
    }

    public function decisionReceipt(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        $input = FormInput::from($request);
        $action = AccountEntryAction::tryFrom($input->text('purpose'));
        if ($action === null) {
            throw new ValidationException([[
                'field' => 'purpose',
                'message' => trans('Choose a reviewed account action.'),
            ]]);
        }
        return new JsonResponse($this->queries->execute(new AccountDecisionReceiptQuery(
            $action,
            new AccountId($id),
            $input->optionalId('source_operation_id'),
            $input->bodyText('review_token'),
        )));
    }

    public function commitPosting(#[\SensitiveParameter] ServerRequest $request, string $id): ResponseInterface
    {
        return $this->decide(AccountEntryAction::Posting, $request, $id, null);
    }

    public function commitCorrection(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $operation,
    ): ResponseInterface {
        return $this->decide(AccountEntryAction::Correction, $request, $id, $operation);
    }

    public function history(ServerRequest $request, string $id, string $operation): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AccountEntryHistoryQuery(
            new AccountId($id),
            new EntityId($operation),
            $f->optionalInteger("after") ?? 0,
            $f->optionalInteger("through_position"),
        )));
    }

    public function receipt(string $id, string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new AccountEntryReceiptQuery(new AccountId($id), new EntityId($operation)),
        ));
    }

    public function reviewPaymentDetails(ServerRequest $request, string $id, string $operation): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AccountEntryReviewQuery(
            AccountEntryAction::PaymentDetails,
            new AccountId($id),
            new EntityId($operation),
            details: $this->paymentDetails($f),
            position: $f->integer("position", 1),
            reason: $f->bodyText("reason"),
        )));
    }

    public function commitPaymentDetails(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $operation,
    ): ResponseInterface {
        return $this->decide(AccountEntryAction::PaymentDetails, $request, $id, $operation);
    }

    public function reviewReversal(ServerRequest $request, string $id, string $operation): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AccountEntryReviewQuery(
            AccountEntryAction::Reversal,
            new AccountId($id),
            new EntityId($operation),
            position: $f->integer("position", 1),
            reason: $f->bodyText("reason"),
        )));
    }

    public function commitReversal(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $operation,
    ): ResponseInterface {
        return $this->decide(AccountEntryAction::Reversal, $request, $id, $operation);
    }

    public function reviewChargeCredit(ServerRequest $request, string $id, string $operation): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AccountEntryReviewQuery(
            AccountEntryAction::ChargeCredit,
            new AccountId($id),
            new EntityId($operation),
            amount: new Money($f->integer("amount_minor", 1, Money::MAX_MINOR), $f->text("currency", 3)),
            position: $f->integer("position", 1),
            reason: $f->bodyText("reason"),
        )));
    }

    public function commitChargeCredit(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $operation,
    ): ResponseInterface {
        return $this->decide(AccountEntryAction::ChargeCredit, $request, $id, $operation);
    }

    public function reviewRefund(ServerRequest $request, string $id, string $operation): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new AccountEntryReviewQuery(
            AccountEntryAction::Refund,
            new AccountId($id),
            new EntityId($operation),
            amount: new Money($f->integer("amount_minor", 1, Money::MAX_MINOR), $f->text("currency", 3)),
            position: $f->integer("position", 1),
            reason: $f->bodyText("reason"),
            details: $this->paymentDetails($f),
            allocation: $this->refundAllocation($f),
        )));
    }

    public function commitRefund(
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        string $operation,
    ): ResponseInterface {
        return $this->decide(AccountEntryAction::Refund, $request, $id, $operation);
    }

    /** Confirm a reviewed decision, then read back the result it recorded. */
    private function decide(
        AccountEntryAction $action,
        #[\SensitiveParameter] ServerRequest $request,
        string $id,
        ?string $operation,
    ): ResponseInterface {
        $account = new AccountId($id);
        $source = $operation === null ? null : new EntityId($operation);
        $token = FormInput::from($request)->bodyText("review_token");
        $this->commands->execute(new ConfirmAccountEntryDecisionCommand($action, $account, $source, $token));

        return new JsonResponse(
            $this->queries->execute(new AccountEntryDecisionQuery($action, $account, $source, $token)),
        );
    }

    private function refundAllocation(FormInput $input): ?RefundAllocation
    {
        try {
            $values = $input->values("refund_allocations", RefundAllocation::MAX_PAYMENTS);
            return $values === [] ? null : new RefundAllocation($values);
        } catch (ValidationException $error) {
            throw $error;
        } catch (InvalidArgumentException) {
            throw new ValidationException([
                [
                    "field" => "refund_allocations",
                    "message" => trans("Choose up to ten recorded payments and a positive amount for each share."),
                ],
            ]);
        }
    }

    private function paymentDetails(FormInput $f): PaymentDetails
    {
        $method = $f->search("payment_method", 32);
        $method = $method === "" ? null : $method;
        $choice = $method === null ? null : PaymentMethod::tryFrom($method);
        if ($method !== null && $choice === null) {
            throw new ValidationException([
                ["field" => "payment_method", "message" => trans("Choose a supported payment method.")],
            ]);
        }
        return new PaymentDetails($choice, $f->search("payment_reference", 480));
    }

    /** @param array<string, mixed> $data */
    private function text(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key]) || trim($data[$key]) === "") {
            throw new InvalidArgumentException(trans("A required field is missing or invalid."));
        }

        return trim($data[$key]);
    }
}
