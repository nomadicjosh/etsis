<?php

declare(strict_types=1);

namespace Domain\Shared\EventSourcing;

/** Fixed operator diagnostics only. Never carries identifiers, decrypted data or an upstream message. */
enum HistoryFailureKind: string
{
    case Integrity = 'journal_integrity';
    case KeyUnavailable = 'key_unavailable';
    case EnvelopeAuthentication = 'envelope_authentication';
}
