<?php

declare(strict_types=1);

namespace Infrastructure\Payments;

use DomainException;
use Stripe\StripeClient;

use function Codefy\Framework\Helpers\trans;

/** Authenticated observations only. No bank details or upstream bodies leave this adapter. */
final class StripeBankDebit
{
    public static function inspect(
        #[\SensitiveParameter] StripeClient $client,
        #[\SensitiveParameter] array $session,
        #[\SensitiveParameter] array $pi,
        #[\SensitiveParameter] array $result
    ): array {
        if (
            ($pi['payment_method_types'] ?? null) !== ['us_bank_account']
            || ($session['payment_method_types'] ?? null) !== ['us_bank_account']
        ) {
            throw new DomainException(trans('The bank payment method does not match its checkout.'));
        }
        $result['intent'] = $pi['id'];
        $result['received_minor'] = $pi['amount_received'];
        $result['state'] = match ($pi['status'] ?? '') {
            'succeeded' => 'paid',
            'canceled', 'requires_payment_method' => $pi['amount_received'] === 0
            && in_array($session['status'], ['complete', 'expired'], true) ? 'cancelled' : 'processing',
            default => 'processing',
        };
        if ($result['state'] !== 'paid') {
            return $result;
        }
        $charge = $pi['latest_charge'] ?? null;
        if (
            !is_array($charge) || ($charge['object'] ?? null) !== 'charge'
            || ($charge['payment_intent'] ?? null) !== $pi['id']
            || ($charge['amount'] ?? null) !== $pi['amount_received']
            || strtoupper($charge['currency'] ?? '') !== $result['currency']
            || ($charge['payment_method_details']['type'] ?? null) !== 'us_bank_account'
            || !is_bool($charge['disputed'] ?? null)
        ) {
            throw new DomainException(trans('The bank receipt could not be authenticated.'));
        }
        if (!$charge['disputed']) {
            return $result;
        }
        $disputes = $client->disputes->all(['payment_intent' => $pi['id'], 'limit' => 2])->toArray();
        $items = $disputes['data'] ?? [];
        $d = count($items) === 1 ? $items[0] : [];
        $result['state'] = ($disputes['has_more'] ?? true) === false && count($items) === 1
        && ($d['object'] ?? null) === 'dispute' && ($d['payment_intent'] ?? null) === $pi['id']
        && ($d['charge'] ?? null) === $charge['id'] && ($d['livemode'] ?? null) === $pi['livemode']
        && ($d['amount'] ?? null) === $pi['amount_received']
        && strtoupper($d['currency'] ?? '') === $result['currency'] && ($d['status'] ?? null) === 'lost'
        && (($d['payment_method_details'] ?? null) === null
            || ($d['payment_method_details']['type'] ?? null) === 'us_bank_account')
        ? 'returned' : 'return_review';
        return $result;
    }
}
