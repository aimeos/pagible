<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Statamic;

use Aimeos\Cms\Import\Elements;
use Aimeos\Cms\Import\Embeds;
use Aimeos\Cms\Import\Html;
use Aimeos\Cms\Import\Markdown as BaseMarkdown;
use Aimeos\Cms\Import\Tags;
use Aimeos\Cms\Utils;


/**
 * Converts Statamic Bard, Replicator, Markdown and HTML field values into Pagible content elements.
 *
 * @phpstan-import-type ContentElements from Elements
 * @phpstan-import-type TextField from Blueprints
 * @phpstan-import-type ArrayField from Blueprints
 * @phpstan-import-type BlueprintFields from Blueprints
 */
class Content
{
    /** Default fields of the entries containing the content */
    public const FIELDS = ['body', 'content', 'article', 'text', 'page_builder', 'page_sections', 'blocks'];

    /** Keys of the fields whose values are assets, used by the featured image, Bard images and sets */
    protected const ASSET_KEYS = ['featured_image', 'hero_image', 'image', 'cover', 'photo', 'file', 'images', 'photos', 'gallery', 'src', 'og_image'];

    /** Regular expression matching the URL schemes which can be linked */
    protected const LINK_PATTERN = '/^(?:https?:\/\/|mailto:|tel:|[\/#?])/i';

    /** Regular expression matching paths and URLs of files with an extension */
    protected const FILE_PATTERN = '/\.[a-z0-9]{2,5}$/i';

    /** Regular expression matching the file extensions of videos */
    protected const VIDEO_PATTERN = '/\.(?:mp4|m4v|webm|ogv|mov)$/i';

    /** Regular expression matching the file extensions of audio files */
    protected const AUDIO_PATTERN = '/\.(?:mp3|m4a|aac|oga|ogg|wav|flac)$/i';

    /** Text fields of sets and groups imported as headings */
    protected const HEADING_FIELDS = ['title', 'heading', 'headline'];

    /** Fields of sets and groups containing text, also if their type isn't known from the blueprint or they are Text fields */
    protected const TEXT_FIELDS = ['text', 'body', 'content', 'intro', 'description', 'subtitle', 'subheading', 'summary', 'lead', 'teaser'];

    /** Types of the fields of sets and groups whose text is imported whatever their name is */
    protected const CONTENT_TYPES = ['markdown', 'textarea', 'bard', 'code'];

    /** Regular expression matching the values only stored by Link fields, used if the blueprint is unknown */
    protected const LINK_VALUE_PATTERN = '/^(?:(?:statamic:\/\/)?(?:entry|asset)::\S+|@child)$/';

    /** Text fields of sets and groups used as label of the Link field in the same set or group */
    protected const LABEL_FIELDS = ['label', 'link_text', 'link_label', 'button_text', 'button_label', 'cta_text', 'cta_label'];

    /** Keys of Replicator sets which aren't fields */
    protected const SET_KEYS = ['type', 'id', 'enabled'];

    protected Bard $bard;
    protected ?Html $html = null;
    /** @var BlueprintFields Settings of the fields from the blueprint of the converted entry */
    protected array $blueprint = Blueprints::BLUEPRINT;
    /** @var bool If links to entries refer to the entries of the site of the converted entry */
    protected bool $localize = true;


    /**
     * Initializes the converter.
     *
     * @param \Closure(string, string=): ?string $asset Imports the asset like "container::path" or its URL with the alt text and returns the file ID
     * @param \Closure(string, bool=): ?string $reference Returns the URL of a Statamic reference like "entry::ID" or "asset::container::path" or NULL if it's unknown,
     *  entries are localized to the site of the converted entry if the second parameter is TRUE
     * @param string $container Handle of the asset container of plain asset paths
     * @param array<int, string> $fields Fields of the entries containing the content
     * @param (\Closure(string, string): void)|null $warn Shows a warning only once for the key, e.g. for content in fields which aren't imported
     */
    public function __construct( protected \Closure $asset, protected \Closure $reference, protected string $container = 'assets',
        protected array $fields = self::FIELDS, protected ?\Closure $warn = null )
    {
        $this->bard = new Bard( fn( string $href ) => $this->link( $href ),
            fn( string $src, string $alt ) => ( $src = Assets::asset( $src, $this->container ) ) !== '' ? ( $this->asset )( $src, $alt ) : null,
            fn( array $values ) => $this->set( $values ), $warn );
    }


    /**
     * Returns the asset container of the field from the blueprint of the entry or the default container.
     *
     * @param int|string|null $field Field handle
     * @param string|null $set Handle of the Replicator or Bard set containing the field
     * @return string Container handle
     */
    public function container( int|string|null $field, ?string $set = null ): string
    {
        return is_string( $field ) ? $this->setting( $this->blueprint['containers'], $field, $set ) ?? $this->container : $this->container;
    }


    /**
     * Sets the settings of the fields from the blueprint of the converted entry.
     *
     * The content of Grid fields isn't imported, missing settings are empty.
     *
     * @param BlueprintFields $blueprint Field settings like returned by Blueprints::get()
     * @return static Same object for fluent calls
     */
    public function blueprint( array $blueprint ): static
    {
        $this->blueprint = $blueprint + Blueprints::BLUEPRINT;
        return $this;
    }


    /**
     * Returns the assets which are probably imported for the entry data.
     *
     * The values of all fields named like the asset fields or which are asset fields in the blueprint are
     * returned, so the files can be fetched at once before the content is converted. Missed assets are
     * looked up when they are imported.
     *
     * @param array<mixed> $data Decoded entry data
     * @param string|null $set Handle of the Replicator or Bard set whose fields are the data
     * @return array<int, string> Unique assets like "container::path" or their URLs
     */
    public function assets( array $data, ?string $set = null ): array
    {
        $assets = [];

        foreach( $data as $key => $value )
        {
            if( is_string( $key ) && ( in_array( $key, static::ASSET_KEYS, true ) || $this->setting( $this->blueprint['containers'], $key, $set ) !== null ) )
            {
                foreach( (array) $value as $path )
                {
                    if( is_string( $path ) && ( $asset = Assets::asset( $path, $this->container( $key, $set ) ) ) !== '' ) {
                        $assets[] = $asset;
                    }
                }
            }

            if( is_array( $value ) ) {
                $assets = array_merge( $assets, $this->assets( $value, is_string( $value['type'] ?? null ) ? $value['type'] : $set ) );
            }
        }

        return array_values( array_unique( $assets ) );
    }


    /**
     * Converts the content fields of the entry data into Pagible content elements.
     *
     * Other fields with Bard or Replicator content aren't imported, a warning is shown for each of them once.
     *
     * @param array<string, mixed> $data Decoded entry data
     * @return ContentElements
     */
    public function content( array $data ): array
    {
        $contents = [];

        foreach( $this->fields as $field )
        {
            // texts like "0" are content
            if( !in_array( $data[$field] ?? null, [null, false, '', []], true ) ) {
                $contents[] = is_array( $data[$field] ) && $this->isTable( $data[$field] )
                    ? $this->table( $data[$field], !empty( $data['first_row_headers'] ) )
                    : $this->elements( $data[$field], $field );
            }
        }

        foreach( $data as $field => $value )
        {
            if( $this->warn && is_array( $value ) && !in_array( $field, $this->fields, true ) && ( Bard::isBard( $value ) || $this->isReplicator( $value ) ) ) {
                ( $this->warn )( "field:{$field}", "Field \"{$field}\" contains content which isn't imported, add it to the --fields option to import it" );
            }
        }

        return Elements::merge( ...$contents );
    }


    /**
     * Converts a Statamic field value into Pagible content elements.
     *
     * The rows of Grid fields aren't imported, a warning is shown once instead. Table fields become table elements
     * and the fields of Group fields are imported in their order. Antlers tags in fields allowing Antlers aren't
     * evaluated and are imported as text.
     *
     * @param mixed $value Field value
     * @param string|null $field Field handle to get the type of text fields from the blueprint
     * @param string|null $set Handle of the Replicator or Bard set containing the field
     * @return ContentElements
     */
    public function elements( mixed $value, ?string $field = null, ?string $set = null ): array
    {
        if( $field === null ) {
            return $this->convert( $value, $field, $set );
        }

        // Statamic links to the entries of the current site unless the field selects entries across sites
        return $this->localized( !$this->setting( $this->blueprint['across'], $field, $set ), fn() => $this->convert( $value, $field, $set ) );
    }


    /**
     * Calls the closure while links to entries refer to the entries of the current site or not.
     *
     * The setting is used by link() if the links of nested values like Bard fields are converted.
     *
     * @param bool $localize If links to entries refer to the entries of the site of the converted entry
     * @param \Closure(): ContentElements $callback Converts the value
     * @return ContentElements
     */
    protected function localized( bool $localize, \Closure $callback ): array
    {
        $previous = $this->localize;
        $this->localize = $localize;

        try {
            return $callback();
        } finally {
            $this->localize = $previous;
        }
    }


    /**
     * Converts a Statamic field value into Pagible content elements, see elements().
     *
     * @param mixed $value Field value
     * @param string|null $field Field handle to get the type of text fields from the blueprint
     * @param string|null $set Handle of the Replicator or Bard set containing the field
     * @return ContentElements
     */
    protected function convert( mixed $value, ?string $field, ?string $set ): array
    {
        if( $field !== null && $this->warn && ( $this->setting( $this->blueprint['texts'], $field, $set )['antlers'] ?? false )
            && str_contains( is_string( $value ) ? $value : (string) json_encode( $value ), '{{' ) )
        {
            ( $this->warn )( "antlers:{$field}", "Field \"{$field}\" contains Antlers tags, they aren't evaluated and are imported as text" );
        }

        // Code fields store the code or the code and its language if the language can be selected
        if( is_string( $value ) && $field !== null && ( $settings = $this->setting( $this->blueprint['texts'], $field, $set ) ) !== null && $settings['type'] === 'code' ) {
            return $this->codeContent( $value, $settings['mode'] ?? 'htmlmixed' );
        }

        if( is_array( $value ) && $this->isCode( $value ) ) {
            return $this->codeContent( (string) $value['code'], is_string( $value['mode'] ?? null ) ? $value['mode'] : '' );
        }

        if( is_array( $value ) && $this->isTable( $value ) ) {
            return $this->table( $value );
        }

        if( is_array( $value ) && $value !== [] && ( $field !== null && $this->setting( $this->blueprint['grids'], $field, $set ) || $this->isGrid( $value ) ) )
        {
            if( $this->warn ) {
                ( $this->warn )( 'grid:' . ( $field ?? '' ), 'Grid field' . ( $field !== null ? " \"{$field}\"" : '' ) . ' isn\'t imported, only Bard, Replicator, Markdown, Text, Textarea and HTML fields' );
            }
            return Elements::content();
        }

        if( is_array( $value ) && Bard::isBard( $value ) ) {
            return $this->bard->content( $value );
        }

        if( is_array( $value ) && $this->isReplicator( $value ) ) {
            // disabled sets are hidden by Statamic
            return Elements::merge( ...array_map( fn( $set ) => is_array( $set ) && ( $set['enabled'] ?? true ) !== false ? $this->set( $set ) : null, $value ) );
        }

        if( is_string( $value ) ) {
            return $this->markdown( $value, $field, $set );
        }

        // Group fields store their fields by handle
        if( is_array( $value ) && $value !== [] && !array_is_list( $value ) ) {
            return $this->group( $value, $field, $set );
        }

        return Elements::content();
    }


    /**
     * Returns the URL of the link target or NULL if it can't be linked.
     *
     * Bard links to entries and assets like "statamic://entry::ID" are resolved, only links to web pages,
     * email addresses, phone numbers and relative URLs are kept. Links to entries refer to the entries of the
     * site of the converted entry like in Statamic unless the field selects entries across sites.
     *
     * @param string $href Link target
     * @param bool|null $localize If links to entries refer to the entries of the current site or NULL for the setting of the converted field
     */
    public function link( string $href, ?bool $localize = null ): ?string
    {
        $href = trim( $href );

        if( preg_match( '/^(?:statamic:\/\/)?((?:entry|asset)::.+)$/s', $href, $match ) ) {
            return ( $this->reference )( $match[1], $localize ?? $this->localize );
        }

        return preg_match( static::LINK_PATTERN, $href ) && !str_starts_with( $href, '//' ) ? $href : null;
    }


    /**
     * Returns a code element for the code.
     *
     * @param string $code Code text
     * @param string $lang Language of the code
     * @return ContentElements
     */
    protected function codeContent( string $code, string $lang ): array
    {
        if( trim( $code ) === '' ) {
            return Elements::content();
        }

        return Elements::content( Elements::create( 'code', ['language' => Bard::language( $lang ), 'text' => $code] ) );
    }


    /**
     * Returns the first of the fields which isn't empty.
     *
     * Empty fields like "callout_text: ''" are skipped, so the content of the following fields isn't lost.
     *
     * @param array<mixed> $values Fields of the set
     * @param array<int, string> $fields Field handles in the order they are used
     * @return string|null Field handle or NULL if all of the fields are empty
     */
    protected function field( array $values, array $fields ): ?string
    {
        foreach( $fields as $field )
        {
            $value = $values[$field] ?? null;

            if( $value !== null && $value !== [] && ( !is_string( $value ) || trim( $value ) !== '' ) ) {
                return $field;
            }
        }

        return null;
    }


    /**
     * Converts the fields of a set or group into Pagible content elements in their order.
     *
     * Bard, Replicator, Table, Group, Markdown, Textarea and Code fields are converted, Text fields and fields of
     * unknown type only if they are named like text fields because Text fields often contain button labels,
     * anchors or CSS classes. Text fields named like headings become headings, images of asset fields become
     * image elements and the first image of the set uses the "alt" and "caption" fields of the set, which are
     * only imported as texts if the set has no image, videos and audio files become video and audio
     * elements and other files become file elements. Video fields embed the players or the video files, Link
     * fields become links with the text of their label fields, List fields bullet lists and Array fields tables
     * with the keys or their labels in the first column. Grid fields are skipped because a warning
     * is shown for them already.
     *
     * @param array<mixed> $values Fields by handle
     * @param string|null $set Handle of the Replicator or Bard set containing the fields
     * @return ContentElements
     */
    protected function fields( array $values, ?string $set ): array
    {
        $contents = [];
        // fields of unknown type are Link fields if their values are references only Link fields store
        $links = array_values( array_filter( array_keys( $values ), fn( $field ) => is_string( $field ) && ( $this->setting( $this->blueprint['links'], $field, $set )
            || $this->setting( $this->blueprint['texts'], $field, $set ) === null && is_string( $values[$field] ) && preg_match( static::LINK_VALUE_PATTERN, trim( $values[$field] ) ) ) ) );
        // the labels of links are only used for the links and not imported as text too
        $labels = $this->labels( $values, $links );
        // positions of the alt and caption fields in the contents, they are texts if no image uses them
        $captions = [];
        $first = true;

        foreach( $values as $field => $value )
        {
            if( !is_string( $field ) || in_array( $value, [null, false, '', []], true ) || in_array( $field, $labels, true ) || in_array( $field, static::SET_KEYS, true ) || $this->setting( $this->blueprint['grids'], $field, $set ) ) {
                continue;
            }

            $type = $this->setting( $this->blueprint['texts'], $field, $set )['type'] ?? null;

            if( in_array( $field, $links, true ) )
            {
                $label = isset( $labels[$field] ) ? (string) $values[$labels[$field]] : '';
                $contents[] = is_string( $value ) ? $this->linkContent( $value, $label, !$this->setting( $this->blueprint['across'], $field, $set ) ) : null;
            }
            elseif( is_array( $value ) && $this->setting( $this->blueprint['lists'], $field, $set ) )
            {
                $contents[] = $this->listContent( $value );
            }
            elseif( is_array( $value ) && ( $settings = $this->setting( $this->blueprint['arrays'], $field, $set ) ) !== null )
            {
                $contents[] = $this->arrayContent( $value, $settings );
            }
            elseif( is_string( $value ) && $this->setting( $this->blueprint['videos'], $field, $set ) )
            {
                $contents[] = $this->video( $value, $field, $set );
            }
            elseif( in_array( $field, static::ASSET_KEYS, true ) || $this->setting( $this->blueprint['containers'], $field, $set ) !== null )
            {
                // the alt text and caption belong to the first image of the set which can be imported like in setImage()
                foreach( (array) $value as $path )
                {
                    if( !is_string( $path ) || !preg_match( static::FILE_PATTERN, $path ) || ( $asset = Assets::asset( $path, $this->container( $field, $set ) ) ) === '' ) {
                        continue;
                    }

                    if( !preg_match( Assets::IMAGE_PATTERN, $path ) ) {
                        $contents[] = $this->media( $asset );
                    } elseif( ( $contents[] = $first ? $this->image( $asset, $values ) : Elements::imageContent( ( $this->asset )( $asset ) ) ) !== null ) {
                        $first = false;
                    }
                }
            }
            elseif( is_string( $value ) && in_array( $field, static::HEADING_FIELDS, true ) && in_array( $type, [null, 'text'], true ) )
            {
                $contents[] = Tags::collapse( $value ) !== '' ? Bard::heading( $this->headingLevel( $values ), $value ) : null;
            }
            elseif( is_array( $value ) && $this->isTable( $value ) )
            {
                $contents[] = $this->table( $value, !empty( $values['first_row_headers'] ) );
            }
            elseif( in_array( $field, ['alt', 'caption'], true ) && is_string( $value ) && in_array( $type, static::CONTENT_TYPES, true ) )
            {
                $captions[count( $contents )] = $field;
                $contents[] = null;
            }
            elseif( is_array( $value ) || in_array( $type, static::CONTENT_TYPES, true ) || in_array( $field, static::TEXT_FIELDS, true ) )
            {
                $contents[] = $this->elements( $value, $field, $set );
            }
        }

        foreach( $first ? $captions : [] as $pos => $field ) {
            $contents[$pos] = $this->elements( $values[$field], $field, $set );
        }

        return Elements::merge( ...$contents );
    }


    /**
     * Returns a table element with the keys or their labels and the values of an Array field.
     *
     * Arrays with the "expand" option are stored as list of key/value pairs like [{"key": "a", "value": "1"}],
     * the headers of the key and value columns are the first row if they are set.
     *
     * @param array<mixed> $value Values of the Array field by key or as list of key/value pairs
     * @param ArrayField $settings Labels of the keys and column headers from the blueprint
     * @return ContentElements|null Table element or NULL if the array has no values
     */
    protected function arrayContent( array $value, array $settings ): ?array
    {
        $rows = [];

        foreach( $value as $key => $item )
        {
            if( is_array( $item ) && array_key_exists( 'key', $item ) ) {
                [$key, $item] = [$item['key'], $item['value'] ?? null];
            }

            if( is_scalar( $key ) && is_scalar( $item ) && ( $item = trim( (string) $item ) ) !== '' ) {
                $rows[] = [Markdown::plain( $settings['labels'][(string) $key] ?? (string) $key ), Markdown::plain( $item )];
            }
        }

        if( !$rows ) {
            return null;
        }

        $headers = array_map( fn( $header ) => Markdown::plain( $header ), $settings['headers'] );
        $header = array_filter( $headers, fn( $cell ) => $cell !== '' ) !== [];

        return Elements::content( Elements::create( 'table', [
            'title' => '',
            'header' => $header ? 'row+col' : 'col',
            'table' => $header ? [$headers, ...$rows] : $rows,
        ] ) );
    }


    /**
     * Returns the label fields of the Link fields of a set or group.
     *
     * Each Link field uses the field named like itself or without "_link" or "_url" followed by "_label" or
     * "_text", e.g. "primary_label" for "primary_link". If the set has a single Link field, the first field of
     * the common label fields like "label" or "button_text" is used otherwise.
     *
     * @param array<mixed> $values Fields of the set or group by handle
     * @param array<int, string> $links Handles of the Link fields
     * @return array<string, string> Label field handles by Link field handle
     */
    protected function labels( array $values, array $links ): array
    {
        $labels = [];

        foreach( $links as $link )
        {
            $base = (string) preg_replace( '/_(?:link|url)$/', '', $link );
            $fields = array_unique( [$link . '_label', $link . '_text', $base . '_label', $base . '_text'] );
            $fields = array_merge( $fields, count( $links ) === 1 ? static::LABEL_FIELDS : [] );

            foreach( $fields as $field )
            {
                if( is_string( $values[$field] ?? null ) ) {
                    $labels[$link] = $field;
                    break;
                }
            }
        }

        return $labels;
    }


    /**
     * Returns a text element with the items of a List field as bullet list.
     *
     * Statamic templates output the items as they are, so lists with HTML tags in their items are converted
     * as sanitized HTML like Text fields, other items are escaped.
     *
     * @param array<mixed> $value Items of the List field
     * @return ContentElements|null Text element or NULL if the list has no items
     */
    protected function listContent( array $value ): ?array
    {
        $items = array_filter( array_map( fn( $item ) => is_scalar( $item ) ? Tags::collapse( (string) $item ) : '', $value ), fn( $item ) => $item !== '' );

        if( !$items ) {
            return null;
        }

        if( array_filter( $items, fn( $item ) => preg_match( Markdown::TAG_PATTERN, $item ) === 1 ) ) {
            return $this->html()->elements( '<ul>' . implode( '', array_map( fn( $item ) => '<li>' . ( preg_match( Markdown::TAG_PATTERN, $item ) ? $item : e( $item ) ) . '</li>', $items ) ) . '</ul>' );
        }

        return Elements::content( Bard::element( implode( "\n", array_map( fn( $item ) => '- ' . Markdown::plain( $item ), $items ) ) ) );
    }


    /**
     * Returns a text element with the link of a Link field.
     *
     * Link fields contain URLs, entries like "entry::ID", assets like "asset::container::path" or "@child" for
     * the first child entry. Links without label show the URL, links whose targets can't be resolved are skipped
     * together with their labels because a label without link target isn't useful as button or link text.
     *
     * @param string $value Value of the Link field
     * @param string $label Label of the link
     * @param bool $localize If links to entries refer to the entries of the site of the converted entry
     * @return ContentElements|null Text element or NULL if the link target can't be resolved
     */
    protected function linkContent( string $value, string $label, bool $localize = true ): ?array
    {
        $value = trim( $value );
        $url = $value === '@child' ? ( $this->reference )( $value, $localize ) : $this->link( $value, $localize );

        if( $url === null || $url === '' )
        {
            if( $this->warn && $value !== '' ) {
                ( $this->warn )( "link:{$value}", "Link target \"{$value}\" can't be resolved, the link isn't imported" );
            }
            return null;
        }

        // labels like "0" are used too
        $label = ( $label = Tags::collapse( $label ) ) !== '' ? $label : $url;
        $text = $this->bard->markdown( ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => $label, 'marks' => [['type' => 'link', 'attrs' => ['href' => $url]]]],
        ]] );

        return Elements::content( Bard::element( trim( $text ) ) );
    }


    /**
     * Returns an image element for the asset with the alt text and caption of the set or group.
     *
     * @param string $asset Asset like "container::path", absolute path or URL
     * @param array<mixed> $values Fields of the set or group which may contain "alt" and "caption" fields
     * @return ContentElements|null Image element or NULL if the image couldn't be imported
     */
    protected function image( string $asset, array $values ): ?array
    {
        $caption = is_string( $values['caption'] ?? null ) ? trim( $values['caption'] ) : '';
        $alt = is_string( $values['alt'] ?? null ) && trim( $values['alt'] ) !== '' ? trim( $values['alt'] ) : $caption;

        // the caption is plain text and becomes the Markdown text of the image-text element
        return Elements::imageContent( ( $this->asset )( $asset, $alt ), Markdown::plain( $caption ) );
    }


    /**
     * Returns a video, audio or file element for the asset depending on its file extension.
     *
     * @param string $asset Asset like "container::path", absolute path or URL
     * @return ContentElements|null Video, audio or file element or NULL if the file couldn't be imported
     */
    protected function media( string $asset ): ?array
    {
        if( !( $fileId = ( $this->asset )( $asset ) ) ) {
            return null;
        }

        $path = (string) ( parse_url( $asset, PHP_URL_PATH ) ?: $asset );
        $type = match( true ) {
            (bool) preg_match( static::VIDEO_PATTERN, $path ) => 'video',
            (bool) preg_match( static::AUDIO_PATTERN, $path ) => 'audio',
            default => 'file',
        };

        return Elements::fileContent( $type, $fileId );
    }


    /**
     * Converts a Markdown or HTML string into Pagible content elements using the settings of the field.
     *
     * Links to entries and assets of Bard fields saving HTML and of Markdown fields are resolved.
     *
     * @param string $text Markdown, HTML or plain text
     * @param string|null $field Field handle to get the type of the field from the blueprint
     * @param string|null $set Handle of the Replicator or Bard set containing the field
     * @return ContentElements
     */
    protected function markdown( string $text, ?string $field = null, ?string $set = null ): array
    {
        if( ( $text = trim( $text ) ) === '' ) {
            return Elements::content();
        }

        if( str_contains( $text, 'statamic://' ) ) {
            $text = $this->references( $text );
        }

        return Markdown::elements( $text, $field !== null ? $this->setting( $this->blueprint['texts'], $field, $set ) : null, $this->html() );
    }


    /**
     * Converts the fields of a Group field into Pagible content elements.
     *
     * @param array<mixed> $values Fields of the group by handle
     * @param string|null $field Field handle
     * @param string|null $set Handle of the Replicator or Bard set containing the field
     * @return ContentElements
     */
    protected function group( array $values, ?string $field, ?string $set ): array
    {
        $content = $this->fields( $values, $set );

        if( !$content['elements'] && $this->warn && array_filter( $values ) ) {
            ( $this->warn )( 'group:' . ( $field ?? '' ), 'Group field' . ( $field !== null ? " \"{$field}\"" : '' ) . ' contains no content which can be imported' );
        }

        return $content;
    }


    /**
     * Returns the HTML converter for HTML content.
     */
    protected function html(): Html
    {
        $warn = $this->warn;

        return $this->html ??= new Html( function( string $tag ) {
            if( !( $source = Tags::decodedSource( $tag ) ) || ( $src = Assets::asset( $source['src'], $this->container ) ) === '' ) {
                return null;
            }

            return ( $this->asset )( $src, $source['alt'] );
        }, $warn ? fn( string $msg ) => $warn( $msg, $msg ) : null );
    }


    /**
     * Tests if the value looks like the value of a Code field with selectable language like {"code": "...", "mode": "php"}.
     *
     * @param array<mixed> $value Field value
     */
    protected function isCode( array $value ): bool
    {
        return is_string( $value['code'] ?? null ) && array_diff( array_keys( $value ), ['code', 'mode'] ) === [];
    }


    /**
     * Tests if the value looks like the rows of a Table field like [{"cells": ["A", "B"]}].
     *
     * @param array<mixed> $value Field value
     */
    protected function isTable( array $value ): bool
    {
        return Bard::listOf( $value, fn( $row ) => is_array( $row ) && array_keys( $row ) === ['cells'] && is_array( $row['cells'] ) );
    }


    /**
     * Tests if the value looks like the rows of a Grid field, a list of fields without type.
     *
     * @param array<mixed> $value Field value
     */
    protected function isGrid( array $value ): bool
    {
        return Bard::listOf( $value, fn( $row ) => is_array( $row ) && $row !== [] && !array_is_list( $row ) && !isset( $row['type'] ) );
    }


    /**
     * Tests if the value looks like Replicator content, a list of sets with their type.
     *
     * @param array<mixed> $value Field value
     */
    protected function isReplicator( array $value ): bool
    {
        return Bard::listOf( $value, fn( $set ) => is_array( $set ) && is_string( $set['type'] ?? null ) );
    }


    /**
     * Returns the settings of the field in the set or of the field by its handle.
     *
     * @template T
     * @param array<string, T> $map Settings by field key like "set.field" or "field"
     * @param string $field Field handle
     * @param string|null $set Handle of the Replicator or Bard set containing the field
     * @return T|null Settings or NULL if unknown
     */
    protected function setting( array $map, string $field, ?string $set ): mixed
    {
        return ( $set !== null ? $map[$set . '.' . $field] ?? null : null ) ?? $map[$field] ?? null;
    }


    /**
     * Replaces the links to Statamic entries and assets like "statamic://entry::ID" in HTML and Markdown text.
     *
     * Links whose targets can't be resolved are replaced by their text.
     *
     * @param string $text HTML or Markdown text
     * @return string Text with resolved links
     */
    protected function references( string $text ): string
    {
        // links end with "</a>", so the text after the last one isn't scanned again up to its end for each unclosed "<a" tag
        if( ( $end = strripos( $text, '</a>' ) ) !== false )
        {
            $head = substr( $text, 0, $end + 4 );
            $head = preg_replace_callback( '/<a\b(' . BaseMarkdown::ATTR . '*?\s)href\s*=\s*(["\'])\s*(statamic:\/\/[^"\']*)\2(' . BaseMarkdown::ATTRS . ')>(.*?)<\/a>/is', function( $match ) {
                $url = $this->link( html_entity_decode( $match[3], ENT_QUOTES | ENT_HTML5 ) );
                return $url !== null ? '<a' . $match[1] . 'href="' . e( $url ) . '"' . $match[4] . '>' . $match[5] . '</a>' : $match[5];
            }, $head );
            $text = $head !== null ? $head . substr( $text, $end + 4 ) : $text;
        }

        // link texts can contain escaped and nested brackets (two levels), titles can be in quotes or parentheses with escaped characters,
        // escaped brackets don't start link texts, so they aren't scanned again for each escaped bracket and an even number of backslashes
        // before isn't an escape; fenced code and code spans are matched first and kept as they are because links in code are text only;
        // reference definitions like "[ref]: statamic://entry::ID" are resolved too and dropped if that fails
        $level = '(?:\\\\.|[^\\\\\[\]]++)*+';
        $level = '(?:\\\\.|[^\\\\\[\]]++|\[' . $level . '\])*+';
        $level = '(?:\\\\.|[^\\\\\[\]]++|\[' . $level . '\])*+';

        return preg_replace_callback( '/^ {0,3}(?<fence>`{3,}(?![^\n]*`)|~{3,})[^\n]*+(?:\n(?! {0,3}\k<fence>)[^\n]*+)*+(?:\n {0,3}\k<fence>[^\n]*+)?'
            . '|^ {0,3}\[(?<label>(?:\\\\.|[^\\\\\[\]\n])++)\]:[ \t]*+\n?[ \t]*+<?(?<def>statamic:\/\/[^\s<>]+)>?'
            . '(?<deftitle>(?:[ \t]++(?:"(?:\\\\.|[^"\\\\])*+"|\'(?:\\\\.|[^\'\\\\])*+\'|\((?:\\\\.|[^()\\\\])*+\)))?)[ \t]*+$'
            . '|(?<!\\\\)(?:\\\\\\\\)*+(?:(?<!`)(?<ticks>`++)(?:[^`]++|(?!\k<ticks>(?!`))`++)*+\k<ticks>(?!`)'
            . '|\K(?<img>!?)\[(?<text>' . $level . ')\]\(\s*<?(?<url>statamic:\/\/[^\s)>]+)>?'
            . '(?<title>(?:\s+(?:"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|\((?:\\\\.|[^()\\\\])*\)))?)\s*\))/ms', function( $match ) {
            if( ( $match['def'] ?? '' ) !== '' )
            {
                $url = $this->link( $match['def'] );
                return $url !== null ? '[' . ( $match['label'] ?? '' ) . ']: ' . Bard::destination( $url ) . ( $match['deftitle'] ?? '' ) : '';
            }

            // code is kept and images of assets are imported by the HTML converter with the meta data of the asset
            if( ( $match['url'] ?? '' ) === '' || ( $match['img'] ?? '' ) === '!' && str_starts_with( $match['url'], 'statamic://asset::' ) ) {
                return $match[0];
            }

            $url = $this->link( $match['url'] );
            return $url !== null ? ( $match['img'] ?? '' ) . '[' . ( $match['text'] ?? '' ) . '](' . Bard::destination( $url ) . ( $match['title'] ?? '' ) . ')' : $match['text'] ?? '';
        }, $text ) ?? $text;
    }


    /**
     * Converts a Bard or Replicator set by its type into Pagible content elements.
     *
     * @param array<mixed> $values Fields of the set including its type
     * @return ContentElements|null
     */
    protected function set( array $values ): ?array
    {
        $type = (string) ( $values['type'] ?? '' );

        foreach( $values as $field => $value )
        {
            if( $this->warn && is_string( $field ) && !empty( $value ) && $this->setting( $this->blueprint['grids'], $field, $type ) ) {
                ( $this->warn )( "grid:{$type}.{$field}", "Grid field \"{$field}\" of \"{$type}\" sets isn't imported" );
            }
        }

        return match( $type ) {
            'image', 'image_block', 'photo' => $this->setImage( $values ),
            'code', 'code_block' => $this->setCode( $values ),
            'quote', 'blockquote', 'pullquote' => $this->setQuote( $values ),
            'video', 'video_block' => $this->setVideo( $values ),
            'gallery', 'image_gallery', 'slideshow' => $this->setGallery( $values ),
            'callout', 'notice', 'alert' => $this->setCallout( $values ),
            'heading', 'header' => $this->setHeading( $values ),
            // text sets and unknown sets are converted from their text content if they have one
            default => $this->setText( $values ),
        };
    }


    /**
     * Converts a callout set into a text element with the kind of callout as label.
     *
     * @param array<mixed> $values Fields of the set
     * @return ContentElements|null
     */
    protected function setCallout( array $values ): ?array
    {
        $field = $this->field( $values, ['callout_text', 'text', 'body', 'content'] ) ?? 'text';
        $text = $values[$field] ?? '';

        // the type of the set is its handle, the kind of callout is stored in another field
        $label = array_filter( [$values['callout_type'] ?? null, $values['style'] ?? null, $values['variant'] ?? null], fn( $value ) => is_string( $value ) && $value !== '' );
        $label = ucfirst( (string) ( reset( $label ) ?: 'Note' ) );

        if( is_string( $text ) && ( $text = trim( $text ) ) !== '' )
        {
            $settings = $this->setting( $this->blueprint['texts'], $field, (string) ( $values['type'] ?? '' ) );
            $text = $this->references( $text );

            // HTML and Markdown which is converted to HTML like the text of other fields gets the label as HTML
            if( ( $html = $this->isHtml( $text, $settings ) ? $text : Markdown::toHtml( $text, $settings ) ) !== null ) {
                return $this->html()->elements( $this->labeled( '<strong>' . e( $label ) . ':</strong> ', trim( $html ) ) );
            }

            // plain text is escaped and Markdown uses the settings of the field
            $text = Markdown::prepare( $text, $settings );
        }

        $text = is_array( $text ) ? $this->bardMarkdown( $text ) : $text;

        if( !is_string( $text ) || ( $text = trim( $text ) ) === '' ) {
            return null;
        }

        // the label would become part of a list, heading, quote, code block or table at the start, or of a heading
        // or a table without leading pipe if the second line is the underline of a heading or the delimiter row,
        // and link reference definitions must start a line
        $sep = preg_match( '/^(?:\[[^\]\n]+\]:|[-+*]\s|\d{1,9}[.)](?:\s|$)|#{1,6}(?:\s|$)|>|`{3,}|~{3,}|\||[-*_](?:[ \t]*[-*_]){2,}[ \t]*(?:\n|$)|[^\n]*\n[ \t]*[|:]?[ \t]*[-=][-=|: \t]*(?:\n|$))/', $text ) ? "\n\n" : ' ';

        return Elements::content( Bard::element( '**' . Markdown::plain( $label ) . ':**' . $sep . $text ) );
    }


    /**
     * Tests if the text of the field is HTML, see Markdown::isHtml(), or contains the HTML tags of marks, see Bard::hasHtml().
     *
     * Inline HTML in Markdown fields is converted with the Markdown, see Bard::element().
     *
     * @param string $text Trimmed text of the field
     * @param TextField|null $settings Type and Markdown settings of the field or NULL if unknown
     */
    protected function isHtml( string $text, ?array $settings ): bool
    {
        return Markdown::isHtml( $text, $settings ) || ( $settings['type'] ?? null ) !== 'markdown' && Bard::hasHtml( $text );
    }


    /**
     * Returns the Markdown text of the Bard nodes, the marks without Markdown syntax are HTML tags, see Bard::hasHtml().
     *
     * @param array<mixed> $value Bard field value
     */
    protected function bardMarkdown( array $value ): string
    {
        return trim( implode( '', array_map( fn( $node ) => is_array( $node ) ? $this->bard->markdown( $node ) : '', Bard::unwrap( $value ) ) ) );
    }


    /**
     * Adds the label to the start of the first paragraph of the HTML or as paragraph of its own before other blocks.
     *
     * @param string $label HTML of the label like "<strong>Note:</strong> "
     * @param string $html HTML text
     */
    protected function labeled( string $label, string $html ): string
    {
        if( preg_match( '/^<p\b[^>]*>/i', $html, $m ) ) {
            return $m[0] . $label . substr( $html, strlen( $m[0] ) );
        }

        if( preg_match( '/^<(?:div|h[1-6]|ul|ol|dl|table|figure|blockquote|pre|section|article|img|iframe|hr)\b/i', $html ) ) {
            return '<p>' . trim( $label ) . '</p>' . $html;
        }

        return '<p>' . $label . $html . '</p>';
    }


    /**
     * Converts a code set into a code element.
     *
     * The code field stores the code and its language like {"code": "...", "mode": "php"}.
     *
     * @param array<mixed> $values Fields of the set
     * @return ContentElements|null
     */
    protected function setCode( array $values ): ?array
    {
        $code = $values['code'] ?? $values['text'] ?? $values['snippet'] ?? '';
        $lang = $values['language'] ?? $values['lang'] ?? '';

        if( is_array( $code ) ) {
            $lang = $code['mode'] ?? $lang;
            $code = $code['code'] ?? '';
        }

        return is_string( $code ) && trim( $code ) !== '' ? $this->codeContent( $code, is_string( $lang ) ? $lang : '' ) : null;
    }


    /**
     * Converts a gallery set into image elements.
     *
     * @param array<mixed> $values Fields of the set
     * @return ContentElements|null
     */
    protected function setGallery( array $values ): ?array
    {
        $field = $this->field( $values, ['images', 'photos', 'gallery'] );
        $contents = [];

        foreach( $field !== null ? (array) $values[$field] : [] as $path )
        {
            if( is_string( $path ) && ( $asset = Assets::asset( $path, $this->container( $field, (string) ( $values['type'] ?? '' ) ) ) ) !== '' ) {
                $contents[] = Elements::imageContent( ( $this->asset )( $asset ) );
            }
        }

        return ( $content = Elements::merge( ...$contents ) )['elements'] ? $content : null;
    }


    /**
     * Converts a heading set into a heading element.
     *
     * @param array<mixed> $values Fields of the set
     * @return ContentElements|null
     */
    protected function setHeading( array $values ): ?array
    {
        $title = $values['heading'] ?? $values['title'] ?? $values['text'] ?? '';

        if( !is_string( $title ) || trim( $title ) === '' ) {
            return null;
        }

        return Bard::heading( $this->headingLevel( $values ), $title );
    }


    /**
     * Returns the heading level of the set, Bard::level() uses level 2 if there's none.
     *
     * @param array<mixed> $values Fields of the set
     * @return mixed Heading level like 2 or "h2" or NULL if the set has none
     */
    protected function headingLevel( array $values ): mixed
    {
        return $values['level'] ?? $values['heading_level'] ?? null;
    }


    /**
     * Converts an image set into a Pagible image or image-text element.
     *
     * Asset fields allowing several images are imported like galleries, the alt text and caption of the set
     * belong to the first image.
     *
     * @param array<mixed> $values Fields of the set
     * @return ContentElements|null
     */
    protected function setImage( array $values ): ?array
    {
        $field = $this->field( $values, ['image', 'photo', 'file'] );
        $container = $this->container( $field, (string) ( $values['type'] ?? '' ) );
        $contents = [];

        // the alt text and caption belong to the first image which can be imported
        foreach( $field !== null ? (array) $values[$field] : [] as $path )
        {
            if( is_string( $path ) && ( $asset = Assets::asset( $path, $container ) ) !== ''
                && ( $image = $contents === [] ? $this->image( $asset, $values ) : Elements::imageContent( ( $this->asset )( $asset ) ) ) !== null
            ) {
                $contents[] = $image;
            }
        }

        return ( $content = Elements::merge( ...$contents ) )['elements'] ? $content : null;
    }


    /**
     * Converts a quote set into a text element.
     *
     * @param array<mixed> $values Fields of the set
     * @return ContentElements|null
     */
    protected function setQuote( array $values ): ?array
    {
        $field = $this->field( $values, ['quote', 'quote_text', 'text'] );
        $quote = $field !== null ? $values[$field] : '';
        $cite = $values['cite'] ?? $values['attribution'] ?? $values['source'] ?? $values['quote_source'] ?? '';
        // line breaks in the citation would end the quote
        $cite = is_string( $cite ) ? Tags::collapse( $cite ) : '';

        // Bard fields store nodes, plain text is escaped and Markdown uses the settings of the field
        if( is_array( $quote ) ) {
            $quote = $this->bardMarkdown( $quote );
        }
        elseif( is_string( $quote ) && ( $quote = trim( $quote ) ) !== '' )
        {
            $settings = $this->setting( $this->blueprint['texts'], (string) $field, (string) ( $values['type'] ?? '' ) );
            $quote = $this->references( $quote );

            // HTML and Markdown which is converted to HTML like the text of other fields is quoted as HTML
            if( ( $html = $this->isHtml( $quote, $settings ) ? $quote : Markdown::toHtml( $quote, $settings ) ) !== null ) {
                return $this->html()->elements( '<blockquote>' . trim( $html ) . ( $cite !== '' ? '<p>-- <em>' . e( $cite ) . '</em></p>' : '' ) . '</blockquote>' );
            }

            $quote = Markdown::prepare( $quote, $settings );
        }

        if( !is_string( $quote ) || trim( $quote ) === '' ) {
            return null;
        }

        $md = Bard::quote( $quote );

        if( $cite !== '' ) {
            // the blank line ends a list or table at the end of the quote
            $md .= "\n>\n> -- *" . Markdown::plain( $cite ) . '*';
        }

        // the marks of Bard nodes without Markdown syntax and inline HTML of Markdown fields are HTML tags
        return Elements::content( Bard::element( $md ) );
    }


    /**
     * Converts a text set or a set of unknown type into Pagible elements from its fields in their order.
     *
     * @param array<mixed> $values Fields of the set
     * @return ContentElements|null
     */
    protected function setText( array $values ): ?array
    {
        $type = (string) ( $values['type'] ?? '' );

        if( ( $content = $this->fields( $values, $type ) )['elements'] ) {
            return $content;
        }

        if( $this->warn && array_filter( array_diff_key( $values, array_flip( static::SET_KEYS ) ) ) ) {
            ( $this->warn )( "set:{$type}", "Sets of type \"{$type}\" contain no content which can be imported" );
        }

        return null;
    }


    /**
     * Converts a video set into a video player, a video element or a link to the video.
     *
     * The Video field of the set in the blueprint is used or else the first field named like a video field.
     *
     * @param array<mixed> $values Fields of the set
     * @return ContentElements|null
     */
    protected function setVideo( array $values ): ?array
    {
        $set = (string) ( $values['type'] ?? '' );
        $videos = array_filter( array_keys( $values ), fn( $field ) => is_string( $field ) && $this->setting( $this->blueprint['videos'], $field, $set ) );
        $field = reset( $videos ) ?: $this->field( $values, ['url', 'video_url', 'src', 'video', 'file'] );
        $url = $field !== null ? $values[$field] : '';
        $url = is_array( $url ) ? reset( $url ) : $url;

        return is_string( $url ) ? $this->video( $url, $field, $set ) : null;
    }


    /**
     * Converts the URL of a video into an html element with the player of a YouTube, Vimeo or Cloudflare Stream
     * video, a video element for video files and assets or a link to other videos.
     *
     * Other pages aren't embedded because the iframe isn't sanitized and would show any page of the editor's choice.
     *
     * @param string $url URL of the video or path of the video asset
     * @param string|null $field Handle of the field containing the video
     * @param string|null $set Handle of the Replicator or Bard set containing the field
     * @return ContentElements|null
     */
    protected function video( string $url, ?string $field, ?string $set ): ?array
    {
        if( ( $url = trim( $url ) ) === '' ) {
            return null;
        }

        if( $content = Embeds::iframeContent( Embeds::player( $url ) ) ) {
            return $content;
        }

        // Video fields contain URLs of video files while asset fields contain paths
        if( preg_match( static::VIDEO_PATTERN, (string) ( parse_url( $url, PHP_URL_PATH ) ?: $url ) )
            && ( preg_match( '#^https?://#i', $url ) ? Utils::isValidUrl( $url, strict: false ) : !preg_match( '#^' . Html::SCHEME . '(?!:)|^//#i', $url ) )
            && ( $asset = Assets::asset( $url, $this->container( $field, $set ) ) ) !== ''
            && ( $content = $this->media( $asset ) ) )
        {
            return $content;
        }

        if( !preg_match( '#^https?://#i', $url ) || !Utils::isValidUrl( $url, strict: false ) ) {
            return null;
        }

        return Elements::content( Elements::create( 'html', ['text' => Utils::html( '<p><a href="' . e( $url ) . '">' . e( $url ) . '</a></p>' )] ) );
    }


    /**
     * Converts the rows of a Table field into a table element.
     *
     * The cells contain inline Markdown like Statamic renders them with the "markdown" modifier, URLs aren't linked.
     *
     * @param array<int, array{cells: array<mixed>}> $rows Rows of the Table field
     * @param bool $header TRUE if the first row contains the column headers, set by a "first_row_headers" field
     * @return ContentElements
     */
    protected function table( array $rows, bool $header = false ): array
    {
        $table = array_map( fn( $row ) => array_map(
            fn( $cell ) => is_scalar( $cell ) ? trim( Markdown::convert( Tags::collapse( (string) $cell ), breaks: false, links: false ) ) : '',
            array_values( $row['cells'] )
        ), $rows );

        if( array_filter( array_merge( ...$table ), fn( $cell ) => $cell !== '' ) === [] ) {
            return Elements::content();
        }

        return Elements::content( Elements::create( 'table', ['title' => '', 'header' => $header && count( $table ) > 1 ? 'row' : '', 'table' => $table] ) );
    }
}
