<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptLayout;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;
use Domain\Transcript\ValueObject\TranscriptReleasePolicy;
use Domain\Transcript\ValueObject\TranscriptStandingPresentation;
use Domain\Transcript\ValueObject\TranscriptPursuitSelection;

/** Reads retained originals only; no rendering, academic replay, access audit or delivery side effect. */
final readonly class TranscriptArtifactReader
{
    public const int MAX_CIPHERTEXT = 13 * 1024 * 1024;

    public function __construct(private MessageCipher $cipher)
    {
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed> */
    public function prepared(#[\SensitiveParameter] array $row): array
    {
        $p = $this->payload($row);
        // Preserve genuine earlier artifacts; absence means unrecorded, never an inferred confirmation.
        $hasReleaseReview = array_key_exists('release_review', $p);
        $hasHolds = array_key_exists('release_holds', $p);
        if (
            count($p) !== 6 + (int) $hasReleaseReview + (int) $hasHolds || array_diff(
                array_keys($p),
                ['revision', 'academic_revision', 'document', 'pdf', 'html', 'html_hash', 'release_review',
                    'release_holds']
            ) !== [] || ($hasHolds && !$hasReleaseReview) ||
            ($hasReleaseReview && !is_array($p['release_review'])) || !is_array($p['document'] ?? null) ||
            ($p['document']['document_id'] ?? null) !== $row['id'] ||
            ($p['document']['issued_at'] ?? null) !== $row['created_at'] ||
            ($p['document']['preview'] ?? null) !== false || !is_array($p['document']['presentation'] ?? null) ||
            !is_string($p['pdf'] ?? null) || strlen($p['pdf']) > 6 * 1024 * 1024 ||
            !is_string($p['html'] ?? null) || trim($p['html']) === '' || strlen($p['html']) > 1024 * 1024 ||
            !mb_check_encoding($p['html'], 'UTF-8')
        ) {
            throw new \RuntimeException('The prepared transcript could not be verified.');
        }
        foreach (['revision', 'academic_revision', 'html_hash'] as $key) {
            if (!is_string($p[$key] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $p[$key]) !== 1) {
                throw new \RuntimeException('The prepared transcript has invalid integrity references.');
            }
        }
        $this->workScope($p['document']);
        if ($hasReleaseReview) {
            TranscriptReleasePolicy::validateEvidence(
                $p['release_review'],
                'preparation',
                $row['actor_id'],
                $row['created_at']
            );
        }
        if (isset($p['document']['standing'])) {
            $this->standing(
                $p['document']['standing'],
                $p['release_review']['policy']['standing_presentation'] ?? null,
                TranscriptPursuitSelection::retained($p['document'])
            );
        }
        if ($hasHolds) {
            self::holds($p['release_holds'], $row['actor_id'], $row['created_at']);
        }
        TranscriptLayout::fromArray($p['document']['presentation']);
        if (!hash_equals($p['html_hash'], hash('sha256', $p['html']))) {
            throw new \RuntimeException('The stored accessible transcript failed verification.');
        }
        return $p + ['release_review' => null, 'release_holds' => null];
    }

    /**
     * Validate retained hold evidence: what held the transcript and who released it, if anyone did.
     *
     * @param mixed $evidence
     */
    private static function holds(mixed $evidence, string $actor, string $at): void
    {
        if (
            !is_array($evidence) || count($evidence) !== 3
            || array_diff(array_keys($evidence), ['evaluated_at', 'holds', 'released']) !== []
            || ($evidence['evaluated_at'] ?? null) !== $at
        ) {
            throw new CorruptHistoryException();
        }
        TranscriptReleaseHolds::validate($evidence['holds']);
        $released = $evidence['released'];
        $invalidRelease = !is_array($released) || count($released) !== 2
        || ($released['actor_id'] ?? null) !== $actor
        || !is_string($released['reason'] ?? null)
        || new TranscriptHoldRelease($released['reason'])->reason !== $released['reason'];
        if ($evidence['holds'] === [] ? $released !== null : $invalidRelease) {
            throw new CorruptHistoryException();
        }
    }

    private function workScope(array $document): void
    {
        if (isset($document['programs']) && !isset($document['work_scope']['assignment_ids'])) {
            throw new CorruptHistoryException();
        }
        if (isset($document['work_scope'])) {
            $scope = $document['work_scope'];
            if (
                !is_array($scope) || ($scope['basis'] ?? null) !== 'recorded_ownership'
                || ($document['purpose'] ?? 'academic') !== 'academic'
            ) {
                throw new CorruptHistoryException();
            }
            if (isset($scope['assignment_ids'])) {
                $ids = TranscriptPursuitSelection::retained($document);
                $members = $document['programs'] ?? null;
                if (
                    count($scope) !== 2 || count($ids) < 2 || $scope['assignment_ids'] !== $ids
                    || !is_array($members) || !array_is_list($members) || count($members) !== count($ids)
                    || array_column(array_column($members, 'work_scope'), 'assignment_id') !== $ids
                    || array_intersect(['program', 'catalog', 'program_verification'], array_keys($document)) !== []
                ) {
                    throw new CorruptHistoryException();
                }
                foreach ($members as $member) {
                    if (
                        !is_array($member) || count($member) !== 4 || isset($member['programs'])
                        || !isset($member['work_scope']['assignment_id'])
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $this->workScope($member);
                }
                return;
            }
            if (
                !is_array($scope) || count($scope) !== 5
                || ($scope['basis'] ?? null) !== 'recorded_ownership'
                || ($scope['assignment_id'] ?? null) !==
                    ($document['program_verification']['assignment_id'] ?? null)
                || !is_string($scope['assignment_id'] ?? null) || !is_string($scope['entry_term_id'] ?? null)
                || !is_string($scope['entry_term_code'] ?? null)
                || !is_bool($scope['entry_term_label_retained'] ?? null)
                || isset($document['programs'])
            ) {
                throw new CorruptHistoryException();
            }
            new EntityId($scope['assignment_id']);
            new EntityId($scope['entry_term_id']);
        }
    }

    private function standing(array $standing, ?array $choice, array $ids): void
    {
        if ($choice !== ($standing['presentation'] ?? null)) {
            throw new CorruptHistoryException();
        }
        if (isset($standing['pursuits'])) {
            if (
                !is_array($standing['pursuits']) || !array_is_list($standing['pursuits'])
                || count($ids) < 2 || array_column($standing['pursuits'], 'assignment_id') !== $ids
            ) {
                throw new CorruptHistoryException();
            }
            foreach ($standing['pursuits'] as $member) {
                if (
                    !is_array($member['standing'] ?? null) || isset($member['standing']['pursuits'])
                    || ($member['standing']['pursuit_id'] ?? null) !== $member['assignment_id']
                    || ($member['standing']['through'] ?? null) !== ($standing['through'] ?? null)
                ) {
                    throw new CorruptHistoryException();
                }
                $this->standing($member['standing'], $choice, []);
            }
        } elseif (
            $choice !== null && TranscriptStandingPresentation::fromArray($choice)->apply($standing) !== $standing
        ) {
            throw new CorruptHistoryException();
        }
    }

    /** @param array<string,mixed> $row
     * @param array<string,mixed> $payload */
    public function pdf(#[\SensitiveParameter] array $row, #[\SensitiveParameter] array $payload): string
    {
        $bytes = base64_decode($payload['pdf'], true);
        if (
            $bytes === false || strlen($bytes) > 4 * 1024 * 1024 || !str_starts_with($bytes, '%PDF-') ||
            !is_string($row['pdf_hash'] ?? null) || !hash_equals($row['pdf_hash'], hash('sha256', $bytes))
        ) {
            throw new \RuntimeException('The stored transcript document failed verification.');
        }
        return $bytes;
    }

    /** @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function payload(#[\SensitiveParameter] array $row): array
    {
        if (
            !is_string($row['encrypted_content'] ?? null) ||
            strlen($row['encrypted_content']) > self::MAX_CIPHERTEXT
        ) {
            throw new \LengthException('The stored transcript exceeds its supported artifact size.');
        }
        $packet = $this->cipher->open($row['encrypted_content']);
        if (strlen($packet) > 6 * 1024 * 1024) {
            throw new \RuntimeException('The stored transcript exceeds its supported artifact size.');
        }
        return json_decode($packet, true, 32, JSON_THROW_ON_ERROR);
    }

    /** @param array<string,mixed> $context */
    private function policy(array $context): TranscriptReleasePolicy
    {
        return TranscriptReleasePolicy::fromArray($context['release_policy']);
    }

    /** @param array<string,mixed> $input */
    private function confirmation(array $input): ?TranscriptReleaseConfirmation
    {
        return ($input['release_confirmation'] ?? null) === null ? null :
        TranscriptReleaseConfirmation::fromArray($input['release_confirmation']);
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed> */
    public function delivery(#[\SensitiveParameter] array $row): array
    {
        $data = $this->payload($row);
        $hasReleaseReview = array_key_exists('release_review', $data);
        $hasHolds = array_key_exists('release_holds', $data);
        if (
            count($data) !== 2 + (int) $hasReleaseReview + (int) $hasHolds || ($hasHolds && !$hasReleaseReview) ||
            !is_array($data['request'] ?? null) ||
            !is_array($data['result'] ?? null) || ($data['request']['document_id'] ?? null) !== $row['document_id'] ||
            ($data['result']['document_id'] ?? null) !== $row['document_id'] ||
            ($data['result']['operation_id'] ?? null) !== $row['id'] ||
            ($hasReleaseReview && !is_array($data['release_review']))
        ) {
            throw new \RuntimeException('The retained delivery evidence is invalid.');
        }
        if ($hasReleaseReview) {
            TranscriptReleasePolicy::validateEvidence(
                $data['release_review'],
                'delivery',
                $row['actor_id'],
                $row['created_at']
            );
            $this->policy(['release_policy' => $data['release_review']['policy']])->confirm(
                'delivery',
                $this->confirmation($data['request'])
            );
        } elseif (($data['request']['release_confirmation'] ?? null) !== null) {
            throw new \RuntimeException('The delivery has no evidence for its institutional checks.');
        }
        if ($hasHolds) {
            self::holds($data['release_holds'], $row['actor_id'], $row['created_at']);
            if (($data['request']['hold_release'] ?? null) !== ($data['release_holds']['released']['reason'] ?? null)) {
                throw new CorruptHistoryException();
            }
        } elseif (($data['request']['hold_release'] ?? null) !== null) {
            throw new CorruptHistoryException();
        }
        return $data + ['release_review' => null, 'release_holds' => null];
    }
}
