<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\WordPress;

use Aimeos\Cms\Import\Embeds;


/**
 * Parses the shortcodes of WordPress core in post contents like get_shortcode_regex() and shortcode_parse_atts()
 * and adds the attached files to the gallery, playlist, video and audio shortcodes.
 */
class Shortcode
{
    /** Names of the WordPress core shortcodes and the code shortcodes of WordPress.com which are converted */
    public const TAGS = ['caption', 'wp_caption', 'gallery', 'playlist', 'embed', 'video', 'audio', 'code', 'sourcecode'];
    /** Extensions of the files played by the video and audio shortcodes, see wp_get_video_extensions() and wp_get_audio_extensions() */
    public const EXTENSIONS = ['video' => ['mp4', 'm4v', 'webm', 'ogv', 'flv'], 'audio' => ['mp3', 'ogg', 'flac', 'm4a', 'wav']];

    /** Regular expression of pattern(), built once */
    private static ?string $pattern = null;


    /**
     * Returns the regular expression matching the shortcodes, the same as get_shortcode_regex() of WordPress.
     *
     * Groups: 1 = "[" of escaped shortcodes like "[[gallery]]", 2 = name, 3 = attributes, 4 = "/" of self-closing
     * shortcodes, 5 = content of enclosing shortcodes, 6 = "]" of escaped shortcodes.
     */
    public static function pattern(): string
    {
        if( self::$pattern === null )
        {
            $tags = implode( '|', array_map( fn( $tag ) => preg_quote( $tag, '/' ), static::TAGS ) );

            self::$pattern = '/\[(\[?)(' . $tags . ')(?![\w-])([^\]\/]*(?:\/(?!\])[^\]\/]*)*?)'
                . '(?:(\/)\]|\](?:([^\[]*+(?:\[(?!\/\2\])[^\[]*+)*+)\[\/\2\])?)(\]?)/';
        }

        return self::$pattern;
    }


    /**
     * Returns the shortcodes in the content like preg_match_all() with pattern(), PREG_SET_ORDER and PREG_OFFSET_CAPTURE.
     *
     * The content of enclosing shortcodes is only matched for the tags whose closing shortcode follows, so shortcodes
     * without closing shortcode don't scan the rest of the content for it again and again.
     *
     * @return array<int, array<int, array{0: string, 1: int}>>|null Matches or NULL if matching failed
     */
    public static function matches( string $content ): ?array
    {
        if( !str_contains( $content, '[' ) ) {
            return [];
        }

        $closing = $patterns = $list = [];
        $offset = 0;

        foreach( static::TAGS as $tag )
        {
            if( ( $pos = strrpos( $content, '[/' . $tag . ']' ) ) !== false ) {
                $closing[$tag] = $pos;
            }
        }

        do
        {
            // the tags whose last closing shortcode is before the offset can't enclose content any more
            $tags = array_keys( array_filter( $closing, fn( $pos ) => $pos >= $offset ) );
            $pattern = $patterns[implode( '|', $tags )] ??= static::enclosing( $tags );

            if( ( $result = preg_match( $pattern, $content, $m, PREG_OFFSET_CAPTURE, $offset ) ) === false ) {
                return null;
            }

            if( $result === 1 )
            {
                $list[] = $m;
                $offset = $m[0][1] + strlen( $m[0][0] );
            }
        }
        while( $result === 1 );

        return $list;
    }


    /**
     * Replaces the shortcodes in the content like preg_replace_callback() with pattern().
     *
     * @param \Closure(array<int, string>): string $fn Returns the replacement for the match of the pattern() regular expression
     * @return string|null Content with the replaced shortcodes or NULL if matching failed
     */
    public static function replace( string $content, \Closure $fn ): ?string
    {
        if( ( $matches = static::matches( $content ) ) === null ) {
            return null;
        }

        $result = '';
        $offset = 0;

        foreach( $matches as $m )
        {
            $result .= substr( $content, $offset, $m[0][1] - $offset ) . $fn( array_column( $m, 0 ) );
            $offset = $m[0][1] + strlen( $m[0][0] );
        }

        return $result . substr( $content, $offset );
    }


    /**
     * Returns the regular expression of pattern() whose shortcodes only enclose content for the given tags.
     *
     * The groups are the same as the ones of pattern(), the content group of the other tags never matches.
     *
     * @param array<int, string> $tags Names of the shortcodes which can enclose content
     */
    protected static function enclosing( array $tags ): string
    {
        $quote = fn( array $list ) => implode( '|', array_map( fn( $tag ) => preg_quote( $tag, '/' ), $list ) );
        $attrs = '([^\]\/]*(?:\/(?!\])[^\]\/]*)*?)';
        $branches = [];

        if( $tags !== [] ) {
            $branches[] = '(' . $quote( $tags ) . ')(?![\w-])' . $attrs . '(?:(\/)\]|\](?:([^\[]*+(?:\[(?!\/\2\])[^\[]*+)*+)\[\/\2\])?)';
        }

        if( ( $other = array_diff( static::TAGS, $tags ) ) !== [] ) {
            $branches[] = '(' . $quote( $other ) . ')(?![\w-])' . $attrs . '(?:(\/)\]|\](?:(?!)())?)';
        }

        // the branch reset group keeps the numbers of the groups of pattern() in both branches
        return '/\[(\[?)(?|' . implode( '|', $branches ) . ')(\]?)/';
    }


    /**
     * Tests if the shortcode is escaped like "[[gallery]]", which WordPress shows as text without the outer brackets.
     *
     * Like do_shortcode_tag() of WordPress, only shortcodes with both extra brackets are escaped. A single extra
     * bracket like in "[[gallery]" is kept as text around the converted shortcode.
     *
     * @param array<int, string> $m Match of the pattern() regular expression
     */
    public static function escaped( array $m ): bool
    {
        return ( $m[1] ?? '' ) === '[' && ( $m[6] ?? '' ) === ']';
    }


    /**
     * Returns the named attributes of a shortcode like shortcode_parse_atts() of WordPress.
     *
     * @param string $text Attributes of the shortcode like ' ids="1,2" columns=3'
     * @return array<string, string> Attribute values by lower case name, values without name are skipped
     */
    public static function attributes( string $text ): array
    {
        $attrs = [];
        $text = preg_replace( '/[\x{00a0}\x{200b}]+/u', ' ', $text ) ?? $text;
        $pattern = '/([\w-]+)\s*=\s*"([^"]*)"(?:\s|$)|([\w-]+)\s*=\s*\'([^\']*)\'(?:\s|$)|([\w-]+)\s*=\s*([^\s\'"]+)(?:\s|$)|"[^"]*"(?:\s|$)|\'[^\']*\'(?:\s|$)|\S+(?:\s|$)/';

        preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER );

        foreach( $matches as $m )
        {
            foreach( [1, 3, 5] as $idx )
            {
                // trailing groups which didn't match aren't part of the match
                if( ( $name = $m[$idx] ?? '' ) !== '' ) {
                    $attrs[strtolower( $name )] = stripcslashes( $m[$idx + 1] ?? '' );
                    break;
                }
            }
        }

        return $attrs;
    }


    /**
     * Returns the IDs of the image attachments of the gallery shortcodes in the post content.
     *
     * @return array<int, int> Attachment IDs from the "ids" or "include" attributes in content order
     */
    public static function galleryIds( string $html ): array
    {
        return array_merge( ...array_map( static::ids( ... ), static::find( $html, 'gallery' ) ) );
    }


    /**
     * Returns the attachment IDs of a gallery shortcode.
     *
     * @param array<string, string> $attrs Attributes of the gallery shortcode
     * @return array<int, int> Attachment IDs from the "ids" attribute or the "include" attribute of old galleries
     */
    public static function ids( array $attrs ): array
    {
        $ids = array_map( 'trim', explode( ',', $attrs['ids'] ?? $attrs['include'] ?? '' ) );
        return array_values( array_map( 'intval', array_filter( $ids, fn( $id ) => ctype_digit( $id ) && $id !== '0' ) ) );
    }


    /**
     * Returns the URL of the file of a video or audio shortcode like wp_video_shortcode() and wp_audio_shortcode().
     *
     * The attributes named like the file extensions are only used if their URL ends with that extension.
     *
     * @param string $tag "video" or "audio"
     * @param array<string, string> $attrs Attributes of the shortcode, the URL is in "src" or the attribute of the file extension
     * @return string URL of the file or empty if the shortcode shows the first file attached to the post
     */
    public static function source( string $tag, array $attrs ): string
    {
        if( ( $url = trim( $attrs['src'] ?? '' ) ) !== '' ) {
            return $url;
        }

        foreach( static::EXTENSIONS[$tag] ?? [] as $ext )
        {
            if( ( $url = trim( $attrs[$ext] ?? '' ) ) !== '' && static::extension( $url ) === $ext ) {
                return $url;
            }
        }

        return '';
    }


    /**
     * Tests if the video or audio shortcode plays the file, otherwise WordPress shows a link to the URL.
     *
     * Like wp_video_shortcode() and wp_audio_shortcode(), only files with the extensions of wp_get_video_extensions()
     * and wp_get_audio_extensions() and YouTube and Vimeo videos including mobile, short and live URLs are played. Files attached to the post, which were
     * added by playlists() with the "attached" attribute, are played whatever their type is.
     *
     * @param string $tag "video" or "audio"
     * @param array<string, string> $attrs Attributes of the shortcode
     * @param string $url URL of the file returned by source()
     */
    public static function playable( string $tag, array $attrs, string $url ): bool
    {
        if( isset( $attrs['attached'] ) ) {
            return true;
        }

        if( $tag === 'video' && Embeds::isVideo( $url ) ) {
            return true;
        }

        return in_array( static::extension( $url ), static::EXTENSIONS[$tag] ?? [], true );
    }


    /**
     * Adds the IDs of the images attached to the post to gallery shortcodes without "ids" or "include" attribute.
     *
     * Like gallery_shortcode() of WordPress, these galleries show the images whose parent is the post or the
     * post in the "id" attribute. They are sorted by the "orderby" (default "menu_order ID") and "order"
     * attributes, images in the "exclude" attribute are left out. Random order is replaced by the default one.
     *
     * The images in the "ids" attribute are shown in their order unless the shortcode has an "orderby" attribute,
     * the ones in the "include" attribute of old galleries are sorted by "menu_order ID" by default. Sorted IDs
     * replace the ones of the shortcode, images which don't exist are left out like by WordPress.
     *
     * @param array<int|string, string> $contents Post contents by post ID
     * @param \Closure(string, array<int, int>): array<int, array<string, mixed>> $images Returns the image attachments whose
     *  "post_parent" or "ID" column is one of the IDs with ID, parent, menu order, title, name and dates, see Reader::images()
     * @return array<int|string, string> Post contents with the attachment IDs added to the gallery shortcodes by post ID
     */
    public static function galleries( array $contents, \Closure $images ): array
    {
        $parents = $included = [];

        foreach( $contents as $postId => $content )
        {
            foreach( static::find( $content, 'gallery' ) as $attrs )
            {
                if( !( $ids = static::ids( $attrs ) ) ) {
                    $parents[] = static::parent( $attrs, $postId );
                } elseif( static::sortable( $attrs ) ) {
                    array_push( $included, ...$ids );
                }
            }
        }

        $parents = array_values( array_unique( array_filter( $parents ) ) );
        $included = array_values( array_unique( $included ) );

        if( !$parents && !$included ) {
            return $contents;
        }

        $children = $list = [];

        foreach( $images( 'post_parent', $parents ) as $row ) {
            $children[(int) $row['post_parent']][] = $row;
        }

        foreach( $images( 'ID', $included ) as $row ) {
            $list[(int) $row['ID']] = $row;
        }

        foreach( $contents as $postId => $content )
        {
            if( !str_contains( $content, '[gallery' ) ) {
                continue;
            }

            $contents[$postId] = static::replace( $content, function( $m ) use ( $children, $list, $postId ) {
                if( $m[2] !== 'gallery' || static::escaped( $m ) ) {
                    return $m[0];
                }

                if( $ids = static::ids( $attrs = static::attributes( $m[3] ) ) )
                {
                    if( !static::sortable( $attrs ) ) {
                        return $m[0];
                    }

                    // the "exclude" attribute is only used for the attached images
                    $ids = static::order( array_values( array_intersect_key( $list, array_flip( $ids ) ) ), array_diff_key( $attrs, ['exclude' => ''] ) );
                }
                else
                {
                    $ids = static::order( $children[static::parent( $attrs, $postId )] ?? [], $attrs );
                }

                // the IDs are added after the other attributes, so an empty "ids" attribute doesn't replace them
                $start = $m[1] . '[gallery' . $m[3];
                return $ids ? $start . ' ids="' . implode( ',', $ids ) . '"' . substr( $m[0], strlen( $start ) ) : $m[0];
            } ) ?? $content;
        }

        return $contents;
    }


    /**
     * Replaces the playlist shortcodes by audio or video shortcodes with the URLs of their files like wp_playlist_shortcode().
     *
     * Playlists show the audio files (or the video files if the "type" attribute is "video") in the "ids" or "include"
     * attribute or the ones attached to the post like galleries. Playlists without files are kept, so the converter can
     * report them.
     *
     * Video and audio shortcodes without URL get the URL of the first video or audio file attached to the post like
     * wp_video_shortcode() and wp_audio_shortcode(), the ones without attached file are kept too.
     *
     * @param array<int|string, string> $contents Post contents by post ID
     * @param \Closure(array<int, int>, array<int, int>): array<int, array<string, mixed>> $media Returns the audio and video
     *  attachments by ID and the ones attached to the posts with URL, ID, parent, menu order, title, name, dates and mime type, see Reader::media()
     * @return array<int|string, string> Post contents with the playlists replaced by post ID
     */
    public static function playlists( array $contents, \Closure $media ): array
    {
        $ids = $parents = [];

        foreach( $contents as $postId => $content )
        {
            foreach( static::find( $content, 'playlist' ) as $attrs )
            {
                if( $list = static::ids( $attrs ) ) {
                    array_push( $ids, ...$list );
                } else {
                    $parents[] = static::parent( $attrs, $postId );
                }
            }

            foreach( ['video', 'audio'] as $tag )
            {
                foreach( static::find( $content, $tag ) as $attrs )
                {
                    if( static::source( $tag, $attrs ) === '' ) {
                        $parents[] = (int) $postId;
                    }
                }
            }
        }

        if( !$ids && !$parents ) {
            return $contents;
        }

        $files = $children = [];

        foreach( $media( $ids, $parents ) as $data ) {
            $files[(int) $data['ID']] = $children[(int) $data['post_parent']][(int) $data['ID']] = $data;
        }

        foreach( $contents as $postId => $content )
        {
            if( !str_contains( $content, '[playlist' ) && !str_contains( $content, '[video' ) && !str_contains( $content, '[audio' ) ) {
                continue;
            }

            $contents[$postId] = static::replace( $content, function( $m ) use ( $files, $children, $postId ) {
                if( !in_array( $m[2], ['playlist', 'video', 'audio'], true ) || static::escaped( $m ) ) {
                    return $m[0];
                }

                $attrs = static::attributes( $m[3] );
                $tags = $m[2] === 'playlist' ? static::playlist( $attrs, $files, $children, $postId ) : static::attached( $m[2], $attrs, $files, $children, $postId );

                // single extra brackets of not escaped shortcodes are kept as text like by WordPress
                return $tags ? $m[1] . implode( "\n\n", $tags ) . $m[6] : $m[0];
            } ) ?? $content;
        }

        return $contents;
    }


    /**
     * Returns the audio or video shortcodes of the files a playlist shortcode shows.
     *
     * @param array<string, string> $attrs Attributes of the playlist shortcode
     * @param array<int, array<string, mixed>> $files Audio and video attachments by ID
     * @param array<int, array<int, array<string, mixed>>> $children Attachments by parent post ID and attachment ID
     * @param int|string $postId ID of the post containing the shortcode
     * @return array<int, string> Audio or video shortcodes, empty if the playlist has no files
     */
    protected static function playlist( array $attrs, array $files, array $children, int|string $postId ): array
    {
        $type = strtolower( trim( $attrs['type'] ?? '' ) ) === 'video' ? 'video' : 'audio';

        // like galleries, the "ids" are played in their order without "orderby" attribute, the files of the "include" attribute
        // are sorted by "menu_order ID" by default and the "exclude" attribute is only used for the attached files
        if( $ids = static::ids( $attrs ) )
        {
            $list = static::ofType( array_filter( array_map( fn( $id ) => $files[$id] ?? null, $ids ) ), $type );
            $list = static::sortable( $attrs ) ? array_map( fn( $id ) => $files[$id], static::order( $list, array_diff_key( $attrs, ['exclude' => ''] ) ) ) : $list;
        }
        else
        {
            $list = array_map( fn( $id ) => $files[$id], static::order( static::ofType( $children[static::parent( $attrs, $postId )] ?? [], $type ), $attrs ) );
        }

        // attached files are played whatever their type is, see static::playable()
        return array_values( array_map( fn( $file ) => static::media( $type, $file ), $list ) );
    }


    /**
     * Returns the shortcode of the first file attached to the post for video and audio shortcodes without URL.
     *
     * @param string $tag "video" or "audio"
     * @param array<string, string> $attrs Attributes of the video or audio shortcode
     * @param array<int, array<string, mixed>> $files Audio and video attachments by ID
     * @param array<int, array<int, array<string, mixed>>> $children Attachments by parent post ID and attachment ID
     * @param int|string $postId ID of the post containing the shortcode
     * @return array<int, string> Shortcode with the URL of the attached file, empty if the shortcode has an URL or there's no file
     */
    protected static function attached( string $tag, array $attrs, array $files, array $children, int|string $postId ): array
    {
        if( static::source( $tag, $attrs ) !== '' ) {
            return [];
        }

        // video and audio shortcodes without URL show the first attached file in the order of get_attached_media()
        $id = current( static::order( static::ofType( $children[(int) $postId] ?? [], $tag ), [] ) );

        return $id !== false ? [static::media( $tag, $files[$id] )] : [];
    }


    /**
     * Returns the attachments whose MIME type is of the media type.
     *
     * @param array<int, array<string, mixed>> $files Attachments with "post_mime_type"
     * @param string $type "video" or "audio"
     * @return array<int, array<string, mixed>> Matching attachments with their keys
     */
    protected static function ofType( array $files, string $type ): array
    {
        return array_filter( $files, fn( $file ) => str_starts_with( (string) $file['post_mime_type'], $type . '/' ) );
    }


    /**
     * Returns the video or audio shortcode playing the attached file.
     *
     * @param string $tag "video" or "audio"
     * @param array<string, mixed> $file Attachment with "url"
     */
    protected static function media( string $tag, array $file ): string
    {
        return '[' . $tag . ' src="' . str_replace( ['"', '[', ']'], ['%22', '%5B', '%5D'], (string) $file['url'] ) . '" attached="1"]';
    }


    /**
     * Returns TRUE if the attachments in the "ids" or "include" attribute of the gallery or playlist shortcode are sorted by WordPress.
     *
     * The "ids" are shown in their order without "orderby" attribute, the images in the "include" attribute of old
     * galleries are sorted by "menu_order ID" by default. Random order and unknown fields keep the order of the IDs.
     *
     * @param array<string, string> $attrs Attributes of the gallery or playlist shortcode with attachment IDs
     */
    protected static function sortable( array $attrs ): bool
    {
        if( ( $orderby = trim( $attrs['orderby'] ?? '' ) ) === '' ) {
            return trim( $attrs['ids'] ?? '' ) === '';
        }

        return static::orderKeys( $orderby ) !== [];
    }


    /**
     * Returns the columns of the attachments the "orderby" attribute of gallery shortcodes sorts by.
     *
     * @param string $orderby Space or comma separated fields like "menu_order ID" or "title"
     * @return array<int, string> Column names, empty for random order and unknown fields
     */
    protected static function orderKeys( string $orderby ): array
    {
        $map = [
            'menu_order' => 'menu_order', 'id' => 'ID', 'title' => 'post_title', 'post_title' => 'post_title',
            'name' => 'post_name', 'post_name' => 'post_name', 'date' => 'post_date', 'post_date' => 'post_date',
            'modified' => 'post_modified', 'post_modified' => 'post_modified',
        ];

        return array_values( array_filter( array_map( fn( $key ) => $map[strtolower( $key )] ?? null, preg_split( '/[\s,]+/', $orderby ) ?: [] ) ) );
    }


    /**
     * Returns the attributes of the not escaped shortcodes with the tag in the post content.
     *
     * @param string $tag Name of the shortcode, one of TAGS
     * @return array<int, array<string, string>> Attributes of the shortcodes
     */
    protected static function find( string $content, string $tag ): array
    {
        if( !str_contains( $content, '[' . $tag ) ) {
            return [];
        }

        $list = [];

        foreach( static::matches( $content ) ?? [] as $match )
        {
            if( ( $m = array_column( $match, 0 ) )[2] === $tag && !static::escaped( $m ) ) {
                $list[] = static::attributes( $m[3] );
            }
        }

        return $list;
    }


    /**
     * Returns the sorted IDs of the images attached to the post of a gallery shortcode.
     *
     * @param array<int, array<string, mixed>> $images Attached images with ID, menu order, title, name and dates
     * @param array<string, string> $attrs Attributes of the gallery shortcode
     * @return array<int, int> Attachment IDs
     */
    protected static function order( array $images, array $attrs ): array
    {
        $keys = static::orderKeys( $attrs['orderby'] ?? '' ) ?: ['menu_order', 'ID'];
        $dir = strtoupper( trim( $attrs['order'] ?? '' ) ) === 'DESC' ? -1 : 1;
        $exclude = static::ids( ['ids' => $attrs['exclude'] ?? ''] );

        usort( $images, function( $a, $b ) use ( $keys, $dir ) {
            foreach( $keys as $key )
            {
                $x = $a[$key] ?? '';
                $y = $b[$key] ?? '';
                $cmp = is_numeric( $x ) && is_numeric( $y ) ? $x <=> $y : strcmp( (string) $x, (string) $y );

                if( $cmp !== 0 ) {
                    return $cmp * $dir;
                }
            }
            return 0;
        } );

        $ids = array_map( fn( $image ) => (int) $image['ID'], $images );
        return array_values( array_diff( $ids, $exclude ) );
    }


    /**
     * Returns the ID of the post whose attached images are shown by the gallery shortcode.
     *
     * @param array<string, string> $attrs Attributes of the gallery shortcode, "id" is the ID of another post
     * @param int|string $postId ID of the post containing the shortcode
     */
    protected static function parent( array $attrs, int|string $postId ): int
    {
        $id = trim( $attrs['id'] ?? '' );
        return ctype_digit( $id ) && (int) $id > 0 ? (int) $id : (int) $postId;
    }


    /**
     * Removes the shortcodes including their content like strip_shortcodes() of WordPress, escaped ones become text.
     *
     * Single extra brackets of not escaped shortcodes are kept like by strip_shortcode_tag() of WordPress.
     */
    public static function strip( string $html ): string
    {
        if( !str_contains( $html, '[' ) ) {
            return $html;
        }

        return static::replace( $html, fn( $m ) => static::escaped( $m ) ? substr( $m[0], 1, -1 ) : $m[1] . $m[6] ) ?? $html;
    }


    /**
     * Returns the lower case extension at the end of the URL like wp_check_filetype(), URLs with query strings have none.
     */
    protected static function extension( string $url ): string
    {
        return preg_match( '/\.([a-z0-9]+)$/i', $url, $m ) ? strtolower( $m[1] ) : '';
    }
}
