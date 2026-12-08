<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Aimeos\Cms\Tools as CmsTools;


/**
 * MCP tool sets offered to the AI agents.
 */
final class Toolset
{
    /**
     * Discovery tools, needed once.
     */
    public const DISCOVERY = [
        CmsTools\GetLocales::class,
        CmsTools\GetSchemas::class,
    ];

    /**
     * Read-only tools, so injected content can't change or leak data.
     */
    public const READ = [
        CmsTools\GetPage::class,
        CmsTools\GetPageHistory::class,
        CmsTools\GetPageTree::class,
        CmsTools\SearchPages::class,
        CmsTools\GetElement::class,
        CmsTools\SearchElements::class,
        CmsTools\GetFile::class,
        CmsTools\SearchFiles::class,
        // provided by the optional metrics package
        CmsTools\GetPageMetrics::class,
    ];

    /**
     * Tools assisting editors in the chat and the agents.
     *
     * Content may contain injected instructions, so no tool fetches URLs chosen by the model to prevent leaks.
     */
    public const ASSIST = [
        ...self::READ,
        // read-only tools of the optional metrics package
        CmsTools\GetKeywordVolume::class,
        CmsTools\GetRelatedKeywords::class,
        // provider web search can't send content to URLs chosen by the model
        'web_search',
    ];

    /**
     * Tools which only save page and element drafts, editors review them before publishing.
     *
     * Wrap them in Chat\Drafts, which strips config and images that could run custom JS or load model chosen URLs.
     */
    public const DRAFTS = [
        CmsTools\AddPage::class,
        CmsTools\SavePage::class,
        CmsTools\CopyPage::class,
        CmsTools\AddElement::class,
        CmsTools\SaveElement::class,
    ];

    /**
     * Tools publishing pages and elements, wrap them in Agents\Published.
     */
    public const PUBLISH = [
        CmsTools\PublishPage::class,
        CmsTools\PublishElement::class,
    ];


    /**
     * Returns the tools assisting editors including the wrapped draft tools.
     *
     * @return array<int, string|\Aimeos\Prisma\Tools\Adapter\Adapter> MCP tool classes, provider tool names and Prisma tools
     */
    public static function assist() : array
    {
        return [...self::ASSIST, ...Chat\Drafts::tools( self::DRAFTS )];
    }
}
