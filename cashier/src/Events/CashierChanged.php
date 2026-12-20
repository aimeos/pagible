<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;


/**
 * Audit event for payment-derived access changes.
 *
 * Grants, renewals, and revocations are dispatched by CashierAccess after the access
 * projection of the user has changed, so every provider and webhook is covered. Rejected
 * CMS payments are dispatched by CashierProvider. Events dispatched within a transaction
 * are only delivered after the commit.
 */
final class CashierChanged implements Loggable, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param string $action "grant", "renew", "revoke", or "ignored"
     * @param string $userId ID of the user whose access changed
     * @param string $provider Payment provider, e.g. "stripe"
     * @param string $sourceId Provider ID of the payment or subscription
     * @param string $role Granted or revoked frontend access role
     * @param int|null $end Unix timestamp in milliseconds when a subscription grant ends, NULL for permanent grants
     * @param int|null $occurred Unix timestamp in milliseconds of the provider event
     * @param string $reason Why a CMS payment was ignored
     */
    public function __construct(
        public readonly string $action,
        public readonly string $userId,
        public readonly string $provider = '',
        public readonly string $sourceId = '',
        public readonly string $role = '',
        public readonly ?int $end = null,
        public readonly ?int $occurred = null,
        public readonly string $reason = '',
        public readonly string $tenant = '',
    ) {}


    /**
     * Returns the audit entry; ignored CMS payments are logged as warning.
     *
     * @return array{message: string, fields: array<string, mixed>, level: 'info'|'warning'}
     */
    public function log() : array
    {
        return ['message' => 'cms.cashier', 'level' => $this->action === 'ignored' ? 'warning' : 'info', 'fields' => [
            'action' => $this->action,
            'user_id' => $this->userId,
            'provider' => $this->provider,
            'source_id' => $this->sourceId,
            'role' => $this->role,
            'end' => $this->end !== null ? gmdate( 'c', intdiv( $this->end, 1000 ) ) : null,
            'occurred_at' => $this->occurred !== null ? gmdate( 'c', intdiv( $this->occurred, 1000 ) ) : null,
            'reason' => $this->reason,
            'tenant_id' => $this->tenant,
        ]];
    }
}
