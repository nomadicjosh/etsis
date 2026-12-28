<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\Http\Security\PortalContinuation;
use Application\Http\Security\SignInBrowserCookie;
use Application\View\CampusRenderer;
use Application\Http\RegistrationPlanInput;
use Codefy\CommandBus\CommandBus;
use Codefy\Framework\Auth\Gate;
use Codefy\QueryBus\QueryBus;
use Domain\Finance\ValueObject\AccountId;
use Domain\Person\Command\SaveContactDetailsCommand;
use Domain\Person\Query\CurrentContactQuery;
use Domain\Portal\Command\ChangeTranscriptRequestStatusCommand;
use Domain\Portal\Command\ConfirmOwnRegistrationCommand;
use Domain\Portal\Command\ConfirmOwnRegistrationPlanCommand;
use Domain\Portal\Command\DropOwnCourseCommand;
use Domain\Portal\Command\RequestTranscriptCommand;
use Domain\Portal\Query\AcademicTermSearchQuery;
use Domain\Portal\Query\CampusArticleQuery;
use Domain\Portal\Query\CampusNewsQuery;
use Domain\Portal\Query\CampusProgramsQuery;
use Domain\Portal\Query\CampusPublicDataQuery;
use Domain\Portal\Query\CourseworkChoicesQuery;
use Domain\Portal\Query\CourseworkOverviewQuery;
use Domain\Portal\Query\GradeContextQuery;
use Domain\Portal\Query\NextStepsQuery;
use Domain\Portal\Query\OwnAccountOverviewQuery;
use Domain\Portal\Query\OwnAccountStatementQuery;
use Domain\Portal\Query\OwnApplicationsQuery;
use Domain\Portal\Query\OwnCourseDropReceiptQuery;
use Domain\Portal\Query\OwnCourseDropReviewQuery;
use Domain\Portal\Query\OwnRegistrationPlanReceiptQuery;
use Domain\Portal\Query\OwnRegistrationPlanReviewQuery;
use Domain\Portal\Query\OwnRegistrationReceiptQuery;
use Domain\Portal\Query\OwnRegistrationReviewQuery;
use Domain\Portal\Query\OwnTranscriptQuery;
use Domain\Portal\Query\OwnTranscriptRequestsQuery;
use Domain\Portal\Query\ProfileContextQuery;
use Domain\Portal\Query\ProgramListingsQuery;
use Domain\Portal\Query\PublicArticleQuery;
use Domain\Portal\Query\PublicNewsQuery;
use Domain\Portal\Query\RegisteredSectionsQuery;
use Domain\Portal\Query\RegistrationContextQuery;
use Domain\Portal\Query\SectionCatalogQuery;
use Domain\Portal\Query\SectionCourseworkQuery;
use Domain\Portal\Query\SignedInCampusSummaryQuery;
use Domain\Portal\Query\StudentLinksQuery;
use Domain\Portal\Query\TranscriptContextQuery;
use Domain\Portal\Query\TranscriptRequestQuery;
use Domain\Portal\Query\TranscriptRequestQueueQuery;
use Domain\Portal\Query\TranscriptRequestReceiptQuery;
use Domain\Registration\Enum\EnrollmentBasis;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Command\RecognizeSignInBrowserCommand;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\Cookies\CookiesResponse;
use Qubus\Http\ServerRequest;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

final readonly class CampusPortalController
{
    public function __construct(
        private CommandBus $commands,
        private QueryBus $queries,
        private CampusRenderer $renderer,
        private Gate $gate,
    ) {
    }

    public function home(): ResponseInterface
    {
        $data = $this->queries->execute(new CampusPublicDataQuery());
        $data['programs'] = $this->queries->execute(new ProgramListingsQuery())['items'];
        return $this->renderer->render("home", "A place for your next chapter", $data);
    }

    public function landing(ServerRequest $request): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        if (PortalContinuation::fields($request->getQueryParams()) !== []) {
            return $this->rememberBrowser($request, new RedirectResponse(
                PortalContinuation::target($request->getQueryParams()),
            ));
        }
        return $this->rememberBrowser(
            $request,
            new RedirectResponse($this->renderer->canUseWorkspace() ? "/admin/" : "/portal/student/"),
        );
    }

    /**
     * Every sign-in, by password or institutional provider, lands here. The browser's token is recognized so a sign-in
     * from a new browser can be reported to the owner. A failure here never stops the sign-in.
     */
    private function rememberBrowser(ServerRequest $request, ResponseInterface $response): ResponseInterface
    {
        $token = SignInBrowserCookie::readOrCreate($request);
        $agent = $request->getHeaderLine('User-Agent');
        try {
            $this->commands->execute(new RecognizeSignInBrowserCommand(
                $token,
                $agent === '' ? null : $agent,
            ));
        } catch (\Throwable) {
            return $response;
        }
        return CookiesResponse::set(
            $response,
            SignInBrowserCookie::cookie($token, time()),
        );
    }

    public function catalog(ServerRequest $request): ResponseInterface
    {
        return $this->renderer->render("catalog", "Explore courses", $this->queries->execute(
            new CampusPublicDataQuery($this->linkedId($request, 'term')),
        ));
    }

    public function news(ServerRequest $request): ResponseInterface
    {
        $items = $this->queries->execute(new PublicNewsQuery($this->after($request)));
        return $this->renderer->render("news", "Around campus", [
            "news" => $items,
            "olderAfter" => count($items) === 24 ? $items[23]["id"] : null,
        ]);
    }

    public function article(string $code): ResponseInterface
    {
        try {
            $article = $this->queries->execute(new PublicArticleQuery($code));
        } catch (RecordNotFoundException) {
            return $this->renderer->render("not-found", "Article unavailable")->withStatus(404);
        }
        return $this->renderer->render("article", $article["title"], ["article" => $article]);
    }

    public function apply(ServerRequest $request): ResponseInterface
    {
        $data = $this->queries->execute(new CampusPublicDataQuery($this->linkedId($request, 'term')));
        $selected = $this->linkedId($request, 'program');
        if ($selected !== null && !in_array($selected->value, array_column($data['programs'], 'id'), true)) {
            foreach ($this->queries->execute(new CampusProgramsQuery($selected->value))['items'] as $item) {
                if ($item['id'] === $selected->value) {
                    $data['programs'][] = $item;
                    break;
                }
            }
        }
        return $this->renderer->render("workspace", "Start your application", [
            "section" => "applications",
            "public" => $data,
            "applicationPage" => true,
        ]);
    }

    public function student(ServerRequest $request, string $section = "overview"): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            $query = $section === 'registration'
            ? PortalContinuation::query(['continue' => 'registration'] + $request->getQueryParams()) : '';
            return new RedirectResponse($this->renderer->loginUrl() . $query);
        }
        if ($section === 'timetable') {
            return $this->timetable();
        }
        if ($section === 'bookings') {
            return $this->bookings();
        }
        if (
            !in_array(
                $section,
                [
                    "overview", "profile", "applications", "grades", "progress", "advising",
                    "registration", "transcripts", "accounts", "updates", 'agreements',
                ],
                true,
            )
        ) {
            throw new InvalidArgumentException("Unknown student service.");
        }
        $include = in_array($section, ['registration', 'applications'], true) ? $this->linkedId($request, 'term') : null;
        return $this->renderer->render("workspace", "My campus", [
            "section" => $section,
            "public" => $section === 'agreements'
            ? ['programs' => [], 'terms' => []] : $this->queries->execute(new CampusPublicDataQuery($include)),
            "applicationPage" => false,
        ]);
    }

    public function timetable(): ResponseInterface
    {
        return $this->standalone('timetable', 'My timetable');
    }

    public function bookings(): ResponseInterface
    {
        return $this->standalone('bookings', 'Booking updates');
    }

    public function courseworkPage(string $section): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        return $this->renderer->render('workspace', trans('Assignment scores'), [
            'section' => 'coursework',
            'public' => ['programs' => [], 'terms' => []],
            'applicationPage' => false,
            'courseworkTarget' => (new EntityId($section))->value,
        ])->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function sectionCoursework(ServerRequest $request, string $section): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SectionCourseworkQuery(
            new EntityId($section),
            $request->getMethod() === 'GET' ? null : FormInput::from($request)->id('enrollment_id'),
        )));
    }

    public function enrollmentOutcome(string $student, string $enrollment): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        return $this->renderer->render('workspace', trans('Course registration status'), [
            'section' => 'enrollmentoutcome',
            'public' => ['programs' => [], 'terms' => []],
            'applicationPage' => false,
            'enrollmentOutcomeTarget' => [
                'student_id' => (new EntityId($student))->value,
                'enrollment_id' => (new EntityId($enrollment))->value,
            ],
        ])->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function waitlistOutcome(string $student, string $entry): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        return $this->renderer->render('workspace', trans('Waitlist request details'), [
            'section' => 'waitlistoutcome',
            'public' => ['programs' => [], 'terms' => []],
            'applicationPage' => false,
            'waitlistOutcomeTarget' => [
                'student_id' => (new EntityId($student))->value,
                'entry_id' => (new EntityId($entry))->value,
            ],
        ])->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function transcriptRequestStatus(string $id): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        return $this->renderer->render('workspace', trans('Current transcript request'), [
            'section' => 'transcriptstatus',
            'public' => ['programs' => [], 'terms' => []],
            'applicationPage' => false,
            'transcriptRequestTarget' => (new EntityId($id))->value,
        ])->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function gradeRecord(string $credit): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        return $this->renderer->render('workspace', trans('Current academic record'), [
            'section' => 'graderecord',
            'public' => ['programs' => [], 'terms' => []],
            'applicationPage' => false,
            'gradeCreditTarget' => (new EntityId($credit))->value,
        ])->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function standingHistory(string $student, string $assignment): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        return $this->renderer->render('workspace', trans('Recorded academic standing'), [
            'section' => 'standinghistory',
            'public' => ['programs' => [], 'terms' => []],
            'applicationPage' => false,
            'standingTarget' => [
                'student_id' => (new EntityId($student))->value,
                'pursuit_id' => (new EntityId($assignment))->value,
            ],
        ])->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function graduationHistory(ServerRequest $request, string $student, string $assignment): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        $query = $request->getQueryParams();
        $version = null;
        if (array_key_exists('evaluation', $query)) {
            $version = (new FormInput($query))->integer('evaluation', 1, 2000);
        }
        return $this->renderer->render('workspace', trans('Graduation & credentials'), [
            'section' => 'graduation',
            'public' => ['programs' => [], 'terms' => []],
            'applicationPage' => false,
            'graduationTarget' => [
                'student_id' => (new EntityId($student))->value,
                'pursuit_id' => (new EntityId($assignment))->value,
                'evaluation_version' => $version,
            ],
        ])->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function admissionsUpdates(): ResponseInterface
    {
        return $this->standalone('admissionsupdates', 'Admissions updates');
    }
    private function linkedId(ServerRequest $request, string $field): ?EntityId
    {
        $value = $request->getQueryParams()[$field] ?? null;
        if (!is_string($value)) {
            return null;
        }
        try {
            return new EntityId($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function standalone(string $section, string $title): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        return $this->renderer->render('workspace', $title, ['section' => $section,
            'public' => ['programs' => [], 'terms' => []], 'applicationPage' => false]);
    }

    public function publicData(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CampusPublicDataQuery()));
    }

    public function terms(ServerRequest $request): ResponseInterface
    {
        $code = $request->getQueryParams()['q'] ?? null;
        if (!is_string($code)) {
            throw new InvalidArgumentException('Invalid academic term search.');
        }
        return new JsonResponse($this->queries->execute(new AcademicTermSearchQuery($code, $this->after($request))));
    }

    public function programs(ServerRequest $request): ResponseInterface
    {
        $search = $request->getQueryParams()["q"] ?? "";
        if (!is_string($search)) {
            throw new InvalidArgumentException("Invalid program search.");
        }
        return new JsonResponse($this->queries->execute(new CampusProgramsQuery($search, $this->after($request))));
    }

    public function campusNews(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new CampusNewsQuery($this->after($request), FormInput::profileOwner($request))),
        );
    }

    public function campusArticle(ServerRequest $request, string $code): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new CampusArticleQuery($code, FormInput::profileOwner($request)),
        ));
    }

    private function after(ServerRequest $request): ?EntityId
    {
        $value = $request->getQueryParams()["after"] ?? "";
        if (!is_string($value)) {
            throw new InvalidArgumentException("Invalid page cursor.");
        }
        return $value === "" ? null : new EntityId($value);
    }

    public function courses(ServerRequest $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        if (!is_string($query["q"] ?? "")) {
            throw new InvalidArgumentException("Invalid search.");
        }
        $id = static function (mixed $value): ?EntityId {
            if ($value === null || $value === "") {
                return null;
            }
            if (!is_string($value)) {
                throw new InvalidArgumentException("Invalid catalog filter.");
            }
            return new EntityId($value);
        };
        return new JsonResponse(
            $this->queries->execute(new SectionCatalogQuery(
                $id($query["term"] ?? null),
                $query["q"] ?? "",
                $id($query["after"] ?? null),
                $id($query["course"] ?? null),
                $id($query['section'] ?? null),
            )),
        );
    }

    public function me(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new SignedInCampusSummaryQuery()));
    }

    public function applications(ServerRequest $request): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->queries->execute(new OwnApplicationsQuery(
            FormInput::profileOwner($request),
            $query->has('after') ? $query->id('after') : null,
            $query->has('application') ? $query->id('application') : null,
        )));
    }

    public function currentContact(string $person): ResponseInterface
    {
        $id = new EntityId($person);
        return new JsonResponse([
            "person_id" => $id->value,
            "contact" => $this->queries->execute(new CurrentContactQuery($id)),
        ]);
    }

    public function contact(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        foreach (["preferred_name", "phone", "address"] as $key) {
            if (!is_array($body) || !is_string($body[$key] ?? null)) {
                throw new InvalidArgumentException("Contact details are required.");
            }
        }
        $this->commands->execute(new SaveContactDetailsCommand(
            $body['preferred_name'],
            $body['phone'],
            $body['address'],
            $f->integer('version'),
            $f->id('person_id'),
        ));
        return new JsonResponse(["status" => "saved"]);
    }

    public function register(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $student = $f->id("student_id");
        $section = $f->id("section_id");
        $operation = $f->id("operation_id");
        $this->commands->execute(new ConfirmOwnRegistrationCommand(
            $student,
            $section,
            $operation,
            $f->text("revision", 64),
            $f->text("review_token", 8192),
            $f->optionalInteger("credits_milli"),
            EnrollmentBasis::parse($f->optionalText("basis", 16) ?? "standard"),
            $f->optionalId('assignment_id'),
        ));
        return new JsonResponse(
            $this->queries->execute(new OwnRegistrationReceiptQuery($student, $operation))
            + ["status" => "registered"],
        );
    }

    public function registrationReceipt(string $student, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new OwnRegistrationReceiptQuery(new EntityId($student), new EntityId($id)),
        ));
    }

    public function scheduleReceipt(string $student, string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new OwnRegistrationPlanReceiptQuery(new EntityId($student), new EntityId($id)),
        ));
    }

    public function reviewRegistrationPlan(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(
            new OwnRegistrationPlanReviewQuery(RegistrationPlanInput::selection($request)),
        ));
    }

    public function registerPlan(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id("operation_id");
        $selection = RegistrationPlanInput::selection($request);
        $this->commands->execute(new ConfirmOwnRegistrationPlanCommand(
            $selection,
            $operation,
            $f->text("revision", 64),
            $f->text("review_token", 8192),
        ));
        return new JsonResponse($this->queries->execute(
            new OwnRegistrationPlanReceiptQuery($selection->student, $operation),
        ));
    }

    public function reviewRegistration(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new OwnRegistrationReviewQuery(
            $f->id("student_id"),
            $f->id("section_id"),
            $f->optionalInteger("credits_milli"),
            EnrollmentBasis::parse($f->optionalText("basis", 16) ?? "standard"),
            $f->optionalId('assignment_id'),
        )));
    }

    public function reviewDrop(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->queries->execute(new OwnCourseDropReviewQuery(
            $f->id("student_id"),
            $f->id("section_id"),
            $f->id("enrollment_id"),
        )));
    }
    public function dropReceipt(string $operation): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OwnCourseDropReceiptQuery(new EntityId($operation))));
    }
    public function drop(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        $operation = $f->id("operation_id");
        $this->commands->execute(new DropOwnCourseCommand(
            $f->id("student_id"),
            $f->id("section_id"),
            $f->id("enrollment_id"),
            $f->integer("version"),
            $operation,
            $f->text("revision", 64),
            $f->text("effective_on", 10),
        ));
        return new JsonResponse($this->queries->execute(new OwnCourseDropReceiptQuery($operation)));
    }

    public function transcript(\Qubus\Http\ServerRequest $request, string $id): ResponseInterface
    {
        $purpose = $request->getQueryParams()['purpose'] ?? 'academic';
        if (!in_array($purpose, ['academic', 'continuing_education'], true)) {
            throw new \InvalidArgumentException(
                trans('Choose an academic or CEU transcript.'),
            );
        }
        $student = new EntityId($id);
        $ceu = $purpose === 'continuing_education';
        $items = $this->queries->execute(new OwnTranscriptQuery($student, $ceu));
        return new JsonResponse([
            'student_id' => $student->value,
            'purpose' => $purpose,
            'items' => $items,
            ...$ceu ? [
                'award_count' => count($items),
                'earned_ceu_milli' => $items === [] ? null : array_sum(array_map(
                    static fn(array $item): int => $item['earned_ceus']['earned_milli'],
                    $items,
                )),
            ] : [],
        ]);
    }

    public function scores(ServerRequest $request, string $id, string $section): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new CourseworkOverviewQuery(
            new EntityId($id),
            new EntityId($section),
            FormInput::from($request)->id('enrollment_id'),
        )));
    }

    public function accountOverview(): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OwnAccountOverviewQuery()));
    }

    public function statement(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OwnAccountStatementQuery(new AccountId($id))));
    }

    public function studentLinks(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new StudentLinksQuery(FormInput::profileOwner($request))));
    }

    public function nextSteps(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new NextStepsQuery(FormInput::profileOwner($request))));
    }

    public function registrationContext(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->queries->execute(new RegistrationContextQuery(FormInput::profileOwner($request))),
        );
    }

    public function registeredSections(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = $form->id('person_id');
        $expected = FormInput::profileOwner($request);
        if ($expected !== null && $expected->value !== $person->value) {
            throw new AccessDeniedException();
        }
        return new JsonResponse($this->queries->execute(new RegisteredSectionsQuery(
            $person,
            $form->optionalId('student_id'),
            $form->optionalId('after'),
            $form->optionalId('enrollment_id'),
        )));
    }

    public function courseworkChoices(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = $form->id('person_id');
        $expected = FormInput::profileOwner($request);
        if ($expected !== null && $expected->value !== $person->value) {
            throw new AccessDeniedException();
        }
        return new JsonResponse($this->queries->execute(new CourseworkChoicesQuery(
            $person,
            $form->id('student_id'),
            $form->optionalId('after'),
        )));
    }

    public function gradeContext(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new GradeContextQuery(FormInput::profileOwner($request))));
    }

    public function profileContext(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new ProfileContextQuery(FormInput::profileOwner($request))));
    }

    public function transcriptContext(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptContextQuery(FormInput::profileOwner($request))));
    }

    public function ownerTranscripts(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new OwnTranscriptRequestsQuery($this->after($request))));
    }

    public function requestTranscript(ServerRequest $request): ResponseInterface
    {
        return $this->transcriptSubmission($request, false);
    }

    public function transcriptReceipt(ServerRequest $request): ResponseInterface
    {
        return $this->transcriptSubmission($request, true);
    }

    private function transcriptSubmission(ServerRequest $request, bool $lookup): ResponseInterface
    {
        $f = FormInput::from($request);
        $body = $request->getParsedBody();
        $recipient = is_array($body) && is_string($body["recipient"] ?? null) ? $body["recipient"] : "";
        $id = $f->id("request_id");
        $student = $f->id("student_id");
        $delivery = $f->text("delivery", 12);
        if ($lookup) {
            return new JsonResponse([
                'receipt' => $this->queries->execute(
                    new TranscriptRequestReceiptQuery($id, $student, $delivery, $recipient),
                ),
            ]);
        }
        $this->commands->execute(new RequestTranscriptCommand($id, $student, $delivery, $recipient));
        return new JsonResponse(["id" => $id->value, "status" => "pending"], 201);
    }

    public function transcriptRequest(string $id): ResponseInterface
    {
        return new JsonResponse($this->queries->execute(new TranscriptRequestQuery(new EntityId($id))));
    }

    public function transcriptQueue(): ResponseInterface
    {
        return new JsonResponse(["items" => $this->queries->execute(new TranscriptRequestQueueQuery())]);
    }

    public function transitionTranscript(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->commands->execute(new ChangeTranscriptRequestStatusCommand(
            new EntityId($id),
            $f->text("status", 16),
            $f->integer("version"),
        ));
        return new JsonResponse(["status" => "changed"]);
    }
}
