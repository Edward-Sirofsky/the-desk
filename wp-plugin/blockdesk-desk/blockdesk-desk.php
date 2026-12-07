<?php
/**
 * Plugin Name:       BlockDesk Desk
 * Description:       The Desk: live on-chain data and news at /desk/. Data is pushed from the BlockDesk Mac; this plugin stores it and renders the pages.
 * Version:           0.2.7
 * Requires at least: 6.3
 * Requires PHP:      8.0
 * Author:            BlockDesk News
 * License:           GPL-2.0-or-later
 * Text Domain:       blockdesk-desk
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'BDD_VER', '0.2.7' );
define( 'BDD_DIR', __DIR__ );
define( 'BDD_URL', plugin_dir_url( __FILE__ ) );
define( 'BDD_MAX_BYTES', 524288 );

require_once BDD_DIR . '/includes/desk2.php';
require_once BDD_DIR . '/includes/monster.php';

/** Chains. Disabled chains show as "soon" with no link, so no empty pages get indexed. */
function bdd_chains() {
	return array(
		array( 'slug' => 'solana', 'name' => 'Solana', 'enabled' => true ),
		array( 'slug' => 'ethereum', 'name' => 'Ethereum', 'enabled' => false ),
		array( 'slug' => 'base', 'name' => 'Base', 'enabled' => false ),
	);
}

function bdd_chain_enabled( $slug ) {
	foreach ( bdd_chains() as $c ) {
		if ( $c['slug'] === $slug ) { return ! empty( $c['enabled'] ); }
	}
	return false;
}

/* ------------------------------------------------------------------ routes */

function bdd_add_rules() {
	add_rewrite_rule( '^desk/?$', 'index.php?bdd_view=home', 'top' );
	add_rewrite_rule( '^desk/([a-z0-9-]+)/?$', 'index.php?bdd_view=chain&bdd_chain=$matches[1]', 'top' );
}
add_action( 'init', 'bdd_add_rules' );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'bdd_view';
	$vars[] = 'bdd_chain';
	return $vars;
} );

register_activation_hook( __FILE__, function () {
	bdd_add_rules();
	flush_rewrite_rules();
} );
register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );

/** Work out which Desk page (if any) this request is. */
function bdd_current() {
	static $cur = null;
	if ( $cur !== null ) { return $cur; }
	$view = get_query_var( 'bdd_view' );
	if ( ! $view ) { return $cur = false; }
	$chain = $view === 'home' ? 'solana' : sanitize_key( get_query_var( 'bdd_chain' ) );
	if ( ! bdd_chain_enabled( $chain ) ) { return $cur = false; }
	$name = 'Solana';
	foreach ( bdd_chains() as $c ) { if ( $c['slug'] === $chain ) { $name = $c['name']; } }
	$is_home = ( $view === 'home' );
	return $cur = array(
		'view'  => $is_home ? 'home' : 'chain',
		'chain' => $chain,
		'name'  => $name,
		'url'   => home_url( $is_home ? '/desk/' : '/desk/' . $chain . '/' ),
		'h1'    => $is_home ? 'The Desk: crypto news and live on-chain data' : $name . ' today: news, prices and on-chain activity',
		'title' => $is_home ? 'The Desk: crypto news and live on-chain data' : $name . ' today: news, prices and on-chain activity',
		'desc'  => $is_home
			? 'Live crypto market data next to BlockDesk News: Solana prices, top movers, trending on-chain pools with risk flags, and a daily briefing.'
			: 'Live ' . $name . ' data: price, market cap, network TPS, 24h top movers and trending on-chain pools with risk flags, beside the latest BlockDesk News.',
	);
}

/** Unknown chain slugs under /desk/ are real 404s. */
add_action( 'template_redirect', function () {
	if ( get_query_var( 'bdd_view' ) && ! bdd_current() ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return;
	}
	if ( ! bdd_current() ) { return; }
	bdd_render_page();
	exit;
}, 1 );

/* -------------------------------------------------------------------- page */

function bdd_render_page() {
	global $wp_query;
	$cur = bdd_current();
	$wp_query->is_404  = false;
	$wp_query->is_home = false;
	$wp_query->is_page = false;
	status_header( 200 );

	// Short page-cache life so the server HTML is never far behind the data. Purged on every push too.
	do_action( 'litespeed_control_set_ttl', 900 );

	wp_enqueue_style( 'blockdesk-desk', BDD_URL . 'assets/desk2.css', array(), BDD_VER );
	wp_enqueue_script( 'blockdesk-desk', BDD_URL . 'assets/desk2.js', array(), BDD_VER, array( 'strategy' => 'defer', 'in_footer' => true ) );

	$ctx = array(
		'view'       => $cur['view'],
		'chain'      => $cur['chain'],
		'chains'     => bdd_chains(),
		'snapshot'   => bdd_get_snapshot( $cur['chain'] ),
		'posts'      => bdd_wire_posts(),
		'briefing'   => null, // Phase 2
		'past'       => array(),
		'chain_posts' => bdd_chain_posts( $cur['chain'] ),
		'gmt_offset' => (float) get_option( 'gmt_offset', 0 ),
		'now'        => time(),
		'base'       => untrailingslashit( home_url() ),
		'telegram'   => (string) get_option( 'bdd_telegram_url', '' ),
		'desk'       => get_option( 'bdd_default_desk', 'glass' ) === 'walnut' ? 'walnut' : 'glass',
		'h1'         => $cur['h1'],
		'art'        => BDD_URL . 'assets/art/',
	);

	get_header();
	echo '<div id="bdd-main" class="bdd-main">' . bdd2_render_desk( $ctx ) . '</div>'; // escaped inside
	get_footer();
}

/** Latest published posts for the Wire: real WordPress posts with their normal URLs. */
function bdd_wire_posts() {
	$q = new WP_Query( array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => 10,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	) );
	$out = array();
	foreach ( $q->posts as $p ) {
		$cats  = get_the_category( $p->ID );
		$thumb = get_the_post_thumbnail_url( $p, 'medium' );
		$out[] = array(
			'title'    => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			'url'      => get_permalink( $p ),
			'category' => $cats ? html_entity_decode( $cats[0]->name, ENT_QUOTES, 'UTF-8' ) : '',
			'ts'       => (int) get_post_time( 'U', true, $p ),
			'thumb'    => $thumb ? $thumb : '',
		);
	}
	return $out;
}

/** Latest posts tagged with the chain's slug (e.g. "solana"), for the notepad until briefings exist. */
function bdd_chain_posts( $chain ) {
	$q = new WP_Query( array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => 4,
		'tag'                 => sanitize_title( $chain ),
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	) );
	$out = array();
	foreach ( $q->posts as $p ) {
		$out[] = array(
			'title' => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
			'url'   => get_permalink( $p ),
			'ts'    => (int) get_post_time( 'U', true, $p ),
		);
	}
	return $out;
}

/* --------------------------------------------------------------------- SEO */

add_filter( 'pre_get_document_title', function ( $t ) {
	$cur = bdd_current();
	return $cur ? $cur['title'] . ' | ' . get_bloginfo( 'name' ) : $t;
}, 999 );

/** Rank Math would describe these virtual pages as the homepage. Replace its head output with ours. */
add_action( 'wp', function () {
	if ( ! bdd_current() ) { return; }
	remove_all_actions( 'rank_math/head' );
	add_filter( 'wp_robots', function () { return array( 'index' => true, 'follow' => true, 'max-image-preview' => 'large' ); }, 999 );
	remove_action( 'wp_head', 'rel_canonical' );
	add_action( 'wp_head', 'bdd_head_tags', 2 );
} );

function bdd_head_tags() {
	$cur  = bdd_current();
	$site = get_bloginfo( 'name' );
	$snap = bdd_get_snapshot( $cur['chain'] );
	$mod  = $snap && ! empty( $snap['generated_at'] ) ? $snap['generated_at'] : gmdate( 'c' );
	echo "\n<!-- BlockDesk Desk -->\n";
	printf( '<meta name="description" content="%s">' . "\n", esc_attr( $cur['desc'] ) );
	printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $cur['url'] ) );
	printf( '<meta property="og:type" content="website">' . "\n" );
	printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( $site ) );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $cur['title'] ) );
	printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $cur['desc'] ) );
	printf( '<meta property="og:url" content="%s">' . "\n", esc_url( $cur['url'] ) );
	printf( '<meta name="twitter:card" content="summary_large_image">' . "\n" );

	$crumbs = array(
		array( '@type' => 'ListItem', 'position' => 1, 'name' => $site, 'item' => home_url( '/' ) ),
		array( '@type' => 'ListItem', 'position' => 2, 'name' => 'The Desk', 'item' => home_url( '/desk/' ) ),
	);
	if ( $cur['view'] === 'chain' ) {
		$crumbs[] = array( '@type' => 'ListItem', 'position' => 3, 'name' => $cur['name'], 'item' => $cur['url'] );
	}
	$ld = array(
		'@context' => 'https://schema.org',
		'@graph'   => array(
			array(
				'@type'        => 'WebPage',
				'@id'          => $cur['url'] . '#webpage',
				'url'          => $cur['url'],
				'name'         => $cur['title'],
				'description'  => $cur['desc'],
				'dateModified' => $mod,
				'inLanguage'   => get_bloginfo( 'language' ),
				'isPartOf'     => array( '@type' => 'WebSite', 'name' => $site, 'url' => home_url( '/' ) ),
				'publisher'    => array( '@type' => 'NewsMediaOrganization', 'name' => $site, 'url' => home_url( '/' ) ),
				'breadcrumb'   => array( '@id' => $cur['url'] . '#breadcrumb' ),
			),
			array( '@type' => 'BreadcrumbList', '@id' => $cur['url'] . '#breadcrumb', 'itemListElement' => $crumbs ),
		),
	);
	echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n";
}

/* --------------------------------------------------------- snapshot store */

function bdd_get_snapshot( $chain ) {
	$s = get_option( 'bdd_snapshot_' . sanitize_key( $chain ) );
	return is_array( $s ) ? $s : null;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'blockdesk/v1', '/desk/(?P<chain>[a-z0-9-]+)/snapshot', array(
		array(
			'methods'             => 'GET',
			'callback'            => 'bdd_rest_get',
			'permission_callback' => '__return_true',
		),
		array(
			'methods'             => 'POST',
			'callback'            => 'bdd_rest_post',
			'permission_callback' => function () { return current_user_can( 'edit_posts' ); },
		),
	) );
} );

function bdd_nocache_response( $data, $status = 200 ) {
	do_action( 'litespeed_control_set_nocache', 'desk snapshot is live data' );
	$r = new WP_REST_Response( $data, $status );
	$r->header( 'Cache-Control', 'no-store, max-age=0' );
	return $r;
}

function bdd_rest_get( WP_REST_Request $req ) {
	$chain = sanitize_key( $req['chain'] );
	if ( ! bdd_chain_enabled( $chain ) ) {
		return bdd_nocache_response( array( 'code' => 'unknown_chain' ), 404 );
	}
	$s = bdd_get_snapshot( $chain );
	return $s ? bdd_nocache_response( $s ) : bdd_nocache_response( array( 'code' => 'no_data' ), 404 );
}

function bdd_rest_post( WP_REST_Request $req ) {
	$chain = sanitize_key( $req['chain'] );
	if ( ! bdd_chain_enabled( $chain ) ) {
		return bdd_nocache_response( array( 'code' => 'unknown_chain' ), 404 );
	}
	$raw = $req->get_body();
	if ( strlen( $raw ) > BDD_MAX_BYTES ) {
		return bdd_nocache_response( array( 'code' => 'too_large' ), 413 );
	}
	$s   = json_decode( $raw, true );
	$err = bdd_validate_snapshot( $s, $chain );
	if ( $err ) {
		return bdd_nocache_response( array( 'code' => 'invalid', 'message' => $err ), 400 );
	}
	update_option( 'bdd_snapshot_' . $chain, bdd_clean_snapshot( $s ), false );
	do_action( 'litespeed_purge_url', home_url( '/desk/' ) );
	do_action( 'litespeed_purge_url', home_url( '/desk/' . $chain . '/' ) );
	return bdd_nocache_response( array( 'ok' => true, 'chain' => $chain, 'data_as_of' => $s['data_as_of'] ) );
}

/** Structural checks, mirroring config/snapshot.schema.json. Returns an error string or ''. */
function bdd_validate_snapshot( $s, $chain ) {
	if ( ! is_array( $s ) ) { return 'not JSON'; }
	if ( ( $s['schema_version'] ?? null ) !== 1 ) { return 'schema_version'; }
	if ( ( $s['chain'] ?? '' ) !== $chain ) { return 'chain mismatch'; }
	foreach ( array( 'generated_at', 'data_as_of' ) as $k ) {
		if ( ! is_string( $s[ $k ] ?? null ) || ! preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $s[ $k ] ) ) { return $k; }
	}
	if ( ! is_array( $s['stats'] ?? null ) ) { return 'stats'; }
	foreach ( array( 'chart_7d', 'movers' ) as $k ) {
		if ( ! is_array( $s[ $k ] ?? null ) ) { return $k; }
	}
	if ( ! is_array( $s['hot_pools'] ?? null ) || count( $s['hot_pools'] ) > 20 ) { return 'hot_pools'; }
	return '';
}

/** Keep only safe URLs; everything else is escaped at output anyway. */
function bdd_clean_snapshot( array $s ) {
	$img_hosts = array( 'coin-images.coingecko.com', 'assets.coingecko.com' );
	foreach ( array( 'gainers', 'losers' ) as $k ) {
		foreach ( (array) ( $s['movers'][ $k ] ?? array() ) as $i => $m ) {
			$u = $m['image'] ?? null;
			if ( $u && ( wp_parse_url( $u, PHP_URL_SCHEME ) !== 'https' || ! in_array( wp_parse_url( $u, PHP_URL_HOST ), $img_hosts, true ) ) ) {
				$s['movers'][ $k ][ $i ]['image'] = null;
			}
		}
	}
	foreach ( $s['hot_pools'] as $i => $p ) {
		$u = $p['url'] ?? '';
		if ( wp_parse_url( $u, PHP_URL_SCHEME ) !== 'https' || wp_parse_url( $u, PHP_URL_HOST ) !== 'www.geckoterminal.com' ) {
			$s['hot_pools'][ $i ]['url'] = 'https://www.geckoterminal.com/solana/pools';
		}
	}
	foreach ( (array) ( $s['insight']['scorecard']['recent'] ?? array() ) as $i => $r ) {
		if ( ! bdd_url_on( $r['url'] ?? '', 'www.geckoterminal.com' ) ) {
			$s['insight']['scorecard']['recent'][ $i ]['url'] = 'https://www.geckoterminal.com/solana/pools';
		}
	}
	foreach ( (array) ( $s['insight']['searched']['coins'] ?? array() ) as $i => $c ) {
		if ( ! bdd_url_on( $c['url'] ?? '', 'www.coingecko.com' ) ) {
			$s['insight']['searched']['coins'][ $i ]['url'] = 'https://www.coingecko.com/';
		}
	}
	if ( isset( $s['attribution']['url'] ) && wp_parse_url( $s['attribution']['url'], PHP_URL_HOST ) !== 'www.coingecko.com' ) {
		$s['attribution']['url'] = 'https://www.coingecko.com/';
	}
	return $s;
}

function bdd_url_on( $u, $host ) {
	return is_string( $u ) && wp_parse_url( $u, PHP_URL_SCHEME ) === 'https' && wp_parse_url( $u, PHP_URL_HOST ) === $host;
}

/* ------------------------------------------- site-wide: header box and menu item */

/** Tiny public read of the SOL price for the header box. Never cached, so cached pages still show a fresh number. */
add_action( 'rest_api_init', function () {
	register_rest_route( 'blockdesk/v1', '/desk/(?P<chain>[a-z0-9-]+)/pulse', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$chain = sanitize_key( $req['chain'] );
			$s     = bdd_chain_enabled( $chain ) ? bdd_get_snapshot( $chain ) : null;
			if ( ! $s ) { return bdd_nocache_response( array( 'code' => 'no_data' ), 404 ); }
			$asof = bdd_ts( $s['data_as_of'] ?? '' );
			return bdd_nocache_response( array(
				'price'      => $s['stats']['price']['value_usd'] ?? null,
				'change_24h' => $s['stats']['price']['change_24h_pct'] ?? null,
				'data_as_of' => $s['data_as_of'] ?? null,
				'delayed'    => ! empty( $s['delayed'] ) || ( $asof && time() - $asof > 45 * 60 ),
			) );
		},
	) );
} );

add_action( 'wp_enqueue_scripts', function () {
	if ( is_admin() ) { return; }
	wp_enqueue_style( 'blockdesk-deskbox', BDD_URL . 'assets/deskbox.css', array(), BDD_VER );
	wp_enqueue_script( 'blockdesk-deskbox', BDD_URL . 'assets/deskbox.js', array(), BDD_VER, array( 'strategy' => 'defer', 'in_footer' => true ) );
	wp_add_inline_script( 'blockdesk-deskbox', 'window.BDD_BOX=' . wp_json_encode( array(
		'url'   => home_url( '/desk/solana/' ),
		'pulse' => rest_url( 'blockdesk/v1/desk/solana/pulse' ),
		'img'   => BDD_URL . 'assets/art/monster-h15.webp',
		'here'  => (bool) bdd_current(),
		'monster' => home_url( '/the-monster/' ),
	) ) . ';', 'before' );
} );

/** After an update, clear the page cache once so every cached page picks up the header box and menu item. */
add_action( 'init', function () {
	if ( get_option( 'bdd_cache_ver' ) === BDD_VER ) { return; }
	update_option( 'bdd_cache_ver', BDD_VER, false );
	flush_rewrite_rules( false );
	do_action( 'litespeed_purge_all', 'BlockDesk Desk updated' );
} );

add_filter( 'body_class', function ( $c ) {
	if ( bdd_current() ) { $c[] = 'bdd-desk-page'; }
	return $c;
} );
