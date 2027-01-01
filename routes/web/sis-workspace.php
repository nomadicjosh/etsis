<?php

declare(strict_types=1);

use Application\Http\Controller\PersonAddressController as Addresses;
use Application\Http\Controller\SisWorkspaceController;
use Application\Http\Controller\SisPersonEditorController;
use Application\Http\Controller\SisReportController;
use Application\Http\Controller\SisOperationsController;
use Application\Http\Controller\SisCatalogEditorController;
use Application\Http\Controller\SisCampaignController;
use Application\Http\Controller\SisRegistrationController;
use Application\Http\Controller\SisFormBuilderController;
use Application\Http\Controller\SisMappedImportController;
use Application\Http\Controller\SisRulesController;
use Qubus\Routing\Interfaces\Mappable;
use Application\Http\Controller\PersonEmergencyContactsController as Emergency;
use Application\Http\Controller\PersonEducationController as Education;
use Application\Http\Controller\AdmissionCaseworkController as Casework;
use Application\Http\Controller\AdmissionDocumentController as Documents;
use Qubus\Routing\Psr7Router;

return static function (Psr7Router $router): void {
    $identityLinks = \Application\Http\Controller\InstitutionalBindingController::class;
    $router->get('/sis/ui/people/{id}/institutional-identities/', [$identityLinks, 'context']);
    $router->post('/sis/ui/people/{id}/institutional-identities/review/', [$identityLinks, 'review']);
    $router->post('/sis/ui/people/{id}/institutional-identities/confirm/', [$identityLinks, 'confirm']);

    $identityRecovery = \Application\Http\Controller\InstitutionalOwnershipCorrectionController::class;
    $router->get('/sis/ui/people/{id}/institutional-identities/recovery/', [$identityRecovery, 'context']);
    $router->post('/sis/ui/people/{id}/institutional-identities/recovery/review/', [$identityRecovery, 'review']);
    $router->post('/sis/ui/people/{id}/institutional-identities/recovery/confirm/', [$identityRecovery, 'confirm']);

    $sso = \Application\Http\Controller\InstitutionalSsoSettingsController::class;
    $router->get('/sis/ui/sso/settings/', [$sso, 'view'])->name('sis.ui.sso.settings');
    $router->post('/sis/ui/sso/{provider}/review/', [$sso, 'review'])->name('sis.ui.sso.review');
    $router->post('/sis/ui/sso/{provider}/confirm/', [$sso, 'confirm'])->name('sis.ui.sso.confirm');

    $notices = \Application\Http\Controller\SecurityNoticeReviewController::class;
    $router->get('/sis/ui/security-notices/', [$notices, 'index'])->name('sis.ui.security-notices');
    $router->post('/sis/ui/security-notices/{notice}/review/', [$notices, 'review'])
        ->name('sis.ui.security-notices.review');
    $router->post('/sis/ui/security-notices/{notice}/confirm/', [$notices, 'confirm'])
        ->name('sis.ui.security-notices.confirm');

    $retention = \Application\Http\Controller\AdvisingRetentionController::class;
    $router->get('/sis/ui/advising-retention/', [$retention, 'index'])->name('sis.ui.advising-retention');
    $router->post('/sis/ui/advising-retention/policy/', [$retention, 'policy'])
        ->name('sis.ui.advising-retention.policy');
    $router->post('/sis/ui/advising-retention/holds/', [$retention, 'place'])
        ->name('sis.ui.advising-retention.holds');
    $router->post('/sis/ui/advising-retention/holds/{hold}/release/', [$retention, 'release'])
        ->name('sis.ui.advising-retention.release');
    $router->post('/sis/ui/advising-retention/{queue}/review/', [$retention, 'review'])
        ->name('sis.ui.advising-retention.review');
    $router->post('/sis/ui/advising-retention/{queue}/confirm/', [$retention, 'confirm'])
        ->name('sis.ui.advising-retention.confirm');

    $documentRetention = \Application\Http\Controller\DocumentRetentionReviewController::class;
    $router->get('/sis/ui/document-retention/', [$documentRetention, 'index'])->name('sis.ui.document-retention');
    $router->post('/sis/ui/document-retention/policy/', [$documentRetention, 'policy'])
        ->name('sis.ui.document-retention.policy');
    $router->post('/sis/ui/document-retention/{queue}/review/', [$documentRetention, 'review'])
        ->name('sis.ui.document-retention.review');
    $router->post('/sis/ui/document-retention/{queue}/confirm/', [$documentRetention, 'confirm'])
        ->name('sis.ui.document-retention.confirm');

    $institution = \Application\Http\Controller\InstitutionProfileController::class;
    $router->get('/sis/ui/institution/profile/', [$institution, 'view'])->name('sis.ui.institution.profile');
    $router->post('/sis/ui/institution/profile/', [$institution, 'save'])->name('sis.ui.institution.save');
    $router->post('/sis/ui/institution/security-notices/', [$institution, 'notices'])
        ->name('sis.ui.institution.notices');
    $router->post('/sis/ui/institution/moodle-privacy/', [$institution, 'moodlePrivacy'])
        ->name('sis.ui.institution.moodle_privacy');
    $router->post('/sis/ui/institution/enrollment-verification/', [$institution, 'enrollmentVerification'])
        ->name('sis.ui.institution.enrollment_verification');

    $pellParticipation = \Application\Http\Controller\PellParticipationController::class;
    $router->get('/sis/ui/pell/', [$pellParticipation, 'view'])->name('sis.ui.pell');
    $router->post('/sis/ui/pell/', [$pellParticipation, 'change'])->name('sis.ui.pell.change');

    $online = \Application\Http\Controller\OnlineMeetingsController::class;
    $router->get('/sis/people/{id}/online-meeting-hosts/', [$online, 'hosts']);
    $router->post('/sis/people/{id}/online-meeting-hosts/review/', [$online, 'reviewHost']);
    $router->post('/sis/people/{id}/online-meeting-hosts/confirm/', [$online, 'confirmHost']);
    $router->get('/sis/online-meetings/connections/', [$online, 'connections']);
    $router->post('/sis/online-meetings/connections/', [$online, 'saveConnection']);
    $router->get('/sis/online-meetings/sections/{id}/', [$online, 'section']);
    $router->post('/sis/online-meetings/sections/{id}/review/', [$online, 'reviewPolicy']);
    $router->post('/sis/online-meetings/sections/{id}/confirm/', [$online, 'confirmPolicy']);
    $router->post('/sis/online-meetings/jobs/{id}/review/', [$online, 'reviewResolution']);
    $router->post('/sis/online-meetings/jobs/{id}/confirm/', [$online, 'confirmResolution']);
    $photos = \Application\Http\Controller\PersonPhotoController::class;
    $router
        ->post('/sis/people/{id}/photo/discard/', [$photos, 'discard'])
        ->name('sis.people.photo.discard');
    $router
        ->map(['GET'], '/sis/people/{id}/photo/', [$photos, 'view'])
        ->name('sis.people.photo.view');
    $router
        ->map(['GET'], '/sis/people/{id}/photo/content/', [$photos, 'content'])
        ->name('sis.people.photo.content');
    $router
        ->map(['GET'], '/sis/people/{id}/photo/preview/{draft}/', [$photos, 'content'])
        ->name('sis.people.photo.content.preview');
    $router
        ->map(['POST'], '/sis/people/{id}/photo/review/', [$photos, 'review'])
        ->name('sis.people.photo.review');
    $router
        ->map(['POST'], '/sis/people/{id}/photo/confirm/', [$photos, 'confirm'])
        ->name('sis.people.photo.confirm');
    $router
        ->map(['POST'], '/sis/people/{id}/photo/receipt/', [$photos, 'receipt'])
        ->name('sis.people.photo.receipt');
    $router
        ->post('/sis/people/photos/import/review/', [$photos, 'importReview'])
        ->name('sis.people.photos.import');
    $router
        ->map(['GET'], '/sis/people/{id}/photo-import/directory-privacy/', [$photos, 'importPrivacy'])
        ->name('sis.people.photos.import.privacy');
    /** @var Psr7Router&Mappable $router */
    $websiteForms = \Application\Http\Controller\WebsiteFormController::class;
    $newsletters = \Application\Http\Controller\NewsletterController::class;
    $router->get('/sis/website/newsletters/view/', [$newsletters, 'screen']);
    $router->get('/sis/website/newsletters/', [$newsletters, 'listing']);
    $router->post('/sis/website/newsletters/', [$newsletters, 'save']);
    $router->get('/sis/website/newsletters/{id}/', [$newsletters, 'show']);
    $formAccess = \Application\Http\Controller\WebsiteFormAccessController::class;
    $router->get('/sis/website/form-access/view/', [$formAccess, 'screen']);
    $router->get('/sis/website/form-access/choices/', [$formAccess, 'choices']);
    $router->get('/sis/website/form-access/forms/', [$formAccess, 'forms']);
    $router->get('/sis/website/form-access/members/', [$formAccess, 'members']);
    $router->post('/sis/website/form-access/members/', [$formAccess, 'assign']);
    $router->post('/sis/website/form-preview/', [$websiteForms, 'preview']);
    $router->get('/sis/website/form-inbox/view/', [$websiteForms, 'screen']);
    $router->get('/sis/website/form-inbox/', [$websiteForms, 'listing']);
    $router->get('/sis/website/form-inbox/{id}/', [$websiteForms, 'show']);
    $router->get('/sis/website/form-inbox/{id}/assignees/', [$websiteForms, 'assignees']);
    $router->post('/sis/website/form-inbox/{id}/assignment/', [$websiteForms, 'assign']);
    $router->post('/sis/website/form-inbox/{id}/newsletter/retry/', [$websiteForms, 'retryNewsletter']);
    $router->post('/sis/website/form-inbox/{id}/', [$websiteForms, 'change']);

    $notificationPreferences = \Application\Http\Controller\NotificationPreferencesController::class;
    $router->get('/sis/people/{id}/notification-preferences/', [$notificationPreferences, 'view'])
        ->name('sis.people.notification-preferences');
    $router->post('/sis/people/{id}/notification-preferences/', [$notificationPreferences, 'save'])
        ->name('sis.people.notification-preferences.save');
    $notificationEmail = \Application\Http\Controller\NotificationEmailController::class;
    $router->get('/sis/people/{id}/notification-preferences/email/', [$notificationEmail, 'view']);
    $router->post('/sis/people/{id}/notification-preferences/email/', [$notificationEmail, 'save']);
    $sms = \Application\Http\Controller\SmsController::class;
    $router->get('/sis/people/{id}/notification-preferences/sms/', [$sms, 'preferences']);
    $router->post('/sis/people/{id}/notification-preferences/sms/', [$sms, 'savePreferences']);
    $router->get('/sis/communications/sms/settings/', [$sms, 'settings']);
    $router->get('/sis/communications/sms/composer/', [$sms, 'composer']);
    $router->post('/sis/communications/sms/settings/review/', [$sms, 'reviewSettings']);
    $router->post('/sis/communications/sms/settings/confirm/', [$sms, 'confirmSettings']);

    $console = \Application\Http\Controller\OperationsConsoleController::class;
    $router->get('/sis/operations-console/', [$console, 'listing']);
    $router->post('/sis/operations-console/review/', [$console, 'review']);
    $router->post('/sis/operations-console/php-log/', [$console, 'probeWebLog']);
    $router->post('/sis/operations-console/execute/', [$console, 'execute']);
    $router->get('/sis/operations-console/{id}/', [$console, 'show']);

    $website = \Application\Http\Controller\WebsitePublicationController::class;
    $router->get('/sis/website/pages/', [$website, 'pages']);
    $router->get('/sis/website/pages/{id}/', [$website, 'page']);
    $router->post('/sis/website/pages/{id}/review/', [$website, 'reviewPage']);
    $router->post('/sis/website/pages/{id}/confirm/', [$website, 'confirmPage']);
    $router->get('/sis/website/menus/{slot}/', [$website, 'menu']);
    $router->post('/sis/website/menus/{slot}/', [$website, 'saveMenu']);
    $router->post('/sis/website/menus/{slot}/review/', [$website, 'reviewMenu']);
    $router->post('/sis/website/menus/{slot}/publish/', [$website, 'publishMenu']);
    $ceus = \Application\Http\Controller\SisContinuingEducationController::class;
    $router->get('/sis/ui/catalog/{kind}/{id}/ceus/', [$ceus, 'show']);
    $router->post('/sis/ui/catalog/{kind}/{id}/ceus/', [$ceus, 'save']);
    $credits = \Application\Http\Controller\SisCreditPolicyController::class;
    $router->get('/sis/ui/catalog/{kind}/{id}/credits/', [$credits, 'show']);
    $router->post('/sis/ui/catalog/{kind}/{id}/credits/', [$credits, 'save']);
    $contactReceipts = \Application\Http\Controller\ContactChangeReceiptController::class;
    $router->post('/sis/ui/people/{id}/contact-receipts/', [$contactReceipts, 'staff']);
    $profileRequests = \Application\Http\Controller\ProfileUpdateRequestController::class;
    $router->get('/sis/ui/profile-review-requests/', [$profileRequests, 'reviewQueue']);
    $router->get('/sis/ui/people/{id}/profile-review/directory-privacy/', [$profileRequests, 'reviewPrivacy']);
    $router->get('/sis/ui/people/{id}/update-requests/', [$profileRequests, 'staff']);
    $router->post('/sis/ui/people/{id}/update-requests/receipts/', [$profileRequests, 'staffReceipts']);
    $router->get('/sis/ui/people/{id}/update-requests/identity/', [$profileRequests, 'staffIdentity']);
    $router->post('/sis/ui/people/{id}/update-requests/', [$profileRequests, 'create']);
    $router->post('/sis/ui/people/{id}/update-requests/{requestId}/resolve/', [$profileRequests, 'resolve']);
    $router->map(['GET'], '/sis/applications/{application}/documents/', [Documents::class, 'listing']);
    $router->map(
        ['POST'],
        '/sis/applications/{application}/documents/receipt/',
        [Documents::class, 'receipt'],
    );
    $router->map(['POST'], '/sis/applications/{application}/documents/', [Documents::class, 'upload']);
    $holds = \Application\Http\Controller\AdmissionDocumentHoldController::class;
    $router->get('/sis/applications/{application}/document-holds/', [$holds, 'history']);
    $router->post('/sis/applications/{application}/document-holds/receipt/', [$holds, 'receipt']);
    $router->post('/sis/applications/{application}/document-holds/review/', [$holds, 'review']);
    $router->post('/sis/applications/{application}/document-holds/confirm/', [$holds, 'confirm']);
    $retention = \Application\Http\Controller\AdmissionRetentionController::class;
    $router->get('/sis/document-retention/', [$retention, 'configuration']);
    $router->get('/sis/document-retention/history/', [$retention, 'policies']);
    $router->post('/sis/document-retention/review/', [$retention, 'reviewPolicy']);
    $router->post('/sis/document-retention/confirm/', [$retention, 'publishPolicy']);
    $router->get('/sis/applications/{application}/documents/{id}/category/', [$retention, 'history']);
    $router->post(
        '/sis/applications/{application}/documents/{id}/category/review/',
        [$retention, 'reviewClassification']
    );
    $router->post('/sis/applications/{application}/documents/{id}/category/confirm/', [$retention, 'classify']);
    $router->map(['GET'], '/sis/applications/{application}/documents/{id}/download/', [Documents::class, 'download']);
    $router->map(['POST'], '/sis/applications/{application}/documents/{id}/rescan/', [Documents::class, 'rescan']);
    $router->map(['POST'], '/sis/applications/{application}/documents/{id}/retain/', [Documents::class, 'retain']);
    $router->map(
        ['POST'],
        '/sis/applications/{application}/documents/{id}/purge-review/',
        [Documents::class, 'reviewPurge']
    );
    $router->map(['POST'], '/sis/applications/{application}/documents/{id}/purge/', [Documents::class, 'purge']);

    $router->map(['GET'], '/sis/applications/{id}/casework/', [Casework::class, 'view'])
        ->name('sis.admissions.casework');
    $router->map(['POST'], '/sis/applications/{id}/casework/', [Casework::class, 'save'])
        ->name('sis.admissions.casework.save');
    $router->map(['GET'], '/sis/admissions/follow-ups/', [Casework::class, 'queue'])
        ->name('sis.admissions.followups');
    $router->map(['GET'], '/sis/admissions/assignees/', [Casework::class, 'assignees'])
        ->name('sis.admissions.assignees');
    $router->map(['GET'], '/sis/admissions/checklists/', [Casework::class, 'presets'])
        ->name('sis.admissions.checklists');
    $router->map(['GET'], '/sis/admissions/checklists/{id}/', [Casework::class, 'preset'])
        ->name('sis.admissions.checklist');
    $router->map(['POST'], '/sis/admissions/checklists/{id}/', [Casework::class, 'savePreset'])
        ->name('sis.admissions.checklist.save');
    $router->post('/sis/ui/people/{id}/education/receipt/', [Education::class, 'staffReceipt']);
    $router->map(['GET'], '/sis/ui/people/{id}/education/', [Education::class, 'staff'])
        ->name('sis.ui.person.education');
    $router->map(['POST'], '/sis/ui/people/{id}/education/', [Education::class, 'saveStaff'])
        ->name('sis.ui.person.education.save');
    $router->map(['POST'], '/sis/ui/people/{id}/education/review/', [Education::class, 'review'])
        ->name('sis.ui.person.education.review');
    $router->map(['GET'], '/sis/ui/people/{id}/addresses/', [Addresses::class, 'staff'])
        ->name('sis.ui.person.addresses');
    $router->map(['POST'], '/sis/ui/people/{id}/addresses/', [Addresses::class, 'saveStaff'])
        ->name('sis.ui.person.addresses.save');
    $router->map(['GET'], '/sis/ui/people/{id}/emergency-contacts/', [Emergency::class, 'staff'])
        ->name('sis.ui.person.emergency');
    $router->map(['POST'], '/sis/ui/people/{id}/emergency-contacts/', [Emergency::class, 'saveStaff'])
        ->name('sis.ui.person.emergency.save');

    $router->map(['GET'], '/sis/ui/people/{id}/profile/', [SisPersonEditorController::class, 'profile'])
        ->name('sis.ui.person.profile');
    $router->map(['POST'], '/sis/ui/people/{id}/profile/', [SisPersonEditorController::class, 'saveProfile'])
        ->name('sis.ui.person.profile.save');
    $router->map(['POST'], '/sis/ui/people/{id}/profile/receipt/', [SisPersonEditorController::class, 'profileReceipt'])
        ->name('sis.ui.person.profile.receipt');
    $router->map(['POST'], '/sis/ui/people/{id}/history/', [SisPersonEditorController::class, 'history'])
        ->name('sis.ui.person.history');
    $router->map(['GET'], '/sis/ui/people/{id}/contact/', [SisPersonEditorController::class, 'contact'])
        ->name('sis.ui.person.contact');
    $router->map(['POST'], '/sis/ui/people/{id}/contact/', [SisPersonEditorController::class, 'saveContact'])
        ->name('sis.ui.person.contact.save');

    $router->map(
        ['GET'],
        '/sis/ui/people/{id}/password-setup/',
        [\Application\Http\Controller\AccountSetupController::class,
        'status']
    )->name('sis.person.setup.status');
    $router->map(
        ['POST'],
        '/sis/ui/people/{id}/password-setup/',
        [\Application\Http\Controller\AccountSetupController::class,
        'reissue']
    )->name('sis.person.setup.reissue')->middleware(['rate.limiter']);
    $router->map(['GET'], '/sis/ui/people/{id}/account/', [SisPersonEditorController::class, 'account'])
        ->name('sis.ui.person.account');
    $router->map(['POST'], '/sis/ui/people/{id}/account/sign-in/', [SisPersonEditorController::class, 'signIn'])
        ->name('sis.ui.person.account.signin');
    $router->map(['POST'], '/sis/ui/people/{id}/account/email/', [SisPersonEditorController::class, 'email'])
        ->name('sis.ui.person.account.email');
    $router->map(['POST'], '/sis/ui/people/{id}/account/password/', [SisPersonEditorController::class, 'password'])
        ->name('sis.ui.person.account.password');
    $router->map(['GET'], '/sis/ui/catalog/{kind}/{id}/', [SisCatalogEditorController::class, 'show'])
        ->name('sis.ui.catalog.show');
    $router->map(['POST'], '/sis/ui/catalog/{kind}/{id}/', [SisCatalogEditorController::class, 'save'])
        ->name('sis.ui.catalog.save');
    $router->map(['POST'], '/sis/ui/context/{context}/{id}/', [SisOperationsController::class, 'page'])
        ->name('sis.ui.context');
    $router->map(['POST'], '/sis/ui/exports/roster/{id}/', [SisOperationsController::class, 'rosterCsv'])
        ->name('sis.ui.roster-csv');
    $router->map(['GET'], '/sis/ui/operation-id/', [SisOperationsController::class, 'operationId'])
        ->name('sis.ui.operation-id');
    $router->map(
        ['POST'],
        '/sis/courses/{id}/prerequisites/{required}/remove/',
        [SisRegistrationController::class, 'removePrerequisite']
    )->name('sis.ui.prerequisite.remove');
    $router->map(['POST'], '/sis/campaigns/{id}/draft/', [SisCampaignController::class, 'edit'])
        ->name('sis.campaign.edit');
    $router->map(['GET'], '/sis/campaigns/{id}/', [SisCampaignController::class, 'show'])
        ->name('sis.campaign.show');
    $router->map(['GET'], '/admin/workspace/{section}/', [SisWorkspaceController::class, 'page'])
        ->name('sis.workspace')->middleware(['gate:admin:dashboard,/login/']);
    $router->map(['GET'], '/sis/ui/me/', [SisWorkspaceController::class, 'me'])
        ->name('sis.ui.me');

    $router->map(['GET'], '/sis/ui/metrics/', [SisWorkspaceController::class, 'metrics'])
        ->name('sis.ui.metrics');
    $router->map(['POST'], '/sis/ui/data/{dataset}/', [SisWorkspaceController::class, 'records'])
        ->name('sis.ui.data');
    $router->map(['GET'], '/sis/ui/people/{id}/', [SisWorkspaceController::class, 'person'])
        ->name('sis.ui.person');
    $router->map(['GET'], '/sis/applications/{id}/review/', [SisFormBuilderController::class, 'reviewApplication'])
        ->name('sis.applications.review');
    $router->map(['POST'], '/sis/reports/{id}/shares/list/', [SisReportController::class, 'shares'])
        ->name('sis.reports.shares');
    $router->map(['POST'], '/sis/reports/{id}/shares/{user}/revoke/', [SisReportController::class, 'unshare'])
        ->name('sis.reports.unshare');
    $router->map(['GET'], '/sis/forms/', [SisFormBuilderController::class, 'listing'])
        ->name('sis.forms.list');
    $router->map(['POST'], '/sis/forms/', [SisFormBuilderController::class, 'save'])
        ->name('sis.forms.save');
    $router->map(['GET'], '/sis/forms/academic-levels/', [SisFormBuilderController::class, 'levels'])
        ->name('sis.forms.levels');
    $router->map(['GET'], '/sis/forms/{id}/', [SisFormBuilderController::class, 'show'])
        ->name('sis.forms.show');
    $router->map(['POST'], '/sis/forms/{id}/publish/', [SisFormBuilderController::class, 'publish'])
        ->name('sis.forms.publish');
    $router->map(['POST'], '/sis/forms/programs/{id}/disable/', [SisFormBuilderController::class, 'disable'])
        ->name('sis.forms.disable');
    $router->map(
        ['POST'],
        '/sis/forms/academic-levels/{id}/disable/',
        [SisFormBuilderController::class, 'disableLevel']
    )
        ->name('sis.forms.level.disable');
    $router->map(['GET'], '/sis/forms/programs/{id}/active/', [SisFormBuilderController::class, 'active'])
        ->name('sis.forms.active');
    $router->map(['POST'], '/sis/forms/{id}/submissions/', [SisFormBuilderController::class, 'submit'])
        ->name('sis.forms.submit');
    $router->map(['POST'], '/sis/form-submissions/receipt/', [SisFormBuilderController::class, 'receipt'])
        ->name('sis.forms.receipt');
    $router->map(['GET'], '/sis/form-submissions/{id}/', [SisFormBuilderController::class, 'submission'])
        ->name('sis.forms.submission');
    $router->map(
        ['GET'],
        '/sis/imports/jobs/',
        [\Application\Http\Controller\SisImportQueueController::class, 'page']
    )
        ->name('sis.import.jobs');
    $router->map(
        ['GET'],
        '/sis/imports/jobs/{id}/',
        [\Application\Http\Controller\SisImportQueueController::class, 'status']
    )
        ->name('sis.import.status');
    $router->post('/sis/imports/jobs/{id}/cancel/', [
        \Application\Http\Controller\SisImportQueueController::class, 'cancel',
    ])->name('sis.import.cancel');
    $router->map(
        ['GET'],
        '/sis/imports/notices/',
        [\Application\Http\Controller\SisImportQueueController::class, 'notices']
    )
        ->name('sis.import.notices');
    $router->map(
        ['POST'],
        '/sis/imports/notices/read/',
        [\Application\Http\Controller\SisImportQueueController::class, 'read']
    )
        ->name('sis.import.read');
    $router->map(
        ['POST'],
        '/sis/imports/notices/remove/',
        [\Application\Http\Controller\SisImportQueueController::class, 'remove']
    )
        ->name('sis.import.remove');
    $router->map(
        ['POST'],
        '/sis/imports/preview/',
        [SisMappedImportController::class, 'preview']
    )
        ->name('sis.import.preview');
    $router->map(
        ['POST'],
        '/sis/imports/people/preview/',
        [\Application\Http\Controller\SisPersonImportController::class, 'preview']
    )
        ->name('sis.import.people.preview');
    $router->map(
        ['POST'],
        '/sis/imports/people/commit/',
        [\Application\Http\Controller\SisPersonImportController::class, 'commit']
    )
        ->name('sis.import.people.commit');
    $router->post('/sis/imports/students/preview/', [
        \Application\Http\Controller\SisStudentImportController::class, 'preview',
    ])->name('sis.import.students.preview');
    $router->post('/sis/imports/students/commit/', [
        \Application\Http\Controller\SisStudentImportController::class, 'commit',
    ])->name('sis.import.students.commit');
    $router->map(['GET'], '/sis/imports/students/records/', [
        \Application\Http\Controller\SisStudentImportController::class, 'page',
    ])->name('sis.import.students.records');
    $router->post('/sis/imports/students/records/{id}/verify/', [
        \Application\Http\Controller\SisStudentImportController::class, 'verify',
    ])->name('sis.import.students.verify');
    $router->post('/sis/imports/students/records/{id}/reject/', [
        \Application\Http\Controller\SisStudentImportController::class, 'reject',
    ])->name('sis.import.students.reject');
    $router->post('/sis/imports/students/jobs/{id}/verify/', [
        \Application\Http\Controller\SisStudentImportController::class, 'verifyJob',
    ])->name('sis.import.students.verify-job');
    $router->post('/sis/imports/history/preview/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'preview',
    ])->name('sis.import.history.preview');
    $router->post('/sis/imports/history/commit/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'commit',
    ])->name('sis.import.history.commit');
    $router->map(['GET'], '/sis/imports/history/records/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'page',
    ])->name('sis.import.history.records');
    $router->map(['GET'], '/sis/imports/history/students/{id}/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'student',
    ])->name('sis.import.history.student');
    $router->post('/sis/imports/history/students/{id}/verify/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'verifyStudent',
    ])->name('sis.import.history.verify-student');
    $router->post('/sis/imports/history/jobs/{id}/verify/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'verifyJob',
    ])->name('sis.import.history.verify-job');
    $router->post('/sis/imports/history/records/{id}/reject/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'reject',
    ])->name('sis.import.history.reject');
    $router->map(['GET'], '/sis/imports/history/records/{id}/coursework/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'coursework',
    ])->name('sis.import.history.coursework');
    $router->post('/sis/imports/history/records/{id}/correct/', [
        \Application\Http\Controller\SisCourseHistoryImportController::class, 'correct',
    ])->name('sis.import.history.correct');
    $router->post('/sis/imports/balances/preview/', [
        \Application\Http\Controller\SisOpeningBalanceImportController::class, 'preview',
    ])->name('sis.import.balances.preview');
    $router->post('/sis/imports/balances/commit/', [
        \Application\Http\Controller\SisOpeningBalanceImportController::class, 'commit',
    ])->name('sis.import.balances.commit');
    $router->map(['GET'], '/sis/imports/balances/records/', [
        \Application\Http\Controller\SisOpeningBalanceImportController::class, 'page',
    ])->name('sis.import.balances.records');
    $router->map(['GET'], '/sis/imports/balances/students/{id}/', [
        \Application\Http\Controller\SisOpeningBalanceImportController::class, 'student',
    ])->name('sis.import.balances.student');
    $router->post('/sis/imports/balances/students/{id}/verify/', [
        \Application\Http\Controller\SisOpeningBalanceImportController::class, 'verifyStudent',
    ])->name('sis.import.balances.verify-student');
    $router->post('/sis/imports/balances/jobs/{id}/verify/', [
        \Application\Http\Controller\SisOpeningBalanceImportController::class, 'verifyJob',
    ])->name('sis.import.balances.verify-job');
    $router->post('/sis/imports/balances/records/{id}/reject/', [
        \Application\Http\Controller\SisOpeningBalanceImportController::class, 'reject',
    ])->name('sis.import.balances.reject');
    $router->map(
        ['POST'],
        '/sis/imports/commit/',
        [SisMappedImportController::class, 'commit']
    )
        ->name('sis.import.commit');
    $router->map(['POST'], '/sis/rules/', [SisRulesController::class, 'save'])
        ->name('sis.rules.save');
    $router->map(
        ['POST'],
        '/sis/course-rules/page/',
        [\Application\Http\Controller\SisCourseRuleController::class,
        'page']
    )
        ->name('sis.course-rules.page');
    $router->map(
        ['GET'],
        '/sis/course-rules/{id}/',
        [\Application\Http\Controller\SisCourseRuleController::class,
        'get']
    )
        ->name('sis.course-rules.get');
    $router->map(
        ['POST'],
        '/sis/course-rules/{id}/revisions/',
        [\Application\Http\Controller\SisCourseRuleController::class,
        'versions']
    )
        ->name('sis.course-rules.versions');
    $router->map(
        ['POST'],
        '/sis/course-rules/save/',
        [\Application\Http\Controller\SisCourseRuleController::class,
        'save']
    )
        ->name('sis.course-rules.save');
    $router->map(
        ['POST'],
        '/sis/course-rules/preview/',
        [\Application\Http\Controller\SisCourseRuleController::class,
        'preview']
    )
        ->name('sis.course-rules.preview');
    $router->map(['GET'], '/sis/rules/{id}/', [SisRulesController::class, 'get'])
        ->name('sis.rules.get');
    $router->map(['POST'], '/sis/rules/preview/', [SisRulesController::class, 'preview'])
        ->name('sis.rules.preview');
};
