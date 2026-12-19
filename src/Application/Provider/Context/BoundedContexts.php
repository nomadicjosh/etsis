<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Every bounded context provider, in registration order. Each one wires only its own context. */
final class BoundedContexts
{
    public const array PROVIDERS = [
        AcademicCalendarServiceProvider::class,
        AcademicRecordServiceProvider::class,
        AccessServiceProvider::class,
        AdmissionsServiceProvider::class,
        AdvisingServiceProvider::class,
        AidServiceProvider::class,
        AssistanceServiceProvider::class,
        AuditServiceProvider::class,
        CatalogServiceProvider::class,
        CommunicationsServiceProvider::class,
        DegreeAuditServiceProvider::class,
        EnrollmentAgreementServiceProvider::class,
        FinanceServiceProvider::class,
        GradebookServiceProvider::class,
        GraduationServiceProvider::class,
        HumanResourcesServiceProvider::class,
        ImportServiceProvider::class,
        LmsServiceProvider::class,
        OfficeServiceProvider::class,
        PaymentsServiceProvider::class,
        PersonServiceProvider::class,
        PortalServiceProvider::class,
        RegistrationServiceProvider::class,
        ReportingServiceProvider::class,
        RulesServiceProvider::class,
        SchedulingServiceProvider::class,
        ServiceFeeServiceProvider::class,
        SharedServiceProvider::class,
        StudentServiceProvider::class,
        SupportServiceProvider::class,
        TranscriptServiceProvider::class,
        TransferServiceProvider::class,
        TuitionServiceProvider::class,
        UserServiceProvider::class,
        WebsiteFormsServiceProvider::class,
        WorkspaceServiceProvider::class,
    ];
}
