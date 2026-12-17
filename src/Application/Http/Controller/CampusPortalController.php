<?php

declare(strict_types=1);

namespace Application\Http\Controller;

use Application\Http\FormInput;
use Application\Http\Security\PortalContinuation;
use Application\View\CampusRenderer;
use Codefy\Framework\Auth\Gate;
use Domain\Finance\ValueObject\AccountId;
use Domain\Portal\Service\CampusService;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\Exception\RecordNotFoundException;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Qubus\Http\ServerRequest;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

final readonly class CampusPortalController
{
    public function __construct(
        private CampusService $service,
        private CampusRenderer $renderer,
        private Gate $gate,
        private \Domain\Portal\Service\ProgramDiscoveryService $discovery,
    ) {
    }

    public function home(): ResponseInterface
    {
        $data = $this->service->publicData();
        $data['programs'] = $this->discovery->page()['items'];
        return $this->renderer->render("home", "A place for your next chapter", $data);
    }

    public function landing(ServerRequest $request): ResponseInterface
    {
        if (!$this->gate->isLoggedIn()) {
            return new RedirectResponse($this->renderer->loginUrl());
        }
        if (PortalContinuation::fields($request->getQueryParams()) !== []) {
            return new RedirectResponse(
                PortalContinuation::target($request->getQueryParams()),
            );
        }
        return new RedirectResponse($this->renderer->canUseWorkspace() ? "/admin/" : "/portal/student/");
    }

    public function catalog(ServerRequest $request): ResponseInterface
    {
        return $this->renderer->render("catalog", "Explore courses", $this->service->publicData($this->linkedId($request, 'term')));
    }

    public function news(ServerRequest $request): ResponseInterface
    {
        $items = $this->service->news(false, $this->after($request));
        return $this->renderer->render("news", "Around campus", [
            "news" => $items,
            "olderAfter" => count($items) === 24 ? $items[23]["id"] : null,
        ]);
    }

    public function article(string $code): ResponseInterface
    {
        try {
            $article = $this->service->article($code);
        } catch (RecordNotFoundException) {
            return $this->renderer->render("not-found", "Article unavailable")->withStatus(404);
        }
        return $this->renderer->render("article", $article["title"], ["article" => $article]);
    }

    public function apply(ServerRequest $request): ResponseInterface
    {
        $data = $this->service->publicData($this->linkedId($request, 'term'));
        $selected = $this->linkedId($request, 'program');
        if ($selected !== null && !in_array($selected->value, array_column($data['programs'], 'id'), true)) {
            foreach ($this->service->programs($selected->value)['items'] as $item) {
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
            ? ['programs' => [], 'terms' => []] : $this->service->publicData($include),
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
        return new JsonResponse($this->service->sectionCoursework(
            new EntityId($section),
            $request->getMethod() === 'GET' ? null : FormInput::from($request)->id('enrollment_id'),
        ));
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
        return new JsonResponse($this->service->publicData());
    }

    public function terms(ServerRequest $request): ResponseInterface
    {
        $code = $request->getQueryParams()['q'] ?? null;
        if (!is_string($code)) {
            throw new InvalidArgumentException('Invalid academic term search.');
        }
        return new JsonResponse($this->service->searchTerms($code, $this->after($request)));
    }

    public function programs(ServerRequest $request): ResponseInterface
    {
        $search = $request->getQueryParams()["q"] ?? "";
        if (!is_string($search)) {
            throw new InvalidArgumentException("Invalid program search.");
        }
        return new JsonResponse($this->service->programs($search, $this->after($request)));
    }

    public function campusNews(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->service->campusNews($this->after($request), FormInput::profileOwner($request)),
        );
    }

    public function campusArticle(ServerRequest $request, string $code): ResponseInterface
    {
        return new JsonResponse($this->service->campusArticle($code, FormInput::profileOwner($request)));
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
            $this->service->catalog(
                $id($query["term"] ?? null),
                $query["q"] ?? "",
                $id($query["after"] ?? null),
                $id($query["course"] ?? null),
                $id($query['section'] ?? null),
            ),
        );
    }

    public function me(): ResponseInterface
    {
        return new JsonResponse($this->service->me());
    }

    public function applications(ServerRequest $request): ResponseInterface
    {
        $query = new FormInput($request->getQueryParams());
        return new JsonResponse($this->service->applications(
            FormInput::profileOwner($request),
            $query->has('after') ? $query->id('after') : null,
            $query->has('application') ? $query->id('application') : null,
        ));
    }

    public function currentContact(string $person): ResponseInterface
    {
        return new JsonResponse($this->service->currentContact(new EntityId($person)));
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
        $this->service->saveContact(
            $body['preferred_name'],
            $body['phone'],
            $body['address'],
            $f->integer('version'),
            $f->id('person_id'),
        );
        return new JsonResponse(["status" => "saved"]);
    }

    public function register(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->register(
                $f->id("student_id"),
                $f->id("section_id"),
                $f->id("operation_id"),
                $f->text("revision", 64),
                $f->text("review_token", 8192),
                $f->optionalInteger("credits_milli"),
                \Domain\Registration\Enum\EnrollmentBasis::parse($f->optionalText("basis", 16) ?? "standard"),
                $f->optionalId('assignment_id'),
            ) + ["status" => "registered"],
        );
    }

    public function registrationReceipt(string $student, string $id): ResponseInterface
    {
        return new JsonResponse($this->service->registrationReceipt(new EntityId($student), new EntityId($id)));
    }

    public function scheduleReceipt(string $student, string $id): ResponseInterface
    {
        return new JsonResponse($this->service->scheduleReceipt(new EntityId($student), new EntityId($id)));
    }

    public function reviewRegistrationPlan(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse(
            $this->service->reviewRegistrationPlan(
                \Application\Http\RegistrationPlanInput::selection($request),
            ),
        );
    }

    public function registerPlan(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->registerPlan(
                \Application\Http\RegistrationPlanInput::selection($request),
                $f->id("operation_id"),
                $f->text("revision", 64),
                $f->text("review_token", 8192),
            ),
        );
    }

    public function reviewRegistration(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->reviewRegistration(
                $f->id("student_id"),
                $f->id("section_id"),
                $f->optionalInteger("credits_milli"),
                \Domain\Registration\Enum\EnrollmentBasis::parse($f->optionalText("basis", 16) ?? "standard"),
                $f->optionalId('assignment_id'),
            ),
        );
    }

    public function reviewDrop(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse($this->service->reviewDrop(
            $f->id("student_id"),
            $f->id("section_id"),
            $f->id("enrollment_id"),
        ));
    }
    public function dropReceipt(string $operation): ResponseInterface
    {
        return new JsonResponse($this->service->dropReceipt(new EntityId($operation)));
    }
    public function drop(ServerRequest $request): ResponseInterface
    {
        $f = FormInput::from($request);
        return new JsonResponse(
            $this->service->dropReviewed(
                $f->id("student_id"),
                $f->id("section_id"),
                $f->id("enrollment_id"),
                $f->integer("version"),
                $f->id("operation_id"),
                $f->text("revision", 64),
                $f->text("effective_on", 10),
            ),
        );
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
        $items = $this->service->transcript($student, $ceu);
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
        return new JsonResponse($this->service->gradebookOverview(
            new EntityId($id),
            new EntityId($section),
            FormInput::from($request)->id('enrollment_id'),
        ));
    }

    public function accountOverview(): ResponseInterface
    {
        return new JsonResponse($this->service->accountOverview());
    }

    public function statement(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->statement(new AccountId($id)));
    }

    public function studentLinks(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->studentLinks(FormInput::profileOwner($request)));
    }

    public function registrationContext(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->registrationContext(FormInput::profileOwner($request)));
    }

    public function registeredSections(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = $form->id('person_id');
        $expected = FormInput::profileOwner($request);
        if ($expected !== null && $expected->value !== $person->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException();
        }
        return new JsonResponse($this->service->registeredSections(
            $person,
            $form->optionalId('student_id'),
            $form->optionalId('after'),
            $form->optionalId('enrollment_id'),
        ));
    }

    public function courseworkChoices(ServerRequest $request): ResponseInterface
    {
        $form = FormInput::from($request);
        $person = $form->id('person_id');
        $expected = FormInput::profileOwner($request);
        if ($expected !== null && $expected->value !== $person->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException();
        }
        return new JsonResponse($this->service->courseworkChoices(
            $person,
            $form->id('student_id'),
            $form->optionalId('after'),
        ));
    }

    public function gradeContext(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->gradeContext(FormInput::profileOwner($request)));
    }

    public function profileContext(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->profileContext(FormInput::profileOwner($request)));
    }

    public function transcriptContext(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->transcriptContext(FormInput::profileOwner($request)));
    }

    public function ownerTranscripts(ServerRequest $request): ResponseInterface
    {
        return new JsonResponse($this->service->ownerTranscripts($this->after($request)));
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
                'receipt' => $this->service->transcriptReceipt($id, $student, $delivery, $recipient),
            ]);
        }
        $this->service->requestTranscript($id, $student, $delivery, $recipient);
        return new JsonResponse(["id" => $id->value, "status" => "pending"], 201);
    }

    public function transcriptRequest(string $id): ResponseInterface
    {
        return new JsonResponse($this->service->transcriptRequest(new EntityId($id)));
    }

    public function transcriptQueue(): ResponseInterface
    {
        return new JsonResponse(["items" => $this->service->transcriptQueue()]);
    }

    public function transitionTranscript(ServerRequest $request, string $id): ResponseInterface
    {
        $f = FormInput::from($request);
        $this->service->transitionTranscript(new EntityId($id), $f->text("status", 16), $f->integer("version"));
        return new JsonResponse(["status" => "changed"]);
    }
}
