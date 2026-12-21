<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider as Provider;


/**
 * Base service provider for theme packages.
 *
 * Themes only define their name, which is used for the schema, the view namespace,
 * the admin translation catalog and the published assets in "public/vendor/cms/<name>".
 */
abstract class ThemeProvider extends Provider
{
    /**
     * Theme name matching "[a-z0-9_-]+"
     */
    protected string $name;

    /**
     * Prefix the element types with the theme name, e.g. "mytheme::promo"
     *
     * Without prefix, the elements are shared by all themes like the bundled ones and their
     * views are added to the "cms" namespace, which is used if the page theme has no own view.
     * Only for packages without page types, whose layouts and theme config need the prefix.
     */
    protected bool $prefix = true;


    public function boot() : void
    {
        if( !isset( $this->name ) ) {
            throw new \LogicException( sprintf( 'Theme provider "%s" must set the $name property', static::class ) );
        }

        $basedir = dirname( (string) ( new \ReflectionClass( static::class ) )->getFileName(), 2 );

        Schema::register( $basedir, $this->name, $this->prefix );
        View::addNamespace( $this->prefix ? $this->name : 'cms', $basedir . '/views' );

        if( is_dir( $basedir . '/lang' ) ) {
            $this->loadJsonTranslationsFrom( $basedir . '/lang' );
        }

        if( class_exists( Plugin::class ) ) {
            Plugin::i18n( $this->name );
        }

        $this->publishes( [$basedir . '/public' => public_path( 'vendor/cms/' . $this->name )], 'cms-theme' );
    }
}
