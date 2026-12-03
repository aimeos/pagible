<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Embeds as BaseEmbeds;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;


/**
 * Converts the texts of Drupal 7 fields to the format of Drupal 8.
 *
 * Links to translation nodes and translated terms point to their source, the file tags of the Media module become
 * images or links to the files and the tags of the Video Filter module iframes or links.
 */
class V7Text
{
    /** Maximum number of cached file records and texts */
    protected const CACHE_SIZE = Data::MAX_CACHED;
    /** Regular expression matching the file tags of the Media module with their JSON data */
    protected const MEDIA_TAG = '/\[\[(\{.+?\})\]\]/s';

    /** @var array<int, \stdClass|null> file_managed records by file ID */
    protected array $files = [];
    /** @var array<string, array<int, array<string, string>>> Alternative texts and titles of the File Entity module by field name, file ID and language */
    protected array $fileTexts = [];
    /** @var array<int, string>|null Lower case path prefixes of the Locale module languages without slashes, e.g. "de" */
    protected ?array $prefixes = null;
    /** @var array<int, string>|null Text formats with the enabled filter of the Video Filter module, ["*"] for all without filter table, empty if the module is disabled */
    protected ?array $videoFormats = null;


    /**
     * @param Connection $db Connection to the Drupal database
     * @param V7Db $d7 Tables, variables, locales and records of the Drupal 7 database
     * @param \Closure(int): int $nid Returns the target node ID of a Drupal 7 node ID
     * @param \Closure(): array<int, int> $terms Returns the term IDs in the default language by ID of the translated terms
     * @param \Closure(string, string): void $warnOnce Shows the warning of the key only once
     * @param (\Closure(string): bool)|null $host Tests if the host name is the one of the Drupal site, NULL if unknown
     * @param (\Closure(): string)|null $base Returns the base path of subdirectory installations like "/drupal" or empty, NULL if unknown
     */
    public function __construct( protected Connection $db, protected V7Db $d7, protected \Closure $nid, protected \Closure $terms, protected \Closure $warnOnce,
        protected ?\Closure $host = null, protected ?\Closure $base = null )
    {
    }


    /**
     * Replaces the file tags of the Media module in the text by images or links to the files.
     *
     * Links to translation nodes of the Content Translation module become links to their source nodes
     * and links to translated terms of the i18n Taxonomy module links to their source terms. Only relative
     * links and links to the hosts of the Drupal site are changed.
     *
     * @param string $text Text like 'Photo: [[{"fid":"1","type":"media","attributes":{"alt":"Photo"}}]]'
     * @param string $langcode Drupal language of the text for the texts of the files or empty for the default language
     * @param string|null $format Text format of the text like "full_html" for the tags of the Video Filter module, NULL or empty for the fallback format
     */
    public function convert( string $text, string $langcode = '', ?string $format = null ): string
    {
        // relative paths like "node/5" and the non-clean URLs like "?q=node/5" are links to the nodes and terms too
        $link = '(\shref\s*=\s*(["\'])([^"\']*?)(?:\/|[?&]q=|(?<=["\']))%s\/)(\d+)(?=[\/?#&]|\2)';
        $text = $this->replaced( preg_replace_callback( '/' . sprintf( $link, 'node' ) . '/i',
            fn( $m ) => $m[1] . ( $this->local( $m[3] ) ? ( $this->nid )( (int) $m[4] ) : $m[4] ), $text ), $text, 'rewrite the node links' );
        $text = $this->replaced( preg_replace_callback( '/' . sprintf( $link, 'taxonomy\/term' ) . '/i',
            fn( $m ) => $m[1] . ( $this->local( $m[3] ) ? ( ( $this->terms )()[(int) $m[4]] ?? $m[4] ) : $m[4] ), $text ), $text, 'rewrite the term links' );
        $text = $this->videoFormat( $format ) ? $this->videoFilter( $text ) : $text;
        $this->prefetch( $this->fids( $text ) );

        return $this->replaced( preg_replace_callback( static::MEDIA_TAG, function( $m ) use ( $langcode ) {
            $data = json_decode( $m[1], true );

            if( !is_array( $data ) || !( $file = $this->file( self::fid( $data ) ) ) )
            {
                ( $this->warnOnce )( 'media:tag', '  Removed file tags of the Media module with invalid data or missing files from the content' );
                return '';
            }

            $uri = (string) $file->uri;
            $attrs = (array) ( $data['attributes'] ?? [] );
            $fields = (array) ( $data['fields'] ?? [] );
            // texts of the tag, overridden in the editor or of the file entity
            $value = fn( string $name ) => trim( self::scalar( $attrs, $name ) )
                ?: $this->fieldText( $fields, $name, $langcode )
                ?: $this->fileText( (int) $file->fid, $name, $langcode );
            $alt = $value( 'alt' );
            $title = $value( 'title' );
            $align = $this->align( $attrs, $fields );

            // remote videos of the Media: YouTube, Media: Vimeo and Media: oEmbed modules, embedded by the importer
            if( preg_match( '#^(?:youtube|vimeo|oembed)://#i', $uri ) ) {
                return '<iframe src="' . e( $uri ) . '" title="' . e( $title ?: $alt ?: (string) $file->filename ) . '"></iframe>';
            }

            // files of other stream wrappers like "s3://" have no URL path below the Drupal root
            if( !preg_match( '#^(?:public|private)://#', $uri ) )
            {
                ( $this->warnOnce )( 'media:scheme', '  Removed file tags of the Media module with files of unsupported stream wrappers (e.g. "' . strtok( $uri, ':' ) . '://") from the content' );
                return '';
            }

            // file names like "report#1.pdf" are URL encoded, so Site::fileUri() returns the file URI again
            $url = Files::privatePath( $uri ) ?? '/' . $this->publicPath() . '/' . Files::encode( substr( $uri, 9 ) );

            return str_starts_with( (string) $file->filemime, 'image/' )
                ? '<img src="' . e( $url ) . '" alt="' . e( $alt ) . '"' . ( $title !== '' ? ' title="' . e( $title ) . '"' : '' ) . ( $align !== '' ? ' data-align="' . $align . '"' : '' ) . '>'
                : '<a href="' . e( $url ) . '">' . e( $alt ?: (string) $file->filename ) . '</a>';
        }, $text ), $text, 'replace the file tags of the Media module' );
    }


    /**
     * Tests if the start of a link up to the node or term path is relative or contains a host name of the Drupal site.
     *
     * The path may only consist of the base path of subdirectory installations, a language prefix of the Locale
     * module and "index.php" with the parameters of non-clean URLs, so links like "/blog/node/5" are kept.
     *
     * @param string $prefix Start of the link, e.g. "", "/de", "https://example.com", "/index.php?q=de" or "mailto:"
     */
    protected function local( string $prefix ): bool
    {
        if( preg_match( '#^(?:[a-z][a-z0-9+.\-]*:)?//([^/?\#]*)#i', $prefix, $m ) )
        {
            if( !$this->host || !( $this->host )( (string) preg_replace( '/^.*@/', '', $m[1] ) ) ) {
                return false;
            }

            $prefix = substr( $prefix, strlen( $m[0] ) );
        }
        elseif( preg_match( '/^[a-z][a-z0-9+.\-]*:/i', $prefix ) )
        {
            return false;
        }

        // relative paths like "../de" and the language prefixes in the "q" parameter like "?q=de" are the same
        [$path, $query] = array_pad( explode( '?', $prefix, 2 ), 2, null );
        $path = (string) preg_replace( '#/index\.php$#i', '', rtrim( '/' . ltrim( (string) preg_replace( '#^(?:\.\.?/)+#', '', (string) $path ), '/' ), '/' ) );

        if( $query !== null && preg_match( '/(?:^|&)q=(.*)$/', $query, $q ) ) {
            $path .= '/' . $q[1];
        }

        $base = $this->base ? trim( ( $this->base )(), '/' ) : '';
        $path = strtolower( rtrim( $path, '/' ) );

        foreach( array_unique( ['', $base !== '' ? '/' . strtolower( $base ) : ''] ) as $start )
        {
            if( $path === $start || str_starts_with( $path, $start . '/' ) && in_array( substr( $path, strlen( $start ) + 1 ), $this->prefixes(), true ) ) {
                return true;
            }
        }

        return false;
    }


    /**
     * Returns the lower case path prefixes of the languages of the Locale module.
     *
     * @return array<int, string> Prefixes without slashes, e.g. "de"
     */
    protected function prefixes(): array
    {
        return $this->prefixes ??= $this->d7->exists( 'languages' )
            ? $this->db->table( 'languages' )->pluck( 'prefix' )->map( fn( $prefix ) => strtolower( trim( (string) $prefix, '/' ) ) )->filter()->values()->all()
            : [];
    }


    /**
     * Returns the directory of the public files relative to the Drupal root, e.g. "sites/default/files".
     *
     * Without the "file_public_path" variable, Drupal uses the files directory of the site configuration,
     * e.g. "sites/example.com/files" in multi-site installations, which isn't known. Empty values are the same.
     */
    protected function publicPath(): string
    {
        if( ( $path = trim( (string) $this->d7->variable( 'file_public_path' ), '/' ) ) === '' ) {
            ( $this->warnOnce )( 'media:path', '  Drupal variable "file_public_path" isn\'t set, files of the Media module tags are expected in "' . Site::PUBLIC_PATH . '"' );
        }

        return $path ?: Site::PUBLIC_PATH;
    }


    /**
     * Converts the texts like convert() and fetches the files of the file tags of all texts at once.
     *
     * @param array<int|string, string> $texts Texts with file tags of the Media module
     * @param array<int|string, string|null> $formats Text formats of the texts with the same keys, see convert()
     * @return array<int|string, string> Converted texts with the same keys
     */
    public function convertAll( array $texts, array $formats = [] ): array
    {
        $this->prefetchTags( $texts );

        foreach( $texts as $key => $text ) {
            $texts[$key] = $this->convert( $text, '', $formats[$key] ?? null );
        }

        return $texts;
    }


    /**
     * Fetches the files of the file tags of the Media module in the texts at once.
     *
     * @param iterable<int|string, string> $texts Texts like 'Photo: [[{"fid":"1","type":"media"}]]'
     */
    public function prefetchTags( iterable $texts ): void
    {
        $fids = [];

        foreach( $texts as $text ) {
            array_push( $fids, ...$this->fids( $text ) );
        }

        $this->prefetch( $fids );
    }


    /**
     * Returns the alternative text or title of the image of the File Entity module.
     *
     * Translated texts of the Entity Translation module are used for their language, the language neutral text
     * or the one of the default language otherwise.
     *
     * @param int $fid File ID
     * @param string $name "alt" or "title"
     * @param string $langcode Drupal language code or empty for the default language
     */
    public function fileText( int $fid, string $name, string $langcode = '' ): string
    {
        $this->prefetchTexts( [$fid], [$name] );
        // empty translations aren't used
        $texts = array_filter( $this->fileTexts['field_file_image_' . $name . '_text'][$fid] ?? [], fn( $text ) => trim( $text ) !== '' );

        return $this->translated( $texts, $langcode );
    }


    /**
     * Returns the alternative text or title of the image overridden in the editor for the language of the text.
     *
     * The fields of the file tag contain the texts by language like "field_file_image_alt_text[de][0][value]".
     *
     * @param array<int|string, mixed> $fields Fields of the file tag
     * @param string $name "alt" or "title"
     * @param string $langcode Drupal language code or empty for the default language
     */
    protected function fieldText( array $fields, string $name, string $langcode ): string
    {
        $texts = [];

        foreach( $fields as $key => $text )
        {
            // empty translations aren't used, the first text of each language wins
            if( preg_match( '/^field_file_image_' . $name . '_text\[([^\]]*)\]/', (string) $key, $m ) && ( $text = trim( self::scalar( $fields, $key ) ) ) !== '' ) {
                $texts[$m[1]] ??= $text;
            }
        }

        return $this->translated( $texts, $langcode );
    }


    /**
     * Returns the scalar value of the key as string or an empty string for other values like arrays.
     *
     * @param array<int|string, mixed> $data Decoded JSON data of the file tag
     * @param int|string $key Key of the value
     */
    protected static function scalar( array $data, int|string $key ): string
    {
        return is_scalar( $value = $data[$key] ?? '' ) ? (string) $value : '';
    }


    /**
     * Returns the text for the language, the language neutral text, the one of the default language or the first one.
     *
     * @param array<int|string, string> $texts Texts by Drupal language code
     * @param string $langcode Drupal language code or empty for the default language
     */
    protected function translated( array $texts, string $langcode ): string
    {
        return $texts[$langcode] ?? $texts[Languages::UNDEFINED] ?? $texts[$this->d7->langcode()] ?? ( $texts ? (string) reset( $texts ) : '' );
    }


    /**
     * Fetches the permanent file records and the alternative texts and titles of the File Entity module not fetched yet.
     *
     * @param array<int, int> $fids File IDs
     */
    public function prefetch( array $fids ): void
    {
        $fids = array_values( array_unique( array_filter( $fids ) ) );

        if( $missing = array_values( array_filter( $fids, fn( $fid ) => !array_key_exists( $fid, $this->files ) ) ) )
        {
            $rows = $this->d7->exists( 'file_managed' )
                ? Database::chunked( $missing, fn( $chunk ) => $this->fileQuery()->whereIn( 'fid', $chunk )->get( Reader::FILE_COLUMNS ) )->keyBy( fn( $row ) => (int) $row->fid )
                : Collection::make();

            foreach( $missing as $fid ) {
                $this->files[$fid] = $rows->get( $fid );
            }

            $this->files = Database::limit( $this->files, static::CACHE_SIZE, count( $missing ) );
        }

        $this->prefetchTexts( $fids );
    }


    /**
     * Fetches the alternative texts and titles of the File Entity module not fetched yet.
     *
     * @param array<int, int> $fids File IDs
     * @param array<int, string> $names Text types to fetch, "alt" and/or "title"
     */
    public function prefetchTexts( array $fids, array $names = ['alt', 'title'] ): void
    {
        $fids = array_values( array_unique( array_filter( $fids ) ) );

        foreach( $names as $name )
        {
            $field = 'field_file_image_' . $name . '_text';

            if( !$this->d7->exists( 'field_data_' . $field ) || !( $missing = array_values( array_filter( $fids, fn( $fid ) => !isset( $this->fileTexts[$field][$fid] ) ) ) ) ) {
                continue;
            }

            $texts = [];
            $rows = Database::chunked( $missing, fn( $chunk ) => $this->db->table( 'field_data_' . $field )->where( 'entity_type', 'file' )
                ->whereIn( 'entity_id', $chunk )->where( 'deleted', 0 )->orderByDesc( 'delta' )->get( ['entity_id', 'language', $field . '_value'] ) );

            // the text of the lowest delta wins for each language
            foreach( $rows as $row ) {
                $texts[(int) $row->entity_id][(string) $row->language ?: Languages::UNDEFINED] = (string) $row->{$field . '_value'};
            }

            foreach( $missing as $fid ) {
                $this->fileTexts[$field][$fid] = $texts[$fid] ?? [];
            }

            $this->fileTexts[$field] = Database::limit( $this->fileTexts[$field], static::CACHE_SIZE, count( $missing ) );
        }
    }


    /**
     * Returns the file IDs of the file tags of the Media module in the text.
     *
     * @param string $text Text like 'Photo: [[{"fid":"1","type":"media"}]]'
     * @return array<int, int> File IDs
     */
    public function fids( string $text ): array
    {
        preg_match_all( static::MEDIA_TAG, $text, $matches );

        return array_map( fn( $json ) => self::fid( (array) json_decode( $json, true ) ), $matches[1] );
    }


    /**
     * Returns the file ID of the JSON data of a file tag, 0 if it's missing or no scalar value.
     *
     * @param array<mixed> $data Decoded JSON data of the file tag
     */
    protected static function fid( array $data ): int
    {
        return is_scalar( $data['fid'] ?? null ) ? (int) $data['fid'] : 0;
    }


    /**
     * Returns the file record of the file ID.
     */
    protected function file( int $fid ): ?\stdClass
    {
        $this->prefetch( [$fid] );

        return $this->files[$fid] ?? null;
    }


    /**
     * Returns the query for the permanent file records like Reader::files().
     */
    protected function fileQuery(): Builder
    {
        return $this->db->table( 'file_managed' )->where( 'status', 1 );
    }


    /**
     * Returns the alignment of a file tag of the Media module.
     *
     * The alignment is set by the "alignment" field of Media 2.x, by CSS classes of the
     * WYSIWYG editor or the theme and by the float style of the tag.
     *
     * @param array<int|string, mixed> $attrs Attributes of the file tag
     * @param array<int|string, mixed> $fields Fields of the file tag
     * @return string "left", "right", "center" or empty string for no alignment
     */
    protected function align( array $attrs, array $fields ): string
    {
        // only alignment classes and the float of the style, other classes like "border-left" don't align the file
        return Html::alignment( self::scalar( $fields, 'alignment' ) . ' ' . self::scalar( $attrs, 'class' ), self::scalar( $attrs, 'style' ) );
    }


    /**
     * Tests if the text format enables the filter of the Video Filter module.
     *
     * Texts without format use the fallback format like check_markup() of Drupal and no format enables the filter
     * if the Video Filter module is disabled. The filter is applied to the texts of all formats if the filter table doesn't exist.
     *
     * @param string|null $format Text format like "full_html", NULL or empty if the text has no format
     */
    protected function videoFormat( ?string $format ): bool
    {
        $this->videoFormats ??= match( true ) {
            !$this->d7->exists( 'filter' ) => ['*'],
            $this->d7->exists( 'system' ) && !$this->db->table( 'system' )->where( 'name', 'video_filter' )->where( 'type', 'module' )->where( 'status', 1 )->exists() => [],
            default => $this->db->table( 'filter' )->where( 'name', 'video_filter' )->where( 'status', 1 )->pluck( 'format' )->map( fn( $format ) => (string) $format )->all(),
        };

        $format = (string) $format !== '' ? (string) $format : (string) ( $this->d7->variable( 'filter_fallback_format' ) ?? 'plain_text' );

        return $this->videoFormats === ['*'] || in_array( $format, $this->videoFormats, true );
    }


    /**
     * Replaces the tags of the Video Filter module by iframes for YouTube and Vimeo videos and links for other videos.
     *
     * Tags in attribute values, also if they contain ">", and in code, pre, script and style elements stay unchanged.
     * Like in browsers, only "<" followed by a letter, "/", "!" or "?" starts an HTML tag and only quotes after "="
     * start attribute values, so stray "<" and apostrophes like in "a < b isn't [video:...] it's" don't hide video tags.
     *
     * @param string $text Text like 'Video: [video:https://youtu.be/ID width:640 height:360]'
     */
    protected function videoFilter( string $text ): string
    {
        if( stripos( $text, '[video:' ) === false ) {
            return $text;
        }

        $tag = '/<[a-z\/!?](?:[^>"\'=]++|=\s*+(?:"[^"]*+"|\'[^\']*+\')?+|["\'])*+>/i';
        $result = '';
        $skip = 0;
        $pos = 0;

        // texts and tags alternate, texts can start with "<" too
        while( ( $found = preg_match( $tag, $text, $m, PREG_OFFSET_CAPTURE, $pos ) ) === 1 )
        {
            $part = substr( $text, $pos, $m[0][1] - $pos );
            $result .= ( $skip === 0 ? $this->videoTags( $part ) : $part ) . $m[0][0];
            $pos = $m[0][1] + strlen( $m[0][0] );

            if( preg_match( '/^<(script|style)[\s\/>]/i', $m[0][0], $raw ) ) {
                // the contents of script and style elements are raw texts like in browsers, so tags and quotes in them like
                // '<script>if (a<b) s = "\'";</script>' are part of the element until its end tag, unclosed ones until the end
                $end = $this->rawEnd( $text, strtolower( $raw[1] ), $pos );
                $result .= substr( $text, $pos, $end - $pos );
                $pos = $end;
            } elseif( preg_match( '/^<(\/?)(code|pre)(?=[\s\/>])/i', $m[0][0], $code ) ) {
                // only code and pre elements, not custom elements like <code-block> or <pre-x>
                $skip = max( 0, $skip + ( $code[1] === '/' ? -1 : 1 ) );
            }
        }

        if( $found === false ) {
            return $this->replaced( null, $text, 'replace the tags of the Video Filter module' );
        }

        $part = substr( $text, $pos );
        return $result . ( $skip === 0 ? $this->videoTags( $part ) : $part );
    }


    /**
     * Returns the offset after the end tag of a script or style element, or the length of the text if it isn't closed.
     *
     * Like in browsers, the end tag is the first "</script" or "</style" followed by white space, "/" or ">".
     *
     * @param string $text HTML text
     * @param string $name Lower case name of the element, "script" or "style"
     * @param int $pos Offset of the element content after its start tag
     */
    protected function rawEnd( string $text, string $name, int $pos ): int
    {
        $len = strlen( $name ) + 2;

        while( ( $pos = stripos( $text, '</' . $name, $pos ) ) !== false )
        {
            if( $pos + $len < strlen( $text ) && strpbrk( $text[$pos + $len], " \t\n\r\f/>" ) !== false ) {
                $close = strpos( $text, '>', $pos + $len );
                return $close !== false ? $close + 1 : strlen( $text );
            }

            $pos += $len;
        }

        return strlen( $text );
    }


    /**
     * Replaces the tags of the Video Filter module in a text without HTML tags.
     *
     * @param string $text Text like 'Video: [video:https://youtu.be/ID width:640 height:360]'
     */
    protected function videoTags( string $text ): string
    {
        return $this->replaced( preg_replace_callback( '/\[video:\s*([^\]\s]+)([^\]]*)\]/i', function( $m ) {
            // the Video Filter module shows a random video of a comma separated list, the first one is used instead
            $url = html_entity_decode( explode( ',', $m[1] )[0], ENT_QUOTES, 'UTF-8' );
            $url = str_starts_with( $url, '//' ) ? 'https:' . $url : $url;

            if( !preg_match( '#^https?://#i', $url ) ) {
                return $m[0];
            }

            if( ( $player = BaseEmbeds::player( $url ) ) === '' ) {
                return '<a href="' . e( $url ) . '">' . e( $url ) . '</a>';
            }

            preg_match_all( '/\b(width|height):\s*(\d+%?)/i', $m[2], $sizes, PREG_SET_ORDER );
            $attrs = implode( '', array_map( fn( $size ) => ' ' . strtolower( $size[1] ) . '="' . $size[2] . '"', $sizes ) );

            return '<iframe src="' . e( $player ) . '"' . $attrs . '></iframe>';
        }, $text ), $text, 'replace the tags of the Video Filter module' );
    }


    /**
     * Returns the result of a regular expression replacement or the unchanged text if it failed like Filters::replaced().
     *
     * Long texts can exceed the backtracking limit of PCRE and the text would be lost otherwise.
     *
     * @param string|null $result Result of the replacement, NULL if the regular expression failed
     * @param string $text Text before the replacement
     * @param string $action What the regular expression does for the warning, e.g. "rewrite the node links"
     */
    protected function replaced( ?string $result, string $text, string $action ): string
    {
        if( $result === null ) {
            ( $this->warnOnce )( 'text:' . $action, "  Failed to {$action} of a text, kept it unchanged: " . preg_last_error_msg() );
        }

        return $result ?? $text;
    }
}
