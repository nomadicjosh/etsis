<?php

declare(strict_types=1);

use Qubus\Routing\Interfaces\Mappable;
use Qubus\Routing\Psr7Router;
use Qubus\Routing\Route\RouteGroup;

// Financial aid routes. Pell and its federal exchanges answer as missing while Pell is turned off.
return static function (Psr7Router $router): void {
    /** @var Psr7Router&Mappable $router */
    $aid = \Application\Http\Controller\AidController::class;
    $sapOutcomes = \Application\Http\Controller\SapOutcomeController::class;
    $eligibility = \Application\Http\Controller\EligibilityController::class;
    $router->map(['GET'], '/portal/api/aid-eligibility/', [$eligibility, 'ownerIndex'])
        ->name('portal.aid_eligibility.index');
    $router->map(['GET'], '/portal/api/aid-eligibility/{id}/', [$eligibility, 'ownerShow'])
        ->name('portal.aid_eligibility.show');
    $router->map(['GET'], '/portal/api/sap-outcomes/', [$sapOutcomes, 'ownerIndex'])->name('portal.sap_outcomes.index');
    $router->map(
        ['POST'],
        '/portal/api/sap-outcomes/review/',
        [$sapOutcomes, 'ownerReview']
    )->name('portal.sap_outcomes.review');
    $router->map(
        ['POST'],
        '/portal/api/sap-outcomes/confirm/',
        [$sapOutcomes, 'ownerConfirm']
    )->name('portal.sap_outcomes.confirm');
    $router->map(['POST'], '/portal/api/sap-outcomes/receipt/', [$sapOutcomes, 'ownerReceipt'])
        ->name('portal.sap_outcomes.receipt');
    $router->map(
        ['GET'],
        '/portal/api/sap-outcomes/{id}/',
        [$sapOutcomes, 'ownerShow']
    )->name('portal.sap_outcomes.show');
    $sap = \Application\Http\Controller\SapAssessmentController::class;
    $router->map(['GET'], '/portal/api/sap-assessments/', [$sap, 'ownerIndex'])->name('portal.sap_assessments');
    $router->map(
        ['GET'],
        '/portal/api/sap-assessments/{id}/',
        [$sap, 'ownerShow']
    )->name('portal.sap_assessments.show');
    $costs = \Application\Http\Controller\AttendanceBudgetController::class;
    $router->map(['GET'], '/portal/api/attendance-budgets/', [$costs, 'ownerIndex'])->name('portal.attendance_budgets');
    $router->map(['GET'], '/portal/api/attendance-budgets/{id}/', [$costs,
        'ownerShow'])->name('portal.attendance_budgets.show');
    $router->map(['GET'], '/portal/api/aid/accounts/{account}/', [$aid, 'ownerPackages'])->name('portal.aid.packages');
    $router->map(['GET'], '/portal/api/aid/packages/{id}/', [$aid, 'ownerShow'])->name('portal.aid.show');
    $router->map(['POST'], '/portal/api/aid/packages/{id}/review/', [$aid, 'ownerReview'])->name('portal.aid.review');
    $router->map(['POST'], '/portal/api/aid/accounts/{account}/receipt/', [$aid, 'ownerReceipt'])
        ->name('portal.aid.receipt');
    $router->map(['POST'], '/portal/api/aid/confirm/', [$aid, 'ownerConfirm'])->name('portal.aid.confirm');
    $isir = \Application\Http\Controller\IsirController::class;
    $router->map(['GET'], '/sis/isir/people/{person}/conflicts/', [$isir, 'person'])
        ->name('sis.isir.person_conflicts');
    $verification = \Application\Http\Controller\IsirCaseController::class;
    $router->post('/sis/isir/{id}/decision/receipt/', [$verification, 'receipt']);
    $router->map(['GET'], '/sis/isir/{id}/resolution/', [$verification, 'show'])->name('sis.isir.resolution');
    $router->map(['POST'], '/sis/isir/{id}/resolution/review/', [$verification, 'review'])
        ->name('sis.isir.resolution.review');
    $router->map(['POST'], '/sis/isir/{id}/resolution/confirm/', [$verification, 'confirm'])
        ->name('sis.isir.resolution.confirm');
    $router->map(['GET'], '/sis/isir/{id}/verification/', [$verification, 'show'])->name('sis.isir.verification');
    $router->map(['POST'], '/sis/isir/{id}/verification/review/', [$verification, 'review'])
        ->name('sis.isir.verification.review');
    $router->map(['POST'], '/sis/isir/{id}/verification/confirm/', [$verification, 'confirm'])
        ->name('sis.isir.verification.confirm');
    $router->map(['GET'], '/sis/isir/', [$isir, 'index'])->name('sis.isir.index');
    $router->map(['GET'], '/sis/isir/{id}/', [$isir, 'show'])->name('sis.isir.show');
    $router->map(['POST'], '/sis/isir/{id}/review/', [$isir, 'review'])->name('sis.isir.review');
    $router->map(['POST'], '/sis/isir/{id}/confirm/', [$isir, 'confirm'])->name('sis.isir.confirm');
    $aid = \Application\Http\Controller\AidController::class;
    $sapOutcomes = \Application\Http\Controller\SapOutcomeController::class;
    $eligibility = \Application\Http\Controller\EligibilityController::class;
    $router->map(['GET'], '/sis/aid-eligibility/', [$eligibility, 'index'])
        ->name('sis.aid_eligibility.index');
    $router->map(['GET'], '/sis/aid-eligibility/choices/', [$eligibility, 'choices'])
        ->name('sis.aid_eligibility.choices');
    $router->map(['GET'], '/sis/aid-eligibility/context/', [$eligibility, 'context'])
        ->name('sis.aid_eligibility.context');
    $router->map(['GET'], '/sis/aid-eligibility/year/', [$eligibility, 'yearWorklist'])
        ->name('sis.aid_eligibility.year');
    $router->map(['POST'], '/sis/aid-eligibility/year/review/', [$eligibility, 'reviewYear'])
        ->name('sis.aid_eligibility.year.review');
    $router->map(['POST'], '/sis/aid-eligibility/year/confirm/', [$eligibility, 'confirmYear'])
        ->name('sis.aid_eligibility.year.confirm');
    $router->map(['POST'], '/sis/aid-eligibility/review/', [$eligibility, 'review'])
        ->name('sis.aid_eligibility.review');
    $router->map(['POST'], '/sis/aid-eligibility/confirm/', [$eligibility, 'confirm'])
        ->name('sis.aid_eligibility.confirm');
    $router->map(['GET'], '/sis/aid-eligibility/{id}/', [$eligibility, 'show'])
        ->name('sis.aid_eligibility.show');
    $router->map(['GET'], '/sis/aid-eligibility/{id}/payments/context/', [$eligibility, 'paymentContext'])
        ->name('sis.aid_eligibility.payments.context');
    $router->map(
        ['GET'],
        '/sis/aid-eligibility/{id}/institutional-correction/context/',
        [$eligibility, 'schoolContext']
    )
        ->name('sis.aid_eligibility.institutional_correction.context');
    $router->map(['GET'], '/sis/sap-outcomes/', [$sapOutcomes, 'index'])->name('sis.sap_outcomes.index');
    $router->map(['POST'], '/sis/sap-outcomes/review/', [$sapOutcomes, 'review'])->name('sis.sap_outcomes.review');
    $router->map(['POST'], '/sis/sap-outcomes/confirm/', [$sapOutcomes, 'confirm'])->name('sis.sap_outcomes.confirm');
    $router->map(['POST'], '/sis/sap-outcomes/receipt/', [$sapOutcomes, 'receipt'])->name('sis.sap_outcomes.receipt');
    $router->map(['GET'], '/sis/sap-outcomes/{id}/', [$sapOutcomes, 'show'])->name('sis.sap_outcomes.show');
    $sap = \Application\Http\Controller\SapAssessmentController::class;
    $router->map(['GET'], '/sis/sap-assessments/', [$sap, 'index'])->name('sis.sap_assessments');
    $router->map(['GET'], '/sis/sap-assessments/choices/', [$sap, 'choices'])->name('sis.sap_assessments.choices');
    $router->map(['GET'], '/sis/sap-assessments/schedule/', [$sap, 'schedule'])
        ->name('sis.sap_assessments.schedule');
    $router->map(['POST'], '/sis/sap-assessments/policy-match/', [$sap, 'policyMatch'])
        ->name('sis.sap_assessments.policy_match');
    $router->map(['GET'], '/sis/sap-assessments/load-choices/', [$sap, 'loadChoices'])
        ->name('sis.sap_assessments.load_choices');
    $router->map(
        ['POST'],
        '/sis/sap-assessments/coursework/',
        [$sap, 'coursework']
    )->name('sis.sap_assessments.coursework');
    $router->map(['POST'], '/sis/sap-assessments/review/', [$sap, 'review'])->name('sis.sap_assessments.review');
    $router->map(['POST'], '/sis/sap-assessments/confirm/', [$sap, 'confirm'])->name('sis.sap_assessments.confirm');
    $router->post('/sis/sap-assessments/{id}/publication-receipt/', [$sap, 'publicationReceipt']);
    $router->map(['GET'], '/sis/sap-assessments/{id}/', [$sap, 'show'])->name('sis.sap_assessments.show');
    $costs = \Application\Http\Controller\AttendanceBudgetController::class;
    $router->map(['GET'], '/sis/attendance-budgets/', [$costs, 'index'])->name('sis.attendance_budgets');
    $router->map(['GET'], '/sis/attendance-budgets/terms/', [$costs, 'terms'])->name('sis.attendance_budgets.terms');
    $router->map(['GET'], '/sis/attendance-budgets/need-sources/', [$costs, 'needChoices'])
        ->name('sis.attendance_budgets.need_sources');
    $router->map(['POST'], '/sis/attendance-budgets/review/', [$costs,
        'review'])->name('sis.attendance_budgets.review');
    $router->map(['POST'], '/sis/attendance-budgets/confirm/', [$costs,
        'confirm'])->name('sis.attendance_budgets.confirm');
    $router->map(['POST'], '/sis/attendance-budgets/{id}/receipt/', [$costs, 'receipt'])
        ->name('sis.attendance_budgets.receipt');
    $router->map(['GET'], '/sis/attendance-budgets/{id}/', [$costs, 'show'])->name('sis.attendance_budgets.show');
    $router->map(['GET'], '/sis/aid/funds/', [$aid, 'funds'])->name('sis.aid.funds');
    $router->map(['GET'], '/sis/aid/funds/{id}/', [$aid, 'fund'])->name('sis.aid.fund');
    $router->map(['GET'], '/sis/aid/chart/', [$aid, 'chart'])->name('sis.aid.chart');
    $router->map(['POST'], '/sis/aid/funds/receipt/', [$aid, 'publicationReceipt'])
        ->name('sis.aid.funds.receipt');
    $router->map(['POST'], '/sis/aid/funds/review/', [$aid, 'reviewFund'])->name('sis.aid.funds.review');
    $router->map(['GET'], '/sis/aid/accounts/{account}/', [$aid, 'packages'])->name('sis.aid.packages');
    $router->map(['POST'], '/sis/aid/accounts/{account}/offer/', [$aid, 'offer'])->name('sis.aid.offer');
    $router->map(['GET'], '/sis/aid/packages/{id}/', [$aid, 'show'])->name('sis.aid.show');
    $router->map(['POST'], '/sis/aid/packages/{id}/review/', [$aid, 'review'])->name('sis.aid.review');
    $router->map(['POST'], '/sis/aid/accounts/{account}/receipt/', [$aid, 'receipt'])
        ->name('sis.aid.receipt');
    $router->map(['POST'], '/sis/aid/confirm/', [$aid, 'confirm'])->name('sis.aid.confirm');
    $router->group(params: ['middleware' => ['pell.enabled']], callback: static function (RouteGroup $router): void {
        $router->get(
            '/portal/api/pell-cash/',
            [\Application\Http\Controller\PellRecipientCashController::class, 'ownerShow']
        );
        $router->map(
            ['GET'],
            '/portal/api/pell-awards/',
            [\Application\Http\Controller\PellAwardController::class, 'ownerShow']
        )->name('portal.pell_award.show');
        $router->map(
            ['GET'],
            '/portal/api/pell-overpayments/',
            [\Application\Http\Controller\PellOverpaymentController::class, 'ownerShow']
        )->name('portal.pell_overpayment.show');
        $overpayments = \Application\Http\Controller\PellOverpaymentController::class;
        $pellPosting = \Application\Http\Controller\PellPostingController::class;
        $paidRevision = \Application\Http\Controller\PellPaidRevisionController::class;
        $router->get('/sis/pell-awards/paid-revision/context/', [$paidRevision, 'context']);
        $router->post('/sis/pell-awards/paid-revision/review/', [$paidRevision, 'review']);
        $router->post('/sis/pell-awards/paid-revision/confirm/', [$paidRevision, 'confirm']);
        $paidAllocation = \Application\Http\Controller\PellPaidAllocationController::class;
        $router->get('/sis/pell-awards/paid-allocation/context/', [$paidAllocation, 'context']);
        $router->post('/sis/pell-awards/paid-allocation/review/', [$paidAllocation, 'review']);
        $router->post('/sis/pell-awards/paid-allocation/confirm/', [$paidAllocation, 'confirm']);
        $pellCash = \Application\Http\Controller\PellRecipientCashController::class;
        $cashRestorations = \Application\Http\Controller\PellCashRestorationController::class;
        $router->get('/sis/pell-cash/restorations/context/', [$cashRestorations, 'context']);
        $router->post('/sis/pell-cash/restorations/review/', [$cashRestorations, 'review']);
        $router->post('/sis/pell-cash/restorations/confirm/', [$cashRestorations, 'confirm']);
        $checkVoids = \Application\Http\Controller\PellCashCheckVoidController::class;
        $router->get('/sis/pell-cash/check-voids/context/', [$checkVoids, 'context']);
        $router->post('/sis/pell-cash/check-voids/review/', [$checkVoids, 'review']);
        $router->post('/sis/pell-cash/check-voids/confirm/', [$checkVoids, 'confirm']);
        $returnBank = \Application\Http\Controller\PellReturnBankController::class;
        $router->get('/sis/pell-cash/return-bank/context/', [$returnBank, 'context']);
        $router->post('/sis/pell-cash/return-bank/review/', [$returnBank, 'review']);
        $router->post('/sis/pell-cash/return-bank/confirm/', [$returnBank, 'confirm']);
        $returnCod = \Application\Http\Controller\PellReturnCodController::class;
        $router->get('/sis/pell-cash/return-cod/context/', [$returnCod, 'context']);
        $router->post('/sis/pell-cash/return-cod/review/', [$returnCod, 'review']);
        $router->post('/sis/pell-cash/return-cod/confirm/', [$returnCod, 'confirm']);
        $programReturns = \Application\Http\Controller\PellCashProgramReturnController::class;
        $router->get('/sis/pell-cash/program-returns/context/', [$programReturns, 'context']);
        $router->post('/sis/pell-cash/program-returns/review/', [$programReturns, 'review']);
        $router->post('/sis/pell-cash/program-returns/confirm/', [$programReturns, 'confirm']);
        $router->get('/sis/pell-cash/', [$pellCash, 'show']);
        $router->get('/sis/pell-cash/reissues/context/', [$pellCash, 'reissueContext']);
        $router->post('/sis/pell-cash/reissues/review/', [$pellCash, 'reviewReissue']);
        $router->post('/sis/pell-cash/reissues/confirm/', [$pellCash, 'confirmReissue']);
        $router->get('/sis/pell-cash/context/', [$pellCash, 'context']);
        $router->get('/sis/pell-cash/assets/', [$pellCash, 'assets']);
        $router->post('/sis/pell-cash/review/', [$pellCash, 'review']);
        $router->post('/sis/pell-cash/confirm/', [$pellCash, 'confirm']);
        $router->post('/sis/pell-cash/outcome/review/', [$pellCash, 'reviewOutcome']);
        $router->post('/sis/pell-cash/outcome/confirm/', [$pellCash, 'confirmOutcome']);
        $router->get('/sis/pell-disbursements/context/', [$pellPosting, 'context']);
        $router->get('/sis/pell-disbursements/cash-context/', [$pellPosting, 'cashContext']);
        $router->get('/sis/pell-disbursements/counterparts/', [$pellPosting, 'counterparts']);
        $router->post('/sis/pell-disbursements/review/', [$pellPosting, 'review']);
        $router->post('/sis/pell-disbursements/confirm/', [$pellPosting, 'confirm']);
        $federalExchanges = \Application\Http\Controller\FederalExchangeController::class;
        $router->get('/sis/federal-exchanges/', [$federalExchanges, 'forAward'])->name('sis.federal_exchange.award');
        $router->get('/sis/federal-exchanges/queue/', [$federalExchanges, 'worklist'])
            ->name('sis.federal_exchange.queue');
        $router->get('/sis/federal-exchanges/reporting-queue/', [$federalExchanges, 'reportingWorklist'])
            ->name('sis.federal_exchange.reporting_queue');
        $router->post('/sis/federal-exchanges/prepare/review/', [$federalExchanges, 'reviewPrepare']);
        $router->post('/sis/federal-exchanges/prepare/confirm/', [$federalExchanges, 'confirmPrepare']);
        $router->get('/sis/federal-exchanges/{id}/', [$federalExchanges, 'show'])->name('sis.federal_exchange.show');
        $router->get('/sis/federal-exchanges/{id}/download/', [$federalExchanges, 'download']);
        $router->post('/sis/federal-exchanges/{id}/download/', [$federalExchanges, 'download']);
        $router->post('/sis/federal-exchanges/{id}/review/', [$federalExchanges, 'review']);
        $router->post('/sis/federal-exchanges/{id}/confirm/', [$federalExchanges, 'confirm']);
        $router->post('/sis/federal-exchanges/{id}/response/review/', [$federalExchanges, 'reviewResponse']);
        $router->post('/sis/federal-exchanges/{id}/web/review/', [$federalExchanges, 'reviewWebResponse']);
        $pellSettings = \Application\Http\Controller\PellSettingsController::class;
        $router->map(['GET'], '/sis/pell-settings/', [$pellSettings, 'show'])->name('sis.pell_settings.show');
        $router->map(['POST'], '/sis/pell-settings/review/', [$pellSettings, 'review'])
            ->name('sis.pell_settings.review');
        $router->map(['POST'], '/sis/pell-settings/confirm/', [$pellSettings, 'confirm'])
            ->name('sis.pell_settings.confirm');
        $pellAwards = \Application\Http\Controller\PellAwardController::class;
        $router->map(['GET'], '/sis/pell-awards/', [$pellAwards, 'show'])->name('sis.pell_award.show');
        $router->map(['GET'], '/sis/pell-awards/context/', [$pellAwards, 'context'])->name('sis.pell_award.context');
        $router->map(['POST'], '/sis/pell-awards/review/', [$pellAwards, 'review'])->name('sis.pell_award.review');
        $router->map(['POST'], '/sis/pell-awards/confirm/', [$pellAwards, 'confirm'])->name('sis.pell_award.confirm');
        $router->map(['GET'], '/sis/pell-overpayments/procedures/context/', [$overpayments, 'procedureContext'])
            ->name('sis.pell_overpayment.procedure_context');
        $router->map(['GET'], '/sis/pell-overpayments/', [$overpayments, 'show'])->name('sis.pell_overpayment.show');
        $router->map(['GET'], '/sis/pell-overpayments/context/', [$overpayments, 'context'])
            ->name('sis.pell_overpayment.context');
        $router->map(['POST'], '/sis/pell-overpayments/review/', [$overpayments, 'review'])
            ->name('sis.pell_overpayment.review');
        $router->map(['POST'], '/sis/pell-overpayments/confirm/', [$overpayments, 'confirm'])
            ->name('sis.pell_overpayment.confirm');
    });
};
