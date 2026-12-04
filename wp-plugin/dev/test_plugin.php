<?php
/**
 * Offline checks for the plugin's pure logic (no WordPress needed):
 *   php wp-plugin/dev/test_plugin.php
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['bdd_hooks'] = array();
function add_action( $h, $cb = null, $p = 10, $a = 1 ) { $GLOBALS['bdd_hooks'][] = $h; }
function add_filter( $h, $cb = null, $p = 10, $a = 1 ) { $GLOBALS['bdd_hooks'][] = $h; }
function register_activation_hook( $f, $cb ) {}
function register_deactivation_hook( $f, $cb ) {}
function plugin_dir_url( $f ) { return 'https://example.test/wp-content/plugins/blockdesk-desk/'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) { $u = trim( (string) $u ); return preg_match( '#^(https?:)?//|^/#i', $u ) ? htmlspecialchars( $u, ENT_QUOTES, 'UTF-8' ) : ''; }

require dirname( __DIR__ ) . '/blockdesk-desk/blockdesk-desk.php';

$fail = 0;
function check( $name, $ok ) { global $fail; echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { $fail++; } }

$sp   = dirname( __DIR__, 2 ) . '/data/snapshot-solana.json';
$snap = json_decode( file_get_contents( is_file( $sp ) ? $sp : dirname( __DIR__, 2 ) . '/tests/fixtures/snapshot-solana.sample.json' ), true );

check( 'real snapshot validates', bdd_validate_snapshot( $snap, 'solana' ) === '' );
check( 'wrong chain rejected', bdd_validate_snapshot( $snap, 'ethereum' ) !== '' );
$b = $snap; $b['schema_version'] = 2;              check( 'bad schema_version rejected', bdd_validate_snapshot( $b, 'solana' ) !== '' );
$b = $snap; $b['data_as_of'] = '2026-12-04 07:00'; check( 'bad timestamp rejected', bdd_validate_snapshot( $b, 'solana' ) !== '' );
$b = $snap; unset( $b['stats'] );                  check( 'missing stats rejected', bdd_validate_snapshot( $b, 'solana' ) !== '' );
check( 'non-JSON rejected', bdd_validate_snapshot( null, 'solana' ) !== '' );

$b = $snap;
$b['hot_pools'][0]['url']             = 'javascript:alert(1)';
$b['hot_pools'][1]['url']             = 'https://evil.example/pools/x';
$b['movers']['gainers'][0]['image']   = 'http://coin-images.coingecko.com/x.png';
$b['attribution']['url']              = 'https://evil.example/';
$c = bdd_clean_snapshot( $b );
check( 'javascript: pool url replaced', strpos( $c['hot_pools'][0]['url'], 'https://www.geckoterminal.com/' ) === 0 );
check( 'foreign pool url replaced', strpos( $c['hot_pools'][1]['url'], 'https://www.geckoterminal.com/' ) === 0 );
check( 'http image dropped', $c['movers']['gainers'][0]['image'] === null );
check( 'attribution url pinned', $c['attribution']['url'] === 'https://www.coingecko.com/' );
check( 'good pool url kept', $c['hot_pools'][2]['url'] === $snap['hot_pools'][2]['url'] );

// Hostile names render as text.
$b = $snap;
$b['movers']['gainers'][0]['name'] = '<script>alert(1)</script>';
$b['hot_pools'][0]['name']          = '"><img src=x onerror=alert(2)>';
$html = bdd_render_desk( array(
	'view' => 'chain', 'chain' => 'solana', 'chains' => bdd_chains(), 'snapshot' => $b, 'posts' => array(),
	'briefing' => null, 'past' => array(), 'gmt_offset' => 7, 'now' => time(), 'base' => 'https://example.test',
	'telegram' => '', 'desk' => 'glass', 'h1' => 'T',
) );
check( 'no raw <script> from data', strpos( $html, '<script>alert' ) === false );
check( 'no raw onerror attribute', strpos( $html, '<img src=x onerror' ) === false );
check( 'escaped name present', strpos( $html, '&lt;script&gt;alert(1)&lt;/script&gt;' ) !== false );
check( 'numbers in HTML', strpos( $html, bdd_usd( $snap['stats']['price']['value_usd'], false ) ) !== false );

// Formatting
check( 'usd compact B', bdd_usd( 40351121867 ) === '$40.35B' );
check( 'usd sub-dollar', bdd_usd( 0.000245451 ) === '$0.0002455' );
check( 'pct minus sign', bdd_pct( -6.33 ) === "\u{2212}6.33%" );
check( 'pct zero', bdd_pct( 0.001 ) === '0.00%' );
check( 'unknown chain disabled', ! bdd_chain_enabled( 'ethereum' ) && bdd_chain_enabled( 'solana' ) );

echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
