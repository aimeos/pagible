<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Events;

use Aimeos\Cms\Watch;
use Illuminate\Foundation\Events\Dispatchable;


/**
 * Audit event for created and revoked access links.
 *
 * Dispatched by Links::create() and Links::revoke(). The links themselves aren't stored,
 * so the audit log is the only record of the shared pages.
 */
final class LinkChanged implements Loggable
{
    use Dispatchable;

    /**
     * @param string $action "create" for a new link or "revoke" for revoking all links of the tenant
     * @param string $pageId ID of the shared page, empty when revoking
     * @param string $variantId ID of the page variant the link redirects to, empty when revoking
     * @param bool $descendants Whether the link also grants access to the sub-pages
     * @param int $expires Unix timestamp when the link expires, 0 when revoking
     */
    public function __construct(
        public readonly string $action,
        public readonly string $actorEmail,
        public readonly string $pageId = '',
        public readonly string $variantId = '',
        public readonly bool $descendants = false,
        public readonly int $expires = 0,
        public readonly string $ip = '',
        public readonly string $userAgent = '',
        public readonly string $tenant = '',
    ) {}


    /**
     * Returns the audit entry, always logged as warning.
     *
     * @return array{message: string, fields: array<string, mixed>, level: 'warning'}
     */
    public function log() : array
    {
        return ['message' => 'cms.link', 'level' => 'warning', 'fields' => [
            'action' => $this->action,
            'actor' => $this->actorEmail,
            'page_id' => $this->pageId,
            'variant_id' => $this->variantId,
            'descendants' => $this->descendants,
            'expires' => $this->expires ? gmdate( 'c', $this->expires ) : null,
            'ip' => Watch::mask( $this->ip ),
            'user_agent' => Watch::mask( $this->userAgent ),
            'tenant_id' => $this->tenant,
        ]];
    }
}
