<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException, ValidationException};
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\{Clock, ReviewProof};
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\InstitutionalSsoSettingsRepository;
use Domain\User\ValueObject\InstitutionalSsoConnection;

use function Codefy\Framework\Helpers\trans;

/** Reviewed operational configuration. Reviews contain hashes, never client secrets or pending credential copies. */
final readonly class InstitutionalSsoSettingsService
{
    public const string PERMISSION = 'admin:sso:configure';

    public function __construct(
        private InstitutionalSsoSettingsRepository $records,
        private InstitutionalSsoSettingsData $data,
        private AccessRepository $permissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
        private EmailVerificationPolicy $origin,
    ) {
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        if (
            ($expected !== null && $actor->value !== $expected->value)
            || $this->access->authenticatedUserId()->value !== $actor->value
            || !$this->permissions->allows($actor->value, self::PERMISSION)
            || !$this->permissions->allows($actor->value, 'admin:dashboard')
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    public function view(): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($actor): array {
            $this->permissions->lock();
            $this->authorize($actor);
            $items = [];
            $versions = [];
            foreach (['google', 'microsoft'] as $provider) {
                $row = $this->records->settings($provider, true);
                $items[] = $this->data->summary($row, $this->data->configuration($row)) + [
                    'callback_url' => $this->origin->origin() . '/auth/sso/' . $provider . '/callback/',
                ];
                $versions[$provider] = $this->data->revision($row);
                $this->audit->record($actor, 'sso.settings_read', new EntityId($row['id']));
            }
            $this->authorize($actor);
            foreach ($versions as $provider => $revision) {
                $this->unchanged($provider, $revision);
            }
            return ['items' => $items];
        });
    }

    public function review(
        string $provider,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->authorize();
        [$input, $reason] = $this->normalize($input, $reason);
        return $this->transactions->run(function () use ($actor, $provider, $version, $input, $reason): array {
            $this->permissions->lock();
            $this->authorize($actor);
            $row = $this->records->settings($provider, true);
            $old = $this->data->configuration($row);
            if ($version !== (int) $row['version']) {
                throw new ConcurrentModificationException();
            }
            $config = $this->prepare($provider, $input, $old);
            $source = $this->data->revision($row);
            $command = $this->command($provider, $version, $input, $reason);
            $revision = hash('sha256', $source . ':' . $command);
            $operation = EntityId::generate();
            $token = $this->proof->issue(
                'sso-settings',
                'save',
                new EntityId($row['id']),
                $actor,
                $operation,
                $revision
            );
            $this->audit->record($actor, 'sso.settings_reviewed', new EntityId($row['id']));
            $this->authorize($actor);
            $this->unchanged($provider, $source);
            $this->proof->validate(
                $token,
                'sso-settings',
                'save',
                new EntityId($row['id']),
                $actor,
                $operation,
                $revision
            );
            return ['operation_id' => $operation->value, 'review_token' => $token,
                'settings' => $this->data->summary($row, $config),
                'removing' => $input['remove_credentials'],
                'replacing_secret' => $input['client_secret'] !== ''];
        });
    }

    public function confirm(
        string $provider,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($provider, $version, $input, $reason, $operation, $token, false);
    }

    /**
     * Reads back an accepted save under the save's own permission, locks and proof checks. Records nothing.
     */
    public function confirmed(
        string $provider,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($provider, $version, $input, $reason, $operation, $token, true);
    }

    private function confirming(
        string $provider,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        $actor = $this->authorize();
        [$input, $reason] = $this->normalize($input, $reason);
        return $this->transactions->run(function () use (
            $provider,
            $version,
            $input,
            $reason,
            $operation,
            $token,
            $actor,
            $replay,
        ): array {
            $this->permissions->lock();
            $this->authorize($actor);
            $row = $this->records->settings($provider, true);
            $old = $this->data->configuration($row);
            $source = $this->data->revision($row);
            $command = $this->command($provider, $version, $input, $reason);
            $scope = new EntityId($row['id']);
            $receipt = $this->records->receipt($operation);
            if ($receipt !== null) {
                if ($receipt['actor_id'] !== $actor->value || $receipt['settings_id'] !== $scope->value) {
                    throw new AccessDeniedException();
                }
                $saved = $this->data->open($receipt);
                if (($saved['command'] ?? null) !== $command) {
                    throw new ConcurrentModificationException();
                }
                $this->proof->validate(
                    $token,
                    'sso-settings',
                    'save',
                    $scope,
                    $actor,
                    $operation,
                    $saved['revision'],
                    accepted: true
                );
                if (!$replay) {
                    $this->audit->record($actor, 'sso.settings_receipt_read', $scope);
                }
                $this->authorize($actor);
                $this->unchanged($provider, $source);
                if ($this->records->receipt($operation) !== $receipt) {
                    throw new ConcurrentModificationException();
                }
                return $saved['result'];
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Settings change not found.'));
            }
            $revision = hash('sha256', $source . ':' . $command);
            $this->proof->validate($token, 'sso-settings', 'save', $scope, $actor, $operation, $revision);
            if ($version !== (int) $row['version']) {
                throw new ConcurrentModificationException();
            }
            $config = $this->prepare($provider, $input, $old);
            $next = ['id' => $row['id'], 'provider' => $provider, 'version' => $version + 1];
            $next['protected_data'] = $this->data->seal($next, $config + ['actor_id' => $actor->value,
                'recorded_at' => $this->clock->now()->format('Y-m-d\TH:i:sP'), 'reason' => $reason]);
            $this->records->save($next, $version);
            $result = ['operation_id' => $operation->value, 'settings' => $this->data->summary($next, $config)];
            $receipt = ['id' => $operation->value, 'settings_id' => $scope->value, 'actor_id' => $actor->value];
            $receipt['protected_data'] = $this->data->seal($receipt, ['command' => $command,
                'revision' => $revision, 'result' => $result, 'reason' => $reason,
                'recorded_at' => $this->clock->now()->format('Y-m-d\TH:i:sP')]);
            $this->records->accept($receipt);
            $this->audit->record($actor, 'sso.settings_saved', $scope);
            $this->authorize($actor);
            $this->unchanged($provider, $this->data->revision($next));
            if ($this->records->receipt($operation) !== $receipt) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate($token, 'sso-settings', 'save', $scope, $actor, $operation, $revision);
            return $result;
        });
    }

    private function unchanged(string $provider, string $revision): void
    {
        $current = $this->records->settings($provider, true);
        $this->data->configuration($current);
        if (!hash_equals($revision, $this->data->revision($current))) {
            throw new ConcurrentModificationException();
        }
    }

    private function normalize(#[\SensitiveParameter] array $input, #[\SensitiveParameter] string $reason): array
    {
        $fields = ['enabled', 'students_enabled', 'remove_credentials', 'client_id',
            'client_secret', 'authority', 'email_domains'];
        $keys = array_keys($input);
        sort($keys);
        $expected = $fields;
        sort($expected);
        if (
            $keys !== $expected || !is_bool($input['enabled']) || !is_bool($input['students_enabled'])
            || !is_bool($input['remove_credentials']) || !is_string($input['client_id'])
            || !is_string($input['client_secret']) || !is_string($input['authority'])
            || !is_array($input['email_domains']) || !array_is_list($input['email_domains'])
            || count($input['email_domains']) > 20 || strlen($input['client_id']) > 191
            || strlen($input['client_secret']) > 512 || strlen($input['authority']) > 191
        ) {
            throw $this->invalid();
        }
        foreach ($input['email_domains'] as $domain) {
            if (!is_string($domain) || !InstitutionalSsoConnection::domain($domain)) {
                throw $this->invalid();
            }
        }
        if (count(array_unique($input['email_domains'])) !== count($input['email_domains'])) {
            throw $this->invalid();
        }
        sort($input['email_domains']);
        $reason = trim($reason);
        if (
            $reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 500
            || preg_match('/[\x00-\x1f\x7f]/u', $reason)
        ) {
            throw $this->invalid();
        }
        // Fixed key order gives exact retries a deterministic normalized instruction.
        return [array_replace(array_fill_keys($fields, null), $input), $reason];
    }

    private function prepare(
        string $provider,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] array $old,
    ): array {
        if ($input['remove_credentials']) {
            if (
                $input['enabled'] || $input['students_enabled'] || $input['client_id'] !== ''
                || $input['client_secret'] !== '' || $input['authority'] !== '' || $input['email_domains'] !== []
            ) {
                throw $this->invalid();
            }
            return ['enabled' => false, 'students_enabled' => false, 'connection' => null];
        }
        $prior = $old['connection'];
        if (
            $input['client_secret'] === '' && $prior !== null
            && ($prior['client_id'] !== $input['client_id'] || $prior['authority'] !== $input['authority'])
        ) {
            throw new ValidationException([['field' => 'client_secret', 'message' => trans(
                'Enter the client secret again when changing the client or institutional authority.'
            )]]);
        }
        $secret = $input['client_secret'] === '' ? ($prior['client_secret'] ?? '') : $input['client_secret'];
        new InstitutionalSsoConnection(
            $provider,
            $input['client_id'],
            $secret,
            $input['authority'],
            $input['email_domains']
        );
        return ['enabled' => $input['enabled'], 'students_enabled' => $input['students_enabled'], 'connection' => [
            'client_id' => $input['client_id'], 'client_secret' => $secret, 'authority' => $input['authority'],
            'email_domains' => $input['email_domains'],
            'trust_id' => $prior !== null && $prior['client_id'] === $input['client_id']
                && $prior['authority'] === $input['authority'] ? $prior['trust_id'] : EntityId::generate()->value,
        ]];
    }

    private function command(
        string $provider,
        int $version,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): string {
        return hash('sha256', json_encode([$provider, $version, $input, $reason], JSON_THROW_ON_ERROR));
    }

    private function invalid(): ValidationException
    {
        return new ValidationException([['field' => 'settings', 'message' => trans(
            'Enter complete institutional client settings, exact email domains and a reason for the change.'
        )]]);
    }

    public function __debugInfo(): array
    {
        return ['institutional_sign_in_settings' => '[protected]'];
    }
}
