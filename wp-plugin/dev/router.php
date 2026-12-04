<?php
/**
 * Local preview of The Desk without WordPress.
 *   php -S 127.0.0.1:8787 wp-plugin/dev/router.php
 * Stubs the few WordPress functions the scene uses, and imitates the theme header with the
 * live theme stylesheet, so screenshots look like blockdesk.news. Query flags:
 *   ?wire=off   start with the Wire closed      ?evil=1   inject hostile token names (escaping test)
 *   ?nodata=1   render with no snapshot          ?stale=1  pretend data is 2 h old
 */
define( 'ABSPATH', __DIR__ . '/' );
$plugin = dirname( __DIR__ ) . '/blockdesk-desk';
$uri    = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( strpos( $uri, '/assets/' ) === 0 ) {
	$f = realpath( $plugin . $uri );
	if ( $f && strpos( $f, realpath( $plugin . '/assets' ) ) === 0 ) {
		header( 'Content-Type: ' . ( substr( $f, -3 ) === 'css' ? 'text/css' : 'application/javascript' ) );
		readfile( $f );
		return true;
	}
	http_response_code( 404 );
	return true;
}

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) {
	$u = trim( (string) $u );
	if ( $u === '' || ! preg_match( '#^(https?:)?//|^/#i', $u ) ) { return ''; }
	return htmlspecialchars( $u, ENT_QUOTES, 'UTF-8' );
}

require $plugin . '/includes/scene.php';

$root = dirname( __DIR__, 2 );
$snap = empty( $_GET['nodata'] ) ? json_decode( (string) @file_get_contents( is_file( $root . '/data/snapshot-solana.json' ) ? $root . '/data/snapshot-solana.json' : $root . '/tests/fixtures/snapshot-solana.sample.json' ), true ) : null;
$now  = time();
if ( $snap && ! empty( $_GET['stale'] ) ) { $snap['data_as_of'] = gmdate( 'Y-m-d\TH:i:s\Z', $now - 7200 ); $snap['delayed'] = true; }
if ( $snap && ! empty( $_GET['evil'] ) ) {
	$snap['movers']['gainers'][0]['name']   = '<script>alert("x")</script>';
	$snap['movers']['gainers'][0]['symbol'] = '"><img src=x onerror=alert(1)>';
	$snap['hot_pools'][0]['name']            = '</th><script>alert(2)</script>';
	$snap['hot_pools'][0]['url']             = 'javascript:alert(3)';
}
$posts = json_decode( (string) @file_get_contents( __DIR__ . '/posts.json' ), true ) ?: array();
$chain_posts = json_decode( (string) @file_get_contents( __DIR__ . '/chain_posts.json' ), true ) ?: array();

$ctx = array(
	'view'       => 'chain',
	'chain'      => 'solana',
	'chains'     => array(
		array( 'slug' => 'solana', 'name' => 'Solana', 'enabled' => true ),
		array( 'slug' => 'ethereum', 'name' => 'Ethereum', 'enabled' => false ),
		array( 'slug' => 'base', 'name' => 'Base', 'enabled' => false ),
	),
	'snapshot'   => $snap,
	'posts'      => $posts,
	'briefing'   => null,
	'past'       => array(),
	'chain_posts' => $chain_posts,
	'gmt_offset' => 7,
	'now'        => $now,
	'base'       => 'https://blockdesk.news',
	'telegram'   => '',
	'h1'         => 'Solana today: news, prices and on-chain activity',
	'desk'       => isset( $_GET['desk'] ) && in_array( $_GET['desk'], array( 'glass', 'walnut' ), true ) ? $_GET['desk'] : 'glass',
);
$wire_off = ! empty( $_GET['wire'] ) && $_GET['wire'] === 'off';
$v        = filemtime( $plugin . '/assets/desk.css' );
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Solana today: news, prices and on-chain activity | BlockDesk News</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Libre+Caslon+Display&family=Spectral:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400;1,500&family=JetBrains+Mono:wght@400;500;700&display=swap">
<link rel="stylesheet" href="https://blockdesk.news/wp-content/themes/blockdesk-wire/style.css?ver=1.1.0">
<link rel="stylesheet" href="/assets/desk.css?v=<?php echo (int) $v; ?>">
</head><body>
<?php echo bdd_svg_defs(); ?>
<div class="bd-paper">
  <div class="bd-folio"><span class="bd-date"><?php echo esc_html( gmdate( 'l · F j, Y', $now + 7 * 3600 ) ); ?></span></div>
  <header class="bd-masthead"><div class="bd-almanac"></div><div class="bd-nameplate"><a href="#">Blockdesk News<span class="dot">.</span></a></div><div class="bd-almanac right"></div></header>
  <nav class="bd-nav"><ul><li><a href="#">Breaking</a></li><li><a href="#">Blockchain</a></li><li><a href="#">Stocks</a></li><li><a href="#">TCG</a></li><li><a href="#">AI</a></li><li class="current-menu-item"><a href="#">The Desk</a></li></ul></nav>
  <main>
<?php
$html = bdd_render_desk( $ctx );
if ( $wire_off ) { $html = str_replace( 'id="bdd-wire-off" class="bdd-toggle"', 'id="bdd-wire-off" class="bdd-toggle" checked', $html ); }
echo $html;
?>
  </main>
</div>
<script src="/assets/desk.js?v=<?php echo (int) $v; ?>" defer></script>
</body></html>
