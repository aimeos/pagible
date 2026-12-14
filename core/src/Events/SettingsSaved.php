<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Events;

use Aimeos\Cms\Watch;
use Illuminate\Foundation\Events\Dispatchable;


/**
 * Audit event for changed tenant settings.
 *
 * Dispatched by Settings::save() and contains the names of the changed keys only,
 * never their values, because settings can contain secrets like API keys.
 */
final class SettingsSaved implements Loggable
{
    use Dispatchable;

    /**
     * @param array<int, string> $saved Keys of the overwritten settings
     * @param array<int, string> $reset Keys of the settings reset to the global defaults
     */
    public function __construct(
        public readonly string $actorEmail,
        public readonly array $saved = [],
        public readonly array $reset = [],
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
        return ['message' => 'cms.settings', 'level' => 'warning', 'fields' => [
            'action' => 'save',
            'actor' => $this->actorEmail,
            'saved' => $this->saved,
            'reset' => $this->reset,
            'ip' => Watch::mask( $this->ip ),
            'user_agent' => Watch::mask( $this->userAgent ),
            'tenant_id' => $this->tenant,
        ]];
    }
}
