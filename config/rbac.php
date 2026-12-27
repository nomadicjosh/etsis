<?php

declare(strict_types=1);

// Initial migration seed only. Runtime authorization is database controlled.
return [
    "permissions" => [
        "admin:sso:link" => ["description" => "Review provider identity links for existing institutional accounts."],
        "admin:sso:configure" => ["description" => "Configure institutional Google and Microsoft sign-in."],
        "admin:institution:configure" => [
            "description" => "Maintain the institution name shown in messages and pages.",
        ],
        "admin:security-notices:review" => [
            "description" => "Review account security notices whose delivery was uncertain.",
        ],
        "sis:history:verify" => [
            "description" => "Run bounded selected-record history checks and read their support receipts.",
        ],
        "sis:portal:publish" => ["description" => "Approve, schedule, return and archive campus content."],
        "sis:registration:prerequisite-exception" => [
            "description" => "Approve and revoke pursuit-scoped prerequisite exceptions.",
        ],
        "sis:load:policy" => ["description" => "Publish institutional and program enrollment-load policies."],
        "sis:load:determine" => [
            "description" => "Record current enrollment-load determinations from verified registrations.",
        ],
        "sis:standing:correct" => ["description" => "Correct recorded academic standing on closed pursuits."],
        "sis:standing:configure" => ["description" => "Maintain institutional academic standing labels."],
        "sis:standing:manage" => ["description" => "Review dated student academic standing decisions."],
        "sis:advising:appointments:correct" => [
            "description" => "Correct recorded advising appointment attendance with a reason.",
        ],
        "sis:advising:appointments:manage" => [
            "description" => "Schedule advising appointments and record attendance outcomes.",
        ],
        'sis:advising:policy' => ['description' => 'Configure reviewed institution appointment booking limits.'],
        "sis:advising:checkin" => ["description" => "Record advising check-ins and manage student follow-up."],
        "sis:advising:manage" => ["description" => "Review dated student advisor assignments."],
        "sis:academic:course:amend" => [
            "description" => "Correct institutional awarded courses and their exact publications.",
        ],
        "sis:academic:placement:amend" => [
            "description" => "Correct academic posting terms on institutional credits.",
        ],
        'sis:registration:policy' => ['description' => 'Configure institutional registration timetable policy.'],
        "sis:admissions:amend" => [
            "description" => "Request corrections and assist with application answer resubmission.",
        ],
        "sis:admissions:defer" => ["description" => "Approve deferred and changed entry terms before matriculation."],
        'sis:admissions:offers' => [
            'description' => 'Issue admission offers and record documented applicant responses.',
        ],
        'sis:admissions:policy' => ['description' => 'Configure institutional admissions policies.'],
        'sis:admissions:withdraw' => [
            'description' => 'Withdraw pre-matriculation applications and return withdrawn applications to review.',
        ],
        'sis:admissions:documents:retain' => [
            'description' => 'Manage admissions document access, holds, retention and reviewed disposal.',
        ],
        'sis:catalog:policy' => ['description' => 'Configure institutional academic catalog policy boundaries.'],
        "sis:moodle:manage" => ["description" => "Review optional Moodle status and request connection checks."],
        'sis:aid:configure' => [
            'description' => 'Review and configure annual institutional Pell participation and routing.',
        ],
        'sis:aid:exchange:read' => ['description' => 'Read restricted federal exchange status and history.'],
        'sis:aid:exchange:submit' => ['description' => 'Prepare, hand off and record federal aid file exchanges.'],
        'sis:aid:exchange:resolve' => [
            'description' => 'Resolve controlled untransmitted federal file custody and release its fence.',
        ],
        "sis:aid:eligibility:read" => ["description" => "Read restricted general federal aid eligibility reviews."],
        "sis:aid:eligibility:decide" => [
            "description" => "Record, correct or void reviewed general federal aid outcomes.",
        ],
        "sis:ai:degree:readiness" => ["description" => "Request optional saved-degree setup suggestions."],
        "sis:ai:section:readiness" => ["description" => "Request optional saved-section readiness suggestions."],
        "sis:ai:course:rewrite" => ["description" => "Request optional rewrites of saved course descriptions."],
        "sis:ai:course:expand" => ["description" => "Request optional expansion of saved course descriptions."],
        "sis:ai:course:readiness" => [
            "description" => "Request optional course publication-readiness suggestions.",
        ],
        "sis:ai:course:description" => ["description" => "Request optional course description drafts."],
        "sis:admissions:correct" => [
            "description" => "Approve reasoned admissions outcome corrections before matriculation.",
        ],
        "sis:gradebook:certify" => ["description" => "Review and certify retained class-wide final grades."],
        "sis:gradebook:amend" => ["description" => "Approve reasoned final-grade corrections."],
        'sis:gradebook:approve' => [
            'description' => 'Approve or reject another registrar’s requested grade correction.',
        ],
        'sis:gradebook:policy' => ['description' => 'Configure institutional final-grade correction approval policy.'],
        'sis:gradebook:closed' => [
            'description' => 'Correct recorded grades on withdrawn institutional enrollments.',
        ],
        'sis:academic:credits:amend' => [
            'description' => 'Approve reasoned institutional credit-unit corrections.',
        ],
        'sis:academic-work:scope' => ['description' =>
            'Attribute academic work to pursuits and approve or revoke cross-pursuit reuse.'],
        "sis:degree-audit:adjust" => [
            "description" => "Approve and revoke student-program course waivers and minimum exceptions.",
        ],
        "sis:degree-audit:assign" => [
            "description" => "Assign reviewed published degree requirements to student programs.",
        ],
        "admin:access:manage" => ["description" => "Administer roles, permissions and user grants."],
        "sis" => [
            "description" => "Student information system",
            "permissions" => [
                "sis:reporting:manage" => ["description" => "Create and share constrained student reports."],
                "sis:reporting:admin" => ["description" => "Administer institution reports."],
                "sis:reporting:run" => ["description" => "Run owned or explicitly shared student reports."],
                "sis:import:manage" => ["description" => "Import validated academic catalog data."],
                "sis:communications:manage" => [
                    "description" => "Manage and dispatch institution communications.",
                ],
                "sis:communications:admin" => ["description" => "Administer institution communications."],
                "sis:portal:manage" => ["description" => "Manage institution portal publications."],
                "sis:portal:admin" => ["description" => "Administer portal publications."],
                "sis:registration:reinstate" => [
                    "description" => "Review and reinstate tracked withdrawn course attempts.",
                ],
                "sis:registration:waitlist" => [
                    "description" => "Review section waitlists and record attributed request removals.",
                ],
                "sis:registration:manage" => [
                    "description" => "Manage registration and enrollment changes.",
                ],
                'sis:restrictions:manage' => ['description' => 'Manage holds in explicitly delegated offices.'],
                'sis:restrictions:handoff' => [
                    'description' => 'Approve reviewed hold handoffs between authorized offices.',
                ],
                "sis:gradebook:manage" => ["description" => "Manage grades across course sections."],
                "sis:scheduling:manage" => ["description" => "Manage room booking approvals."],
                "sis:hr:time-policy" => ["description" => "Publish institutional timesheet review policies."],
                "sis:hr:time-exception" => ["description" => "Approve documented timesheet policy exceptions."],
                "sis:hr:primary" => ["description" => "Designate primary employment positions with HR authority."],
                "sis:hr:manage" => ["description" => "Manage employment and timesheet approvals."],
                "sis:transfer:manage" => ["description" => "Manage transfer courses and credit awards."],
                "sis:payments:configure" => [
                    "description" => "Review named payment connections and purpose routing with a finance ledger duty.",
                ],
                "sis:finance:ledger" => [
                    "description" => "Post and reverse balanced general-ledger journals.",
                ],
                "sis:audit:read" => ["description" => "Read business audit metadata."],
                "sis:catalog:manage" => ["description" => "Manage academic programs and terms."],
                "sis:finance:post" => ["description" => "Post student charges, payments and refunds."],
                "sis:finance:read" => ["description" => "Read student accounts."],
                "sis:person:assign-id" => ["description" => "Assign and change institutional person IDs."],
                "sis:person:manage" => ["description" => "Create person records."],
                "sis:admissions:manage" => ["description" => "Manage admissions and matriculation."],
                "sis:student:read" => ["description" => "Read student records."],
                "sis:transcript:manage" => ["description" => "Process official transcript requests."],
            ],
        ],
        "admin" => [
            "description" => "Administration",
            "permissions" => [
                "admin:dashboard" => ["description" => "Can access the dashboard."],
                "admin:profile" => ["description" => "Can edit own profile."],
                "admin:create:user" => ["description" => "Can create users."],
                "admin:edit:user" => ["description" => "Can edit a user profile."],
                "admin:delete:user" => ["description" => "Can delete a user profile."],
            ],
        ],
        "webmaster" => [
            "description" => "Website creator and builder.",
            "permissions" => [
                "vihzhuo:manage" => ["description" => "Can use the Vihzhuo pagebuilder to build pages."],
            ],
        ],
    ],
    "roles" => [
        // Legacy migration roles 8–12: super administrator, faculty, parent, student and staff.
        // Super authority is evaluated directly from the protected system role, including future permissions.
        "super" => [
            "description" => "Super administrator",
            "permissions" => [],
        ],
        "faculty" => [
            "description" => "Faculty: assigned-class access is checked by the application.",
            "permissions" => ["admin:dashboard", "admin:profile", "sis:reporting:run"],
        ],
        "parent" => [
            "description" => "Parent: dependent-record access requires a separate consent policy.",
            "permissions" => ["admin:profile"],
        ],
        "student" => [
            "description" => "Student: academic and financial access is limited to owned records.",
            "permissions" => ["admin:profile"],
        ],
        "staff" => [
            "description" => "Staff: institution-wide privileges require explicit office grants.",
            "permissions" => ["admin:dashboard", "admin:profile"],
        ],
        "user" => [
            "description" => "Regular user",
            "permissions" => ["admin:profile"],
        ],
        "manager" => [
            "description" => "Editor",
            "permissions" => ["admin:dashboard", "admin:profile"],
        ],
        "admin" => [
            "description" => "Administrator",
            "permissions" => [
                "admin", "webmaster", "sis", "admin:institution:configure", "admin:security-notices:review",
            ],
        ],
    ],
];
