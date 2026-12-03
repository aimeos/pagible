<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Joomla;


/**
 * Selects the custom fields Joomla shows for the articles and categories and renders their values as HTML.
 *
 * Fields assigned to categories are only shown for articles in these categories or their subcategories
 * and for these categories and their subcategories. With language filter, articles and categories in a
 * specific language only show the fields of their language and the ones for all languages.
 *
 * The fields are passed with their component context, ARTICLE_CONTEXT or CATEGORY_CONTEXT, and the values are
 * rendered with the closure preparing the HTML of the editor and text area fields and the language of the texts.
 */
class Fields
{
    use Remembers;

    /** Contexts of the custom fields of the articles and categories */
    public const ARTICLE_CONTEXT = 'com_content.article';
    public const CATEGORY_CONTEXT = 'com_content.categories';

    /** Positions of the fields on the article and category pages, "after title", "before content" and "after content" */
    public const AFTER_TITLE = 1;
    public const BEFORE_CONTENT = 2;
    public const AFTER_CONTENT = 3;

    /** Field group ID of the "{fieldgroup *}" shortcode showing all fields */
    public const ALL_GROUPS = '*';

    /** CSS class of the lists of the fields */
    protected const LIST_CLASS = 'fields';

    /** Regular expression matching block elements which can't be inside of a paragraph */
    protected const BLOCK_PATTERN = '#<(?:p|div|ul|ol|dl|table|h[1-6]|blockquote|pre|figure|hr)[\s/>]#i';

    /** Display options of the fields */
    protected const OPTION_DISPLAY = 'display';
    protected const OPTION_SHOW_LABEL = 'showlabel';
    protected const OPTION_PREFIX = 'prefix';
    protected const OPTION_SUFFIX = 'suffix';

    /** Options of the field types */
    protected const OPTION_QUERY = 'query';
    protected const OPTION_OPTIONS = 'options';

    /** @var array<string, array<int|string, \stdClass>> Published fields guests can see by context and ID */
    protected array $fields = [];

    /** @var array<int|string, array<int|string, list<string>>> Values of the fields of the last category description by category ID, see descriptionValues() */
    protected array $described = [];

    /** @var array<int|string, array<array-key, mixed>> Decoded display options of the fields like label and layout by field ID, decoded on first use */
    protected array $displayOptions = [];

    /** @var array<int|string, array<array-key, mixed>> Type options of the fields with the defaults of their field plugins by field ID, merged on first use */
    protected array $typeOptions = [];


    /**
     * Initializes the object.
     *
     * The options of the fields don't grow with the imported articles, so they are kept once decoded.
     *
     * @param array<string, iterable<\stdClass>> $fields Published fields guests can see whose values are renderable()
     *  ordered by their position by context, ARTICLE_CONTEXT or CATEGORY_CONTEXT
     * @param Site $site Settings of the Joomla site with the languages and the field plugins whose options are used if the fields don't set them
     * @param Extras $extras Fetches the custom field values of the articles and categories and the categories of the fields
     * @param Prepare $preparer Prepares the HTML of the editor and text area fields by the content plugins
     * @param Reader $reader Looks up the texts of the user, user group and SQL field values
     * @param FieldTypes $types Renders the texts of the field values by their field type
     */
    public function __construct( array $fields, protected Site $site, protected Extras $extras, protected Prepare $preparer,
        protected Reader $reader, protected FieldTypes $types )
    {
        foreach( $fields as $context => $list )
        {
            foreach( $list as $field ) {
                $this->fields[$context][$field->id] = $field;
            }
        }
    }


    /**
     * Returns the published fields guests can see.
     *
     * @param string $context Context of the custom fields, ARTICLE_CONTEXT or CATEGORY_CONTEXT
     * @return array<int|string, \stdClass> Fields by ID ordered by their position
     */
    public function all( string $context ): array
    {
        return $this->fields[$context] ?? [];
    }


    /**
     * Returns the published field guests can see.
     *
     * @param string $context Context of the custom fields, ARTICLE_CONTEXT or CATEGORY_CONTEXT
     * @param int|string $id ID of the field
     * @return \stdClass|null Field or NULL if it isn't shown
     */
    public function get( string $context, int|string $id ): ?\stdClass
    {
        return $this->fields[$context][$id] ?? null;
    }


    /**
     * Tests if the field values are rendered.
     *
     * Fields without type have no field plugin which renders them and the values of some types aren't supported.
     */
    public static function renderable( \stdClass $field ): bool
    {
        $type = self::type( $field );
        return $type !== '' && !FieldTypes::skipped( $type );
    }


    /**
     * Tests if Joomla renders the field, i.e. its values are renderable() and its field plugin is enabled.
     *
     * @param \stdClass $field Custom field with its type
     * @param Plugins $plugins Enabled plugins, the field plugins render the fields
     */
    public static function rendered( \stdClass $field, Plugins $plugins ): bool
    {
        return self::renderable( $field ) && $plugins->fieldParams( self::type( $field ) ) !== null;
    }


    /**
     * Returns the type of the field.
     *
     * @return string Field type like "text" or "list", empty if the field has none
     */
    public static function type( \stdClass $field ): string
    {
        return Value::string( $field->type ?? null );
    }


    /**
     * Returns the values of the custom fields Joomla shows for the article.
     *
     * @param string $language Joomla language tag the article is shown in
     * @return array<int|string, list<string>> Values of the shown fields by field ID, empty lists if there's no stored value
     */
    public function articleValues( \stdClass $article, string $language ): array
    {
        $values = $this->languageValues( self::ARTICLE_CONTEXT, $this->extras->articleValues( $article->id ), $language );
        return $this->assignedValues( $values, Row::catId( $article ) );
    }


    /**
     * Returns the values of the custom fields Joomla shows for the category.
     *
     * These are the values of the description whose fields are assigned to the category, see descriptionValues().
     *
     * @return array<int|string, list<string>> Values of the shown fields by field ID, empty lists if there's no stored value
     */
    public function categoryValues( \stdClass $category ): array
    {
        return $this->assignedValues( $this->descriptionValues( $category ), (int) $category->id );
    }


    /**
     * Returns the values of the custom fields for the shortcodes of the category description.
     *
     * Joomla replaces the field shortcodes of the description without checking the categories of the fields,
     * so the fields assigned to other categories are used too. The values of the last category are kept because
     * the category page needs them for its fields too, see categoryValues().
     *
     * @return array<int|string, list<string>> Values of the fields by field ID, empty lists if there's no stored value
     */
    public function descriptionValues( \stdClass $category ): array
    {
        if( !isset( $this->described[$category->id] ) )
        {
            $values = $this->languageValues( self::CATEGORY_CONTEXT, $this->extras->categoryValues( $category->id ), Row::language( $category ) );
            $this->described = [$category->id => $values];
        }

        return $this->described[$category->id];
    }


    /**
     * Returns the HTML of the custom fields Joomla shows at the position of the article or category page.
     *
     * The fields are shown by the "System - Fields" plugin. With language filter, pages for all languages
     * only show the fields for all languages and the ones of the current language, which is the import language.
     * The content plugins replace the module shortcodes in editor and text area fields, but not the field shortcodes.
     *
     * @param int $position Position of the fields, one of the AFTER_TITLE, BEFORE_CONTENT and AFTER_CONTENT constants
     * @param Rendering $rendering Article or category page with the values of the custom fields shown for it, its language and menu item
     * @return string HTML of the fields or an empty string if there are none
     */
    public function position( int $position, Rendering $rendering ): string
    {
        if( !$this->site->plugins->systemFields() ) {
            return '';
        }

        $context = $rendering->componentContext();
        $shown = array_filter( $this->all( $context ), fn( $field ) => $this->site->shows( Row::language( $field ), $rendering->language ) );

        if( !( $values = array_intersect_key( $rendering->values, $shown ) ) ) {
            return '';
        }

        $prepare = fn( string $html ) => $this->preparer->prepare( $html, $rendering );
        return $this->positioned( $context, $position, $values, $prepare, $this->site->languages->locale( $rendering->language ) );
    }


    /**
     * Returns the HTML of a custom field or field group shortcode.
     *
     * The module shortcodes in editor and text area fields are replaced afterwards together with the ones of the text.
     *
     * @param Shortcode $shortcode Field shortcode like "{field 3}" or "{fieldgroup *}" with the ID of the field or field group
     * @param Rendering $rendering Article text or category description, its field values, language and menu item
     * @return string HTML replacing the shortcode
     */
    public function shortcode( Shortcode $shortcode, Rendering $rendering ): string
    {
        if( !$rendering->values ) {
            return '';
        }

        $context = $rendering->componentContext();
        $locale = $this->site->languages->locale( $rendering->language );
        $id = $shortcode->args['id'] ?? '';

        return $shortcode->name === Prepare::FIELD_GROUP
            ? $this->group( $context, $id, $rendering->values, locale: $locale )
            : $this->field( $context, $id, $rendering->values, locale: $locale );
    }


    /**
     * Returns the values of the custom fields of the language of the article or category.
     *
     * @param string $context Context of the custom fields, self::ARTICLE_CONTEXT or self::CATEGORY_CONTEXT
     * @param array<int|string, list<string>> $stored Stored values of the article or category by field ID
     * @param string $language Joomla language tag of the article or category
     * @return array<int|string, list<string>> Values of the fields by field ID in the order of the fields, empty lists if there's no stored value
     */
    protected function languageValues( string $context, array $stored, string $language ): array
    {
        $values = [];

        foreach( $this->all( $context ) as $id => $field )
        {
            // like Joomla, articles and categories for all languages get the fields of all languages, unlike the shown ones in position()
            if( $language === Languages::ALL || $this->site->shows( Row::language( $field ), $language ) ) {
                $values[$id] = $stored[$id] ?? [];
            }
        }

        return $values;
    }


    /**
     * Returns the values of the custom fields assigned to the category or one of its parent categories.
     *
     * Fields without categories are assigned to all categories.
     *
     * @param array<int|string, list<string>> $values Values of the fields by field ID, see languageValues()
     * @param int $catId ID of the category of the article or the ID of the category itself
     * @return array<int|string, list<string>> Values of the assigned fields by field ID
     */
    protected function assignedValues( array $values, int $catId ): array
    {
        $categories = $this->extras->fieldCategories();
        $path = null;

        foreach( array_keys( $values ) as $id )
        {
            if( !empty( $categories[$id] ) )
            {
                $path ??= $this->site->categoryIds( $catId );

                if( !array_intersect( $categories[$id], $path ) ) {
                    unset( $values[$id] );
                }
            }
        }

        return $values;
    }


    /**
     * Returns the HTML of the fields Joomla shows at the position of the article or category page.
     *
     * @param string $context Context of the custom fields, ARTICLE_CONTEXT or CATEGORY_CONTEXT
     * @param int $position Position of the fields, one of the AFTER_TITLE, BEFORE_CONTENT and AFTER_CONTENT constants
     * @param array<int|string, list<string>> $values Values of the fields shown for the article or category by field ID, fields without key aren't shown
     * @param (\Closure(string): string)|null $prepare Replaces the shortcodes of the content plugins in the HTML of editor and text area fields
     *  or NULL to keep them
     * @param string|null $locale Language code the texts are translated to, NULL for the current locale
     * @return string HTML list of the fields or an empty string if there are none
     */
    public function positioned( string $context, int $position, array $values, ?\Closure $prepare = null, ?string $locale = null ): string
    {
        $fields = array_filter( $this->all( $context ), fn( $field ) => (int) ( $this->displayOptions( $field )[self::OPTION_DISPLAY] ?? self::BEFORE_CONTENT ) === $position );
        return $this->list( $fields, $values, $prepare, $locale );
    }


    /**
     * Returns the HTML of a field for the "{field ID}" shortcode.
     *
     * Fields with block elements like editor fields are a block themselves, so paragraphs aren't nested.
     *
     * @param string $context Context of the custom fields, ARTICLE_CONTEXT or CATEGORY_CONTEXT
     * @param int|string $id ID of the field
     * @param array<int|string, list<string>> $values Values of the fields shown for the article or category by field ID, fields without key aren't shown
     * @param (\Closure(string): string)|null $prepare Replaces the shortcodes of the content plugins in the HTML of editor and text area fields
     *  or NULL to keep them
     * @param string|null $locale Language code the texts are translated to, NULL for the current locale
     * @return string HTML of the field or an empty string if it's unknown, not shown or has no value
     */
    public function field( string $context, int|string $id, array $values, ?\Closure $prepare = null, ?string $locale = null ): string
    {
        $field = $this->get( $context, $id );
        $html = $field ? $this->item( $field, $values, $prepare, $locale ) : '';

        if( $html === '' ) {
            return '';
        }

        return preg_match( self::BLOCK_PATTERN, $html ) ? '<div>' . $html . '</div>' : '<p>' . $html . '</p>';
    }


    /**
     * Returns the HTML of the fields of a field group for the "{fieldgroup ID}" shortcode.
     *
     * @param string $context Context of the custom fields, ARTICLE_CONTEXT or CATEGORY_CONTEXT
     * @param int|string $id ID of the field group or ALL_GROUPS for all fields
     * @param array<int|string, list<string>> $values Values of the fields shown for the article or category by field ID, fields without key aren't shown
     * @param (\Closure(string): string)|null $prepare Replaces the shortcodes of the content plugins in the HTML of editor and text area fields
     *  or NULL to keep them
     * @param string|null $locale Language code the texts are translated to, NULL for the current locale
     * @return string HTML list of the fields or an empty string if there are none
     */
    public function group( string $context, int|string $id, array $values, ?\Closure $prepare = null, ?string $locale = null ): string
    {
        $fields = array_filter( $this->all( $context ), fn( $field ) => $id === self::ALL_GROUPS || Value::string( $field->group_id ?? '0' ) === (string) $id );
        return $this->list( $fields, $values, $prepare, $locale );
    }


    /**
     * Returns the label, the prefix, the value and the suffix of the field as HTML.
     *
     * @param array<int|string, list<string>> $values Values of the fields shown for the article or category by field ID, fields without key aren't shown
     * @param (\Closure(string): string)|null $prepare Replaces the shortcodes of the content plugins in the HTML of editor and text area fields
     *  or NULL to keep them
     * @param string|null $locale Language code the texts are translated to, NULL for the current locale
     * @return string HTML or an empty string if the field has no value
     */
    protected function item( \stdClass $field, array $values, ?\Closure $prepare, ?string $locale ): string
    {
        if( !isset( $values[$field->id] ) || ( $value = $this->value( $field, $values[$field->id], $prepare, $locale ) ) === '' ) {
            return '';
        }

        $params = $this->displayOptions( $field );
        $label = Value::enabled( $params, self::OPTION_SHOW_LABEL ) ? '<strong>' . e( $this->label( $field ) ) . ': </strong>' : '';

        return $label . $this->affix( $params, self::OPTION_PREFIX ) . $value . $this->affix( $params, self::OPTION_SUFFIX );
    }


    /**
     * Returns the label of the field shown before its value.
     *
     * @return string Label or the title of the field if it has no label
     */
    protected function label( \stdClass $field ): string
    {
        return Value::string( $field->label ?? null ) ?: Value::string( $field->title ?? null );
    }


    /**
     * Returns the prefix or suffix of the field as HTML.
     *
     * @param array<array-key, mixed> $params Options of the field
     * @param string $name Option name, "prefix" or "suffix"
     * @return string Escaped text, like Joomla an empty string for texts like "0"
     */
    protected function affix( array $params, string $name ): string
    {
        $text = $params[$name] ?? null;
        return is_string( $text ) && $text ? e( $text ) : '';
    }


    /**
     * Returns the HTML list of the fields.
     *
     * @param array<int|string, \stdClass> $fields Fields by ID
     * @param array<int|string, list<string>> $values Values of the fields shown for the article or category by field ID, fields without key aren't shown
     * @param (\Closure(string): string)|null $prepare Replaces the shortcodes of the content plugins in the HTML of editor and text area fields
     *  or NULL to keep them
     * @param string|null $locale Language code the texts are translated to, NULL for the current locale
     * @return string HTML list or an empty string if no field has a value
     */
    protected function list( array $fields, array $values, ?\Closure $prepare, ?string $locale ): string
    {
        $items = [];

        foreach( $fields as $field )
        {
            if( ( $html = $this->item( $field, $values, $prepare, $locale ) ) !== '' ) {
                $items[] = $html;
            }
        }

        return Markup::list( $items, self::LIST_CLASS );
    }


    /**
     * Returns the values of the field as HTML like the layouts of the Joomla field plugins render them.
     *
     * @param list<string> $values Values of the field, the default value of the field is used if there's none or only an empty one
     * @param (\Closure(string): string)|null $prepare Replaces the shortcodes of the content plugins in the HTML of editor and text area fields
     *  or NULL to keep them
     * @param string|null $locale Language code the texts are translated to, NULL for the current locale
     * @return string HTML or an empty string if there's no supported value
     */
    protected function value( \stdClass $field, array $values, ?\Closure $prepare, ?string $locale ): string
    {
        $type = self::type( $field );

        $params = $this->typeOptions( $field, $type );
        $texts = $this->texts( $field, $type, $params, $this->valuesOrDefault( $field, $values ) );
        $html = array_map( fn( $value ) => $this->types->render( $type, $value, $params, $prepare, $locale ), $texts );

        return implode( FieldTypes::separator( $type ), array_filter( $html, fn( $value ) => $value !== '' ) );
    }


    /**
     * Returns the type options of the field, the options of the field plugin are used if the field doesn't set them.
     *
     * @param string $type Field type like "list" or "url"
     * @return array<array-key, mixed> Type options
     */
    protected function typeOptions( \stdClass $field, string $type ): array
    {
        return $this->remember( $this->typeOptions, $field->id, fn() => Value::filled( Value::decode( $field->fieldparams ?? null ) )
            + ( $this->site->plugins->fieldParams( $type ) ?? [] ) );
    }


    /**
     * Returns the display options of the field like the label, the prefix, the suffix and the position.
     *
     * @return array<array-key, mixed> Display options
     */
    protected function displayOptions( \stdClass $field ): array
    {
        return $this->remember( $this->displayOptions, $field->id, fn() => Row::params( $field ) );
    }


    /**
     * Returns the non-empty values of the field or its default value.
     *
     * @param list<string> $values Values of the field
     * @return list<string> Values without empty ones
     */
    protected function valuesOrDefault( \stdClass $field, array $values ): array
    {
        // like Joomla, only empty values are replaced by the default value while values with spaces show nothing
        $values = $values === [] || $values === [''] ? [(string) ( $field->default_value ?? '' )] : $values;
        return array_values( array_filter( $values, fn( $value ) => trim( $value ) !== '' ) );
    }


    /**
     * Returns the texts shown for the values of the field.
     *
     * Values of option fields are shown by the texts of their options in the order of the options, unknown values are skipped.
     *
     * @param string $type Field type like "list" or "user"
     * @param array<array-key, mixed> $params Field parameters
     * @param list<string> $values Values of the field
     * @return list<string> Texts of the values
     */
    protected function texts( \stdClass $field, string $type, array $params, array $values ): array
    {
        return match( true ) {
            FieldTypes::options( $type ) => $this->choose( $this->choices( $params ), $values ),
            $type === FieldTypes::TYPE_SQL => $this->sqlTexts( $field, $params, $values ),
            $type === FieldTypes::TYPE_USER_GROUPS => $this->choose( $this->reader->userGroups(), $values ),
            // like Joomla, the names are joined first, so unknown users are shown as empty names
            $type === FieldTypes::TYPE_USER => [implode( ', ', $this->reader->userNames( $values ) )],
            default => $values,
        };
    }


    /**
     * Returns the texts of the values of a SQL field by the options fetched by its query.
     *
     * The stored values are returned if the queries of the SQL fields aren't run, see Reader::fieldOptions().
     *
     * @param \stdClass $field SQL field with its ID and title
     * @param array<array-key, mixed> $params Field parameters
     * @param list<string> $values Values of the field
     * @return list<string> Texts of the values
     */
    protected function sqlTexts( \stdClass $field, array $params, array $values ): array
    {
        $name = '[' . $field->id . '] ' . Value::string( $field->title ?? null );
        $options = $this->reader->fieldOptions( $field->id, Value::string( $params[self::OPTION_QUERY] ?? null ), $name );

        return $options === null ? $values : $this->choose( $options, $values );
    }


    /**
     * Returns the options of a list, radio or checkboxes field.
     *
     * @param array<array-key, mixed> $params Field parameters
     * @return array<string, string> Option names by value
     */
    protected function choices( array $params ): array
    {
        $options = [];

        foreach( is_array( $params[self::OPTION_OPTIONS] ?? null ) ? $params[self::OPTION_OPTIONS] : [] as $option )
        {
            if( is_array( $option ) && isset( $option['value'] ) ) {
                $options[(string) $option['value']] = (string) ( $option['name'] ?? $option['value'] );
            }
        }

        return $options;
    }


    /**
     * Returns the texts of the options whose values are selected in the order of the options.
     *
     * @param array<int|string, string> $options Option texts by value
     * @param list<string> $values Selected values
     * @return list<string> Texts of the selected options
     */
    protected function choose( array $options, array $values ): array
    {
        return array_values( array_intersect_key( $options, array_flip( $values ) ) );
    }
}
