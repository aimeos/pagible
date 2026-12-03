<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Tags;


/**
 * Prepares the HTML by the content plugins which don't need the custom fields of the page like Joomla.
 *
 * The content plugins run in the order of Joomla's onContentPrepare event: the "Content - Fields" plugin replaces
 * the field shortcodes, the "Content - Load Modules" plugin the module shortcodes, the "Content - Page Break" plugin
 * turns the page breaks into headings and the "Content - Email Cloaking" plugin links or unlinks the e-mail addresses.
 * The values of editor and text area fields and the contents of the inserted modules are prepared by them too. Content
 * uses them for the article texts and category descriptions together with the field shortcodes, so it depends
 * on this class but not the other way round.
 *
 * Args: arguments of a shortcode by name, see fields() and modules()
 *
 * @phpstan-type Args array{id?: string, position?: string, type?: string, title?: string, style?: string}
 */
class Prepare
{
    /** Shortcode of a custom field */
    public const FIELD = 'field';
    /** Shortcode of a custom field group */
    public const FIELD_GROUP = 'fieldgroup';
    /** Shortcode of the modules of a position */
    public const LOAD_POSITION = 'loadposition';
    /** Shortcode of a module by its type and title */
    public const LOAD_MODULE = 'loadmodule';
    /** Shortcode of a module by its ID */
    public const LOAD_MODULE_ID = 'loadmoduleid';
    /** Module style without title and wrapper */
    public const NO_STYLE = 'none';
    /** Regular expression matching the arguments of most shortcodes, all characters up to the closing brace in the same line */
    protected const ARGS_PATTERN = '[^}\n]*';
    /** Regular expression matching the module ID argument of the "{loadmoduleid ...}" shortcode without leading zeros */
    protected const ID_PATTERN = '[1-9][0-9]*';
    /** Regular expression matching the spaces between the name and the arguments of the field shortcodes */
    protected const FIELD_SPACE_PATTERN = '\s+';
    /** Regular expression matching the single white space character between the name and the arguments of the module shortcodes, further ones are part of the arguments */
    protected const MODULE_SPACE_PATTERN = '\s';
    /** Regular expression matching an HTML text which is a single paragraph, its content as first group */
    protected const SINGLE_PARAGRAPH_PATTERN = '#^<p(?:\s[^>]*)?>((?:(?!<p[\s>]).)*)</p>$#is';

    /** Title of the pages without title, ":num" is replaced by the page number */
    protected const UNTITLED_PAGE = 'Page :num';
    /** Tag of the headings replacing the page breaks, Joomla shows the page titles below the article title */
    protected const HEADING_TAG = 'h2';
    /** Regular expression matching the page breaks of the "Content - Page Break" plugin */
    protected const PAGEBREAK_PATTERN = '/<hr\b[^>]*class="system-pagebreak"[^>]*>/i';
    /** Regular expression matching the attributes like Joomla's Utility::parseAttributes(), only double-quoted values with case-sensitive names */
    protected const ATTRIBUTE_PATTERN = '/([\w:-]+)[\s]?=[\s]?"([^"]*)"/';
    /** Regular expression matching the white space including non-breaking spaces at the start and end of a text */
    protected const SPACE_PATTERN = '/^[\s\p{Z}]+|[\s\p{Z}]+$/u';

    /** Shortcode disabling the "Content - Email Cloaking" plugin for the text */
    protected const CLOAK_OFF = '{emailcloak=off}';
    /** Regular expression matching the tags whose content isn't searched for e-mail addresses, "/" for closing tags as first and the tag name as second group */
    protected const SKIPPED_TAG_PATTERN = '/^<(\/?)(a|script|style|textarea)\b/i';
    /** Regular expression matching a whole element whose content is raw text, which may contain "<" and isn't searched */
    protected const RAW_ELEMENT_PATTERN = '/^<(script|style|textarea)\b.*<\/\1\s*>$/is';
    /**
     * Regular expression fragment matching the attributes of a tag, ">" in quoted attribute values doesn't end the tag.
     *
     * Like in browsers, quotes only start a quoted value directly after "=" and optional white space. Unquoted values
     * end at white space or ">", so quotes in them like in title=it's don't start a quoted value.
     */
    protected const TAG_ATTRIBUTES = '(?:[^>=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>]*+))*+';
    /**
     * Regular expression splitting the HTML into tags and texts.
     *
     * Only comments and "<" followed by a letter, "/" or "!" and a letter are tags like in browsers, so other "<"
     * like in "a < b" are text. Script, style and textarea elements are matched as a whole because their content
     * is raw text which may contain "<", e.g. "if(a<b)". Quoted values which aren't closed end at the first ">"
     * like unquoted ones. The pattern contains only one capturing group, so preg_split() returns the texts and
     * tags alternating.
     */
    protected const TAG_SPLIT_PATTERN = '/(<!--.*?-->'
        . '|<script\b' . self::TAG_ATTRIBUTES . '>.*?<\/script\s*>'
        . '|<style\b' . self::TAG_ATTRIBUTES . '>.*?<\/style\s*>'
        . '|<textarea\b' . self::TAG_ATTRIBUTES . '>.*?<\/textarea\s*>'
        . '|<[\/!]?[a-z]' . self::TAG_ATTRIBUTES . '>'
        . '|<[\/!]?[a-z][^>]*>)/is';

    /*
     * The following expressions are the ones of the "Content - Email Cloaking" plugin of Joomla, so the same
     * e-mail addresses and link texts are found.
     */

    /** E-mail addresses: local part, "@", domain labels with dots and the top level domain of 2 to 24 characters */
    protected const EMAIL_PATTERN = "[\p{L}\p{N}.'\-+]+@(?:[.\-\p{L}\p{N}]+\.)+[\-\p{L}\p{N}]{2,24}";
    /**
     * First character of a link text: any character except the ASCII controls, e.g. Latin-1, Cyrillic, Greek or CJK
     * letters and the no-break space, which Joomla accepts as UTF-8 byte sequences. Without Unicode mode, the bytes
     * of the non-ASCII characters match.
     */
    protected const EMAIL_TEXT_START = '[^\x00-\x1f]';
    /** Plain link text: the first character followed by anything except tags */
    protected const EMAIL_TEXT = self::EMAIL_TEXT_START . '[^<>]+';
    /** Opening tags around the link text: <span ...>, <span>, <strong>, <strong><span ...> or <strong><span> */
    protected const EMAIL_SPAN_OPEN = '(?:<span[^>]+>|<span>|<strong>|<strong><span[^>]+>|<strong><span>)';
    /** Closing tags after the link text: </span>, </strong> or </span></strong> */
    protected const EMAIL_SPAN_CLOSE = '(?:<\/span>|<\/strong>|<\/span><\/strong>)';
    /** Link text in <span> and <strong> tags */
    protected const EMAIL_SPAN = self::EMAIL_SPAN_OPEN . self::EMAIL_TEXT . self::EMAIL_SPAN_CLOSE;
    /** Link text which is an image, optionally followed by text */
    protected const EMAIL_IMAGE = '<img[^>]+>(?:' . self::EMAIL_TEXT . ')?';
    /** Warning if the shortcodes of a text are kept because the regular expression failed, gets the PCRE error */
    protected const SHORTCODES_FAILED = 'Kept the shortcodes of the text because they could not be replaced: %s';
    /** Warning if the page breaks of a text are kept because the regular expression failed, gets the PCRE error */
    protected const PAGEBREAKS_FAILED = 'Kept the page breaks of the text because they could not be replaced: %s';
    /** Maximum number of prepared module contents kept, so the cache doesn't grow with every menu item */
    protected const MODULE_CACHE_SIZE = 1000;

    /** @var array<string, array{0: string, 1: list<\Closure(): void>}> Prepared contents of the modules with their warnings by language, menu item and content hash, see module() */
    protected array $prepared = [];
    /** Number of warnings about replacements which failed so far, see warner() */
    protected int $failures = 0;


    /**
     * Initializes the object.
     *
     * @param Site $site Settings of the Joomla site with the enabled plugins and their options
     * @param Modules $modules Inserts the modules of the module shortcodes
     * @param (\Closure(string): void)|null $warn Shows each warning about shortcodes or page breaks which can't be replaced (not once),
     *  prefixed by the text, language and menu item, see warner(), ignored if NULL
     */
    public function __construct(
        protected Site $site,
        protected Modules $modules,
        protected ?\Closure $warn = null
    ) {
    }


    /**
     * Prepares the HTML by the enabled content plugins in the order Joomla runs them.
     *
     * The "Content - Fields" plugin replaces the field shortcodes before the "Content - Load Modules" plugin
     * replaces the module shortcodes, so module shortcodes in editor and text area fields are replaced too.
     * The "Content - Page Break" plugin runs afterwards and the "Content - Email Cloaking" plugin last, see cloak().
     *
     * @param Rendering $rendering Article text, category description, field value or module content with its language and menu item
     * @param (\Closure(Shortcode): ?string)|null $fields Replaces the field shortcodes, NULL keeps them
     * @param bool $pageBreaks TRUE to turn the page breaks into headings
     * @return string Prepared HTML
     */
    public function prepare( string $html, Rendering $rendering, ?\Closure $fields = null, bool $pageBreaks = false ): string
    {
        return $this->cloak( $html, function( $html ) use ( $rendering, $fields, $pageBreaks ) {
            $plugins = $this->site->plugins;

            if( $fields && $plugins->contentFields() ) {
                // module shortcodes in the field values are replaced afterwards together with the ones of the text
                $html = self::fields( $html, $fields, $this->warner( $rendering ) );
            }

            $html = $this->replaceModules( $html, $rendering );

            if( $pageBreaks && $plugins->pageBreak() ) {
                $html = self::headings( $html, $this->site->languages->locale( $rendering->language ), $this->warner( $rendering ) );
            }

            return $html;
        } );
    }


    /**
     * Replaces the shortcodes of the HTML and cloaks the e-mail addresses afterwards like the "Content - Email Cloaking" plugin.
     *
     * The plugin doesn't cloak the e-mail addresses of texts containing the lower case "{emailcloak=off}" shortcode,
     * which is removed in any case before the other shortcodes are replaced. The modules inserted by the shortcodes
     * remove their own ones when they are prepared by the content plugins.
     *
     * Each nested module cloaks its own e-mail addresses before they are cloaked again as part of the text around
     * them. This is kept because the results differ if the text disables the plugin or the module is in a link.
     *
     * @param \Closure(string): string $replace Replaces the shortcodes of the HTML
     * @return string Prepared HTML
     */
    public function cloak( string $html, \Closure $replace ): string
    {
        $plugins = $this->site->plugins;

        if( !$plugins->emailCloak() ) {
            return $replace( $html );
        }

        if( ( $uncloaked = self::cloakOff( $html ) ) !== null ) {
            return $replace( $uncloaked );
        }

        // the plugin turns the e-mail addresses into links or shows linked ones as text, depending on its mode
        $html = $replace( $html );
        return $plugins->mailto() ? self::emails( $html ) : self::unlinkEmails( $html );
    }


    /**
     * Replaces the module shortcodes by the modules if the "Content - Load Modules" plugin is enabled.
     *
     * @param Rendering $rendering Article text, category description or field value with its language and menu item
     * @return string HTML with replaced module shortcodes
     */
    public function replaceModules( string $html, Rendering $rendering ): string
    {
        $plugins = $this->site->plugins;

        if( !$plugins->loadModule() ) {
            return $html;
        }

        $replace = fn( Shortcode $shortcode ) => $this->modules->shortcode( $shortcode, $rendering, fn( string $html ) => $this->module( $html, $rendering ) );
        return self::modules( $html, $replace, $plugins->style(), $this->warner( $rendering ), $this->modules->guard( ... ) );
    }


    /**
     * Returns the closure showing the warnings about the rendered text, which are prefixed by the text, language and menu item.
     *
     * @param Rendering $rendering Article text, category description, field value or module content with its language and menu item
     * @return (\Closure(string): void)|null Shows the warning or NULL if warnings are ignored
     */
    protected function warner( Rendering $rendering ): ?\Closure
    {
        if( !( $warn = $this->warn ) ) {
            return null;
        }

        $text = ( $rendering->label !== '' ? ucfirst( $rendering->label ) : 'Text' ) . ' (' . $rendering->language
            . ( $rendering->itemId ? ', menu item ' . $rendering->itemId : '' ) . ')';

        // warnings in module contents are shown only if the replacements around them succeed, see Modules::defer()
        return function( string $message ) use ( $warn, $text ) {
            $this->failures++;
            $this->modules->defer( fn() => $warn( '  ' . $text . ': ' . ltrim( $message ) ) );
        };
    }


    /**
     * Prepares the HTML of a module inserted by a module shortcode by the content plugins like Joomla.
     *
     * Custom modules with "Prepare Content" enabled are prepared by all content plugins in the "mod_custom.content"
     * context of mod_custom, which has no field values, so field shortcodes in them are removed. This is recursive because modules can contain module shortcodes themselves.
     * The recursion ends because Modules::shortcode() keeps the shortcodes which are replaced at the moment
     * (see Modules::$loading), so each nested level needs another shortcode from the module contents.
     *
     * The prepared contents don't depend on the article, only on the language and the menu item, so they are reused
     * unless a shortcode was kept while preparing them, because then they depend on the shortcodes replaced around them.
     * The warnings about removed modules are pending until the replacement around them succeeds, so they are cached
     * and raised again when the contents are reused, in case the replacement failed before. The contents aren't
     * reused if a replacement failed while preparing them, because the warnings name the text which contains them.
     *
     * @param Rendering $rendering Article text or category description containing the module shortcode
     * @return string Prepared HTML
     */
    protected function module( string $html, Rendering $rendering ): string
    {
        $key = $rendering->language . '/' . $rendering->itemId . '/' . hash( 'xxh128', $html );

        if( isset( $this->prepared[$key] ) ) {
            [$result, $warnings] = $this->prepared[$key];
        }
        else
        {
            $kept = $this->modules->kept();
            $failures = $this->failures;
            [$result, $warnings] = $this->modules->collect( fn() => $this->prepare( $html, $rendering->embedded(), fn() => '' ) );

            if( $this->modules->kept() === $kept && $this->failures === $failures )
            {
                $this->prepared[$key] = [$result, $warnings];
                $this->prepared = Database::limit( $this->prepared, static::MODULE_CACHE_SIZE );
            }
        }

        // the warnings are passed to the replacement around the module, which shows them if it succeeds
        foreach( $warnings as $warning ) {
            $this->modules->defer( $warning );
        }

        return $result;
    }


    /**
     * Replaces the shortcodes of the "Content - Fields" plugin by their output like Joomla.
     *
     * The plugin replaces the "{field ID}" and "{fieldgroup ID}" shortcodes before the "Content - Load Modules" plugin
     * replaces the module shortcodes, see modules(). The "{emailcloak=off}" shortcodes are handled by cloak().
     * Shortcodes which are the only content of a paragraph replace the whole paragraph, so the HTML isn't nested in it.
     *
     * The closure gets the shortcode with its name and arguments:
     * - "field": "id" of the field
     * - "fieldgroup": "id" of the field group, "0" for the fields without group or "*" for all fields
     *
     * @param string $html HTML with shortcodes like "{field 3}" or "{fieldgroup 1}"
     * @param \Closure(Shortcode): ?string $replace Returns the HTML for the shortcode or NULL to keep it
     * @param (\Closure(string): void)|null $warn Shows a warning if the shortcodes can't be replaced, ignored if NULL
     * @return string HTML with replaced shortcodes
     */
    public static function fields( string $html, \Closure $replace, ?\Closure $warn = null ): string
    {
        // like Joomla, the quick check is case-sensitive while the shortcodes are matched case-insensitively
        if( !str_contains( $html, self::FIELD ) ) {
            return $html;
        }

        $names = self::FIELD . '|' . self::FIELD_GROUP;

        return self::replaceShortcodes( $html, $names, self::FIELD_SPACE_PATTERN, self::ARGS_PATTERN, function( string $name, string $arg ) use ( $replace ) {
            $id = (int) explode( ',', $arg )[0];

            if( $name === self::FIELD && $id ) {
                return $replace( new Shortcode( self::FIELD, ['id' => (string) $id], $arg ) );
            }

            // like Joomla, "{FIELD 3}" and "{field abc}" are field groups, the upper case ones are only replaced if a lower case "field" is in the HTML too
            return $replace( new Shortcode( self::FIELD_GROUP, ['id' => $arg === Fields::ALL_GROUPS ? Fields::ALL_GROUPS : (string) $id], $arg ) );
        }, $warn );
    }


    /**
     * Replaces the shortcodes of the "Content - Load Modules" plugin by their output like Joomla.
     *
     * The plugin replaces the "{loadposition ...}", "{loadmodule ...}" and "{loadmoduleid ...}" shortcodes one after
     * another, so the later ones are also replaced in the output of the former ones. Shortcodes which are the only
     * content of a paragraph replace the whole paragraph, so the HTML isn't nested in it.
     *
     * The closure gets the shortcode with its name and arguments:
     * - "loadposition": module "position" and module "style"
     * - "loadmodule": module "type", module "title" or an empty string and module "style"
     * - "loadmoduleid": module "id" and module "style"
     *
     * @param string $html HTML with shortcodes like "{loadposition banner}" or "{loadmoduleid 5}"
     * @param \Closure(Shortcode): ?string $replace Returns the HTML for the shortcode or NULL to keep it
     * @param string $style Default module style of the "Content - Load Modules" plugin
     * @param (\Closure(string): void)|null $warn Shows a warning if the shortcodes can't be replaced, ignored if NULL
     * @param (\Closure(\Closure(): ?string): ?string)|null $guard Runs the replacement returning NULL if it failed, see Modules::guard()
     * @return string HTML with replaced shortcodes
     */
    public static function modules( string $html, \Closure $replace, string $style = self::NO_STYLE, ?\Closure $warn = null, ?\Closure $guard = null ): string
    {
        // argument patterns and arguments of the module shortcodes in the order Joomla replaces them
        $shortcodes = [
            self::LOAD_POSITION => [self::ARGS_PATTERN, function( string $arg ) use ( $style ) {
                $args = explode( ',', $arg );
                return ['position' => trim( $args[0] ), 'style' => trim( $args[1] ?? $style )];
            }],
            self::LOAD_MODULE => [self::ARGS_PATTERN, function( string $arg ) use ( $style ) {
                $args = explode( ',', $arg );
                return ['type' => trim( $args[0] ), 'title' => htmlspecialchars_decode( trim( $args[1] ?? '' ) ), 'style' => trim( $args[2] ?? $style )];
            }],
            self::LOAD_MODULE_ID => [self::ID_PATTERN, fn( string $arg ) => ['id' => $arg, 'style' => self::NO_STYLE]],
        ];

        foreach( $shortcodes as $name => [$pattern, $args] )
        {
            // like Joomla, only shortcodes in lower case are found by the check but all are replaced then
            if( str_contains( $html, '{' . $name ) )
            {
                // the matched name can be in upper case, the shortcode always gets the lower case name
                $html = self::replaceShortcodes( $html, $name, self::MODULE_SPACE_PATTERN, $pattern, fn( string $matched, string $arg ) => $replace( new Shortcode( strtolower( $matched ), $args( $arg ), $arg ) ), $warn, $guard );
            }
        }

        return $html;
    }


    /**
     * Replaces the shortcodes matching the name and argument patterns.
     *
     * The regular expression has three alternatives, which are tested in this order:
     * - a paragraph containing only the shortcode, which is replaced as a whole including the paragraph
     * - a shortcode inside of a text
     * - an opening or closing paragraph tag, which only tracks if the following shortcodes are inside of a paragraph
     *
     * Shortcodes inside of a paragraph get the content of a single paragraph without the paragraph, so the
     * paragraphs aren't nested. The names in the matched shortcodes keep their case.
     *
     * The replacements run while the regular expression walks through the HTML, so it can fail after some of them.
     * The guard discards their side effects like warnings about removed modules then, because the HTML is kept.
     *
     * @param string $names Regular expression matching the shortcode names
     * @param string $space Regular expression matching the spaces between the name and the arguments
     * @param string $arg Regular expression matching the arguments of the shortcode
     * @param \Closure(string, string): ?string $replace Returns the HTML for the name and the arguments of the shortcode or NULL to keep it
     * @param (\Closure(string): void)|null $warn Shows a warning if the regular expression fails and the HTML is kept, ignored if NULL
     * @param (\Closure(\Closure(): ?string): ?string)|null $guard Runs the replacement returning NULL if it failed, see Modules::guard()
     * @return string HTML with replaced shortcodes
     */
    protected static function replaceShortcodes( string $html, string $names, string $space, string $arg, \Closure $replace, ?\Closure $warn = null, ?\Closure $guard = null ): string
    {
        // the name and argument groups are prefixed by "p" for whole paragraphs and by "i" for shortcodes inside of texts
        $shortcode = fn( string $prefix ) => '\{(?<' . $prefix . 'name>' . $names . ')' . $space . '(?<' . $prefix . 'arg>' . $arg . ')\}';
        // the paragraph tag is followed by its attributes or ">", so tags like "<pre>" or "<picture>" don't match
        $paragraph = '<p(?:\s[^>]*)?>\s*' . $shortcode( 'p' ) . '\s*<\/p>';
        $tag = '<(?<close>\/?)p(?=[\s>])';

        // TRUE after an opening and FALSE after a closing paragraph tag, updated by the callback while it walks through the HTML
        $inside = false;

        $guard ??= fn( \Closure $run ) => $run();

        return $guard( fn() => preg_replace_callback( '/' . $paragraph . '|' . $shortcode( 'i' ) . '|' . $tag . '/i', function( $match ) use ( &$inside, $replace ) {
            // paragraph containing only the shortcode
            if( isset( $match['pname'] ) ) {
                return $replace( $match['pname'], $match['parg'] ?? '' ) ?? $match[0];
            }

            // paragraph tag
            if( !isset( $match['iname'] ) ) {
                $inside = ( $match['close'] ?? '' ) === '';
                return $match[0];
            }

            // shortcode inside of a text

            $result = $replace( $match['iname'], $match['iarg'] ?? '' ) ?? $match[0];
            return $inside && preg_match( self::SINGLE_PARAGRAPH_PATTERN, $result, $inline ) ? $inline[1] : $result;
        }, $html, flags: PREG_UNMATCHED_AS_NULL ) ) ?? self::failed( $html, self::SHORTCODES_FAILED, $warn );
    }


    /**
     * Replaces the page breaks of the "Content - Page Break" plugin by headings with their titles.
     *
     * Joomla splits the article into pages, tabs or sliders at the page breaks, Pagible shows the whole text.
     * Like the page titles of Joomla's default layout, a non-empty alternative text is used before the title
     * and pages without both are numbered. The attributes are read like Joomla does, see attributes().
     *
     * @param string $html HTML with tags like <hr class="system-pagebreak" title="Part 2" alt="Second part">
     * @param string|null $locale Locale of the titles of pages without title or NULL for the current one
     * @param (\Closure(string): void)|null $warn Shows a warning if the page breaks can't be replaced, ignored if NULL
     * @return string HTML with headings like <h2>Second part</h2> instead
     */
    public static function headings( string $html, ?string $locale = null, ?\Closure $warn = null ): string
    {
        $num = 1;

        return preg_replace_callback( self::PAGEBREAK_PATTERN, function( $match ) use ( &$num, $locale ) {
            return self::heading( $match[0], ++$num, $locale );
        }, $html ) ?? self::failed( $html, self::PAGEBREAKS_FAILED, $warn );
    }


    /**
     * Shows the warning with the error of the failed regular expression and returns the unchanged HTML.
     *
     * The regular expressions fail e.g. if the backtrack limit is reached, then the HTML is kept instead of being lost.
     *
     * @param string $html Unchanged HTML
     * @param string $message Warning with a placeholder for the PCRE error
     * @param (\Closure(string): void)|null $warn Shows the warning, ignored if NULL
     * @return string Unchanged HTML
     */
    protected static function failed( string $html, string $message, ?\Closure $warn ): string
    {
        if( $warn ) {
            $warn( sprintf( $message, preg_last_error_msg() ) );
        }

        return $html;
    }


    /**
     * Returns the heading replacing the page break.
     *
     * @param string $tag Page break tag like <hr class="system-pagebreak" title="Part 2" alt="Second part">
     * @param int $num Number of the page starting after the page break
     * @param string|null $locale Locale of the title of pages without title or NULL for the current one
     * @return string Heading like <h2>Second part</h2> with the escaped title
     */
    protected static function heading( string $tag, int $num, ?string $locale ): string
    {
        $attrs = self::attributes( $tag );
        $title = self::trim( Tags::decode( $attrs['alt'] ?? '' ) );

        // like Joomla's default layout, empty alternative texts are skipped
        if( $title === '' ) {
            $title = self::trim( Tags::decode( $attrs['title'] ?? '' ) );
        }

        $text = $title !== '' ? $title : __( self::UNTITLED_PAGE, ['num' => $num], $locale );

        return '<' . self::HEADING_TAG . '>' . e( $text ) . '</' . self::HEADING_TAG . '>';
    }


    /**
     * Returns the attributes of the tag like Joomla's Utility::parseAttributes().
     *
     * Joomla only reads double-quoted values and the names are case-sensitive, so alt='Part' or ALT="Part"
     * are ignored. If an attribute is given several times, the last one is used.
     *
     * @param string $tag Page break tag like <hr class="system-pagebreak" title="Part 2" alt="">
     * @return array<string, string> Attribute names and their raw values with HTML entities
     */
    protected static function attributes( string $tag ): array
    {
        preg_match_all( self::ATTRIBUTE_PATTERN, $tag, $matches, PREG_SET_ORDER );
        return array_column( $matches, 2, 1 );
    }


    /**
     * Removes the white space including non-breaking spaces like decoded "&nbsp;" at the start and end of the text.
     *
     * @param string $text Decoded text
     * @return string Trimmed text, an empty string if it only contains white space
     */
    protected static function trim( string $text ): string
    {
        // invalid UTF-8 can't be matched with Unicode properties, only its ASCII white space is removed then
        return preg_replace( self::SPACE_PATTERN, '', $text ) ?? trim( $text );
    }


    /**
     * Returns the text without the shortcodes disabling the "Content - Email Cloaking" plugin if one is in lower case.
     *
     * Like Joomla, the plugin doesn't change the e-mail addresses of these texts and removes the shortcodes in any case.
     *
     * @return string|null Text without the shortcodes or NULL if the text doesn't disable the plugin
     */
    public static function cloakOff( string $html ): ?string
    {
        return str_contains( $html, self::CLOAK_OFF ) ? str_ireplace( self::CLOAK_OFF, '', $html ) : null;
    }


    /**
     * Turns the e-mail addresses in the text into links like the "Content - Email Cloaking" plugin does.
     *
     * The plugin hides the addresses from spam bots by JavaScript, Pagible shows plain links instead. Addresses
     * in tags, e.g. in attributes, and in links aren't changed.
     *
     * @param string $html HTML with e-mail addresses like "info@example.com"
     * @return string HTML with links like <a href="mailto:info@example.com">info@example.com</a>
     */
    public static function emails( string $html ): string
    {
        if( ( $parts = preg_split( self::TAG_SPLIT_PATTERN, $html, -1, PREG_SPLIT_DELIM_CAPTURE ) ) === false ) {
            return $html;
        }

        // number of open tags by tag name, so a closing tag only ends its own kind of tag
        $open = [];

        // the texts and the captured tags alternate, so texts starting with a "<" which isn't a tag are searched too
        foreach( $parts as $pos => $part )
        {
            if( $pos % 2 === 1 )
            {
                // whole script, style and textarea elements don't change the open tags, unclosed ones skip the rest
                if( !preg_match( self::RAW_ELEMENT_PATTERN, $part ) && preg_match( self::SKIPPED_TAG_PATTERN, $part, $match ) )
                {
                    $name = strtolower( $match[2] );
                    $open[$name] = max( 0, ( $open[$name] ?? 0 ) + ( $match[1] === '' ? 1 : -1 ) );
                }
            }
            elseif( !array_filter( $open ) && $part !== '' )
            {
                $parts[$pos] = self::pregReplace( '/' . self::EMAIL_PATTERN . '/i', '<a href="mailto:$0">$0</a>', $part );
            }
        }

        return implode( '', $parts );
    }


    /**
     * Replaces the links to e-mail addresses by their link text like the "Content - Email Cloaking" plugin does if it shows the addresses as text.
     *
     * Like Joomla, only links whose text is plain text, an image or text in <span> or <strong> tags are replaced.
     *
     * @param string $html HTML with links like <a href="mailto:info@example.com">Mail</a>
     * @return string HTML with the link texts like "Mail" instead
     */
    public static function unlinkEmails( string $html ): string
    {
        $link = self::EMAIL_TEXT . '|' . self::EMAIL_SPAN . '|' . self::EMAIL_IMAGE;
        $pattern = '/<a [^>]*href\s*=\s*"mailto:' . self::EMAIL_PATTERN . '(?:[?&][\x20-\x7f][^"<>]+)?"[^>]*>(' . $link . ')<\/a>/i';

        return self::pregReplace( $pattern, '$1', $html );
    }


    /**
     * Replaces the matches of the pattern in Unicode mode and falls back to bytes if the text isn't valid UTF-8.
     *
     * Unicode patterns fail on invalid UTF-8, so the text would be lost otherwise. Without Unicode mode, the
     * addresses and link texts in ASCII are still found and the text is kept unchanged if that fails too.
     *
     * @param string $pattern Regular expression without the "u" modifier
     * @param string $replace Replacement with references to the groups
     * @param string $text HTML or text
     * @return string Text with the replacements
     */
    protected static function pregReplace( string $pattern, string $replace, string $text ): string
    {
        return preg_replace( $pattern . 'u', $replace, $text ) ?? preg_replace( $pattern, $replace, $text ) ?? $text;
    }
}
