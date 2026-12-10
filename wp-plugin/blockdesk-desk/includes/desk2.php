<?php
/**
 * The Desk v2: the illustrated room with three screens (vitals, newsroom, market terminal) and the monster.
 * Mirrors prototype/build.py. Every value from the snapshot is escaped here; URLs pass esc_url and an https check.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/format.php';

function bdd2_e( $s ) { return esc_html( (string) ( $s ?? '' ) ); }
function bdd2_a( $s ) { return esc_attr( (string) ( $s ?? '' ) ); }
function bdd2_https( $u ) { return is_string( $u ) && strpos( $u, 'https://' ) === 0; }
function bdd2_u( $u, $fallback = '#' ) { return bdd2_https( $u ) ? esc_url( $u ) : esc_url( $fallback ); }

/** $1.5B / $68.05 / $0.000245 */
function bdd2_money( $v, $short = true ) {
	if ( ! is_numeric( $v ) ) { return "\u{2013}"; }
	$v = (float) $v;
	if ( $short ) {
		foreach ( array( array( 1e9, 'B' ), array( 1e6, 'M' ), array( 1e3, 'k' ) ) as $d ) {
			if ( abs( $v ) >= $d[0] ) { return '$' . number_format( $v / $d[0], 1, '.', '' ) . $d[1]; }
		}
	}
	if ( $v >= 1 ) { return '$' . number_format( $v, 2 ); }
	return '$' . bdd2_g( $v, 4 );
}

/** Python-style %g: 7.6 -> "7.6", 8.0 -> "8" */
function bdd2_g( $v, $sig = 6 ) {
	$s = sprintf( '%.' . (int) $sig . 'g', (float) $v );
	if ( stripos( $s, 'e' ) !== false ) { $s = rtrim( rtrim( number_format( (float) $v, 10, '.', '' ), '0' ), '.' ); }
	return $s;
}

function bdd2_pct( $v ) {
	if ( ! is_numeric( $v ) ) { return "\u{2013}"; }
	return ( $v >= 0 ? '+' : '' ) . number_format( (float) $v, 1, '.', '' ) . '%';
}

function bdd2_cls( $v ) { return ( (float) ( $v ?? 0 ) ) >= 0 ? 'up' : 'dn'; }

function bdd2_ago( $ts, $now ) {
	$h = ( $now - $ts ) / 3600;
	if ( $h < 1 ) { return 'just now'; }
	return $h < 24 ? (int) $h . ' h ago' : (int) floor( $h / 24 ) . ' d ago';
}

function bdd2_risk_label( $r ) {
	$m = array( 'high' => 'High risk', 'caution' => 'Caution', 'lower' => 'Lower risk' );
	return $m[ $r ] ?? '';
}

function bdd2_risk_key( $r ) { return in_array( $r, array( 'high', 'caution', 'lower' ), true ) ? $r : 'lower'; }

/** ☆ button that adds the item to the reader's watchlist (kept in their browser). */
function bdd2_star( $kind, $id, $label, $price ) {
	if ( ! $id ) { return ''; }
	$d = wp_json_encode( array( 'kind' => $kind, 'id' => (string) $id, 'label' => (string) $label, 'price' => is_numeric( $price ) ? (float) $price : null ) );
	return '<button class="star" data-w="' . bdd2_a( $d ) . '" aria-label="Add ' . bdd2_a( $label ) . ' to your watchlist" title="Add to watchlist">☆</button>';
}

/** A word you can tap for a plain-English explanation. $html is trusted static markup. */
function bdd2_ex( $key, $html ) {
	return '<span class="ex" data-ex="' . bdd2_a( $key ) . '" tabindex="0" role="button">' . $html . '</span>';
}

/* ------------------------------------------------------------ 7-day chart */
function bdd2_chart( $s ) {
	$pts = array();
	foreach ( (array) ( $s['chart_7d']['points'] ?? array() ) as $p ) {
		if ( is_array( $p ) && count( $p ) >= 2 && is_numeric( $p[0] ) && is_numeric( $p[1] ) ) { $pts[] = array( $p[0] / 1000, (float) $p[1] ); }
	}
	if ( count( $pts ) < 2 ) { return '<p class="why">Chart data not available yet.</p>'; }
	$t0 = $pts[0][0]; $t1 = $pts[ count( $pts ) - 1 ][0];
	$ys = array_column( $pts, 1 );
	$lo = min( $ys ); $hi = max( $ys );
	$pad = ( $hi - $lo ) * 0.1 ?: $hi * 0.01;
	$y0 = $lo - $pad; $y1 = $hi + $pad;
	$W = 300; $H = 150;
	$xy = function ( $t, $v ) use ( $t0, $t1, $y0, $y1, $W, $H ) {
		return array( round( ( $t - $t0 ) / max( 1, $t1 - $t0 ) * $W, 1 ), round( $H - ( $v - $y0 ) / ( $y1 - $y0 ) * $H, 1 ) );
	};
	$line = array();
	foreach ( $pts as $p ) { $q = $xy( $p[0], $p[1] ); $line[] = $q[0] . ',' . $q[1]; }
	$first = $ys[0]; $last = $ys[ count( $ys ) - 1 ];
	$chg7 = $first ? ( $last - $first ) / $first * 100 : 0;
	$l = $xy( $t1, $last );
	$days = '';
	for ( $d = ( (int) floor( $t0 / 86400 ) + 1 ) * 86400; $d < $t1; $d += 86400 ) {
		$days .= '<span style="left:' . number_format( ( $d - $t0 ) / ( $t1 - $t0 ) * 100, 1, '.', '' ) . '%">' . gmdate( 'D', $d )[0] . '</span>';
	}
	$pl = implode( ' ', $line );
	return '<div class="chart"><svg viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none" role="img" aria-label="'
		. bdd2_a( 'SOL over 7 days: ' . bdd2_money( $first, false ) . ' to ' . bdd2_money( $last, false ) ) . '">'
		. '<path class="area" d="M0,' . $H . ' L' . str_replace( ' ', ' L', $pl ) . ' L' . $W . ',' . $H . ' Z"/><polyline points="' . $pl . '"/></svg>'
		. '<i class="dot" style="left:' . number_format( $l[0] / $W * 100, 1, '.', '' ) . '%;top:' . number_format( $l[1] / $H * 100, 1, '.', '' ) . '%"></i>'
		. '<span class="hl" style="top:' . number_format( ( $y1 - $hi ) / ( $y1 - $y0 ) * 100, 1, '.', '' ) . '%">H ' . bdd2_e( bdd2_money( $hi, false ) ) . '</span>'
		. '<span class="hl" style="top:' . number_format( ( $y1 - $lo ) / ( $y1 - $y0 ) * 100, 1, '.', '' ) . '%">L ' . bdd2_e( bdd2_money( $lo, false ) ) . '</span>'
		. '<div class="days">' . $days . '</div></div>'
		. '<p class="c7">7-day change <b class="' . bdd2_cls( $chg7 ) . '">' . bdd2_pct( $chg7 ) . '</b></p>';
}

/* --------------------------------------------------------- thin screen */
function bdd2_vitals( $s ) {
	$st = $s['stats'] ?? array();
	$price = $st['price'] ?? array(); $mcap = $st['market_cap'] ?? array(); $vol = $st['volume_24h'] ?? array(); $tps = $st['tps'] ?? array();
	$pools = (array) ( $s['hot_pools'] ?? array() );
	$rank = array( 'high' => 2, 'caution' => 1 );
	$w = null; $best = null;
	foreach ( $pools as $p ) {
		$k = array( $rank[ $p['risk'] ?? '' ] ?? 0, abs( (float) ( $p['change_24h_pct'] ?? 0 ) ) );
		if ( $best === null || $k > $best ) { $best = $k; $w = $p; }
	}
	$watch = '';
	if ( $w ) {
		$watch = '<div class="watch"><p class="k">Careful with</p>'
			. '<a class="wn" href="' . bdd2_u( $w['url'] ?? '', 'https://www.geckoterminal.com/solana/pools' ) . '" target="_blank" rel="noopener">' . bdd2_e( $w['name'] ?? '' ) . '</a>'
			. '<span class="risk risk--' . bdd2_risk_key( $w['risk'] ?? '' ) . '">' . bdd2_e( bdd2_risk_label( $w['risk'] ?? '' ) ) . '</span>'
			. '<p class="wx">' . bdd2_e( $w['note'] ?? '' ) . '</p>'
			. '<p class="why">The trending pool with the most warning signs right now.</p></div>';
	}
	$pc = $price['change_24h_pct'] ?? null; $mc = $mcap['change_24h_pct'] ?? null;
	return '<div class="vit"><p class="k">SOL price</p><p class="v">' . bdd2_e( bdd2_money( $price['value_usd'] ?? null, false ) ) . '</p>'
		. '<p class="c ' . bdd2_cls( $pc ) . '">' . bdd2_pct( $pc ) . ' <small>24h</small></p><p class="why">What one SOL costs now.</p></div>'
		. '<div class="vit"><p class="k">' . bdd2_ex( 'mcap', 'Market cap' ) . '</p><p class="v">' . bdd2_e( bdd2_money( $mcap['value_usd'] ?? null ) ) . '</p>'
		. '<p class="c ' . bdd2_cls( $mc ) . '">' . bdd2_pct( $mc ) . ' <small>24h</small></p><p class="why">The value of all SOL. How big Solana is.</p></div>'
		. '<div class="vit"><p class="k">' . bdd2_ex( 'vol', 'Traded in 24h' ) . '</p><p class="v">' . bdd2_e( bdd2_money( $vol['value_usd'] ?? null ) ) . '</p>'
		. '<p class="why">How much SOL changed hands today. More trading means more interest.</p></div>'
		. '<div class="vit"><p class="k">' . bdd2_ex( 'tps', 'Network speed' ) . '</p><p class="v">' . number_format( (int) ( $tps['value'] ?? 0 ) ) . ' <small>TPS</small></p>'
		. '<p class="why">Transactions per second, average of the last 5 minutes. How busy Solana is.</p></div>'
		. '<div class="vit vit--chart"><p class="k">SOL · 7 days</p>' . bdd2_chart( $s ) . '</div>' . $watch;
}

/* ---------------------------------------------------------------- movers */
function bdd2_mover_row( $m ) {
	$news = null;
	foreach ( (array) ( $m['news'] ?? array() ) as $n ) { if ( bdd2_https( $n['url'] ?? '' ) ) { $news = $n; break; } }
	$cov = $m['coverage'] ?? null; $c = $m['change_24h_pct'] ?? null;
	$out = '<li class="mv"><p class="top">' . bdd2_star( 'coin', $m['id'] ?? '', $m['symbol'] ?? '', $m['price_usd'] ?? null )
		. '<b>' . bdd2_e( $m['symbol'] ?? '' ) . '</b><span class="nm">' . bdd2_e( $m['name'] ?? '' ) . '</span>'
		. '<span class="px">' . bdd2_e( bdd2_money( $m['price_usd'] ?? null, false ) ) . '</span><span class="ch ' . bdd2_cls( $c ) . '">' . bdd2_pct( $c ) . '</span></p>';
	if ( $news ) {
		$out .= '<p class="nw"><span class="tag">In the news</span> <a href="' . esc_url( $news['url'] ) . '" target="_blank" rel="noopener">'
			. bdd2_e( $news['title'] ?? '' ) . '</a> <span class="src">— ' . bdd2_e( $news['source'] ?? '' ) . '</span></p>';
	} else {
		$out .= '<p class="nw none">No clear catalyst in today\'s coverage.</p>';
	}
	$out .= bdd2_holders( $m['holders'] ?? null );
	if ( is_array( $cov ) && bdd2_https( $cov['url'] ?? '' ) ) {
		$out .= '<p class="ours"><a href="' . esc_url( $cov['url'] ) . '" data-read>Our story: ' . bdd2_e( $cov['title'] ?? '' ) . '</a></p>';
	}
	return $out . '</li>';
}

/* "Real rally or not?": price move vs holder count (paid holder data; absent = nothing shown). */
function bdd2_holders( $h ) {
	$labels = array( 'real' => 'New buyers', 'dip' => 'Buying the dip', 'thin' => 'Few new buyers', 'steady' => 'Holding steady', 'exit' => 'Wallets leaving', 'leaving' => 'Wallets leaving' );
	$tone   = array( 'real' => 'up', 'dip' => 'up', 'thin' => 'amb', 'steady' => 'flat', 'exit' => 'dn', 'leaving' => 'dn' );
	$v      = is_array( $h ) ? (string) ( $h['verdict'] ?? '' ) : '';
	if ( ! isset( $labels[ $v ] ) || empty( $h['note'] ) ) { return ''; }
	return '<p class="hd hd--' . $tone[ $v ] . '"><span class="hv">' . bdd2_ex( 'htest', bdd2_e( $labels[ $v ] ) ) . '</span> ' . bdd2_e( $h['note'] ) . '</p>';
}

function bdd2_movers( $s ) {
	$g = array_slice( (array) ( $s['movers']['gainers'] ?? array() ), 0, 4 );
	$l = array_slice( (array) ( $s['movers']['losers'] ?? array() ), 0, 3 );
	$h = '<p class="grp up">Up the most</p><ol>' . implode( '', array_map( 'bdd2_mover_row', $g ) ) . '</ol>';
	if ( $l ) { $h .= '<p class="grp dn">Down the most</p><ol>' . implode( '', array_map( 'bdd2_mover_row', $l ) ) . '</ol>'; }
	return $h;
}

function bdd2_pools( $s ) {
	$h = '<ol>';
	foreach ( (array) ( $s['hot_pools'] ?? array() ) as $p ) {
		$c = $p['change_24h_pct'] ?? null;
		$h .= '<li class="pl"><p class="top">' . bdd2_star( 'pool', $p['address'] ?? '', $p['name'] ?? '', $p['price_usd'] ?? null )
			. '<a href="' . bdd2_u( $p['url'] ?? '', 'https://www.geckoterminal.com/solana/pools' ) . '" target="_blank" rel="noopener"><b>' . bdd2_e( $p['name'] ?? '' ) . '</b></a>'
			. '<span class="risk risk--' . bdd2_risk_key( $p['risk'] ?? '' ) . '">' . bdd2_e( bdd2_risk_label( $p['risk'] ?? '' ) ) . '</span>'
			. '<span class="ch ' . bdd2_cls( $c ) . '">' . bdd2_pct( $c ) . '</span></p>'
			. '<p class="pn">' . bdd2_e( $p['note'] ?? '' ) . ' <span class="src">' . bdd2_e( bdd2_money( $p['volume_24h_usd'] ?? null ) ) . ' traded · '
			. bdd2_e( ucwords( (string) ( $p['dex'] ?? '' ) ) ) . '</span></p>' . bdd2_holders( $p['holders'] ?? null ) . '</li>';
	}
	return $h . '</ol>';
}

/* --------------------------------------------------------- market mood */
function bdd2_hbar( $v, $top, $label_html ) {
	$w = is_numeric( $v ) ? min( 100, abs( $v ) / $top * 100 ) : 0;
	return '<p class="hb"><span class="hl">' . $label_html . '</span><span class="tr"><i class="' . bdd2_cls( $v ) . '" style="width:' . round( $w ) . '%"></i></span>'
		. '<b class="' . bdd2_cls( $v ) . '">' . bdd2_pct( $v ) . '</b></p>';
}

function bdd2_card( $title_html, $key, $body, $verdict = null, $why = null, $wide = false ) {
	return '<div class="card' . ( $wide ? ' card--wide' : '' ) . '"><p class="k">' . bdd2_ex( $key, $title_html ) . '</p>' . $body
		. ( $verdict ? '<p class="verdict">' . bdd2_e( $verdict ) . '</p>' : '' )
		. ( $why ? '<p class="why">' . $why . '</p>' : '' ) . '</div>';
}

function bdd2_mood( $I ) {
	$cards = array();
	$mv = $I['market'] ?? null;
	if ( is_array( $mv ) && is_numeric( $mv['sol_change_pct'] ?? null ) && is_numeric( $mv['market_change_pct'] ?? null ) ) {
		$top = max( abs( $mv['sol_change_pct'] ), abs( $mv['market_change_pct'] ), 1 );
		$cards[] = bdd2_card( 'Solana vs the market', 'vsmkt',
			'<div class="hbs">' . bdd2_hbar( $mv['sol_change_pct'], $top, 'SOL' ) . bdd2_hbar( $mv['market_change_pct'], $top, 'All crypto' ) . '</div>',
			$mv['verdict'] ?? null, 'Shows if Solana has its own story today, or is just moving with everything else.' );
	} else {
		$cards[] = bdd2_card( 'Solana vs the market', 'vsmkt', '<p class="why">No market data yet. It appears after the next collection.</p>' );
	}
	$br = $I['breadth'] ?? null;
	if ( is_array( $br ) && isset( $br['up'], $br['down'], $br['total'] ) ) {
		$up = (int) $br['up']; $dn = (int) $br['down']; $tot = (int) $br['total'];
		$cards[] = bdd2_card( 'Coins up vs down', 'breadth',
			'<p class="bigv"><b class="up">' . $up . ' up</b> <span>·</span> <b class="dn">' . $dn . ' down</b></p>'
			. '<p class="split"><i class="up" style="flex:' . $up . '"></i><i class="dn" style="flex:' . $dn . '"></i><i class="fl" style="flex:' . max( 0, $tot - $up - $dn ) . '"></i></p>',
			$br['verdict'] ?? null, 'Out of the ' . $tot . " biggest coins in CoinGecko's Solana list (stablecoins and wrapped coins left out). A rise is healthier when most coins join in." );
	}
	$fg = $I['fear_greed'] ?? null;
	if ( is_array( $fg ) && is_numeric( $fg['value'] ?? null ) ) {
		$v = max( 0, min( 100, (int) $fg['value'] ) );
		$cards[] = bdd2_card( 'Fear &amp; Greed', 'fg',
			'<p class="bigv"><b>' . $v . '</b> <span>' . bdd2_e( $fg['label'] ?? '' ) . '</span></p><p class="gauge"><i style="left:' . $v . '%"></i></p><p class="gl"><span>Fear</span><span>Greed</span></p>',
			null, "CoinGecko's score for the mood of the whole crypto market, from 0 to 100." );
	}
	$lev = $I['leverage'] ?? null;
	if ( is_array( $lev ) && is_numeric( $lev['funding_pct'] ?? null ) ) {
		$f = (float) $lev['funding_pct'];
		$cards[] = bdd2_card( 'Bets on SOL futures', 'funding',
			'<p class="bigv"><b class="' . bdd2_cls( $f ) . '">' . sprintf( '%+.3f', $f ) . '%</b> <span>' . bdd2_ex( 'funding', 'funding' ) . ' every 8 h</span></p>'
			. '<p class="sub">' . bdd2_e( bdd2_money( $lev['open_interest_usd'] ?? null ) ) . ' in ' . bdd2_ex( 'oi', 'open bets' ) . ' on ' . (int) ( $lev['exchanges'] ?? 0 ) . ' big exchanges</p>',
			$lev['verdict'] ?? null, 'When too many traders borrow to bet one way, a small move can force a big one.' );
	}
	$sec = $I['sectors'] ?? null;
	if ( is_array( $sec ) && ! empty( $sec['top'] ) ) {
		$all = array_merge( (array) $sec['top'], (array) ( $sec['bottom'] ?? array() ) );
		$top = max( array_merge( array_map( function ( $r ) { return abs( (float) ( $r['change_24h_pct'] ?? 0 ) ); }, $all ), array( 1 ) ) );
		$body = '<div class="hbs">';
		foreach ( $sec['top'] as $r ) { $body .= bdd2_hbar( $r['change_24h_pct'] ?? null, $top, bdd2_e( $r['name'] ?? '' ) ); }
		$body .= '<p class="sep">Falling most</p>';
		foreach ( (array) ( $sec['bottom'] ?? array() ) as $r ) { $body .= bdd2_hbar( $r['change_24h_pct'] ?? null, $top, bdd2_e( $r['name'] ?? '' ) ); }
		$body .= '</div>';
		if ( ! empty( $sec['solana_meme'] ) ) {
			$mc = $sec['solana_meme']['change_24h_pct'] ?? null;
			$body .= '<p class="sub">Solana meme coins: <b class="' . bdd2_cls( $mc ) . '">' . bdd2_pct( $mc ) . '</b></p>';
		}
		$cards[] = bdd2_card( 'Hot sectors today', 'sectors', $body, 'Money is moving most into ' . ( $sec['top'][0]['name'] ?? '' ) . ' today.',
			'Groups of similar coins across all of crypto. Groups under $1B are left out.', true );
	}
	$se = $I['searched'] ?? null;
	if ( is_array( $se ) && ! empty( $se['coins'] ) ) {
		$rows = '';
		foreach ( $se['coins'] as $c ) {
			$rows .= '<li><a href="' . bdd2_u( $c['url'] ?? '', 'https://www.coingecko.com/' ) . '" target="_blank" rel="noopener"><b>' . bdd2_e( $c['symbol'] ?? '' ) . '</b> <span class="nm">' . bdd2_e( $c['name'] ?? '' ) . '</span></a>'
				. '<span class="ch ' . bdd2_cls( $c['change_24h_pct'] ?? null ) . '">' . bdd2_pct( $c['change_24h_pct'] ?? null ) . '</span></li>';
		}
		$cards[] = bdd2_card( 'Most searched on CoinGecko', 'searched', '<ol class="rows">' . $rows . '</ol>', $se['verdict'] ?? null,
			'Searches show attention, not quality. A searched coin that is falling can mean bad news.' );
	}
	$un = $I['unusual'] ?? null;
	if ( is_array( $un ) ) {
		$verdict = null;
		if ( ! empty( $un['coins'] ) ) {
			$rows = '';
			foreach ( $un['coins'] as $c ) {
				$rows .= '<li><b>' . bdd2_e( $c['symbol'] ?? '' ) . '</b> <span class="nm">' . number_format( (float) ( $c['turnover_pct'] ?? 0 ) ) . '% of value</span>'
					. '<span class="x">' . bdd2_g( $c['times_typical'] ?? 0 ) . '×</span><span class="ch ' . bdd2_cls( $c['change_24h_pct'] ?? null ) . '">' . bdd2_pct( $c['change_24h_pct'] ?? null ) . '</span></li>';
			}
			$body    = '<ol class="rows">' . $rows . '</ol>';
			$verdict = ( $un['coins'][0]['symbol'] ?? '' ) . ' is trading ' . bdd2_g( $un['coins'][0]['times_typical'] ?? 0 ) . '× more than usual.';
		} else {
			$body = '<p class="sub">No Solana coin is trading 3× the usual amount right now.</p>';
		}
		$cards[] = bdd2_card( 'Unusual trading', 'turnover', $body, $verdict,
			'A typical Solana coin trades ' . bdd2_g( $un['typical_turnover_pct'] ?? 0 ) . '% of its value a day. A big jump means something is happening: check the news first.' );
	}
	return '<div class="mood">' . implode( '', $cards ) . '</div>';
}

/* --------------------------------------------------------- track record */
function bdd2_sc_card( $title, $g, $kind ) {
	if ( ! is_array( $g ) ) {
		return '<div class="sc-card sc-card--' . $kind . '"><p class="k">' . $title . '</p><p class="why">Not enough checks yet.</p></div>';
	}
	$m = $g['median_change_pct'] ?? null;
	return '<div class="sc-card sc-card--' . $kind . '"><p class="k">' . $title . '</p><p class="big ' . bdd2_cls( $m ) . '">' . bdd2_pct( $m ) . '</p>'
		. '<p class="lbl">typical change (median)</p><p class="sub"><b>' . (int) ( $g['fell'] ?? 0 ) . ' of ' . (int) ( $g['pools'] ?? 0 ) . '</b> fell · <b>'
		. (int) ( $g['fell_half'] ?? 0 ) . '</b> lost more than half</p></div>';
}

function bdd2_score( $I ) {
	$sc = $I['scorecard'] ?? null;
	if ( ! is_array( $sc ) || empty( $sc['warned'] ) ) {
		return '<div class="score"><div class="sc-head"><h4>Do our warnings work?</h4><p>The first checks arrive about a day after we start listing pools.</p></div></div>';
	}
	$rows = '';
	foreach ( (array) ( $sc['recent'] ?? array() ) as $r ) {
		$ts  = bdd_ts( $r['seen_at'] ?? '' );
		$chg = $r['change_pct'] ?? null;
		$rows .= '<li><p class="top"><a href="' . bdd2_u( $r['url'] ?? '', 'https://www.geckoterminal.com/solana/pools' ) . '" target="_blank" rel="noopener"><b>' . bdd2_e( $r['name'] ?? '' ) . '</b></a>'
			. '<span class="risk risk--' . bdd2_risk_key( $r['risk'] ?? '' ) . '">' . bdd2_e( bdd2_risk_label( $r['risk'] ?? '' ) ) . '</span>'
			. '<span class="ch ' . bdd2_cls( $chg ) . '">' . ( is_numeric( $chg ) ? bdd2_pct( $chg ) : 'gone' ) . '</span></p>'
			. '<p class="pn">' . bdd2_e( $r['note'] ?? '' ) . ' <span class="src">Flagged ' . ( $ts ? gmdate( 'd M H:i', $ts ) : '–' ) . ' UTC, checked ' . (int) ( $r['after_hours'] ?? 0 ) . ' h later.</span></p></li>';
	}
	$gone = ! empty( $sc['warned_gone'] ) ? ' ' . (int) $sc['warned_gone'] . ' warned pools had vanished by the check and are not counted.' : '';
	return '<div class="score"><div class="sc-head"><h4>Do our warnings work?</h4>'
		. '<p>Every time we list a trending pool, we save its price and risk label. About a day later we check the price again. Here is what happened.</p></div>'
		. '<div class="sc-cards">' . bdd2_sc_card( 'Pools we warned about', $sc['warned'], 'warn' ) . '<p class="vs">vs</p>' . bdd2_sc_card( 'Pools with no warning signs', $sc['clean'] ?? null, 'clean' ) . '</div>'
		. '<p class="why">Checked ' . (int) ( $sc['after_hours_min'] ?? 0 ) . '–' . (int) ( $sc['after_hours_max'] ?? 0 ) . ' hours after we first listed them, with GeckoTerminal prices. '
		. (int) ( $sc['pending'] ?? 0 ) . ' more are waiting for their check.' . $gone . " Past results don't promise future ones. Not advice.</p>"
		. '<h3 class="sc-h">Latest warnings, checked</h3><ol class="sc-list">' . $rows . '</ol></div>';
}

function bdd2_three( $I, $s ) {
	$tt = (array) ( $I['three_things'] ?? array() );
	if ( ! $tt ) { return '<p class="read"><em>The desk read</em>' . bdd2_e( $s['desk_read'] ?? '' ) . '</p>'; }
	$ok = array( 'today', 'mood', 'check', 'score', 'watch' );
	$h  = '<div class="three"><p class="k3">3 things to know today</p><ol>';
	foreach ( array_values( array_slice( $tt, 0, 3 ) ) as $i => $t ) {
		$go = in_array( $t['go'] ?? '', $ok, true ) ? $t['go'] : 'today';
		$h .= '<li><button class="go" data-go="' . $go . '"><span class="n">' . ( $i + 1 ) . '</span>' . bdd2_e( $t['text'] ?? '' ) . '</button></li>';
	}
	return $h . '</ol></div>';
}

/* ------------------------------------------------------------ newsroom */
function bdd2_news( $posts, $now ) {
	$h = '';
	foreach ( array_slice( (array) $posts, 0, 6 ) as $i => $p ) {
		$thumb = ( $i === 0 && bdd2_https( $p['thumb'] ?? '' ) ) ? '<img src="' . esc_url( $p['thumb'] ) . '" alt="" loading="lazy">' : '';
		$h .= '<li class="' . ( $i === 0 ? 'lead' : '' ) . '">' . $thumb . '<a href="' . esc_url( $p['url'] ?? '' ) . '" data-read>'
			. '<span class="cat">' . bdd2_e( $p['category'] ?? '' ) . '</span><span class="t">' . bdd2_e( $p['title'] ?? '' ) . '</span>'
			. '<span class="when">' . bdd2_e( bdd2_ago( (int) ( $p['ts'] ?? 0 ), $now ) ) . '</span></a></li>';
	}
	return $h;
}

function bdd2_facts( $s ) {
	$st = $s['stats'] ?? array(); $price = $st['price'] ?? array(); $tps = $st['tps'] ?? array();
	$pools = (array) ( $s['hot_pools'] ?? array() );
	$g = (array) ( $s['movers']['gainers'] ?? array() );
	$sc = $s['insight']['scorecard'] ?? null;
	$hp = count( array_filter( $pools, function ( $p ) { return ( $p['risk'] ?? '' ) === 'high'; } ) );
	$n  = count( $pools );
	$f  = array( 'SOL is ' . bdd2_money( $price['value_usd'] ?? null, false ) . ', ' . bdd2_pct( $price['change_24h_pct'] ?? null ) . ' today.' );
	if ( ! empty( $tps['value'] ) ) { $f[] = 'Solana is doing about ' . number_format( (int) $tps['value'] ) . ' transactions a second right now.'; }
	if ( $n ) {
		$f[] = $hp > 1 ? "$hp of $n trending Solana pools look high-risk." : ( $hp === 1 ? "1 of $n trending Solana pools looks high-risk." : "None of the $n trending Solana pools look high-risk right now." );
	}
	if ( $g ) { $f[] = 'Biggest Solana mover today: ' . ( $g[0]['symbol'] ?? '' ) . ' ' . bdd2_pct( $g[0]['change_24h_pct'] ?? null ) . '.'; }
	if ( is_array( $sc ) && is_numeric( $sc['warned']['median_change_pct'] ?? null ) ) {
		$f[] = 'Pools we warned about moved ' . sprintf( '%+.0f', $sc['warned']['median_change_pct'] ) . '% (median) a day or more later.';
	}
	return $f;
}

/* ---------------------------------------------------------------- page */
function bdd2_render_desk( array $ctx ) {
	$s    = $ctx['snapshot'];
	$art  = rtrim( $ctx['art'], '/' ) . '/';
	$now  = (int) $ctx['now'];
	$api  = $ctx['base'] . '/wp-json/wp/v2/posts';
	$room = '<img class="room" src="' . esc_url( $art . 'room.webp' ) . '" alt="">';

	if ( ! $s ) {
		return '<section class="bdd2 stage" id="desk" data-api="' . esc_url( $api ) . '"><div class="scene" id="scene">' . $room
			. '<div class="hud"><h1>The Desk</h1><span>Solana</span></div>'
			. '<section class="mon mon--t"><div class="scr term term--main"><p class="read">The first data is on its way. Please check back in a few minutes.</p></div></section></div></section>';
	}

	$I     = $s['insight'] ?? array();
	$price = $s['stats']['price'] ?? array();
	$px    = bdd2_e( bdd2_money( $price['value_usd'] ?? null, false ) );
	$chg   = bdd2_pct( $price['change_24h_pct'] ?? null );
	$pcls  = bdd2_cls( $price['change_24h_pct'] ?? null );
	$asof_ts = bdd_ts( $s['data_as_of'] ?? '' );
	$asof  = $asof_ts ? gmdate( 'H:i', $asof_ts ) . ' UTC' : '–';
	$stale = ! empty( $s['delayed'] ) || ( $asof_ts && $now - $asof_ts > 45 * 60 );
	$upd   = $stale ? 'Data delayed · last updated ' . $asof : 'Last updated ' . $asof;
	$attr  = bdd2_u( $s['attribution']['url'] ?? '', 'https://www.coingecko.com/' );
	$sol   = '';
	foreach ( array_slice( (array) $ctx['chain_posts'], 0, 4 ) as $p ) {
		$sol .= '<li><a href="' . esc_url( $p['url'] ?? '' ) . '" data-read>' . bdd2_e( $p['title'] ?? '' ) . '</a></li>';
	}
	$facts = wp_json_encode( bdd2_facts( $s ) );
	$hmap  = array();   // holder trends for desk tokens, used by the token checker
	foreach ( array_merge( (array) ( $s['movers']['gainers'] ?? array() ), (array) ( $s['movers']['losers'] ?? array() ), (array) ( $s['hot_pools'] ?? array() ) ) as $r ) {
		$t = (string) ( $r['token'] ?? '' ); $h = $r['holders'] ?? null;
		if ( preg_match( '/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $t ) && is_array( $h ) && ! empty( $h['note'] ) ) {
			$hmap[ $t ] = array( 'verdict' => (string) ( $h['verdict'] ?? '' ), 'note' => (string) $h['note'], 'as_of' => (string) ( $h['as_of'] ?? '' ) );
		}
	}
	$hjson = wp_json_encode( (object) $hmap );

	ob_start();
	?>
<section class="bdd2 stage<?php echo $stale ? ' is-stale' : ''; ?>" id="desk" data-api="<?php echo esc_url( $api ); ?>">
 <div class="scene" id="scene">
  <?php echo $room; // escaped above ?>
  <div class="hud"><h1>The Desk<span class="sr">: <?php echo esc_html( $ctx['h1'] ?? '' ); ?></span></h1><span>Solana</span><span class="live"><i></i><?php echo esc_html( $upd ); ?></span><span class="sp"></span><button class="btn" id="solo" type="button" aria-pressed="false">Big screen</button></div>

  <div class="prop plant"><img src="<?php echo esc_url( $art . 'plant.webp' ); ?>" alt=""></div>

  <section class="mon mon--v" aria-label="Solana vitals">
   <div class="scr term vits">
    <div class="hd"><b>Solana</b><span class="k">vitals</span></div>
    <div class="sc"><?php echo bdd2_vitals( $s ); // escaped inside ?></div>
    <p class="ft">Data: <a href="<?php echo $attr; // escaped ?>" target="_blank" rel="noopener">CoinGecko</a> · Solana RPC</p>
   </div>
  </section>

  <section class="mon mon--n" aria-label="BlockDesk newsroom">
   <div class="scr news">
    <div class="bar"><b>Blockdesk News.</b><span>The Wire</span></div>
    <div class="sc">
     <ul><?php echo bdd2_news( $ctx['posts'], $now ); // escaped inside ?></ul>
     <?php if ( $sol ) : ?><h4>Solana on BlockDesk</h4><ul class="sol"><?php echo $sol; // escaped above ?></ul><?php endif; ?>
    </div>
    <article class="reader" id="reader" aria-live="polite"></article>
   </div>
  </section>

  <section class="mon mon--t" aria-label="Solana market terminal">
   <div class="scr term term--main">
    <div class="t-top"><b>SOL</b><span class="px"><?php echo $px; // escaped ?></span><span class="<?php echo $pcls; ?>"><?php echo esc_html( $chg ); ?></span><span>24h</span>
     <span class="lv"><i></i><?php echo esc_html( strtolower( $upd[0] ) . substr( $upd, 1 ) ); ?></span><a class="cg" href="<?php echo $attr; // escaped ?>" target="_blank" rel="noopener">Data powered by <img src="<?php echo esc_url( $art . 'coingecko-lockup.svg' ); ?>" alt="CoinGecko" width="1000" height="219"></a></div>
    <nav class="tabs" role="tablist" aria-label="Terminal views">
     <button type="button" role="tab" data-tab="today" aria-selected="true">Today</button>
     <button type="button" role="tab" data-tab="mood" aria-selected="false">Market mood</button>
     <button type="button" role="tab" data-tab="check" aria-selected="false">Check a token</button>
     <button type="button" role="tab" data-tab="score" aria-selected="false">Track record</button>
     <button type="button" role="tab" data-tab="watch" aria-selected="false">Watchlist <i class="badge" id="wbadge" hidden></i></button>
     <span class="tip">Tap any <span class="ex-demo">dotted word</span> to see what it means</span>
    </nav>
    <div class="pane is-on" data-pane="today" role="tabpanel">
     <?php echo bdd2_three( $I, $s ); // escaped inside ?>
     <div class="cols">
      <div class="col">
       <h3><span class="ex h" data-ex="movers" tabindex="0" role="button">Biggest movers 24h</span> <span>Solana tokens over $10M · <i class="hint">tap ☆ to follow</i></span></h3>
       <div class="sc"><?php echo bdd2_movers( $s ); // escaped inside ?>
        <p class="key">Tap ☆ to follow a coin in your Watchlist. Headlines that name the token in the last 24 h. A headline is not proof of why a price moved. Stablecoins and wrapped tokens are left out.</p></div>
      </div>
      <div class="col">
       <h3><span class="ex h" data-ex="pool" tabindex="0" role="button">Hot on-chain</span> <span>trending Solana pools · GeckoTerminal · <i class="hint">tap ☆ to follow</i></span></h3>
       <div class="sc"><?php echo bdd2_pools( $s ); // escaped inside ?>
        <p class="key"><span class="ex" data-ex="risk" tabindex="0" role="button">Risk</span> is read from the numbers only: pool size, age, valuation and selling. Not advice.</p>
        <div class="legend"><span><span class="risk risk--high">High</span> 2+ warning signs</span><span><span class="risk risk--caution">Caution</span> 1 sign</span><span><span class="risk risk--lower">Lower</span> none</span></div></div>
      </div>
     </div>
    </div>
    <div class="pane" data-pane="mood" role="tabpanel" hidden><?php echo bdd2_mood( $I ); // escaped inside ?></div>
    <div class="pane" data-pane="check" role="tabpanel" hidden>
     <div class="chk">
      <h4>Check any Solana token</h4>
      <p class="lede">Paste a Solana token address, or type a name. We read the live numbers and explain each warning sign in plain English.</p>
      <form class="chk-f" id="chkf" autocomplete="off">
       <input id="chkq" type="text" placeholder="Token address or name, e.g. BONK" aria-label="Token address or name" spellcheck="false">
       <button class="btn btn--go" type="submit">Check</button>
      </form>
      <p class="try">Try: <button type="button" data-q="BONK">BONK</button> <button type="button" data-q="JUP">JUP</button> <button type="button" data-q="WIF">WIF</button> <button type="button" data-q="SKRbvo6Gf7GondiT3BbTfuRDPqLWei4j2Qy2NPGZhW3">SKR (Seeker)</button></p>
      <div id="chkout" data-holders="<?php echo esc_attr( $hjson ); ?>" class="chk-out" aria-live="polite"></div>
     </div>
    </div>
    <div class="pane" data-pane="score" role="tabpanel" hidden><?php echo bdd2_score( $I ); // escaped inside ?></div>
    <div class="pane" data-pane="watch" role="tabpanel" hidden>
     <div class="wl">
      <div class="wl-head"><h4>Your watchlist</h4><button class="btn" id="wref" type="button">Refresh prices</button></div>
      <p class="lede">Saved in this browser only, no account needed. Anything that moved 10% or more since you added it gets an alert here.</p>
      <div id="wlout"></div>
     </div>
    </div>
    <div class="t-foot"><span>Every number comes from a recorded API response.</span><span>Prices &amp; market mood: CoinGecko · Pools &amp; token checks: GeckoTerminal · Speed: Solana RPC</span></div>
   </div>
  </section>

  <div class="prop mascot" id="mascot" title="Tap me"><img src="<?php echo esc_url( $art . 'monster-h15.webp' ); ?>" alt="The BlockDesk monster"></div>
  <div class="bubble" id="bubble" data-facts="<?php echo esc_attr( $facts ); ?>"><svg class="cloud" viewBox="0 0 200 110" preserveAspectRatio="none" aria-hidden="true"><path class="sh" d="M30,90 C10,90 5,70 20,62 C8,50 18,30 40,35 C42,16 70,10 84,24 C94,8 126,8 134,26 C150,14 180,22 174,44 C194,48 196,76 176,82 C180,99 152,105 139,93 C129,107 97,107 88,95 C76,106 46,105 44,92 C40,94 34,93 30,90 Z"/><path class="fg" d="M30,90 C10,90 5,70 20,62 C8,50 18,30 40,35 C42,16 70,10 84,24 C94,8 126,8 134,26 C150,14 180,22 174,44 C194,48 196,76 176,82 C180,99 152,105 139,93 C129,107 97,107 88,95 C76,106 46,105 44,92 C40,94 34,93 30,90 Z"/></svg><span class="bt"></span></div>
  <div class="explain" id="explain" role="dialog" aria-live="polite" hidden></div>
 </div>
</section>
	<?php
	return ob_get_clean();
}
