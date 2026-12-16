<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Laravel\Scout\Traits\ConfiguresJobOptions;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Scout;
use Aimeos\Cms\Tenancy;


/**
 * Reindexes all pages of a tenant, e.g. after its languages changed.
 *
 * Only one job per tenant waits in the queue, so saving the settings repeatedly doesn't flood
 * the queue and the search engine shared by all tenants. Changes saved while the job runs
 * queue the next one.
 */
class IndexPages implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use ConfiguresJobOptions;
    use Dispatchable;
    use Queueable;


    /** @var int Seconds until the lock expires if the job is lost, e.g. after clearing the queue */
    public int $uniqueFor = 3600;


    /**
     * @param string $tenant Tenant ID
     */
    public function __construct( public string $tenant )
    {
        $page = new PageView();

        // same queue as the jobs indexing the pages when they are saved
        $this->onConnection( $page->syncWithSearchUsing() )->onQueue( $page->syncWithSearchUsingQueue() );
        $this->configureJob();
    }


    public function handle(): void
    {
        Tenancy::run( $this->tenant, fn() => Scout::pages() );
    }


    public function uniqueId(): string
    {
        return $this->tenant;
    }
}
