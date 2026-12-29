<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Registration\Service\PublishedSectionMeetingPlanReader;
use Domain\Scheduling\Service\OnlineMeetingJoin;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Infrastructure\Conferencing\ZoomMeetingGateway;
use Infrastructure\Persistence\Repository\SqlSectionInstructorRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\FictionalBigBlueButton;
use Tests\Support\OnlineMeetingsFixture;

/** Team teaching: every assigned instructor joins the class meeting as an instructor; the primary stays the owner. */
final class TeamTeachingMeetingsTest extends TestCase
{
    /** @var array{0:EntityId,1:EntityId}|null The additional instructor's account and person. */
    private ?array $partner = null;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/FictionalBigBlueButton.php';
        require_once dirname(__DIR__) . '/Support/OnlineMeetingsFixture.php';
    }

    /** A fictional additional instructor, assigned before the offering is published so it is retained there. */
    private function team(): callable
    {
        return function (\SisFixture $f, EntityId $section): void {
            $owner = $f->user();
            $person = $f->legacyPerson($owner, 'Fictional', 'Partner');
            $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($f->sql);
            $roles->assign(\Domain\Access\Enum\GrantKind::UserRole, $owner, $roles->roleNamed('faculty')->id, true);
            new SqlSectionInstructorRepository($f->sql)->add(
                $section,
                $owner,
                $person->id,
                $f->access->actor,
                '2026-08-01T17:00:00Z',
            );
            $this->partner = [$owner, $person->id];
        };
    }

    private function join(OnlineMeetingsFixture $f): OnlineMeetingJoin
    {
        $s = $f->school->sis;
        return new OnlineMeetingJoin(
            $f->repository,
            $f->data,
            $f->connections,
            $f->source,
            $f->school->service(),
            $s->access,
            $s->clock,
            new PublishedSectionMeetingPlanReader($f->school->plans, $f->school->history),
            $f->hosts,
        );
    }

    private function bbb(): array
    {
        $server = new FictionalBigBlueButton();
        $f = new OnlineMeetingsFixture($server->factory(), $this->team());
        $f->connection = new EntityId($f->connections->save(
            null,
            0,
            EntityId::generate(),
            'bbb',
            'Fictional classroom server',
            true,
            15,
            FictionalBigBlueButton::credentials(),
            'Qualified fictional server',
        )['id']);
        $review = $f->policies->review($f->school->section->id, 1, true, $f->connection, 'Assigned SIS instructor');
        $f->policies->commit($f->school->section->id, $review['review_token']);
        return [$f, $server];
    }

    /** @return array<string,string> */
    private function launch(OnlineMeetingJoin $join, OnlineMeetingsFixture $f, \Domain\Scheduling\Booking $b): array
    {
        parse_str(
            (string) parse_url($join->launch($f->school->sis->term, $b->occurrences[0]->id), PHP_URL_QUERY),
            $query,
        );
        return $query;
    }

    public function testEveryAssignedInstructorModeratesWhileStudentsStayViewersAndRemovalEndsAccessAtOnce(): void
    {
        [$f] = $this->bbb();
        $s = $f->school->sis;
        $primary = $s->access->actor;
        $b = $f->book();
        $f->worker->run();
        $f->school->publish();
        $join = $this->join($f);
        self::assertSame('MODERATOR', $this->launch($join, $f, $b)['role']);
        [$partner] = $this->partner;
        $s->access->actor = $partner;
        $s->access->staff = false;
        self::assertTrue($join->open($s->term, $b->occurrences[0]->id)['launch']);
        $team = $this->launch($join, $f, $b);
        self::assertSame('MODERATOR', $team['role']);
        self::assertNotSame('true', $team['guest'] ?? null);
        $s->access->actor = $primary;
        $s->access->staff = true;
        $viewerUser = $s->user();
        $viewer = $s->student($viewerUser);
        $s->service->register($viewer->id, $f->school->section->id, true);
        $s->access->actor = $viewerUser;
        $s->access->staff = false;
        self::assertSame('VIEWER', $this->launch($join, $f, $b)['role']);
        new SqlSectionInstructorRepository($s->sql)->end(
            $f->school->section->id,
            $partner,
            $primary,
            '2026-08-10T16:30:00Z',
        );
        $s->access->actor = $partner;
        try {
            $join->launch($s->term, $b->occurrences[0]->id);
            self::fail('A removed instructor joined the class meeting.');
        } catch (AccessDeniedException) {
        }
        $this->expectException(AccessDeniedException::class);
        $join->open($s->term, $b->occurrences[0]->id);
    }

    public function testZoomAlternativeHostsAreTheAdditionalInstructorsLinkedOnTheSameAccount(): void
    {
        $f = new OnlineMeetingsFixture(null, $this->team());
        [$partner, $person] = $this->partner;
        $f->gateway->hosts['partner-zoom'] = 'partnerZoomUser';
        $review = $f->hosts->review($person, $f->connection, 0, 'partner-zoom', true, 'Fictional partner host link');
        $f->hosts->commit($person, $review['review_token']);
        $f->gateway->calls = [];
        $b = $f->book();
        self::assertSame(1, $f->worker->run()['processed']);
        self::assertSame('ready', $f->job($b)['state']);
        self::assertSame('fictional-host', $f->gateway->plan['host_id']);
        self::assertSame(['partnerZoomUser'], $f->gateway->plan['alternative_hosts']);
        $f->school->publish();
        $s = $f->school->sis;
        $s->access->actor = $partner;
        $s->access->staff = false;
        $open = $this->join($f)->open($s->term, $b->occurrences[0]->id);
        self::assertSame('available', $open['state']);
        self::assertSame('https://example.zoom.us/j/12345678901?pwd=fictional', $open['join_url']);
    }

    public function testAnUnlinkedOrNoLongerQualifiedInstructorNeverBlocksTheClassMeeting(): void
    {
        $f = new OnlineMeetingsFixture(null, $this->team());
        $b = $f->book();
        $f->worker->run();
        self::assertSame('ready', $f->job($b)['state']);
        self::assertArrayNotHasKey('alternative_hosts', $f->gateway->plan);

        $g = new OnlineMeetingsFixture(null, $this->team());
        [, $person] = $this->partner;
        $g->gateway->hosts['partner-zoom'] = 'partnerZoomUser';
        $review = $g->hosts->review($person, $g->connection, 0, 'partner-zoom', true, 'Fictional partner host link');
        $g->hosts->commit($person, $review['review_token']);
        $c = $g->book();
        // The partner's Zoom user stops qualifying after the booking captured it.
        $g->gateway->hosts['partnerZoomUser'] = 'someoneElse';
        $g->worker->run();
        self::assertSame('ready', $g->job($c)['state']);
        self::assertArrayNotHasKey('alternative_hosts', $g->gateway->plan);
    }

    public function testZoomReceivesAlternativeHostsWithoutEmailNotification(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'fictional-token', 'token_type' => 'bearer'])),
            new Response(201, [], json_encode([
                'id' => 12345678901,
                'uuid' => 'fictional-instance',
                'host_id' => 'primaryZoomUser',
                'topic' => 'Class session fictional',
                'start_time' => '2026-08-10T17:00:00Z',
                'duration' => 60,
                'join_url' => 'https://example.zoom.us/j/12345678901',
            ])),
        ]));
        $stack->push(Middleware::history($history));
        $gateway = new ZoomMeetingGateway(
            ['account_id' => 'fictional-account', 'client_id' => 'fictional', 'client_secret' => 'fictional'],
            new Client(['handler' => $stack]),
        );
        $gateway->create([
            'host_id' => 'primaryZoomUser',
            'topic' => 'Class session fictional',
            'starts_at' => '2026-08-10T17:00:00Z',
            'duration' => 60,
            'alternative_hosts' => ['partnerZoomUser', 'primaryZoomUser', 'bad id;x'],
        ]);
        $sent = json_decode((string) $history[1]['request']->getBody(), true);
        self::assertSame('partnerZoomUser', $sent['settings']['alternative_hosts']);
        self::assertFalse($sent['settings']['alternative_hosts_email_notification']);
        self::assertTrue($sent['settings']['waiting_room']);
    }
}
