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
if ( $uri === '/pulse' ) {
	$sn = json_decode( (string) @file_get_contents( dirname( __DIR__, 2 ) . '/data/snapshot-solana.json' ), true );
	header( 'Content-Type: application/json' );
	echo json_encode( array( 'price' => $sn['stats']['price']['value_usd'] ?? null, 'change_24h' => $sn['stats']['price']['change_24h_pct'] ?? null, 'delayed' => false ) );
	return true;
}
if ( strpos( $uri, '/assets/' ) === 0 ) {
	$f = realpath( $plugin . $uri );
	if ( $f && strpos( $f, realpath( $plugin . '/assets' ) ) === 0 ) {
		$types = array( 'css' => 'text/css', 'js' => 'application/javascript', 'webp' => 'image/webp', 'svg' => 'image/svg+xml' );
		header( 'Content-Type: ' . ( $types[ pathinfo( $f, PATHINFO_EXTENSION ) ] ?? 'application/octet-stream' ) );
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

function wp_json_encode( $v ) { return json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
require $plugin . '/includes/desk2.php';

$root = dirname( __DIR__, 2 );
$file = is_file( $root . '/data/snapshot-solana.json' ) ? $root . '/data/snapshot-solana.json' : $root . '/tests/fixtures/snapshot-solana.sample.json'; // sample until the first collect
$snap = empty( $_GET['nodata'] ) ? json_decode( (string) @file_get_contents( $file ), true ) : null;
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
	'art'        => '/assets/art/',
);
$wire_off = ! empty( $_GET['wire'] ) && $_GET['wire'] === 'off';
$v        = filemtime( $plugin . '/assets/desk2.css' ) + filemtime( $plugin . '/assets/desk2.js' );
?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Solana today: news, prices and on-chain activity | BlockDesk News</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Libre+Caslon+Display&family=Spectral:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400;1,500&family=JetBrains+Mono:wght@400;500;700&display=swap">
<link rel="stylesheet" href="https://blockdesk.news/wp-content/themes/blockdesk-wire/style.css?ver=1.1.0">
<link rel="stylesheet" href="/assets/desk2.css?v=<?php echo (int) $v; ?>">
<link rel="stylesheet" href="/assets/deskbox.css?v=<?php echo (int) $v; ?>">
</head><body class="bdd-desk-page">
<div class="bd-paper">
  <div class="bd-folio"><span class="bd-date"><?php echo esc_html( gmdate( 'l · F j, Y', $now + 7 * 3600 ) ); ?></span></div>
  <header class="bd-masthead"><div class="bd-almanac left"><div id="bd-almanac-btc" class="bd-box"><div class="lbl">Bitcoin</div><div class="val">as on site</div><div class="delta up">▲</div></div></div><div class="bd-nameplate"><a href="#">Blockdesk News<span class="dot">.</span></a></div><div class="bd-almanac right"><div id="bd-almanac-fng" class="bd-box"><div class="lbl">Fear &amp; Greed</div><div class="val">–</div><div class="delta dn">as on site</div></div></div></header>
  <nav class="bd-nav"><ul class="bd-nav-list"><li><a href="#">Breaking</a></li><li><a href="#">Blockchain</a></li><li><a href="#">Stocks</a></li><li><a href="#">TCG</a></li><li><a href="#">AI</a></li></ul></nav>
  <main>
<?php
echo '<div id="bdd-main" class="bdd-main">' . bdd2_render_desk( $ctx ) . '</div>';
?>
  </main>
<div class="bd-colophon"><div>footer stand-in</div></div><div class="bd-baseline"><span>baseline</span></div>
</div>
<script>window.BDD_BOX={"url":"/","pulse":"/pulse","img":"/assets/art/monster-h15.webp","here":true};</script>
<script src="/assets/desk2.js?v=<?php echo (int) $v; ?>" defer></script>
<script src="/assets/deskbox.js?v=<?php echo (int) $v; ?>" defer></script>
<div class="ccpw-footer-ticker-fixedbar" style="position:fixed;left:0;right:0;bottom:0;height:38px;background:#111;color:#eee;font:12px monospace;padding:10px">price ticker stand-in</div>
</body></html>
