<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Events;

use Aimeos\Cms\Models\CashierEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;


/**
 * Audit event for payment-derived access changes.
 *
 * Dispatched for every stored purchase history entry: grants, renewals, and revocations
 * written by CashierAccess after the access projection of the user has changed, so every
 * provider and webhook is covered, and rejected CMS payments written by CashierProvider.
 * Events dispatched within a transaction are only delivered after the commit.
 */
final class CashierChanged implements Loggable, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param CashierEvent $entry Stored purchase history entry
     */
    public function __construct( public readonly CashierEvent $entry ) {}


    /**
     * Returns the audit entry; ignored CMS payments are logged as warning.
     *
     * @return array{message: string, fields: array<string, mixed>, level: 'info'|'warning'}
     */
    public function log() : array
    {
        $entry = $this->entry;

        return ['message' => 'cms.cashier', 'level' => $entry->action === 'ignored' ? 'warning' : 'info', 'fields' => [
            'action' => $entry->action,
            'user_id' => $entry->user_id,
            'provider' => $entry->provider,
            'source_id' => $entry->source_id,
            'role' => $entry->role,
            'quantity' => $entry->quantity,
            'ends_at' => $entry->ends_at ? gmdate( 'c', $entry->ends_at->getTimestamp() ) : null,
            'occurred_at' => gmdate( 'c', $entry->occurred_at->getTimestamp() ),
            'reason' => $entry->reason,
            'tenant_id' => $entry->tenant_id,
        ]];
    }
}
