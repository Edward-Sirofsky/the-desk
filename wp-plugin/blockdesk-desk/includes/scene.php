<?php
/**
 * The Desk scene: a full-width room with two landscape monitors on a standing desk.
 * Left monitor: the Wire (news, can be switched off). Right monitor: the market terminal.
 *
 * bdd_render_desk( $ctx ) returns HTML. Every value from the snapshot or from posts is
 * untrusted and is escaped here, at output.
 *
 * Two layouts from one markup:
 *  - Stage (desktop, landscape, JS on): a 1600x860 drawing scaled to fit the window, no scrolling.
 *  - Panels (phones, portrait tablets, no JS): the same content as plain stacked panels.
 *
 * $ctx = [
 *   'view'        => 'home' | 'chain',
 *   'chain'       => 'solana',
 *   'chains'      => [ ['slug','name','enabled'], ... ],
 *   'snapshot'    => array|null   (decoded snapshot JSON),
 *   'posts'       => [ ['title','url','category','ts','thumb'], ... ],
 *   'briefing'    => null | ['title','url','excerpt','ts','thumb','watch' => [..]],
 *   'past'        => [ ['title','url','ts'], ... ],
 *   'gmt_offset'  => 7,
 *   'now'         => unix seconds,
 *   'base'        => site base url without trailing slash,
 *   'telegram'    => '' | url,
 *   'desk'        => 'glass' | 'walnut',
 *   'h1'          => string,
 * ]
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/format.php';

function bdd_render_desk( array $ctx ) {
	$s      = isset( $ctx['snapshot'] ) && is_array( $ctx['snapshot'] ) ? $ctx['snapshot'] : null;
	$chain  = $ctx['chain'];
	$gmt    = isset( $ctx['gmt_offset'] ) ? $ctx['gmt_offset'] : 0;
	$now    = isset( $ctx['now'] ) ? (int) $ctx['now'] : time();
	$tz     = bdd_tz_label( $gmt );
	$asof   = $s ? bdd_ts( isset( $s['data_as_of'] ) ? $s['data_as_of'] : '' ) : 0;
	$stale  = ! $s || ! empty( $s['delayed'] ) || ( $asof && $now - $asof > 45 * 60 );
	$chname = $s && ! empty( $s['chain_name'] ) ? $s['chain_name'] : ucfirst( $chain );
	$desk   = isset( $ctx['desk'] ) && $ctx['desk'] === 'walnut' ? 'walnut' : 'glass';
	$status = '<span class="bdd-pip" aria-hidden="true"></span><span class="bdd-status-word">' . ( $stale ? 'Data delayed' : 'Live' ) . '</span>'
		. '<span class="bdd-status-time">updated <time data-ago datetime="' . esc_attr( $asof ? gmdate( 'c', $asof ) : '' ) . '">' . esc_html( bdd_local_time( $asof, $gmt ) . ' ' . $tz ) . '</time></span>';

	ob_start();
	?>
<div class="bdd" data-desk="<?php echo esc_attr( $desk ); ?>" data-chain="<?php echo esc_attr( $chain ); ?>" data-endpoint="<?php echo esc_url( $ctx['base'] . '/wp-json/blockdesk/v1/desk/' . rawurlencode( $chain ) . '/snapshot' ); ?>">
	<header class="bdd-head">
		<p class="bdd-kicker"><span>The Desk</span><span class="bdd-sep">/</span><span><?php echo esc_html( $chname ); ?></span></p>
		<h1 class="bdd-h1"><?php echo esc_html( $ctx['h1'] ); ?></h1>
		<div class="bdd-headrow">
			<nav class="bdd-chains" aria-label="Chains">
				<?php foreach ( $ctx['chains'] as $c ) :
					$active = ( $c['slug'] === $chain );
					if ( ! empty( $c['enabled'] ) ) : ?>
					<a class="bdd-chain<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $ctx['base'] . '/desk/' . $c['slug'] . '/' ); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $c['name'] ); ?></a>
					<?php else : ?>
					<span class="bdd-chain is-soon"><?php echo esc_html( $c['name'] ); ?> <small>soon</small></span>
					<?php endif;
				endforeach; ?>
			</nav>
			<p class="bdd-status<?php echo $stale ? ' is-stale' : ''; ?>" role="status"><?php echo $status; // escaped above ?></p>
		</div>
	</header>

	<input type="checkbox" id="bdd-wire-off" class="bdd-toggle" aria-label="Hide the news screen">
	<div class="bdd-stage">
	<div class="bdd-canvas bdd-canvas--hud">
		<div class="bdd-hud">
			<p class="bdd-hud-id"><a class="bdd-backbtn" href="<?php echo esc_url( $ctx['base'] . '/' ); ?>" aria-label="Back to BlockDesk News"><svg class="bdd-back-ico" viewBox="0 0 16 12" aria-hidden="true"><path d="M15 6H2M6.5 1.5L2 6l4.5 4.5"/></svg><span class="bdd-hud-brand">BlockDesk News</span></a><span class="bdd-hud-desk">The Desk / <?php echo esc_html( $chname ); ?></span></p>
			<p class="bdd-status bdd-status--hud<?php echo $stale ? ' is-stale' : ''; ?>" aria-hidden="true"><?php echo $status; // escaped above ?></p>
			<div class="bdd-hud-ctl">
				<div class="bdd-finish" role="radiogroup" aria-label="Desk finish" hidden>
					<span class="bdd-finish-l">Desk finish</span>
					<button type="button" role="radio" data-finish="glass" aria-checked="<?php echo $desk === 'glass' ? 'true' : 'false'; ?>"><i class="bdd-sw bdd-sw--glass" aria-hidden="true"></i>Glass</button>
					<button type="button" role="radio" data-finish="walnut" aria-checked="<?php echo $desk === 'walnut' ? 'true' : 'false'; ?>"><i class="bdd-sw bdd-sw--walnut" aria-hidden="true"></i>Walnut</button>
				</div>
				<label for="bdd-wire-off" class="bdd-newsbtn">
					<svg viewBox="0 0 20 14" aria-hidden="true"><rect x="1" y="1" width="18" height="12" rx="1.5"/><path d="M4 5h7M4 8h12M4 10.5h9"/></svg>
					<span class="when-open">Hide news</span><span class="when-closed">Show news</span>
				</label>
			</div>
		</div>

	</div>
	<div class="bdd-canvas bdd-canvas--room">

		<div class="bdd-wall" aria-hidden="true">
			<div class="bdd-bias bdd-bias--l"></div><div class="bdd-bias bdd-bias--r"></div>
			<div class="bdd-neon"><span>D</span><span>E</span><span>S</span><span>K</span></div>
		</div>

		<?php echo bdd_cables(); ?>
		<?php echo bdd_desk_body(); ?>

		<?php echo bdd_render_wire( $ctx ); // escaped inside ?>

		<section class="bdd-mon bdd-mon--term" aria-label="<?php echo esc_attr( $chname . ' market terminal' ); ?>">
			<div class="bdd-frame">
				<div class="bdd-screen bdd-term">
					<div class="bdd-chrome bdd-chrome--term" aria-hidden="true"><span class="bdd-tab is-on">desk://<?php echo esc_html( $chain ); ?></span><span class="bdd-tab">eth &middot; soon</span><span class="bdd-tab">base &middot; soon</span></div>
					<?php echo bdd_render_terminal( $s, $ctx, $stale ); ?>
				</div>
				<?php echo bdd_chin(); ?>
			</div>
			<?php echo bdd_stand(); ?>
		</section>

		<?php echo bdd_notes( $ctx ); ?>
		<?php echo bdd_render_props( $s, $ctx ); ?>
	</div>
	</div>
	<script>(function(){var r=document.currentScript.parentNode,w=document.documentElement.clientWidth,h=innerHeight;if(w<900||w/h<1.15)return;r.classList.add('is-stage');document.documentElement.classList.add('bdd-lock');r.style.setProperty('--s',Math.min(w/1600,h/860));r.style.setProperty('--ci',Math.max(0,(w-r.getBoundingClientRect().width)/2+26)+'px');try{if(!sessionStorage.getItem('bdd-intro')&&!matchMedia('(prefers-reduced-motion: reduce)').matches)r.classList.add('is-intro')}catch(e){}})();</script>
</div>
	<?php
	return ob_get_clean();
}

/* ------------------------------------------------------------------ the Wire */

function bdd_render_wire( array $ctx ) {
	$now = isset( $ctx['now'] ) ? (int) $ctx['now'] : time();
	$b   = isset( $ctx['briefing'] ) ? $ctx['briefing'] : null;
	ob_start();
	?>
<section class="bdd-mon bdd-mon--wire" aria-label="The Wire: latest from BlockDesk News">
	<div class="bdd-frame">
	<div class="bdd-screen bdd-wire">
		<div class="bdd-chrome" aria-hidden="true"><i></i><i></i><i></i><span class="bdd-url">blockdesk.news</span></div>
		<div class="bdd-bar">
			<span class="bdd-label">The Wire</span>
			<span class="bdd-label bdd-muted"><?php echo esc_html( gmdate( 'D j M', $now + (int) round( (float) $ctx['gmt_offset'] * 3600 ) ) ); ?></span>
		</div>
		<div class="bdd-wire-cols">
			<article class="bdd-brief bdd-p-brief">
				<p class="bdd-label bdd-red">Today&rsquo;s Solana briefing</p>
				<?php if ( $b ) : ?>
					<?php if ( ! empty( $b['thumb'] ) ) : ?><img class="bdd-brief-img" src="<?php echo esc_url( $b['thumb'] ); ?>" alt="" width="640" height="336" loading="eager" decoding="async"><?php endif; ?>
					<h2 class="bdd-brief-h"><a href="<?php echo esc_url( $b['url'] ); ?>"><?php echo esc_html( $b['title'] ); ?></a></h2>
					<p class="bdd-brief-x"><?php echo esc_html( $b['excerpt'] ); ?></p>
					<a class="bdd-more" href="<?php echo esc_url( $b['url'] ); ?>">Read the briefing <span aria-hidden="true">&rarr;</span></a>
				<?php else : ?>
					<h2 class="bdd-brief-h is-empty">The first daily briefing lands here soon.</h2>
					<p class="bdd-brief-x">Every morning: what moved on Solana, why it moved, and what to watch next. Sourced and linked, never invented.</p>
					<a class="bdd-more" href="<?php echo esc_url( $ctx['base'] . '/' ); ?>">Front page <span aria-hidden="true">&rarr;</span></a>
				<?php endif; ?>
			</article>

			<div class="bdd-feed bdd-p-feed">
				<p class="bdd-label">Latest from BlockDesk</p>
				<ol class="bdd-feed-list">
				<?php foreach ( array_slice( $ctx['posts'], 0, 10 ) as $p ) : ?>
					<li class="bdd-item">
						<?php if ( ! empty( $p['thumb'] ) ) : ?>
							<img class="bdd-item-img" src="<?php echo esc_url( $p['thumb'] ); ?>" alt="" width="96" height="64" loading="lazy" decoding="async">
						<?php endif; ?>
						<div class="bdd-item-body">
							<p class="bdd-item-meta"><span class="bdd-red"><?php echo esc_html( $p['category'] ); ?></span> <time data-ago datetime="<?php echo esc_attr( gmdate( 'c', (int) $p['ts'] ) ); ?>"><?php echo esc_html( bdd_ago( (int) $p['ts'], $now ) ); ?></time></p>
							<h3 class="bdd-item-h"><a href="<?php echo esc_url( $p['url'] ); ?>"><?php echo esc_html( $p['title'] ); ?></a></h3>
						</div>
					</li>
				<?php endforeach; ?>
				</ol>
			</div>
		</div>
		<div class="bdd-reader" hidden>
			<div class="bdd-reader-bar">
				<button type="button" class="bdd-reader-back"><svg viewBox="0 0 16 12" aria-hidden="true"><path d="M15 6H2M6.5 1.5L2 6l4.5 4.5"/></svg>Back to news</button>
				<a class="bdd-reader-full" href="#">Full screen<svg viewBox="0 0 12 12" aria-hidden="true"><path d="M7 1h4v4M11 1L6.5 5.5M5 11H1V7M1 11l4.5-4.5"/></svg></a>
			</div>
			<article class="bdd-reader-body" tabindex="-1"></article>
		</div>
		<label for="bdd-wire-off" class="bdd-off" aria-hidden="true"><span class="bdd-off-mark">BlockDesk</span><span class="bdd-off-x">Screen off &middot; click to show news</span></label>
	</div>
	<?php echo bdd_chin(); ?>
	</div>
	<?php echo bdd_stand(); ?>
</section>
	<?php
	return ob_get_clean();
}

/* ------------------------------------------------------------- the Terminal */

function bdd_render_terminal( $s, array $ctx, $stale ) {
	if ( ! $s ) {
		return '<div class="bdd-t-body"><div class="bdd-t-empty"><p class="bdd-tlabel">No data yet</p><p>The first market snapshot has not arrived. Numbers appear here as soon as it does.</p></div></div>';
	}
	$st    = isset( $s['stats'] ) ? $s['stats'] : array();
	$price = isset( $st['price'] ) ? $st['price'] : array();
	$sym   = strtoupper( isset( $s['chain'] ) && $s['chain'] === 'solana' ? 'SOL' : (string) $s['chain'] );
	$attr_url  = isset( $s['attribution']['url'] ) ? $s['attribution']['url'] : 'https://www.coingecko.com/';
	$attr_text = isset( $s['attribution']['text'] ) ? $s['attribution']['text'] : 'Powered by CoinGecko';
	ob_start();
	?>
<div class="bdd-t-body">
<div class="bdd-t-top">
	<span class="bdd-tlabel"><?php echo esc_html( $sym ); ?> / USD</span>
	<span class="bdd-t-px tnum" data-k="price"><?php echo esc_html( bdd_usd( isset( $price['value_usd'] ) ? $price['value_usd'] : null, false ) ); ?></span>
	<span class="bdd-chg tnum <?php echo esc_attr( bdd_dir( isset( $price['change_24h_pct'] ) ? $price['change_24h_pct'] : null ) ); ?>" data-k="price_chg"><?php echo esc_html( bdd_pct( isset( $price['change_24h_pct'] ) ? $price['change_24h_pct'] : null ) ); ?></span>
	<span class="bdd-t-24">24h</span>
	<?php if ( $stale ) : ?><span class="bdd-t-delay">Data delayed</span><?php endif; ?>
	<a class="bdd-t-cg" href="<?php echo esc_url( $attr_url ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( $attr_text ); ?></a>
</div>
<?php if ( ! empty( $s['desk_read'] ) ) : ?>
<p class="bdd-t-read bdd-p-read"><span class="bdd-t-read-l">The desk read</span> <?php echo esc_html( $s['desk_read'] ); ?></p>
<?php endif; ?>

<div class="bdd-t-grid">
	<div class="bdd-t-col bdd-t-col--a">
		<dl class="bdd-tiles bdd-p-stats">
			<?php
			$tiles = array(
				array( 'price', isset( $price['label'] ) ? $price['label'] : 'Price', bdd_usd( isset( $price['value_usd'] ) ? $price['value_usd'] : null, false ), isset( $price['change_24h_pct'] ) ? $price['change_24h_pct'] : null ),
			);
			foreach ( array( 'market_cap', 'volume_24h' ) as $k ) {
				if ( isset( $st[ $k ] ) ) {
					$tiles[] = array( $k, $st[ $k ]['label'], bdd_usd( isset( $st[ $k ]['value_usd'] ) ? $st[ $k ]['value_usd'] : null ), isset( $st[ $k ]['change_24h_pct'] ) ? $st[ $k ]['change_24h_pct'] : null );
				}
			}
			if ( isset( $st['tps'] ) ) {
				$tiles[] = array( 'tps', $st['tps']['label'], bdd_num( isset( $st['tps']['value'] ) ? $st['tps']['value'] : null ), null );
			}
			foreach ( $tiles as $t ) : ?>
			<div class="bdd-tile">
				<dt class="bdd-tlabel"><?php echo esc_html( $t[1] ); ?></dt>
				<dd class="bdd-tile-v tnum" data-k="<?php echo esc_attr( $t[0] ); ?>"><?php echo esc_html( $t[2] ); ?></dd>
				<?php if ( $t[3] !== null ) : ?>
				<dd class="bdd-chg tnum <?php echo esc_attr( bdd_dir( $t[3] ) ); ?>" data-k="<?php echo esc_attr( $t[0] . '_chg' ); ?>"><?php echo esc_html( bdd_pct( $t[3] ) ); ?></dd>
				<?php elseif ( $t[0] === 'tps' ) : ?>
				<dd class="bdd-tile-sub">avg of last 5 min</dd>
				<?php endif; ?>
			</div>
			<?php endforeach; ?>
		</dl>

		<figure class="bdd-chart bdd-p-chart">
			<figcaption class="bdd-thead"><span class="bdd-tlabel"><?php echo esc_html( $sym ); ?> &middot; 7 days</span></figcaption>
			<?php echo bdd_chart( isset( $s['chart_7d']['points'] ) ? $s['chart_7d']['points'] : array(), $ctx['gmt_offset'] ); ?>
		</figure>
	</div>

	<div class="bdd-t-col bdd-t-col--b">
		<input type="radio" name="bdd-tt" id="bdd-tt-m" class="bdd-tt" checked>
		<input type="radio" name="bdd-tt" id="bdd-tt-p" class="bdd-tt">
		<div class="bdd-ttabs" role="presentation">
			<label for="bdd-tt-m" class="bdd-ttab bdd-ttab--m">Movers &amp; news</label>
			<label for="bdd-tt-p" class="bdd-ttab bdd-ttab--p">Hot on-chain</label>
		</div>
		<div class="bdd-tpanes">
			<section class="bdd-pane bdd-pane--m bdd-movers bdd-p-movers" aria-label="Biggest Solana movers in 24 hours, with news">
				<div class="bdd-thead"><h2 class="bdd-tlabel">Biggest movers 24h</h2><span class="bdd-tnote" title="Solana tokens over $10M market cap, stablecoins and wrapped tokens left out">Solana tokens over $10M</span></div>
				<?php
				$any = false;
				foreach ( array( 'gainers' => 'Up', 'losers' => 'Down' ) as $k => $lbl ) :
					$rows = isset( $s['movers'][ $k ] ) ? array_slice( $s['movers'][ $k ], 0, 3 ) : array();
					if ( ! $rows ) { continue; }
					$any = true; ?>
				<ol class="bdd-mv-list" aria-label="<?php echo esc_attr( $lbl ); ?>">
					<?php foreach ( $rows as $r ) { echo bdd_mover_row( $r ); } ?>
				</ol>
				<?php endforeach; ?>
				<?php if ( ! $any ) : ?><p class="bdd-tnote">No big movers today.</p><?php endif; ?>
				<p class="bdd-tnote bdd-mv-key">Headlines that mention the token in the last 24 h. A headline is not proof of why a price moved.</p>
			</section>

			<section class="bdd-pane bdd-pane--p bdd-pools bdd-p-pools" aria-label="Hot on-chain: trending pools in plain English">
				<div class="bdd-thead"><h2 class="bdd-tlabel">Hot on-chain</h2><span class="bdd-tnote">most-traded new pools &middot; GeckoTerminal</span></div>
				<ol class="bdd-pl-list">
				<?php foreach ( isset( $s['hot_pools'] ) ? array_slice( $s['hot_pools'], 0, 8 ) : array() as $p ) :
					$risk = isset( $p['risk'] ) && in_array( $p['risk'], array( 'high', 'caution', 'lower' ), true ) ? $p['risk'] : '';
					$rl   = array( 'high' => 'High risk', 'caution' => 'Caution', 'lower' => 'Lower risk' ); ?>
					<li class="bdd-pl">
						<p class="bdd-pl-top">
							<a class="bdd-pl-n" href="<?php echo esc_url( $p['url'] ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( $p['name'] ); ?></a>
							<?php if ( $risk ) : ?><span class="bdd-risk bdd-risk--<?php echo esc_attr( $risk ); ?>"><?php echo esc_html( $rl[ $risk ] ); ?></span><?php endif; ?>
							<span class="bdd-pl-nums tnum"><span class="bdd-chg <?php echo esc_attr( bdd_dir( $p['change_24h_pct'] ) ); ?>"><?php echo esc_html( bdd_pct( $p['change_24h_pct'], 1 ) ); ?></span> &middot; <?php echo esc_html( bdd_usd( $p['volume_24h_usd'] ) ); ?> traded</span>
						</p>
						<?php if ( ! empty( $p['note'] ) ) : ?><p class="bdd-pl-note"><?php echo esc_html( $p['note'] ); ?></p><?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ol>
				<p class="bdd-tnote bdd-flagkey">Risk is read from the numbers only: pool size, age, valuation and selling. Not advice.</p>
			</section>
		</div>
	</div>
</div>

<footer class="bdd-t-foot">
	<a href="<?php echo esc_url( $attr_url ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( $attr_text ); ?></a>
	<span>Network TPS: public Solana RPC &middot; not advice</span>
</footer>
</div>
	<?php
	return ob_get_clean();
}

/** One mover: symbol, name, move, then the freshest headline naming it (or an honest "none found"). */
function bdd_mover_row( array $r ) {
	$news = array();
	foreach ( isset( $r['news'] ) ? (array) $r['news'] : array() as $n ) {
		if ( is_array( $n ) && ! empty( $n['url'] ) && ! empty( $n['title'] ) && strpos( $n['url'], 'https://' ) === 0 ) { $news[] = $n; }
	}
	$cov = isset( $r['coverage'] ) && is_array( $r['coverage'] ) && ! empty( $r['coverage']['url'] ) ? $r['coverage'] : null;
	ob_start();
	?>
<li class="bdd-mv">
	<p class="bdd-mv-top">
		<span class="bdd-sym"><?php echo esc_html( strtoupper( (string) $r['symbol'] ) ); ?></span>
		<span class="bdd-nm"><?php echo esc_html( $r['name'] ); ?></span>
		<span class="bdd-mv-nums tnum"><?php echo esc_html( bdd_usd( $r['price_usd'], false ) ); ?> <span class="bdd-chg <?php echo esc_attr( bdd_dir( $r['change_24h_pct'] ) ); ?>"><?php echo esc_html( bdd_pct( $r['change_24h_pct'], 1 ) ); ?></span></span>
	</p>
	<?php if ( $news ) : $n = $news[0]; ?>
	<p class="bdd-mv-news"><span class="bdd-mv-tag">In the news</span> <a href="<?php echo esc_url( $n['url'] ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( $n['title'] ); ?></a><?php if ( ! empty( $n['source'] ) ) : ?> <span class="bdd-mv-src">&mdash; <?php echo esc_html( $n['source'] ); ?></span><?php endif; ?></p>
	<?php else : ?>
	<p class="bdd-mv-news is-none">No clear catalyst in today&rsquo;s coverage.</p>
	<?php endif; ?>
	<?php if ( $cov ) : ?>
	<p class="bdd-mv-ours"><a href="<?php echo esc_url( $cov['url'] ); ?>">Our story: <?php echo esc_html( $cov['title'] ); ?></a></p>
	<?php endif; ?>
</li>
	<?php
	return ob_get_clean();
}

/** Server-rendered 7-day line. The SVG stretches; labels are HTML so they stay crisp. */
function bdd_chart( array $points, $gmt ) {
	$pts = array();
	foreach ( $points as $p ) {
		if ( is_array( $p ) && count( $p ) >= 2 && is_numeric( $p[0] ) && is_numeric( $p[1] ) ) {
			$pts[] = array( (float) $p[0] / 1000, (float) $p[1] );
		}
	}
	if ( count( $pts ) < 2 ) {
		return '<p class="bdd-tnote">Chart data not available yet.</p>';
	}
	$t0 = $pts[0][0]; $t1 = end( $pts )[0];
	$ys = array_column( $pts, 1 );
	$lo = min( $ys ); $hi = max( $ys );
	$pad = ( $hi - $lo ) * 0.08 ?: max( $hi * 0.01, 0.01 );
	$y0 = $lo - $pad; $y1 = $hi + $pad;
	$W = 600; $H = 160;
	$xy = function ( $t, $v ) use ( $t0, $t1, $y0, $y1, $W, $H ) {
		$x = ( $t - $t0 ) / max( 1, $t1 - $t0 ) * $W;
		$y = $H - ( $v - $y0 ) / ( $y1 - $y0 ) * $H;
		return array( round( $x, 1 ), round( $y, 1 ) );
	};
	$line = array();
	foreach ( $pts as $p ) { $line[] = implode( ',', $xy( $p[0], $p[1] ) ); }
	$area = 'M0,' . $H . ' L' . implode( ' L', $line ) . ' L' . $W . ',' . $H . ' Z';
	$last = $xy( $t1, end( $ys ) );
	$first_v = $ys[0]; $last_v = end( $ys );
	$chg = $first_v > 0 ? ( $last_v - $first_v ) / $first_v * 100 : 0;

	// Day gridlines at local midnight.
	$off   = (int) round( (float) $gmt * 3600 );
	$day   = (int) ( floor( ( $t0 + $off ) / 86400 ) + 1 ) * 86400 - $off;
	$ticks = '';
	$grid  = '';
	for ( ; $day < $t1; $day += 86400 ) {
		$x     = ( $day - $t0 ) / max( 1, $t1 - $t0 ) * 100;
		$grid .= '<line x1="' . round( $x * 6, 1 ) . '" x2="' . round( $x * 6, 1 ) . '" y1="0" y2="' . $H . '" />';
		$ticks .= '<span style="left:' . round( $x, 2 ) . '%">' . esc_html( gmdate( 'D', $day + $off ) ) . '</span>';
	}
	$hi_pct = ( $y1 - $hi ) / ( $y1 - $y0 ) * 100;
	$lo_pct = ( $y1 - $lo ) / ( $y1 - $y0 ) * 100;

	ob_start();
	?>
<div class="bdd-chart-box">
	<svg class="bdd-chart-svg" viewBox="0 0 <?php echo (int) $W; ?> <?php echo (int) $H; ?>" preserveAspectRatio="none" role="img" aria-label="<?php echo esc_attr( sprintf( 'Price over 7 days: from %s to %s (%s). High %s, low %s.', bdd_usd( $first_v, false ), bdd_usd( $last_v, false ), bdd_pct( $chg ), bdd_usd( $hi, false ), bdd_usd( $lo, false ) ) ); ?>">
		<g class="bdd-grid"><?php echo $grid; // numbers only ?></g>
		<path class="bdd-area" d="<?php echo esc_attr( $area ); ?>" />
		<polyline class="bdd-line" points="<?php echo esc_attr( implode( ' ', $line ) ); ?>" />
	</svg>
	<span class="bdd-dot" style="left:<?php echo esc_attr( round( $last[0] / $W * 100, 2 ) ); ?>%;top:<?php echo esc_attr( round( $last[1] / $H * 100, 2 ) ); ?>%"></span>
	<span class="bdd-hl tnum" style="top:<?php echo esc_attr( round( $hi_pct, 2 ) ); ?>%">H <?php echo esc_html( bdd_usd( $hi, false ) ); ?></span>
	<span class="bdd-hl tnum" style="top:<?php echo esc_attr( round( $lo_pct, 2 ) ); ?>%">L <?php echo esc_html( bdd_usd( $lo, false ) ); ?></span>
	<div class="bdd-ticks" aria-hidden="true"><?php echo $ticks; // escaped above ?></div>
</div>
<p class="bdd-chart-sum tnum">7-day change <span class="bdd-chg <?php echo esc_attr( bdd_dir( $chg ) ); ?>"><?php echo esc_html( bdd_pct( $chg ) ); ?></span></p>
	<?php
	return ob_get_clean();
}

/* ---------------------------------------------------------------- the props */

function bdd_render_props( $s, array $ctx ) {
	$past   = isset( $ctx['past'] ) ? $ctx['past'] : array();
	$cposts = isset( $ctx['chain_posts'] ) ? (array) $ctx['chain_posts'] : array();
	$chname = $s && ! empty( $s['chain_name'] ) ? $s['chain_name'] : ucfirst( (string) $ctx['chain'] );
	$alert  = bdd_pick_watch( $s );
	ob_start();
	?>
<div class="bdd-prop bdd-pad bdd-p-past">
	<svg class="bdd-pad-rings" viewBox="0 0 200 14" aria-hidden="true" preserveAspectRatio="none"><?php for ( $i = 0; $i < 9; $i++ ) { $x = 14 + $i * 21.5; echo '<circle cx="' . $x . '" cy="7" r="3.2"/>'; } ?></svg>
	<?php if ( $past ) : ?>
		<p class="bdd-label">Past briefings</p>
		<ul class="bdd-pad-list">
		<?php foreach ( array_slice( $past, 0, 4 ) as $p ) : ?>
			<li><a href="<?php echo esc_url( $p['url'] ); ?>"><time datetime="<?php echo esc_attr( gmdate( 'Y-m-d', (int) $p['ts'] ) ); ?>"><?php echo esc_html( gmdate( 'j M', (int) $p['ts'] ) ); ?></time> <?php echo esc_html( $p['title'] ); ?></a></li>
		<?php endforeach; ?>
		</ul>
		<a class="bdd-more" href="<?php echo esc_url( $ctx['base'] . '/desk/' . $ctx['chain'] . '/archive/' ); ?>">Archive <span aria-hidden="true">&rarr;</span></a>
	<?php elseif ( $cposts ) : ?>
		<p class="bdd-label"><?php echo esc_html( $chname ); ?> on BlockDesk</p>
		<ul class="bdd-pad-list">
		<?php foreach ( array_slice( $cposts, 0, 4 ) as $p ) : ?>
			<li><a href="<?php echo esc_url( $p['url'] ); ?>"><time datetime="<?php echo esc_attr( gmdate( 'Y-m-d', (int) $p['ts'] ) ); ?>"><?php echo esc_html( gmdate( 'j M', (int) $p['ts'] ) ); ?></time><?php echo esc_html( $p['title'] ); ?></a></li>
		<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<p class="bdd-label">Past briefings</p>
		<p class="bdd-pad-empty">Nothing filed yet. Each day&rsquo;s briefing is kept here once publishing starts.</p>
	<?php endif; ?>
</div>

<?php echo bdd_bobblehead( $s ); ?>

<div class="bdd-kit" aria-hidden="true">
	<div class="bdd-mat"></div>
	<?php echo bdd_keyboard(); ?>
	<div class="bdd-mouse"></div>
</div>

<div class="bdd-prop bdd-phone bdd-p-alert">
	<div class="bdd-phone-screen">
		<?php if ( $alert ) :
			$hot = $alert['risk'] === 'high' || $alert['risk'] === 'caution'; ?>
			<p class="bdd-label bdd-phone-k<?php echo $hot ? ' is-warn' : ''; ?>"><?php echo $hot ? 'Careful with' : 'Hottest pool'; ?></p>
			<p class="bdd-phone-h"><a href="<?php echo esc_url( $alert['url'] ); ?>" rel="nofollow noopener" target="_blank"><?php echo esc_html( $alert['name'] ); ?></a> <span class="bdd-chg tnum <?php echo esc_attr( bdd_dir( $alert['change_24h_pct'] ) ); ?>"><?php echo esc_html( bdd_pct( $alert['change_24h_pct'], 1 ) ); ?> today</span></p>
			<p class="bdd-phone-x"><?php echo esc_html( ! empty( $alert['note'] ) ? $alert['note'] : sprintf( '%s traded in 24 h.', bdd_usd( $alert['volume_24h_usd'] ) ) ); ?></p>
			<p class="bdd-phone-f">Trending on Solana now</p>
		<?php else : ?>
			<p class="bdd-label">On-chain</p>
			<p class="bdd-phone-x">Quiet right now.</p>
		<?php endif; ?>
		<?php if ( ! empty( $ctx['telegram'] ) ) : ?>
			<a class="bdd-phone-cta" href="<?php echo esc_url( $ctx['telegram'] ); ?>" rel="noopener" target="_blank">Join our Telegram</a>
		<?php endif; ?>
	</div>
	<div class="bdd-phone-stand" aria-hidden="true"></div>
</div>

<button type="button" class="bdd-mug" aria-label="Coffee mug: take a sip" data-level="5">
	<span class="bdd-mug-glass"><span class="bdd-coffee"><i class="bdd-crema"></i></span><span class="bdd-mug-logo">BD</span></span>
	<span class="bdd-mug-handle"></span>
	<span class="bdd-steam" aria-hidden="true"><i></i><i></i><i></i></span>
</button>

<button type="button" class="bdd-plant" aria-label="Poke the plant">
	<svg viewBox="0 0 90 120" aria-hidden="true">
		<defs><clipPath id="bdd-mon-clip"><rect x="-20" y="-60" width="130" height="132"/></clipPath></defs>
		<g class="lv"><path d="M45 70C30 50 14 46 6 30c18 0 32 14 39 40z"/><path d="M45 70C60 46 74 40 86 22c-20 2-36 18-41 48z"/><path d="M45 72C40 44 44 20 50 4c8 20 4 46-5 68z"/><path d="M45 74C34 62 22 62 10 58c12-8 28-4 35 16z"/><path d="M45 74c10-14 24-16 36-14-10 10-24 14-36 14z"/></g>
		<g clip-path="url(#bdd-mon-clip)"><g class="mon">
			<path class="mon-arm mon-arm--l" d="M30 66c-6-2-9-8-8-13 3 1 7 5 9 9z"/>
			<path class="mon-arm mon-arm--r" d="M60 66c6-2 9-8 8-13-3 1-7 5-9 9z"/>
			<path class="mon-body" d="M45 46c11 0 18 8 18 19 0 9-4 15-18 15s-18-6-18-15c0-11 7-19 18-19z"/>
			<ellipse class="mon-belly" cx="45" cy="70" rx="9" ry="6.5"/>
			<g class="mon-eyes"><circle class="mon-eye" cx="39" cy="60" r="4.3"/><circle class="mon-eye" cx="51" cy="60" r="4.3"/><circle class="mon-pupil" cx="40" cy="61" r="2"/><circle class="mon-pupil" cx="50" cy="61" r="2"/></g>
			<path class="mon-mouth" d="M40 68q5 4.5 10 0z"/><path class="mon-tooth" d="M42.4 68.3l1 1.6 1-1.4zM45.6 68.4l1 1.4 1-1.6z"/>
			<path class="mon-cap" d="M30.5 52.5c1-9 7-13 14.5-13s13.5 4 14.5 13z"/>
			<path class="mon-brim" d="M44 52.5h22c1.5 0 1.5 2.6 0 2.6H44z"/>
			<rect class="mon-badge" x="40.5" y="43.5" width="9" height="6" rx="1"/>
			<text class="mon-bd" x="45" y="48.1" text-anchor="middle">BD</text>
		</g></g>
		<path class="pot" d="M20 72h50l-6 46H26z"/><path class="rim" d="M17 68h56v8H17z"/>
	</svg>
</button>
	<?php
	return ob_get_clean();
}

/** Sticky notes stuck between the screens. Real, useful content only. */
function bdd_notes( array $ctx ) {
	$b     = isset( $ctx['briefing'] ) ? $ctx['briefing'] : null;
	$watch = $b && ! empty( $b['watch'] ) ? $b['watch'] : array();
	ob_start();
	?>
<div class="bdd-notes">
	<div class="bdd-note bdd-note--y" aria-hidden="true">
		<p class="bdd-note-h">Risk key</p>
		<ul><li><b>High</b> 2+ warning signs</li><li><b>Caution</b> 1 sign</li><li><b>Lower</b> none found</li></ul><p class="bdd-note-s">Signs: tiny pool, under a day old, hyped value, heavy selling.</p>
	</div>
	<?php if ( $watch ) : ?>
	<div class="bdd-note bdd-note--p bdd-p-watch">
		<p class="bdd-note-h">Watch tomorrow</p>
		<ul><?php foreach ( array_slice( $watch, 0, 3 ) as $w ) : ?><li><?php echo esc_html( $w ); ?></li><?php endforeach; ?></ul>
	</div>
	<?php else : ?>
	<div class="bdd-note bdd-note--p" aria-hidden="true">
		<p class="bdd-note-h">Refresh</p>
		<p>New numbers every 15&nbsp;min. ETH + Base soon.</p>
	</div>
	<?php endif; ?>
</div>
	<?php
	return ob_get_clean();
}

/** The bobblehead says real numbers from the snapshot when tapped. */
function bdd_bobblehead( $s ) {
	$lines = array();
	if ( $s ) {
		$p = isset( $s['stats']['price'] ) ? $s['stats']['price'] : null;
		if ( $p && isset( $p['value_usd'] ) ) {
			$lines[] = sprintf( 'SOL is %s, %s today.', bdd_usd( $p['value_usd'], false ), bdd_pct( isset( $p['change_24h_pct'] ) ? $p['change_24h_pct'] : null ) );
		}
		$a = bdd_pick_alert( $s );
		if ( $a ) {
			$lines[] = sprintf( 'Busiest pool: %s, %s traded in 24 h.', $a['name'], bdd_usd( $a['volume_24h_usd'] ) );
		}
		$best = null;
		foreach ( isset( $s['hot_pools'] ) ? $s['hot_pools'] : array() as $hp ) {
			if ( isset( $hp['change_24h_pct'] ) && ( ! $best || $hp['change_24h_pct'] > $best['change_24h_pct'] ) ) { $best = $hp; }
		}
		if ( $best && $best['change_24h_pct'] > 0 ) {
			$lines[] = sprintf( '%s is up %s. Check the flags first.', $best['name'], bdd_pct( $best['change_24h_pct'], 0 ) );
		}
		$low = 0;
		foreach ( isset( $s['hot_pools'] ) ? $s['hot_pools'] : array() as $hp ) { if ( in_array( 'low_liquidity', (array) $hp['flags'], true ) ) { $low++; } }
		if ( $low ) {
			$lines[] = sprintf( '%d trending pools have under $50k of liquidity. Careful.', $low );
		}
		if ( isset( $s['stats']['tps']['value'] ) ) {
			$lines[] = sprintf( 'Solana is doing about %s transactions a second.', bdd_num( $s['stats']['tps']['value'] ) );
		}
	}
	$lines[] = 'Fresh numbers every 15 minutes.';
	ob_start();
	?>
<button type="button" class="bdd-bob" aria-label="BlockDesk bobblehead: tap for a market fact">
	<span class="bdd-bob-say" role="status" aria-live="polite"></span>
	<svg class="bdd-bob-svg" viewBox="0 0 120 190" aria-hidden="true">
		<defs>
			<radialGradient id="bdd-skin" cx=".38" cy=".35" r=".7"><stop offset="0" stop-color="#f6d7b8"/><stop offset="1" stop-color="#d9a77f"/></radialGradient>
			<linearGradient id="bdd-coat" x1="0" x2="1"><stop offset="0" stop-color="#2a2a30"/><stop offset=".5" stop-color="#3a3a44"/><stop offset="1" stop-color="#22222a"/></linearGradient>
		</defs>
		<g class="bdd-bob-body">
			<ellipse cx="60" cy="178" rx="40" ry="9" fill="#111"/>
			<path d="M20 160h80v16c0 6-18 10-40 10s-40-4-40-10z" fill="#151515"/>
			<ellipse cx="60" cy="160" rx="40" ry="9" fill="#262626"/>
			<text x="60" y="181" text-anchor="middle" class="bdd-bob-base">BDD</text>
			<path d="M38 160c0-26 6-48 22-48s22 22 22 48z" fill="url(#bdd-coat)"/>
			<path d="M54 113l6 18 6-18" fill="#efe8d3"/>
			<path d="M58 118h4l2 22h-8z" fill="#c4361f"/>
			<rect x="43" y="132" width="13" height="9" rx="1" fill="#efe8d3"/><text x="49.5" y="139" text-anchor="middle" class="bdd-bob-card">PRESS</text>
		</g>
		<g class="bdd-bob-head">
			<rect x="56" y="98" width="8" height="16" rx="3" fill="#d9a77f"/>
			<circle cx="60" cy="66" r="38" fill="url(#bdd-skin)"/>
			<path d="M20 58c2-26 20-38 40-38s38 12 40 38c-12-6-26-9-40-9s-28 3-40 9z" fill="#2e2a24"/>
			<path d="M14 60c10-8 28-12 46-12s36 4 46 12c-4 4-24 2-46 2s-42 2-46-2z" fill="#3b362e"/>
			<rect x="49" y="35" width="22" height="11" rx="2" fill="#efe8d3"/><text x="60" y="43.5" text-anchor="middle" class="bdd-bob-cap">BDD</text>
			<circle cx="46" cy="74" r="4.2" fill="#1c1a12"/><circle cx="74" cy="74" r="4.2" fill="#1c1a12"/>
			<circle cx="47.4" cy="72.6" r="1.3" fill="#fff"/><circle cx="75.4" cy="72.6" r="1.3" fill="#fff"/>
			<path d="M50 88c6 5 14 5 20 0" stroke="#7a3b22" stroke-width="2.6" fill="none" stroke-linecap="round"/>
			<circle cx="38" cy="84" r="4" fill="#e98f7a" opacity=".45"/><circle cx="82" cy="84" r="4" fill="#e98f7a" opacity=".45"/>
		</g>
	</svg>
	<span class="bdd-bob-lines" hidden><?php foreach ( $lines as $l ) : ?><span><?php echo esc_html( $l ); ?></span><?php endforeach; ?></span>
</button>
	<?php
	return ob_get_clean();
}

/** The most active trending pool by 24h volume (real data, no invention). */
function bdd_pick_alert( $s ) {
	if ( ! $s || empty( $s['hot_pools'] ) ) { return null; }
	$best = null;
	foreach ( $s['hot_pools'] as $p ) {
		if ( ! isset( $p['volume_24h_usd'], $p['url'], $p['name'] ) ) { continue; }
		if ( ! $best || $p['volume_24h_usd'] > $best['volume_24h_usd'] ) { $best = $p; }
	}
	return $best;
}

/**
 * The phone shows one trending pool worth a look: the riskiest (high, then caution) with the biggest
 * 24h swing; if none carry a warning, simply the biggest swing.
 */
function bdd_pick_watch( $s ) {
	if ( ! $s || empty( $s['hot_pools'] ) ) { return null; }
	$rank = array( 'high' => 2, 'caution' => 1 );
	$best = null; $bk = null;
	foreach ( $s['hot_pools'] as $p ) {
		if ( ! isset( $p['url'], $p['name'] ) ) { continue; }
		$p['risk'] = isset( $p['risk'] ) ? (string) $p['risk'] : '';
		$k = array( isset( $rank[ $p['risk'] ] ) ? $rank[ $p['risk'] ] : 0, abs( (float) ( isset( $p['change_24h_pct'] ) ? $p['change_24h_pct'] : 0 ) ) );
		if ( ! $best || $k > $bk ) { $best = $p; $bk = $k; }
	}
	return $best;
}

/* ---------------------------------------------------------------- line art */

/** Monitor chin: maker mark and power light. Pure CSS hardware, no images. */
function bdd_chin() {
	return '<div class="bdd-chin" aria-hidden="true"><span>BlockDesk</span><i></i></div>';
}

function bdd_stand() {
	return '<div class="bdd-stand" aria-hidden="true"><div class="bdd-neck"></div><div class="bdd-foot"></div></div>';
}

function bdd_keyboard() {
	$rows = array( 15, 14, 13, 12, 8 );
	$kb   = '';
	foreach ( $rows as $i => $n ) {
		$kb .= '<div class="r r' . $i . '">' . str_repeat( '<b></b>', $n ) . '</div>';
	}
	return '<div class="bdd-kb">' . $kb . '</div>';
}

/** The standing desk: top, front edge with neon strip, height controller, frame and legs. */
function bdd_desk_body() {
	return '<div class="bdd-surface" aria-hidden="true"><div class="bdd-top"></div><div class="bdd-edge"><i class="bdd-led"></i></div>'
		. '<div class="bdd-ctrl"><span>112</span><b>&#9650;</b><b>&#9660;</b></div>'
		. '<div class="bdd-frame-x"></div><div class="bdd-leg bdd-leg--l"><i></i></div><div class="bdd-leg bdd-leg--r"><i></i></div>'
		. '<div class="bdd-tray"></div></div>';
}

/** Cables: from each monitor down behind the desk, and a sagging bundle under it into a cable spine. */
function bdd_cables() {
	$spine = '';
	for ( $y = 790; $y < 1200; $y += 14 ) { $spine .= '<rect x="196" y="' . $y . '" width="16" height="11" rx="3"/>'; }
	return '<svg class="bdd-cables" viewBox="0 0 1600 1200" aria-hidden="true">'
		. '<g class="c-top">'
		. '<path d="M360 505c-6 18-22 22-30 50"/><path d="M372 505c2 22-10 30-8 50"/>'
		. '<path d="M1188 505c-4 20-20 26-24 50"/><path d="M1232 505c8 18 22 24 26 50"/>'
		. '<path d="M800 600c0-24-40-30-46-50" class="thin"/>'
		. '</g><g class="c-under">'
		. '<path d="M330 770c40 40 170 34 260 6"/><path d="M364 770c50 50 300 44 420 4"/><path d="M1164 770c-60 46-300 50-420 6"/><path d="M1258 770c-40 40-160 40-250 6"/>'
		. '<path d="M300 790c-60 10-80 10-96 6"/><path d="M300 800c-50 14-80 16-92 12"/>'
		. '</g><g class="c-spine">' . $spine . '</g></svg>';
}

/** One inline filter for the whole page: a light pencil wobble. */
function bdd_svg_defs() {
	return '<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><filter id="bdd-rough" x="-2%" y="-2%" width="104%" height="104%"><feTurbulence type="fractalNoise" baseFrequency="0.035" numOctaves="2" seed="7"/><feDisplacementMap in="SourceGraphic" scale="2.4"/></filter></svg>';
}
