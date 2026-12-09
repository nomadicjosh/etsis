<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'pursuit' => require dirname(__DIR__, 2) . '/shared/transcript-pursuit-labels.php',
    "title" => trans("Transcript layouts"),
    "intro" => trans(
        "Design and publish institutional transcript presentation. Issued documents keep "
        . "their original content and appearance.",
    ),
    "create" => trans("Create a layout"),
    "empty" => trans(
        "No institutional transcript layouts have been published. Built-in layouts remain available.",
    ),
    "open" => trans("Open layout"),
    "more" => trans("Load more"),
    "back" => trans("Back to layouts"),
    "back_record" => trans("Back to record"),
    "revise" => trans("Revise layout"),
    "version" => trans("Version"),
    "history" => trans("Publication history"),
    "export" => trans("Export JSON definition"),
    "publish" => trans("Publish reviewed layout"),
    "unsaved" => trans("Draft changed. Review again before publishing."),
    "scope" => trans("Applicability"),
    "code" => trans("Layout code (institution- prefix)"),
    "label" => trans("Layout name"),
    "purpose" => trans("Transcript record"),
    "academic" => trans("Academic"),
    "continuing_education" => trans("Continuing education"),
    "copies" => trans("Copy type"),
    "both" => trans("Official and unofficial"),
    "official" => trans("Official"),
    "unofficial" => trans("Unofficial"),
    "paper" => trans("Paper size"),
    "letter" => trans("Letter"),
    "a4" => trans("A4"),
    "active" => trans("Available for new documents"),
    "retired" => trans("Retired"),
    "default" => trans("Use as a default"),
    "scope_hint" => trans(
        "No selected academic levels means all levels. A level-specific default takes "
        . "priority over a general default. Levels come from the retained program definition; "
        . "unknown levels require a general layout.",
    ),
    "levels" => trans("Academic levels"),
    "remove" => trans("Remove"),
    "search" => trans("Find academic levels"),
    "font" => trans("Typeface"),
    "sans" => trans("Sans serif"),
    "serif" => trans("Serif"),
    "mono" => trans("Monospace"),
    "size" => trans("Text size"),
    "accent" => trans("Accent color"),
    "alignment" => trans("Header alignment"),
    "left" => trans("Left"),
    "center" => trans("Center"),
    "density" => trans("Table spacing"),
    "compact" => trans("Compact"),
    "comfortable" => trans("Comfortable"),
    "margin" => trans("Page margin"),
    "presentation" => trans("Presentation"),
    "heading" => trans("Additional heading"),
    "notes" => trans("Explanatory notes"),
    "footer" => trans("Footer text"),
    "sections" => trans("Section order"),
    "identity" => trans("Student and program"),
    "credentials" => trans("Conferred credentials"),
    "standing" => trans("Academic standing"),
    "coursework" => trans("Coursework"),
    "totals" => trans("Totals"),
    "up" => trans("Move up"),
    "down" => trans("Move down"),
    "order_hint" => trans(
        "Drag sections or use the move buttons. Identity, coursework, totals and copy "
        . "status remain protected. CEU documents exclude academic credits, GPA and "
        . "credentials.",
    ),
    "reason" => trans("Publication reason"),
    "review" => trans("Review layout"),
    "reviewed" => trans(
        "Review the fictional preview, then publish these exact settings.",
    ),
    "preview" => trans("Fictional transcript preview"),
    "transfer" => trans("Import and export"),
    "import" => trans("Import JSON definition"),
    "import_hint" => trans(
        "Definitions contain presentation settings only. Imports create a new draft; use a "
        . "unique institution- code. PHP, HTML templates, CSS files and images cannot be "
        . "uploaded here. Publication validates all settings.",
    ),
    "invalid_import" => trans(
        "Choose a complete JSON transcript definition no larger than 32 KiB.",
    ),
    "print_ceu" => trans("Print or download CEU record"),
    'record_heading' => trans('Your academic record'),
    'record_intro' => trans('View an unofficial record here, or request an official transcript for registrar review.'),
    'record_open' => trans('View unofficial record'),
    'record_academic' => trans('Unofficial academic record'),
    'record_course' => trans('Course'),
    'record_title' => trans('Title'),
    'record_credits' => trans('Credits earned'),
    'record_grade' => trans('Grade'),
    'record_ungraded' => trans('Not yet graded'),
    'record_table' => trans('Unofficial transcript'),
    'record_reference' => trans('For personal reference. Official transcripts are issued by the registrar.'),
    'record_loading' => trans('Loading unofficial record…'),
    'record_retry' => trans('Reload unofficial record'),
    'record_error' => trans('This unofficial record is unavailable. Reload it to try again.'),
    'record_denied' => trans(
        'Private transcript details have been cleared. Reopen the record after access is restored.'
    ),
    "print" => trans("Print or download"),
    'copy_retry' => trans('Reload copy choices'),
    'copy_no_layouts' => trans('No unofficial layouts are available for this selection.'),
    'copy_layout_changed' => trans('Your previous layout is unavailable. Choose another layout to create a copy.'),
    "view_copy" => trans("View printable copy"),
    "download_pdf" => trans("Download PDF"),
    "choose_copy" => trans("Choose an unofficial layout"),
    'choose_calculation' => trans('Transcript calculation profile'),
    'posted_calculation' => trans('Posted-attempt summary'),
    'calculation_hint' => trans(
        'This profile applies to the academic coursework included in this copy. '
        . 'Recorded grades and quantities stay unchanged.'
    ),
    "copy_hint" => trans(
        "Unofficial copies are for personal reference. Request an official transcript through the registrar.",
    ),
    "loading" => trans("Loading available layouts…"),
    "load_error" => trans(
        "Layouts are unavailable. Reopen this record to try again.",
    ),
];
