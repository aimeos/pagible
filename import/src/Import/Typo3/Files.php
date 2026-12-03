<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Typo3;

use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Import\Files as BaseFiles;
use Aimeos\Cms\Import\Html;
use Aimeos\Cms\DB;


/**
 * Resolves TYPO3 file references and fileadmin URLs to Pagible files.
 */
class Files
{
    /** Maximum number of cached sys_file records */
    protected const CACHE_SIZE = 2000;
    /** Folder of the default TYPO3 file storage relative to the public directory */
    protected const FILEADMIN = 'fileadmin';
    /** Maximum number of bytes read from the TYPO3 online media files containing the video ID */
    protected const ONLINE_SIZE = 1024;

    /** @var array<string, mixed> TYPO3 sys_file records or NULL by identifier with leading slash */
    protected array $identifiers = [];
    /** @var array<int, string> Identifiers of the URLs found by paths() whose records are fetched together when the first one is needed */
    protected array $pending = [];
    /** @var array<int, mixed> TYPO3 sys_file records or NULL by UID */
    protected array $uids = [];
    /** @var array<int, int> UIDs of the sys_file records linked by "t3://file?uid=" found by paths() which are fetched together when the first one is needed */
    protected array $pendingUids = [];
    /** @var array<string, int|null> UIDs of the original files or NULL by identifier of the processed file */
    protected array $processed = [];
    /** @var array<int, string> Identifiers of the processed files found by paths() whose originals are fetched together when the first one is needed */
    protected array $pendingProcessed = [];
    /** @var array<int, string|null> URLs of the TYPO3 online media by sys_file UID */
    protected array $online = [];
    /** @var array<int, string> Base URLs of the TYPO3 file storages other than fileadmin without trailing slash by storage UID */
    protected array $storages = [];
    /** @var array<int, string> Base paths of the TYPO3 file storages relative to the public directory by storage UID, e.g. "files" */
    protected array $folders;
    /** @var array<int, true> UIDs of the file storages whose files aren't available by URL, e.g. of other drivers than "Local", with absolute paths or ".." */
    protected array $unavailable = [];
    /** UID of the file storage in the fileadmin folder or NULL if there's none */
    protected ?int $fileadmin = null;
    /** @var array<string, array{0: string, 1: array<string, float>|null}> Checksums and crop areas of the files by key, see version() */
    protected array $versions = [];
    /** @var array<int, string> Host names of the TYPO3 site without "www." and port, empty if unknown */
    protected array $hosts = [];


    /**
     * @param Reader $reader Reads the sys_file records and the file storages of the TYPO3 installation
     * @param string $base Base URL of the TYPO3 files without trailing slash
     * @param \Closure(string, string, string, array<string, mixed>): string $create Creates a file from MIME type, name, path
     *  and the options ("description" by language, "crop" area relative to the image size) and returns its ID
     * @param \Closure(string): ?string $url Returns the URL of the file created from the path
     * @param (\Closure(string): ?string)|null $known Returns the ID of the file created from the path before or NULL if there's none
     * @param string $dir Path of the TYPO3 installation whose files are read if they can't be fetched or empty if none
     * @param Languages|null $languages TYPO3 languages of the file references
     * @param string $lang Language code of the file references in default language
     * @param array<int, string> $hosts Hosts of the TYPO3 site, absolute URLs of other hosts aren't TYPO3 files, all hosts are used if empty
     */
    public function __construct( protected Reader $reader, protected string $base, protected \Closure $create, protected \Closure $url,
        protected ?\Closure $known = null, protected string $dir = '', protected ?Languages $languages = null, protected string $lang = '',
        array $hosts = [] )
    {
        $storages = $reader->storageConfigs();
        // base paths containing ".." like identifiers could be outside of the TYPO3 installation, e.g. "../../etc/"
        $this->folders = array_filter( $storages, fn( $folder ) => $folder !== null && !preg_match( '#(?:^|[/\\\\])\.\.(?:[/\\\\]|$)#', $folder ) );
        $this->unavailable = array_fill_keys( array_keys( array_diff_key( $storages, $this->folders ) ), true );

        // the files are downloaded from the base URL, so its host is the one of the TYPO3 site too
        if( $hosts ) {
            $this->hosts = array_values( array_unique( array_filter( array_map( static::hostname( ... ), [...$hosts, $base] ) ) ) );
        }

        // the files of the fileadmin storage are preferred if other storages contain files with the same identifier
        $uid = array_search( static::FILEADMIN, array_map( fn( $folder ) => strtolower( trim( (string) $folder, '/' ) ), $this->folders ), true );
        $this->fileadmin = $uid !== false ? (int) $uid : null;

        // the storages are below the same base URL as fileadmin, e.g. "https://example.com/uploads"
        if( preg_match( '#^(.*)/' . static::FILEADMIN . '$#i', $base, $matches ) )
        {
            foreach( $this->folders as $uid => $folder )
            {
                if( strtolower( $folder ) !== static::FILEADMIN ) {
                    $this->storages[$uid] = $matches[1] . ( $folder !== '' ? '/' . $folder : '' );
                }
            }
        }
    }


    /**
     * Tests if the path is an http(s) URL, so the file is downloaded instead of read from the TYPO3 installation.
     *
     * @param string $path Source URL or path of the file
     */
    public static function isUrl( string $path ): bool
    {
        return preg_match( '#^https?://#i', $path ) === 1;
    }


    /**
     * Tests if the URL is relative or an absolute URL of the TYPO3 site, so it can refer to a TYPO3 file.
     *
     * Absolute URLs of other hosts like "https://partner.example/fileadmin/logo.png" and URLs with other schemes
     * like "ftp://" are external files which are kept unchanged. Host names with and without "www." are the same site.
     *
     * @param string $url Absolute or relative URL, not HTML encoded
     */
    public function isLocal( string $url ): bool
    {
        // browsers treat backslashes like slashes in http(s) URLs, e.g. "https:\\other.example/a.png" or "\\other.example/a.png",
        // and any number of slashes after the scheme as start of the host name, e.g. "https:/other.example/a.png"
        $url = (string) preg_replace( '#^(https?:)/+#i', '$1//', str_replace( '\\', '/', trim( $url ) ) );

        if( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) && !preg_match( '#^https?:#i', $url ) ) {
            return false;
        }

        if( !$this->hosts || !preg_match( '#^(?:https?:)?//#i', $url ) ) {
            return true;
        }

        return in_array( static::hostname( $url ), $this->hosts, true );
    }


    /**
     * Returns the host name of the URL or domain without "www." and port in lower case.
     *
     * @param string $value URL like "https://www.example.com:8080/a" or domain like "example.com"
     */
    public static function hostname( string $value ): string
    {
        $value = trim( $value );
        $host = parse_url( preg_match( '#^(?:[a-z][a-z0-9+.-]*:)?//#i', $value ) ? $value : '//' . $value, PHP_URL_HOST );

        return is_string( $host ) ? (string) preg_replace( '/^www\./', '', strtolower( $host ) ) : '';
    }


    /**
     * Returns the regular expression matching the paths of the URLs of the TYPO3 files, e.g. "/fileadmin/a.jpg" or "/uploads/pics/a.jpg".
     */
    public function pattern(): string
    {
        return '#(?:^|/)(?:' . $this->bases() . ')/.+#i';
    }


    /**
     * Returns the alternation of the quoted base folders of the TYPO3 files for regular expressions using "#" as delimiter.
     */
    protected function bases(): string
    {
        $folders = array_map( fn( $folder ) => trim( (string) $folder, '/' ), $this->folders );
        $bases = array_unique( [static::FILEADMIN, 'uploads', ...array_values( array_filter( $folders ) )] );

        return implode( '|', array_map( fn( $base ) => preg_quote( $base, '#' ), $bases ) );
    }


    /**
     * Imports the TYPO3 file of the sys_file record, e.g. linked by "t3://file?uid=1".
     *
     * @return array{id: string, url: string}|null
     */
    public function file( object $sysFile ): ?array
    {
        if( !$this->available( $sysFile ) ) {
            return null;
        }

        $identifier = (string) ( $sysFile->identifier ?? '' );
        $path = $this->path( $identifier, $this->storage( $sysFile ) );
        $id = $this->known ? ( $this->known )( $path ) : '';

        return $this->result( $id ?: $this->createFile( $sysFile, $identifier, $path ), $path );
    }


    /**
     * Creates the file from the path with the MIME type and name of its sys_file record.
     *
     * @param object|null $sysFile sys_file record or NULL if there's none
     * @param string $identifier Identifier of the file used if the sys_file record has no extension or name
     * @param string $path Source URL or path of the file
     * @return string ID of the created file or empty if it can't be created
     */
    protected function createFile( ?object $sysFile, string $identifier, string $path ): string
    {
        $extension = trim( (string) ( $sysFile->extension ?? '' ) ) ?: pathinfo( $identifier, PATHINFO_EXTENSION );
        $mime = $this->mime( (string) ( $sysFile->mime_type ?? '' ), (string) $extension );

        return ( $this->create )( $mime, (string) ( $sysFile->name ?? basename( $identifier ) ), $this->remember( $path, $sysFile ), [] );
    }


    /**
     * Returns the ID and the new URL of the file.
     *
     * @param string $id ID of the file or empty if there's none
     * @param string $path Source URL or path of the file
     * @return array{id: string, url: string}|null NULL without ID or URL
     */
    protected function result( string $id, string $path ): ?array
    {
        $newUrl = ( $this->url )( $path );

        return $id !== '' && $newUrl ? ['id' => $id, 'url' => $newUrl] : null;
    }


    /**
     * Returns the sys_file record of the TYPO3 file reference.
     *
     * @param object $ref sys_file_reference record with its sys_file record in the "sys_file" property
     * @return \stdClass|null sys_file record or NULL if the file doesn't exist or isn't available
     */
    protected function sysFileOf( object $ref ): ?\stdClass
    {
        return ( $sysFile = get_object_vars( $ref )['sys_file'] ?? null ) instanceof \stdClass && $this->available( $sysFile ) ? $sysFile : null;
    }


    /**
     * Tests if the file of the sys_file record is in a storage whose files are available by URL.
     *
     * Files of storages with other drivers than "Local" or absolute paths would be fetched from the wrong URL
     * of the fileadmin folder, so they aren't imported.
     */
    protected function available( object $sysFile ): bool
    {
        return !isset( $this->unavailable[(int) ( $sysFile->storage ?? 0 )] );
    }


    /**
     * Returns the source URL or path of the file of the TYPO3 file reference.
     *
     * @param object $ref sys_file_reference record with its sys_file record in the "sys_file" property
     */
    public function source( object $ref ): ?string
    {
        $sysFile = $this->sysFileOf( $ref );
        return $sysFile ? $this->path( (string) ( $sysFile->identifier ?? '' ), $this->storage( $sysFile ) ) : null;
    }


    /**
     * Imports one fileadmin URL found in HTML.
     *
     * @param string $url URL of the file, not HTML encoded
     * @return array{id: string, url: string}|null
     */
    public function html( string $url ): ?array
    {
        if( !( $location = $this->location( $url ) ) ) {
            return null;
        }

        ['identifier' => $identifier, 'decoded' => $decodedIdentifier, 'path' => $path, 'storage' => $storage] = $location;

        // processed files like resized images are replaced by their original files
        if( preg_match( '#/_processed_/#', $decodedIdentifier ) && ( $sysFile = $this->original( $decodedIdentifier ) ) ) {
            return $this->file( $sysFile );
        }

        // files used before don't need their sys_file record
        $id = $this->known ? ( $this->known )( $path ) : '';

        if( $id && ( $newUrl = ( $this->url )( $path ) ) ) {
            return ['id' => $id, 'url' => $newUrl];
        }

        $sysFile = $storage === 0 ? null : $this->sysFile( $identifier, $decodedIdentifier, $storage );

        return $this->result( $this->createFile( $sysFile, $decodedIdentifier, $path ), $path );
    }


    /**
     * Returns the source paths of the files used by the file references and the fileadmin URLs in the HTML texts.
     *
     * URLs in unusual HTML may be missed, they are looked up when they are imported.
     *
     * @param iterable<object> $refs sys_file_reference records with their sys_file record in the "sys_file" property
     * @param iterable<mixed> $texts HTML texts of the content elements
     * @return array<int, string> Unique source URLs or paths of the files
     */
    public function paths( iterable $refs, iterable $texts = [] ): array
    {
        $paths = [];

        foreach( $refs as $ref )
        {
            if( $sysFile = $this->sysFileOf( $ref ) ) {
                $path = $this->path( (string) ( $sysFile->identifier ?? '' ), $this->storage( $sysFile ) );
                $crop = $this->cropArea( $ref, $sysFile, $path );
                $paths[] = $this->remember( Crop::key( $path, $crop ), $sysFile, $crop );
            }
        }

        $identifiers = $uids = $processed = $locations = [];

        foreach( $texts as $text )
        {
            // all URLs are used, also the ones of srcset attributes, which are parsed like by browsers and Links:
            // commas within the URLs are part of them like in "a,b.jpg", trailing commas separate the candidates
            preg_match_all( '#[^"\'\s>,=]*(?:' . $this->bases() . ')/[^"\'\s>]+#i', (string) $text, $matches );

            foreach( $matches[0] as $url )
            {
                $url = rtrim( $url, ',' );

                // the URLs are HTML encoded in the texts
                if( !( $location = $this->location( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) || $location['storage'] === 0 ) {
                    continue;
                }

                if( str_contains( $location['decoded'], '/_processed_/' ) ) {
                    $processed[$location['decoded']] = true;
                    continue;
                }

                $paths[] = $location['path'];
                $locations[$location['path']] ??= $location;
                $identifiers[$location['identifier']] = $identifiers[$location['decoded']] = true;
            }

            // files linked by "t3://file?uid=1" in the HTML
            preg_match_all( '#t3://file\?(?:[^"\'\s>]*?[&;])?uid=(\d+)#i', (string) $text, $matches );

            foreach( $matches[1] as $uid ) {
                $uids[(int) $uid] = true;
            }
        }

        // the records of the URLs and links in the HTML are fetched at once when the first one is needed,
        // the ones of the pages prefetched before but not imported yet are kept
        $this->pending = array_values( array_unique( [...$this->pending, ...array_keys( $identifiers )] ) );
        $this->pendingUids = array_values( array_unique( [...$this->pendingUids, ...array_keys( $uids )] ) );
        $this->pendingProcessed = array_values( array_unique( [...$this->pendingProcessed, ...array_keys( $processed )] ) );

        // the checksums of the files in the HTML are needed for their IDs before they are downloaded, files created before don't need them
        foreach( $locations as $path => $location )
        {
            if( !isset( $this->versions[$path] ) && !( $this->known && ( $this->known )( $path ) ) ) {
                $this->remember( $path, $this->sysFile( $location['identifier'], $location['decoded'], $location['storage'] ) );
            }
        }

        return array_values( array_unique( $paths ) );
    }


    /**
     * Returns the checksum of the file and the crop area which identify the content of the downloaded file besides its URL.
     *
     * Changed files get a new ID, so they are downloaded again. The values are remembered by paths() and
     * before the file is created, files without sys_file record are identified by their URL only.
     *
     * @param string $path Source URL or path of the file including the crop area, see Crop::key()
     * @return array<int, mixed> Checksum and crop area or empty if unknown
     */
    public function version( string $path ): array
    {
        return $this->versions[$path] ?? [];
    }


    /**
     * Remembers the checksum of the sys_file record and the crop area of the file for version() and returns the path.
     *
     * TYPO3 stores the SHA1 checksum of the content, the modification date and the size are used if it's not available.
     *
     * @param string $path Source URL or path of the file including the crop area, see Crop::key()
     * @param object|null $sysFile sys_file record or NULL if there's none
     * @param array{x: float, y: float, width: float, height: float}|null $crop Crop area relative to the image size
     */
    protected function remember( string $path, ?object $sysFile, ?array $crop = null ): string
    {
        $checksum = $sysFile ? ( trim( (string) ( $sysFile->sha1 ?? '' ) ) ?: ( $sysFile->modification_date ?? '' ) . ':' . ( $sysFile->size ?? '' ) ) : '';

        $this->versions[$path] = [$checksum, $crop];
        $this->versions = Database::limit( $this->versions, static::CACHE_SIZE );

        return $path;
    }


    /**
     * Returns the identifiers, the storage and the source path of the URL of a TYPO3 file.
     *
     * Files in "fileadmin/" and the base folders of the other storages are found by their sys_file record,
     * files in the legacy "uploads/" folder have no sys_file record and use the storage 0.
     *
     * @return array{identifier: string, decoded: string, path: string, storage: int|null}|null NULL if it's no URL of a TYPO3 file
     */
    protected function location( string $url ): ?array
    {
        $url = trim( $url );
        $scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );

        // absolute URLs of other hosts are external files even if their path contains "/fileadmin/"
        if( $scheme !== '' && !in_array( $scheme, ['http', 'https'], true ) || !$this->isLocal( $url ) ) {
            return null;
        }

        $urlPath = parse_url( $url, PHP_URL_PATH );

        if( !is_string( $urlPath ) ) {
            return null;
        }

        $storage = null;

        if( preg_match( '#(?:^|/)' . static::FILEADMIN . '/(.+)$#i', $urlPath, $matches ) ) {
            $path = $this->path( $matches[1] );
            // the files of the fileadmin storage are preferred if other storages contain files with the same identifier
            $storage = $this->fileadmin;
        } elseif( $match = $this->folder( $urlPath ) ) {
            [$storage, $matches] = $match;
            $path = $this->path( $matches[1], $storage );
        } elseif( preg_match( '#(?:^|/)uploads/(.+)$#i', $urlPath, $matches ) ) {
            $storage = 0;
            $path = $this->path( 'uploads/' . ltrim( $matches[1], '/' ), 0 );
        } else {
            return null;
        }

        $identifier = '/' . ltrim( $matches[1], '/' );

        if( $this->base === '' && in_array( $scheme, ['http', 'https'], true ) ) {
            $path = preg_replace( '/[?#].*$/', '', $url ) ?: $url;
        }

        return ['identifier' => $identifier, 'decoded' => '/' . ltrim( rawurldecode( $matches[1] ), '/' ), 'path' => $path, 'storage' => $storage];
    }


    /**
     * Returns the storage UID and the path within the storage if the URL path is in the base folder of a storage other than fileadmin.
     *
     * @return array{0: int, 1: array<int, string>}|null Storage UID and matches with the path in the storage as second entry or NULL if not found
     */
    protected function folder( string $urlPath ): ?array
    {
        foreach( $this->folders as $uid => $folder )
        {
            if( $folder !== '' && strtolower( $folder ) !== static::FILEADMIN && preg_match( '#(?:^|/)' . preg_quote( trim( $folder, '/' ), '#' ) . '/(.+)$#i', $urlPath, $matches ) ) {
                return [(int) $uid, $matches];
            }
        }

        return null;
    }


    /**
     * Imports one TYPO3 file reference.
     *
     * @param object $ref sys_file_reference record with its sys_file record in the "sys_file" property
     */
    public function reference( object $ref ): ?string
    {
        if( !( $sysFile = $this->sysFileOf( $ref ) ) ) {
            return null;
        }

        $reference = get_object_vars( $ref );

        // the alternative text and the caption are the description of the file
        $name = trim( (string) ( $reference['title'] ?? '' ) ) ?: (string) $sysFile->name;
        $text = trim( (string) ( $reference['alternative'] ?? '' ) ) ?: trim( strip_tags( (string) ( $reference['description'] ?? '' ) ) );
        $lang = ( $langUid = (int) ( $reference['sys_language_uid'] ?? 0 ) ) > 0 ? ( $this->languages?->get( $langUid )['lang'] ?? '' ) : $this->lang;
        $mime = $this->mime( (string) ( $sysFile->mime_type ?? '' ), $this->extension( $sysFile ) );
        $source = $this->path( (string) $sysFile->identifier, $this->storage( $sysFile ) );
        $crop = $this->cropArea( $ref, $sysFile, $source );
        $path = $this->remember( Crop::key( $source, $crop ), $sysFile, $crop );

        return ( $this->create )( $mime, $name, $path, array_filter( [
            'description' => $text !== '' && $lang !== '' ? [$lang => $text] : null,
            'crop' => $crop,
        ] ) );
    }


    /**
     * Returns the crop area of the file reference if the file is a raster image which is downloaded.
     *
     * Referenced files can't be cropped, the whole image is used.
     *
     * @return array{x: float, y: float, width: float, height: float}|null
     */
    protected function cropArea( object $ref, \stdClass $sysFile, string $path ): ?array
    {
        if( !static::isUrl( $path ) ) {
            return null;
        }

        $mime = $this->mime( (string) ( $sysFile->mime_type ?? '' ), $this->extension( $sysFile ) );
        return str_starts_with( $mime, 'image/' ) && $mime !== 'image/svg+xml' ? Crop::area( $ref ) : null;
    }


    /**
     * Returns the file extension of the sys_file record.
     */
    protected function extension( \stdClass $sysFile ): string
    {
        return trim( (string) ( $sysFile->extension ?? '' ) ) ?: pathinfo( (string) ( $sysFile->identifier ?? '' ), PATHINFO_EXTENSION );
    }


    /**
     * Returns the sys_file record of the identifier or the decoded identifier.
     *
     * The records are cached because the same files are often linked several times.
     */
    protected function sysFile( string $identifier, string $decoded, ?int $storage = null ): ?\stdClass
    {
        // the records of the other URLs found by paths() are fetched together, files created before don't need them
        $count = 0;
        $this->fetchMissing( $this->identifiers, [$identifier, $decoded, ...$this->pending], function( array $chunk ) use ( &$count ) {
            $files = $this->reader->filesByIdentifier( $chunk );

            // the records by "<storage>:<identifier>" are used if the storage of the URL is known
            $fetched = array_replace( array_fill_keys( $chunk, null ), $files->only( $chunk )->all(),
                $files->filter( fn( $file, $key ) => !str_starts_with( (string) $key, '/' ) )->all() );

            // fetched records are moved to the end and all of them are kept, so they aren't evicted before the ones cached earlier
            $this->identifiers = array_diff_key( $this->identifiers, $fetched ) + $fetched;
            $count += count( $fetched );
        } );
        $this->pending = [];

        $candidates = array_filter( [
            $storage !== null ? $this->identifiers[$storage . ':' . $identifier] ?? null : null,
            $storage !== null ? $this->identifiers[$storage . ':' . $decoded] ?? null : null,
            $this->identifiers[$identifier] ?? null,
            $this->identifiers[$decoded] ?? null,
        ], fn( $file ) => $file instanceof \stdClass && ( $storage === null || !isset( $file->storage ) || (int) $file->storage === $storage ) );

        $file = reset( $candidates ) ?: null;
        $this->identifiers = Database::limit( $this->identifiers, static::CACHE_SIZE, $count );

        return $file;
    }


    /**
     * Passes the keys which aren't cached yet in chunks to the closure which fetches and caches their records.
     *
     * @template TKey of int|string
     * @param array<TKey, mixed> $cache Cached records or NULL by key
     * @param array<int, TKey> $keys Keys of the needed records and the pending ones which are fetched together
     * @param \Closure(array<int, TKey>): void $fetch Fetches and caches the records of a chunk of keys, NULL for keys without record
     * @return int Number of keys which have been fetched
     */
    protected function fetchMissing( array $cache, array $keys, \Closure $fetch ): int
    {
        $missing = array_values( array_filter( array_unique( $keys ), fn( $key ) => !array_key_exists( $key, $cache ) ) );

        foreach( array_chunk( $missing, DB::IN_SIZE ) as $chunk ) {
            $fetch( $chunk );
        }

        return count( $missing );
    }


    /**
     * Corrects generic TYPO3 MIME values when the file extension is definitive.
     */
    protected function mime( string $mime, string $extension ): string
    {
        $mime = strtolower( trim( $mime ) );
        $guessed = BaseFiles::mime( 'file.' . $extension );

        if( $mime === '' || $mime === 'application/octet-stream' || ( $mime === 'text/plain' && $guessed === 'image/svg+xml' ) ) {
            return $guessed;
        }

        return $mime;
    }


    /**
     * Resolves a TYPO3 file identifier to a full URL or path.
     *
     * Files of other storages than fileadmin use the base URL of their storage. The identifiers of the legacy
     * storage 0 are relative to the public directory, e.g. "/uploads/pics/a.jpg", so they use its base URL.
     *
     * @param int|null $storage UID of the TYPO3 file storage or NULL for the fileadmin storage
     */
    protected function path( string $identifier, ?int $storage = null ): string
    {
        $identifier = ltrim( $identifier, '/' );
        $base = $storage === 0 ? $this->root() : ( $this->storages[(int) $storage] ?? $this->base );

        return $base ? $base . '/' . $identifier : $identifier;
    }


    /**
     * Returns the base URL of the public directory of TYPO3, which contains the fileadmin folder.
     *
     * Bases without path like "https://t3.org" are the public directory itself.
     *
     * @return string Base URL without trailing slash or empty string if the base URL is empty
     */
    protected function root(): string
    {
        $root = rtrim( $this->base, '/' );

        return preg_match( '#[^/]$#', (string) preg_replace( '#^' . Html::SCHEME . '//[^/]+#i', '', $root ) ) ? dirname( $root ) : $root;
    }


    /**
     * Returns the URL of the YouTube or Vimeo video of the TYPO3 online media file.
     *
     * TYPO3 stores the ID of the video in the ".youtube" or ".vimeo" file.
     *
     * @param object $ref sys_file_reference record with its sys_file record in the "sys_file" property
     */
    public function online( object $ref ): ?string
    {
        if( !( $sysFile = $this->sysFileOf( $ref ) ) || !( $source = $this->source( $ref ) ) ) {
            return null;
        }

        // the same video can be used several times
        if( ( $uid = (int) ( $sysFile->uid ?? 0 ) ) > 0 && array_key_exists( $uid, $this->online ) ) {
            return $this->online[$uid];
        }

        $type = strtolower( $this->extension( $sysFile ) );
        $type = str_contains( (string) ( $sysFile->mime_type ?? '' ), 'vimeo' ) ? 'vimeo' : ( str_contains( (string) ( $sysFile->mime_type ?? '' ), 'youtube' ) ? 'youtube' : $type );
        $identifier = (string) ( $sysFile->identifier ?? '' );

        // identifiers containing ".." could read files outside of the TYPO3 installation
        if( preg_match( '#(?:^|[/\\\\])\.\.(?:[/\\\\]|$)#', $identifier ) ) {
            return null;
        }

        if( static::isUrl( $source ) )
        {
            // the files only contain the video ID, the download uses the same URL checks as the other files
            $resource = BaseFiles::fetch( $source )['resource'];
            $id = (string) fread( $resource, static::ONLINE_SIZE );
            fclose( $resource );
        }
        elseif( is_file( $source ) ) {
            $id = (string) file_get_contents( $source, false, null, 0, static::ONLINE_SIZE );
        } elseif( $this->dir !== '' && is_file( $file = $this->localFile( $identifier, $this->storage( $sysFile ) ) ) ) {
            $id = (string) file_get_contents( $file, false, null, 0, static::ONLINE_SIZE );
        } else {
            return null;
        }

        $url = preg_match( '/^[\w-]+$/D', $id = trim( $id ) ) ? match( $type ) {
            'youtube' => 'https://www.youtube.com/watch?v=' . $id,
            'vimeo' => 'https://vimeo.com/' . $id,
            default => null,
        } : null;

        if( $uid > 0 )
        {
            $this->online[$uid] = $url;
            $this->online = Database::limit( $this->online, static::CACHE_SIZE );
        }

        return $url;
    }


    /**
     * Returns the local path of a file in the directory of its file storage in the TYPO3 installation.
     */
    protected function localFile( string $identifier, ?int $storage = null ): string
    {
        $identifier = ltrim( $identifier, '/' );
        $folder = ( $folder = $this->storageFolder( $storage ) ) !== '' ? $folder . '/' : '';

        foreach( ['/public/' . $folder, '/' . $folder] as $dir )
        {
            if( is_file( $file = $this->dir . $dir . $identifier ) ) {
                return $file;
            }
        }

        return $this->dir . '/' . $folder . $identifier;
    }


    /**
     * Returns the folder of the TYPO3 file storage relative to the public directory.
     *
     * The legacy storage 0 is the public directory itself, unknown storages are expected in "fileadmin".
     *
     * @param int|null $storage UID of the TYPO3 file storage or NULL for the fileadmin storage
     * @return string Folder without leading and trailing slash or empty string for the public directory
     */
    protected function storageFolder( ?int $storage ): string
    {
        return $this->folders[(int) $storage] ?? ( $storage === 0 ? '' : static::FILEADMIN );
    }


    /**
     * Returns the UID of the file storage of the sys_file record.
     *
     * @return int|null Storage UID or NULL for the fileadmin storage if the TYPO3 database has no storages
     */
    protected function storage( object $sysFile ): ?int
    {
        return isset( $sysFile->storage ) ? (int) $sysFile->storage : null;
    }


    /**
     * Returns the path of the file of the TYPO3 file reference relative to the public directory, e.g. "/fileadmin/a.jpg".
     *
     * @param object $ref sys_file_reference record with its sys_file record in the "sys_file" property
     */
    public function publicPath( object $ref ): ?string
    {
        return ( $sysFile = $this->sysFileOf( $ref ) )
            ? '/' . ltrim( $this->storageFolder( $this->storage( $sysFile ) ) . '/' . ltrim( (string) ( $sysFile->identifier ?? '' ), '/' ), '/' )
            : null;
    }


    /**
     * Returns the sys_file record of the original file of a processed file like a resized image.
     */
    protected function original( string $identifier ): ?\stdClass
    {
        // the originals of the other processed files found by paths() are fetched together
        $count = $this->fetchMissing( $this->processed, [$identifier, ...$this->pendingProcessed],
            function( array $chunk ) {
                $this->processed = array_replace( $this->processed, array_fill_keys( $chunk, null ), array_intersect_key( $this->reader->processedFiles( $chunk ), array_flip( $chunk ) ) );
            } );
        $this->pendingProcessed = [];

        $this->processed = Database::limit( $this->processed, static::CACHE_SIZE, $count );

        return ( $uid = $this->processed[$identifier] ?? null ) ? $this->byUid( $uid ) : null;
    }


    /**
     * Returns the sys_file record of the UID, e.g. linked by "t3://file?uid=1".
     *
     * The records are cached because the same files are often linked several times.
     */
    public function byUid( int $uid ): ?\stdClass
    {
        // the records of the other links found by paths() are fetched together
        $count = $this->fetchMissing( $this->uids, [$uid, ...$this->pendingUids],
            function( array $chunk ) {
                $this->uids = array_replace( $this->uids, array_fill_keys( $chunk, null ), array_intersect_key( $this->reader->filesByUid( $chunk )->all(), array_flip( $chunk ) ) );
            } );
        $this->pendingUids = [];

        $this->uids = Database::limit( $this->uids, static::CACHE_SIZE, $count );

        return ( $file = $this->uids[$uid] ?? null ) instanceof \stdClass ? $file : null;
    }


    /**
     * Returns the sys_file record of the storage UID and identifier, e.g. linked by "t3://file?identifier=1:/a.pdf".
     *
     * @param string $identifier Identifier of the file in the storage with leading slash
     */
    public function byIdentifier( int $storage, string $identifier ): ?\stdClass
    {
        // the records are cached by sysFile() together with the ones by "<storage>:<identifier>"
        $this->sysFile( $identifier, $identifier, $storage );

        return ( $file = $this->identifiers[$storage . ':' . $identifier] ?? null ) instanceof \stdClass ? $file : null;
    }
}
