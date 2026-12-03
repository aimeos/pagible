<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Import\Drupal;

use Aimeos\Cms\Access as CmsAccess;
use Aimeos\Cms\Import\Database;
use Aimeos\Cms\Permission;


/**
 * Returns the access values of the pages from the view grants of Drupal's node access modules.
 */
class Access
{
    /** @var array<int, array<int, \stdClass>>|false|null View grants of the node access modules by node ID of the current window, FALSE if none is used */
    protected array|false|null $grants = null;
    /** @var array<int, true> IDs of the nodes whose grants and term roles are fetched together */
    protected array $window = [];
    /** @var array<int, string>|null Pagible access values of the Drupal admin roles */
    protected ?array $admins = null;
    /** @var array<string, array<int, string>>|null Drupal role IDs by grant realm and grant ID */
    protected ?array $realms = null;
    /** @var array<int, array<string, array<int, array<int, string>>>>|null Role IDs of the Permissions by Term module by node ID, language code and term */
    protected ?array $termRoleMap = null;
    /** @var array<int, array{0: array<int, \stdClass>, 1: array<string, array<int, array<int, string>>>}> Grants and term roles of the linked nodes outside the window by node ID */
    protected array $linked = [];


    /**
     * Initializes the object.
     *
     * @param Reader $reader Reader for the Drupal database
     * @param Schema $schema Configuration of the Drupal database
     * @param CmsAccess $access Access values known in Pagible
     * @param array<string, string> $roles Pagible access values by Drupal role ID
     * @param \Closure(int): array<int, int> $nids Returns the IDs of the node and the next imported nodes whose grants are fetched at once
     * @param \Closure(object{nid: int, title: string, langcode?: string}): mixed $restrict Called for restricted nodes before their access values are checked
     * @param \Closure(string): void $warn Shows a warning
     * @param \Closure(string, string): void $warnOnce Shows the warning of the key only once
     */
    public function __construct(
        protected Reader $reader,
        protected Schema $schema,
        protected CmsAccess $access,
        protected array $roles,
        protected \Closure $nids,
        protected \Closure $restrict,
        protected \Closure $warn,
        protected \Closure $warnOnce
    ) {
    }


    /**
     * Returns the access values of the node from the view grants of Drupal's node access modules.
     *
     * Supports the role grants of the Content Access and Nodeaccess modules and the role permissions
     * of the taxonomy terms of the Permissions by Term module. Grants for the anonymous
     * role make the page public and grants for the authenticated role allow all logged in users. The
     * other roles are imported as access values together with the admin roles because users with
     * the "bypass node access" permission can see all nodes in Drupal. Grants for single users and
     * of other modules can't be imported, so only the roles of the other grants can see the page.
     * Restricted nodes aren't imported if frontend access restrictions aren't set up in Pagible or
     * their roles don't exist there. Admin roles which don't exist in Pagible are skipped.
     *
     * @param object{nid: int, title: string, langcode?: string} $node
     * @return array<int, string>|false|null Access values, NULL for public pages or FALSE if no node access module is used
     */
    public function node( object $node ): array|false|null
    {
        if( ( $grants = $this->fetch( (int) $node->nid ) ) === false ) {
            return false;
        }

        if( ( $values = $this->granted( $node, $grants[$node->nid] ?? [] ) ) === null ) {
            return null;
        }

        // pages of restricted nodes which fail to import are disabled
        ( $this->restrict )( $node );

        // restricted nodes must not become public pages
        if( !Permission::has( 'access:view' ) ) {
            throw new \RuntimeException( 'Access is restricted in Drupal but frontend access restrictions aren\'t set up in Pagible, see Access::using()' );
        }

        if( in_array( 'authenticated', $values, true ) ) {
            return [];
        }

        $values = array_values( array_unique( $this->mapRoles( $values ) ) );

        if( $unknown = array_diff( $values, $this->access->known( $values ) ) ) {
            throw new \RuntimeException( 'Unknown access values "' . implode( '", "', $unknown ) . '", add them in Pagible or use --role=<drupalrole>:<value>' );
        }

        // admin roles which don't exist in Pagible are skipped
        $admins = $this->admins ??= $this->access->known( $this->mapRoles( $this->adminRoles() ) );

        if( !$values && !$admins ) {
            throw new \RuntimeException( "Access is only granted to single users in Drupal and the admin roles don't exist in Pagible" );
        }

        if( !$values ) {
            ( $this->warn )( "  Restricted [{$node->nid}] {$node->title} to admin roles, its node access grants aren't for roles" );
        }

        return array_values( array_unique( [...$values, ...$admins] ) );
    }


    /**
     * Tests if the view grants of the translation allow fewer Drupal roles than the grants of the node in its own language.
     *
     * The access values of a page apply to all its variants, so translations which are restricted further
     * mustn't be published. The grants of the current window are used, see node().
     *
     * @param object{nid: int, langcode?: string} $node Node in its own language
     * @param string $langcode Drupal language code of the translation
     * @return bool TRUE if the translation is restricted further than the node, FALSE if not or no node access module is used
     */
    public function stricter( object $node, string $langcode ): bool
    {
        if( ( $grants = $this->fetch( (int) $node->nid ) ) === false ) {
            return false;
        }

        $rows = $grants[$node->nid] ?? [];
        $roles = $this->granted( (object) ['nid' => $node->nid, 'langcode' => $langcode], $rows );

        if( $roles === null || in_array( 'authenticated', $roles, true ) ) {
            return false;
        }

        return ( $default = $this->granted( $node, $rows ) ) === null || array_diff( $default, $roles ) !== [];
    }


    /**
     * Tests if the view grants of Drupal's node access modules restrict the access to the node for anonymous users.
     *
     * Used for nodes which are embedded or linked by other pages because their titles and summaries
     * must not be shown on pages anonymous users can see. The grants of the nodes outside the current
     * window are fetched together with the ones of the other nodes returned by the closure.
     *
     * @param int $nid Node ID
     * @param string $langcode Drupal language code of the linking content
     * @param (\Closure(): array<int, int|string>)|null $nids Returns the IDs of the nodes whose grants are fetched together
     * @return bool TRUE if anonymous users can't view the node, FALSE if they can or no node access module is used
     */
    public function restricted( int $nid, string $langcode, ?\Closure $nids = null ): bool
    {
        $node = (object) ['nid' => $nid, 'langcode' => $langcode];

        if( is_array( $this->grants ) && isset( $this->window[$nid] ) ) {
            return $this->granted( $node, $this->grants[$nid] ?? [] ) !== null;
        }

        if( $this->grants === false || !isset( $this->linked[$nid] ) && !$this->link( [$nid, ...( $nids ? $nids() : [] )] ) ) {
            return false;
        }

        [$rows, $terms] = $this->linked[$nid];
        return $this->granted( $node, $rows, $terms ) !== null;
    }


    /**
     * Fetches the grants and term roles of the linked nodes which aren't known yet at once.
     *
     * @param array<int, int|string> $nids Node IDs
     * @return bool FALSE if no node access module is used, TRUE if it is
     */
    protected function link( array $nids ): bool
    {
        $nids = array_values( array_unique( array_filter( array_map( 'intval', $nids ),
            fn( $nid ) => $nid > 0 && !isset( $this->linked[$nid] ) && !isset( $this->window[$nid] ) ) ) );

        if( ( $grants = $this->reader->grants( $nids ) ) === false ) {
            $this->grants = false;
            return false;
        }

        // the term roles are only required for the grants of the Permissions by Term module
        $terms = array_filter( array_merge( [], ...array_values( $grants ) ), fn( $row ) => str_starts_with( (string) $row->realm, 'permissions_by_term' ) )
            ? $this->reader->termRoles( $nids ) : [];

        foreach( $nids as $nid ) {
            $this->linked[$nid] = [$grants[$nid] ?? [], $terms[$nid] ?? []];
        }

        $this->linked = Database::limit( $this->linked, Data::MAX_CACHED, count( $nids ) );
        return true;
    }


    /**
     * Returns the Pagible access values of the Drupal roles, the role IDs for roles without --role option.
     *
     * @template T of array-key
     * @param array<T, string> $roles Drupal role IDs
     * @return array<T, string> Access values
     */
    private function mapRoles( array $roles ): array
    {
        return array_map( fn( $role ) => $this->roles[$role] ?? $role, $roles );
    }


    /**
     * Returns the grants of the nodes of the window containing the node.
     *
     * The grants and term roles of the node and the next imported nodes are fetched together if the
     * node isn't in the current window, so not all grants are kept in memory.
     *
     * @return array<int, array<int, \stdClass>>|false Grants by node ID or FALSE if no node access module is used
     */
    protected function fetch( int $nid ): array|false
    {
        if( $this->grants === false || $this->grants !== null && isset( $this->window[$nid] ) ) {
            return $this->grants;
        }

        $nids = array_values( array_unique( [$nid, ...( $this->nids )( $nid )] ) );
        $this->window = array_fill_keys( $nids, true );
        $this->termRoleMap = null;

        return $this->grants = $this->reader->grants( $nids );
    }


    /**
     * Returns the Drupal roles which are granted access to the node.
     *
     * The grants of the language are used or the fallback grants of the default translation if
     * there are none for the language, like Drupal shows the default translation then. Without
     * both, the node is restricted to the admin roles because Drupal denies the access.
     *
     * @param object{nid: int, langcode?: string} $node
     * @param array<int, \stdClass> $rows Node access grants of the node
     * @param array<string, array<int, array<int, string>>>|null $terms Term roles of the node by language code and term or NULL for the ones of the current window
     * @return array<int, string>|null Drupal role names or NULL if everyone has access
     */
    protected function granted( object $node, array $rows, ?array $terms = null ): ?array
    {
        $langcode = (string) ( $node->langcode ?? '' );

        // translations without own grants are shown in the default language whose grants are the fallback ones,
        // without them the grants of other translations don't apply and only the admin roles can view the node
        if( !( $matches = array_filter( $rows, fn( $row ) => (string) $row->langcode === $langcode ) )
            && ( $matches = array_filter( $rows, fn( $row ) => !empty( $row->fallback ) ) )
        ) {
            $node = (object) ['nid' => $node->nid, 'langcode' => (string) reset( $matches )->langcode];
        }

        $rows = $matches;
        $realms = $this->realms ??= $this->grantRoles();
        $byTerms = false;
        $roles = [];

        foreach( $rows as $row )
        {
            $realm = (string) $row->realm;

            if( $realm === 'all' ) {
                return null;
            }

            if( str_starts_with( $realm, 'permissions_by_term' ) ) {
                $byTerms = true;
            } elseif( isset( $realms[$realm][(int) $row->gid] ) ) {
                $roles[] = $realms[$realm][(int) $row->gid];
            } elseif( !preg_match( '/_(author|uid)$/', $realm ) ) {
                ( $this->warnOnce )( "realm:{$realm}", "  Skipped node access grants of the \"{$realm}\" realm, not supported" );
            }
        }

        $roles = [...$roles, ...( $byTerms ? $this->termRoles( $node, $terms ) : [] )];

        return in_array( 'anonymous', $roles, true ) ? null : $roles;
    }


    /**
     * Returns the Drupal roles allowed to view the node by the taxonomy terms of the Permissions by Term module.
     *
     * Terms without role permissions don't restrict the access. If the "require_all_terms_granted"
     * setting is enabled, only roles allowed to view all restricted terms are returned.
     *
     * @param object{nid: int, langcode?: string} $node
     * @param array<string, array<int, array<int, string>>>|null $map Term roles of the node by language code and term or NULL for the ones of the current window
     * @return array<int, string> Drupal role IDs
     */
    protected function termRoles( object $node, ?array $map = null ): array
    {
        if( $map === null )
        {
            // the roles of the nodes of the current window are fetched at once to avoid one query per node
            $this->termRoleMap ??= $this->reader->termRoles( array_keys( $this->window ) );
            $map = $this->termRoleMap[(int) $node->nid] ?? [];
        }

        $roles = $map[(string) ( $node->langcode ?? '' )] ?? $map[''] ?? [];

        if( count( $roles ) > 1 && !empty( $this->schema->config( 'permissions_by_term.settings' )['require_all_terms_granted'] ) ) {
            return array_values( array_intersect( ...$roles ) );
        }

        return array_values( array_unique( array_merge( ...$roles ) ) );
    }


    /**
     * Returns the Drupal role IDs by grant realm and grant ID of the supported node access modules.
     *
     * @return array<string, array<int, string>>
     */
    protected function grantRoles(): array
    {
        $gids = fn( mixed $map ) => array_flip( array_map( 'intval', array_filter( (array) $map, 'is_numeric' ) ) );
        return [
            'content_access_rid' => $gids( $this->reader->contentAccessGids() ),
            'nodeaccess_rid' => $gids( $this->schema->config( 'nodeaccess.settings' )['role_map'] ?? [] ),
        ];
    }


    /**
     * Returns the IDs of the Drupal roles whose users can see all nodes.
     *
     * @return array<int, string>
     */
    protected function adminRoles(): array
    {
        $roles = [];

        foreach( $this->schema->configs() as $name => $config )
        {
            if( str_starts_with( $name, 'user.role.' ) && ( !empty( $config['is_admin'] )
                || in_array( 'bypass node access', (array) ( $config['permissions'] ?? [] ), true ) )
            ) {
                $roles[] = (string) ( $config['id'] ?? substr( $name, 10 ) );
            }
        }

        return $roles;
    }
}
