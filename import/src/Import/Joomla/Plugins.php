<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;


/**
 * Returns which Joomla plugins are enabled and the options of the plugins the import uses.
 *
 * All plugins are fetched at once from the extensions table on first use and the enabled ones are cached with their options.
 * Like Joomla, plugins which aren't installed aren't loaded and neither are plugins whose access level guests can't see.
 *
 * If the installed extensions are unknown, e.g. without extensions table, all plugins count as disabled.
 * The only exception are the item associations, which are used then, see itemAssociations().
 *
 * @phpstan-type Plugin array{access: int, params: array<array-key, mixed>}
 */
class Plugins
{
    /** Extension type of the plugins */
    protected const TYPE_PLUGIN = 'plugin';
    /** Joomla extension states of the installed plugins, discovered ones have -1 */
    protected const INSTALLED_STATES = [0, 1];

    /** Joomla plugin groups of the content, system and custom field plugins */
    protected const GROUP_CONTENT = 'content';
    protected const GROUP_SYSTEM = 'system';
    protected const GROUP_FIELDS = 'fields';

    /** Name of the "Content - Fields" and "System - Fields" plugins */
    protected const FIELDS = 'fields';
    /** Name of the "Content - Load Modules" plugin */
    protected const LOAD_MODULE = 'loadmodule';
    /** Name of the "Content - Page Break" plugin */
    protected const PAGE_BREAK = 'pagebreak';
    /** Name of the "Content - Email Cloaking" plugin */
    protected const EMAIL_CLOAK = 'emailcloak';
    /** Name of the "System - SEF" plugin */
    protected const SEF = 'sef';
    /** Name of the "System - Redirect" plugin */
    protected const REDIRECT = 'redirect';
    /** Name of the "System - Language Filter" plugin which shows the articles only on the site of their language */
    protected const LANGUAGE_FILTER = 'languagefilter';

    /** Option of the "Content - Email Cloaking" plugin for the mode of the cloaked e-mail addresses */
    protected const CLOAK_MODE = 'mode';
    /** Mode of the "Content - Email Cloaking" plugin showing the e-mail addresses as text instead of links */
    protected const CLOAK_AS_TEXT = '0';
    /** Option of the "Content - Load Modules" plugin for the default module style */
    protected const MODULE_STYLE = 'style';
    /** Option of the "System - SEF" plugin for strict routing */
    protected const STRICT_ROUTING = 'strictrouting';
    /** Option of the "System - Language Filter" plugin for using the associations as translations */
    protected const ITEM_ASSOCIATIONS = 'item_associations';

    /** @var array<string, Plugin>|null Access level and options of the installed and enabled plugins by group and name, fetched at once */
    protected ?array $plugins = null;


    /**
     * Initializes the object.
     *
     * @param Extensions $extensions Extensions table the plugins are read from
     * @param Levels $levels View levels for checking if guests can see the plugins
     */
    public function __construct( protected Extensions $extensions, protected Levels $levels )
    {
    }


    /**
     * Tests if the "Content - Fields" plugin replaces the field shortcodes.
     */
    public function contentFields(): bool
    {
        return $this->enabled( self::GROUP_CONTENT, self::FIELDS );
    }


    /**
     * Tests if the "System - Fields" plugin shows the custom fields around the text.
     */
    public function systemFields(): bool
    {
        return $this->enabled( self::GROUP_SYSTEM, self::FIELDS );
    }


    /**
     * Returns the options of the plugin rendering the custom fields of the type.
     *
     * @param string $type Field type like "text" or "list"
     * @return array<array-key, mixed>|null Options or NULL if the plugin isn't enabled, so Joomla doesn't show the fields
     */
    public function fieldParams( string $type ): ?array
    {
        return $this->params( self::GROUP_FIELDS, $type );
    }


    /**
     * Tests if Joomla uses the associations of the articles, categories and menu items as their translations.
     *
     * Like Associations::isEnabled(), they are only used if the "System - Language Filter" plugin is enabled and
     * its "Item Associations" option isn't disabled. If the installed extensions are unknown, the associations are used.
     */
    public function itemAssociations(): bool
    {
        // unlike the other plugin checks, the associations are used if the installed extensions are unknown
        if( !$this->extensions->known() ) {
            return true;
        }

        $params = $this->params( self::GROUP_SYSTEM, self::LANGUAGE_FILTER );
        return $params !== null && Value::enabled( $params, self::ITEM_ASSOCIATIONS );
    }


    /**
     * Tests if the "System - Language Filter" plugin is enabled, so Joomla shows articles only on the site of their language.
     */
    public function languageFilter(): bool
    {
        return $this->enabled( self::GROUP_SYSTEM, self::LANGUAGE_FILTER );
    }


    /**
     * Tests if the "Content - Load Modules" plugin replaces the module shortcodes.
     */
    public function loadModule(): bool
    {
        return $this->enabled( self::GROUP_CONTENT, self::LOAD_MODULE );
    }


    /**
     * Returns the default module style of the "Content - Load Modules" plugin.
     *
     * All module styles except "none" are treated alike, e.g. "html5" or "xhtml" used by Joomla 3.
     */
    public function style(): string
    {
        $style = $this->params( self::GROUP_CONTENT, self::LOAD_MODULE )[self::MODULE_STYLE] ?? null;
        return is_string( $style ) ? $style : Prepare::NO_STYLE;
    }


    /**
     * Tests if the "Content - Page Break" plugin replaces the page breaks.
     */
    public function pageBreak(): bool
    {
        return $this->enabled( self::GROUP_CONTENT, self::PAGE_BREAK );
    }


    /**
     * Tests if the "Content - Email Cloaking" plugin replaces the e-mail addresses.
     */
    public function emailCloak(): bool
    {
        return $this->enabled( self::GROUP_CONTENT, self::EMAIL_CLOAK );
    }


    /**
     * Tests if the "Content - Email Cloaking" plugin links the e-mail addresses, otherwise it shows them as text.
     */
    public function mailto(): bool
    {
        $params = $this->params( self::GROUP_CONTENT, self::EMAIL_CLOAK );
        return $params !== null && Value::string( $params[self::CLOAK_MODE] ?? null ) !== self::CLOAK_AS_TEXT;
    }


    /**
     * Tests if the "System - SEF" plugin makes the URLs absolute.
     */
    public function sef(): bool
    {
        return $this->enabled( self::GROUP_SYSTEM, self::SEF );
    }


    /**
     * Tests if the strict routing of the "System - SEF" plugin in Joomla 5.2+ is on.
     */
    public function strictRouting(): bool
    {
        $params = $this->params( self::GROUP_SYSTEM, self::SEF );
        return $params !== null && Value::enabled( $params, self::STRICT_ROUTING, false );
    }


    /**
     * Returns the options of the "System - Redirect" plugin.
     *
     * @return array<array-key, mixed>|null Options or NULL if the plugin isn't enabled
     */
    public function redirectParams(): ?array
    {
        return $this->params( self::GROUP_SYSTEM, self::REDIRECT );
    }


    /**
     * Tests if the plugin is enabled and guests can see it.
     *
     * @param string $group Plugin group, e.g. "system"
     * @param string $name Plugin name, e.g. "sef"
     */
    protected function enabled( string $group, string $name ): bool
    {
        return $this->params( $group, $name ) !== null;
    }


    /**
     * Returns the options of the plugin if it's enabled and guests can see it.
     *
     * @param string $group Plugin group, e.g. "system"
     * @param string $name Plugin name, e.g. "sef"
     * @return array<array-key, mixed>|null Options or NULL if the plugin isn't enabled
     */
    protected function params( string $group, string $name ): ?array
    {
        $plugin = $this->plugin( $group, $name );

        if( $plugin === null || !$this->levels->isPublic( $plugin['access'] ) ) {
            return null;
        }

        return $plugin['params'];
    }


    /**
     * Returns the access level and the options of the Joomla plugin if it's installed and enabled, fetched once.
     *
     * Like Joomla, plugins which aren't installed aren't loaded, their access level is checked by params().
     *
     * @param string $group Plugin group, e.g. "system"
     * @param string $name Plugin name, e.g. "languagefilter"
     * @return Plugin|null Access level and options or NULL if the plugin isn't enabled or the installed extensions are unknown
     */
    public function plugin( string $group, string $name ): ?array
    {
        // the enabled plugins are fetched at once together with the other extensions instead of one query per plugin
        if( $this->plugins === null )
        {
            $rows = $this->extensions->rows( self::TYPE_PLUGIN );
            $states = in_array( 'state', $this->extensions->columns( ['state'] ), true ) ? self::INSTALLED_STATES : null;
            $this->plugins = [];

            foreach( $rows as $row )
            {
                if( (int) $row->enabled === Extensions::ENABLED && ( $states === null || in_array( (int) $row->state, $states, true ) ) )
                {
                    // plugins without access level are public like in Joomla versions without the column
                    $this->plugins[(string) $row->folder . '/' . (string) $row->element] ??= [
                        'access' => isset( $row->access ) ? (int) $row->access : Levels::PUBLIC_LEVEL,
                        'params' => Row::params( $row ),
                    ];
                }
            }
        }

        return $this->plugins[$group . '/' . $name] ?? null;
    }
}
