<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Catalog\ProgramPublication;
use Domain\Catalog\ValueObject\ClassificationSnapshot;
use Domain\Catalog\ValueObject\ProgramDefinition;
use Domain\Catalog\ValueObject\ProgramPublicationId;
use Domain\Catalog\ValueObject\ProgramSpecializationSnapshot;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\Repository\SqlProgramDefinitionRepository;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;

final readonly class SqlProgramPublicationRecovery
{
    private SqlProjectionRecoveryEvidence $evidence;
    private const int MAX_RELEASES = 200;
    private const array COMPANIONS = [
        'sis_program_catalog_details', 'sis_program_catalog_ownership', 'sis_program_specialization_contexts',
    ];

    public function __construct(
        private SqlRecords $sql,
        private HistoricalEventStore $history,
        private SqlProgramDefinitionRepository $definitions,
        private MaintenanceMode $maintenance,
        private UnitOfWork $transactions,
    ) {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    public function run(EntityId $program, bool $apply, int $limit): string
    {
        if ($limit < 1 || $limit > 2000) {
            throw new InvalidArgumentException();
        }
        $window = $apply ? $this->maintenance->status() : null;
        if ($apply && $window?->status !== 'down') {
            return 'maintenance_required';
        }
        $budget = new HistoryReadBudget(maximumEvents: $limit, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        return $this->transactions->run(function () use ($program, $apply, $window, $budget): string {
            if ($this->sql->tableExists('event_store')) {
                throw new CorruptHistoryException();
            }
            $id = $program->value;
            $identity = $this->evidence->row('sis_programs', $id);
            if ($identity === null) {
                return 'not_found';
            }
            if ($apply) {
                $this->sql->lock('sis_programs', $id, 'id');
                if ($this->evidence->row('sis_programs', $id) !== $identity) {
                    throw new ConcurrentModificationException();
                }
            }
            $root = ProgramPublication::root(new ProgramPublicationId($id));
            $stream = new StreamReference($root->aggregateId(), 'program_publication');
            $inventory = $this->inventory($program);
            $heads = $this->sql->rows('sis_history_streams', [
                'stream_type' => $stream->type, 'aggregate_id' => $id,
            ], 1);
            if ($heads === []) {
                $page = $budget->page($this->history, $stream);
                $this->assertInventory($inventory, []);
                if ($page->throughVersion !== 0 || $page->events !== []) {
                    throw new CorruptHistoryException();
                }
                return 'unrecorded';
            }
            $anchor = $this->evidence->anchor($stream);
            [$releases, $years, $receipts] = $this->replay($root, $stream, $anchor, $budget);
            $this->assertInventory($inventory, $releases);
            $stamp = $this->evidence->verifyReceipts($receipts, $budget);
            $plans = [];
            foreach ($releases as $version => $publication) {
                $budget->checkTime();
                $current = $years[$publication['academic_year_id']]['version_id'] === $version;
                array_push($plans, ...$this->plans($program, new EntityId($version), $publication, $current));
            }
            if ($inventory !== $this->inventory($program)) {
                throw new ConcurrentModificationException();
            }
            $repair = new SqlProjectionRowRepair($this->sql, $this->evidence);
            $changed = false;
            foreach ($plans as $plan) {
                $budget->checkTime();
                $changed = $repair->changed($plan) || $changed;
                if ($apply) {
                    $repair->apply($plan);
                } else {
                    $table = array_key_first($plan);
                    $item = $plan[$table];
                    if ($this->evidence->row($table, $item['wanted']['id']) !== $item['before']) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            if ($apply) {
                $this->assertInventory($this->inventory($program), $releases);
                foreach ($releases as $version => $publication) {
                    $expected = array_intersect_key($publication, array_flip([
                        'program_id', 'academic_year_id', 'academic_year_code',
                        'catalog_revision', 'stream_version', 'definition', 'specializations',
                    ]));
                    $actual = $this->definitions->retained(new EntityId($version));
                    if (
                        $actual === null ||
                        ProtectedEventCodec::canonical($actual) !== ProtectedEventCodec::canonical($expected)
                    ) {
                        throw new CorruptHistoryException();
                    }
                }
            }
            if (
                $this->evidence->row('sis_programs', $id) !== $identity ||
                $this->evidence->anchor($stream) !== $anchor ||
                $this->evidence->receiptStamp($receipts, $budget) !== $stamp ||
                ($window !== null && $window->revision() !== $this->maintenance->status()->revision())
            ) {
                throw new ConcurrentModificationException();
            }
            $budget->checkTime();
            return $changed ? ($apply ? 'applied' : 'needs_reconciliation') : 'ready';
        });
    }

    private function replay(
        ProgramPublication $root,
        StreamReference $stream,
        array $anchor,
        HistoryReadBudget $budget,
    ): array {
        $releases = $years = $receipts = [];
        $cursor = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            if ($page->throughVersion !== (int) $anchor['version']) {
                throw new ConcurrentModificationException();
            }
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                $publication = $stored->event->payload();
                $version = $publication['version_id'];
                $year = $publication['academic_year_id'];
                $previous = $years[$year] ?? null;
                if (
                    isset($releases[$version]) || $stored->operation?->value !== $version ||
                    $stored->context->origin !== 'command' || $stored->context->actor === null ||
                    $stored->context->correlation?->value !== $version || $stored->context->reason === null ||
                    $publication['previous_catalog_id'] !== ($previous['version_id'] ?? null) ||
                    $publication['catalog_revision'] <= ($previous['catalog_revision'] ?? 0)
                ) {
                    throw new CorruptHistoryException();
                }
                $publication['program_id'] = (string) $stream->aggregateId;
                $publication['stream_version'] = $stored->event->playhead();
                $publication['definition'] = ProgramDefinition::fromArray($publication['definition'])->describe();
                $releases[$version] = $years[$year] = $publication;
                if (count($releases) > self::MAX_RELEASES) {
                    throw new HistoryReadLimitException();
                }
                SqlProjectionRecoveryEvidence::registerReceipt($receipts, $stored, $anchor['id']);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($releases === [] || $root->playhead() !== (int) $anchor['version']) {
            throw new CorruptHistoryException();
        }
        return [$releases, $years, $receipts];
    }

    private function inventory(EntityId $program): array
    {
        $inventory = [];
        foreach (['sis_program_catalogs', ...self::COMPANIONS] as $table) {
            $rows = $this->sql->rows($table, ['program_id' => $program->value], self::MAX_RELEASES + 1);
            if (count($rows) > self::MAX_RELEASES) {
                throw new HistoryReadLimitException();
            }
            $inventory[$table] = array_column($rows, null, 'id');
            ksort($inventory[$table], SORT_STRING);
        }
        return $inventory;
    }

    private function assertInventory(array $inventory, array $releases): void
    {
        foreach ($inventory as $table => $rows) {
            foreach ($rows as $row) {
                if (isset($releases[$row['id']])) {
                    continue;
                }
                if (
                    $table !== 'sis_program_catalogs' || (string) $row['published'] !== '0' ||
                    (string) $row['is_current'] !== '0' ||
                    $this->sql->rows('sis_program_catalog_sites', ['catalog_id' => $row['id']], 1) !== []
                ) {
                    throw new CorruptHistoryException();
                }
            }
        }
    }

    private function plans(EntityId $program, EntityId $version, array $publication, bool $current): array
    {
        $id = $version->value;
        $year = $publication['academic_year_id'];
        $position = $publication['stream_version'];
        $revision = $publication['catalog_revision'];
        $definition = ProgramDefinition::fromArray($publication['definition']);
        $specializations = new ProgramSpecializationSnapshot($publication['specializations']);
        $catalog = $this->evidence->row('sis_program_catalogs', $id);
        $key = ['program_id' => $program->value, 'year_id' => $year, 'revision' => $revision];
        $sameRevision = $this->sql->rows('sis_program_catalogs', $key, 2);
        if (
            $specializations->data['program_id'] !== $program->value ||
            $this->evidence->row('sis_catalog_years', $year) === null ||
            $this->evidence->row('sis_academic_years', $year) === null ||
            ($catalog !== null && $catalog['program_id'] !== $program->value) ||
            ($sameRevision !== [] && array_column($sameRevision, 'id') !== [$id])
        ) {
            throw new CorruptHistoryException();
        }
        $wanted = [
            'id' => $id, 'published' => 1, 'is_current' => (int) $current,
            'program_code' => $definition->code, 'program_title' => $definition->title,
        ] + $key;
        $plans = [['sis_program_catalogs' => ['before' => $catalog, 'wanted' => $wanted]]];
        $companions = [
            'sis_program_catalog_details' => SqlProgramDefinitionRepository::detailRow(
                $program,
                $version,
                $publication['academic_year_code'],
                $position,
                $definition,
            ),
            'sis_program_catalog_ownership' => SqlProgramDefinitionRepository::ownershipRow(
                $program,
                $version,
                $position,
                $definition,
            ),
            'sis_program_specialization_contexts' => SqlProgramDefinitionRepository::specializationRow(
                $program,
                $version,
                $position,
                $specializations,
            ),
        ];
        foreach ($companions as $table => $wanted) {
            $before = $this->evidence->row($table, $id);
            if ($before !== null && ($wanted === null || $before['program_id'] !== $program->value)) {
                throw new CorruptHistoryException();
            }
            if ($wanted !== null) {
                $plans[] = [$table => ['before' => $before, 'wanted' => $wanted]];
            }
        }
        return [...$plans, ...$this->sitePlans($version, $definition)];
    }

    private function sitePlans(EntityId $version, ProgramDefinition $definition): array
    {
        $table = 'sis_program_catalog_sites';
        $rows = $this->sql->rows($table, ['catalog_id' => $version->value], 21);
        $before = array_column($rows, null, 'campus_id');
        $expected = $definition->classifications->additionalCampuses;
        $campuses = array_map(static fn (ClassificationSnapshot $site): string => $site->id->value, $expected);
        if (count($before) !== count($rows) || array_diff(array_keys($before), $campuses) !== []) {
            throw new CorruptHistoryException();
        }
        $plans = [];
        foreach ($expected as $site) {
            $row = $before[$site->id->value] ?? null;
            $plans[] = [$table => ['before' => $row, 'wanted' => [
                'id' => $row['id'] ?? EntityId::generate()->value,
                'catalog_id' => $version->value,
                'campus_id' => $site->id->value,
                'campus_code' => $site->code,
                'campus_title' => $site->title,
            ]]];
        }
        return $plans;
    }
}
