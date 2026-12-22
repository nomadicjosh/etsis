<?php

declare(strict_types=1);

namespace Domain\Shared\Operations;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Throwable;

/** Explicit owner-bound reviews of a closed operation catalog. No command text or raw output. */
final readonly class ConsoleOperationService
{
    public function __construct(
        private ConsolePolicy $policy,
        private ConsoleReceiptStorage $receipts,
        private ConsoleLauncher $launcher,
        private MaintenanceMode $maintenance,
        private AccessRepository $permissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
    ) {
    }

    private function authorize(): EntityId
    {
        $actor = $this->access->requirePermission('admin:dashboard');
        if (
            !$this->policy->enabled || !$this->permissions->isSuper($actor->value)
            || !$this->permissions->allows($actor->value, 'admin:dashboard')
            || $actor->value !== $this->access->authenticatedUserId()->value
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    public function available(): bool
    {
        try {
            $this->authorize();
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function listing(?EntityId $after = null): array
    {
        $actor = $this->authorize();
        $page = $this->receipts->page($actor, $after);
        $state = $this->maintenance->status();
        if ($this->authorize()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return [
            'maintenance' => $state->status, 'retry_after' => $state->retryAfter,
            'runner_ready' => $this->launcher->ready(),
            'items' => array_map(
                fn(array $r): array => ConsolePolicy::describe($r, $this->clock->now()->getTimestamp()),
                $page['items'],
            ),
            'next_after' => $page['next_after'],
        ];
    }

    private function previous(?string $previous, EntityId $actor): ?array
    {
        if ($previous === null) {
            return null;
        }
        $r = $this->receipts->find(new EntityId($previous));
        if ($r === null || $r['actor'] !== $actor->value || !ConsolePolicy::describe($r)['can_continue']) {
            throw new AccessDeniedException();
        }
        return $r;
    }

    public function review(string $action, string $reason, int $retryAfter = 300, ?EntityId $previous = null): array
    {
        $actor = $this->authorize();
        $reason = trim($reason);
        if (
            !in_array($action, ConsolePolicy::ACTIONS, true) || $reason === '' || !mb_check_encoding($reason, 'UTF-8')
            || mb_strlen($reason) > 500 || preg_match('/[\x00-\x1f\x7f]/', $reason)
            || $retryAfter < 30 || $retryAfter > 3600
            || ($action !== 'maintenance_down' && $retryAfter !== 300)
            || ($previous !== null && $action !== 'history_verify')
        ) {
            throw new InvalidArgumentException('Review a supported operation with a reason and valid retry interval.');
        }
        $this->previous($previous?->value, $actor);
        $plan = [
            'kind' => 'browser_operation', 'id' => EntityId::generate()->value,
            'actor' => $actor->value, 'action' => $action,
            'reason' => $reason, 'retry_after' => $retryAfter,
            'revision' => ConsolePolicy::revision($this->maintenance->status()),
            'previous' => $previous?->value, 'created_at' => $this->clock->now()->getTimestamp(),
        ];
        if ($this->authorize()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return ['action' => $action, 'reason' => $reason, 'retry_after' => $retryAfter,
            'continuation' => $previous !== null,
            'review_token' => $this->cipher->seal(json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))];
    }

    private function plan(#[\SensitiveParameter] string $token, EntityId $actor): array
    {
        try {
            if (strlen($token) > 8192) {
                throw new InvalidArgumentException();
            }
            $p = json_decode($this->cipher->open($token), true, 4, JSON_THROW_ON_ERROR);
            if (
                !is_array($p) || count($p) !== 9 || ($p['kind'] ?? null) !== 'browser_operation'
                || !is_string($p['id'] ?? null)
                || !is_string($p['actor'] ?? null) || $p['actor'] !== $actor->value
                || !in_array($p['action'] ?? null, ConsolePolicy::ACTIONS, true)
                || !is_string($p['reason'] ?? null) || !is_int($p['retry_after'] ?? null)
                || !is_int($p['created_at'] ?? null) || !is_string($p['revision'] ?? null)
                || !array_key_exists('previous', $p) || ($p['previous'] !== null && !is_string($p['previous']))
            ) {
                throw new InvalidArgumentException();
            }
            new EntityId($p['id']);
            return $p;
        } catch (Throwable) {
            throw new AccessDeniedException();
        }
    }

    public function execute(#[\SensitiveParameter] string $token): array
    {
        $actor = $this->authorize();
        $plan = $this->plan($token, $actor);
        $id = new EntityId($plan['id']);
        $launch = $this->receipts->exclusively(function () use ($plan, $token, $actor, $id): bool {
            $r = $this->receipts->find($id);
            if ($r !== null) {
                if ($r['actor'] !== $actor->value || !hash_equals($r['token_hash'], hash('sha256', $token))) {
                    throw new AccessDeniedException();
                }
                return $r['status'] === 'prepared';
            }
            $age = $this->clock->now()->getTimestamp() - $plan['created_at'];
            if (
                $age < 0 || $age >= 1200
                    || $plan['revision'] !== ConsolePolicy::revision($this->maintenance->status())
            ) {
                throw new ConcurrentModificationException('Review the current operation again.');
            }
            $this->previous($plan['previous'], $actor);
            $this->transactions->run(function () use ($actor, $id): void {
                $this->permissions->lock();
                if ($this->authorize()->value !== $actor->value) {
                    throw new AccessDeniedException();
                }
                $this->audit->record($actor, 'operations.console_requested', $id);
                if ($this->authorize()->value !== $actor->value) {
                    throw new AccessDeniedException();
                }
            });
            $this->receipts->save($plan + ['token_hash' => hash('sha256', $token),
                'status' => 'prepared', 'result' => null]);
            return true;
        });
        if ($launch) {
            try {
                $this->launcher->launch($id);
            } catch (Throwable) {
                // A lost process result can never authorize another execution of an uncertain action.
            }
            $this->receipts->exclusively(function () use ($id): void {
                $r = $this->receipts->find($id);
                if (in_array($r['status'], ['prepared', 'running'], true)) {
                    $r['status'] = $r['status'] === 'prepared' ? 'failed' : 'uncertain';
                    $r['result'] = ['status' => 'not_verified'];
                    $this->receipts->save($r);
                }
            });
        }
        return $this->show($id);
    }

    /** Reads back an executed review's receipt for the same operator and token; records nothing. */
    public function executed(#[\SensitiveParameter] string $token): array
    {
        $actor = $this->authorize();
        $plan = $this->plan($token, $actor);
        $id = new EntityId($plan['id']);
        $r = $this->receipts->find($id);
        if ($r === null) {
            throw new RecordNotFoundException();
        }
        if ($r['actor'] !== $actor->value || !hash_equals($r['token_hash'], hash('sha256', $token))) {
            throw new AccessDeniedException();
        }
        return $this->show($id);
    }

    public function show(EntityId $id): array
    {
        $actor = $this->authorize();
        $r = $this->receipts->find($id);
        if ($r === null || $r['actor'] !== $actor->value || $this->authorize()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return ConsolePolicy::describe($r, $this->clock->now()->getTimestamp());
    }
    public function __debugInfo(): array
    {
        return ['operations' => '[private reviewed server operations]'];
    }
}
