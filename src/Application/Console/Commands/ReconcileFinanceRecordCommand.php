<?php

declare(strict_types=1);

namespace Application\Console\Commands;

use Codefy\Framework\Console\ConsoleCommand;
use Domain\Payments\Service\PaymentReceiptService;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlServiceFeeRepository;
use Infrastructure\Persistence\SqlFinanceRecoveryCopies;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

final class ReconcileFinanceRecordCommand extends ConsoleCommand
{
    public const string NAME = 'sis:recovery:finance-record';

    protected string $name = self::NAME;
    protected string $description = 'Inspect or restore one retained finance record from its protected recovery copy.';
    protected array $options = [
        ['policy', null, 'required', 'Fee policy purpose: application or transcript.'],
        ['payment', null, 'required', 'Original retained payment ULID.'],
        ['receipt', null, 'required', 'Original receipt delivery ULID.'],
        ['recipient', null, 'required', 'With --payment, select its student or payer receipt instead.'],
        ['apply', null, 'none', 'Restore the verified record during maintenance.'],
        ['json', null, 'none', 'Print a fixed status code.'],
    ];

    public function handle(): int
    {
        try {
            $selectors = array_filter([
                'policy' => $this->getOptions('policy'),
                'payment' => $this->getOptions('payment'),
                'receipt' => $this->getOptions('receipt'),
            ], static fn ($value): bool => $value !== null);
            $scope = array_key_first($selectors);
            $value = $selectors[$scope] ?? null;
            $recipient = $this->getOptions('recipient');
            if (
                count($selectors) !== 1 || !is_string($value) ||
                ($recipient !== null && ($scope !== 'payment' || !is_string($recipient)))
            ) {
                throw new InvalidArgumentException();
            }
            $id = $scope === 'policy' ? SqlServiceFeeRepository::policyId($value) : new EntityId($value);
            if ($recipient !== null) {
                $scope = 'receipt';
                $id = PaymentReceiptService::receiptId($id, $recipient);
            }
            $result = ['status' => $this->codefy->make(SqlFinanceRecoveryCopies::class)->recover(
                $scope,
                $id,
                $this->getOptions('apply') === true,
                $this->codefy->make(MaintenanceMode::class),
            )];
        } catch (InvalidArgumentException) {
            if ($recipient !== null) {
                $scope = 'receipt';
                $id = PaymentReceiptService::receiptId($id, $recipient);
            }
            $result = ['status' => 'invalid_input'];
        } catch (ConcurrentModificationException) {
            if ($recipient !== null) {
                $scope = 'receipt';
                $id = PaymentReceiptService::receiptId($id, $recipient);
            }
            $result = ['status' => 'changed'];
        } catch (Throwable) {
            if ($recipient !== null) {
                $scope = 'receipt';
                $id = PaymentReceiptService::receiptId($id, $recipient);
            }
            $result = ['status' => 'not_verified'];
        }

        if ($this->getOptions('json') === true) {
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);
        } else {
            $this->terminalRaw('Finance record recovery: ' . $result['status'] . '.');
        }

        return match ($result['status']) {
            'ready', 'applied' => self::SUCCESS,
            'invalid_input' => self::INVALID,
            'needs_reconciliation', 'changed', 'no_recovery_copy' => 3,
            default => self::FAILURE,
        };
    }
}
