<?php
/**
 * Formatting helpers. Pure functions: no WordPress calls except escaping in callers.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const BDD_MINUS = "\u{2212}";

/** Money with a sensible precision: $40.35B, $9.17M, $145.0K, $68.05, $0.000245 */
function bdd_usd( $v, $compact = true ) {
	if ( ! is_numeric( $v ) ) { return "\u{2014}"; }
	$v   = (float) $v;
	$neg = $v < 0;
	$a   = abs( $v );
	if ( $compact && $a >= 1e12 ) { $s = number_format( $a / 1e12, 2 ) . 'T'; }
	elseif ( $compact && $a >= 1e9 ) { $s = number_format( $a / 1e9, 2 ) . 'B'; }
	elseif ( $compact && $a >= 1e6 ) { $s = number_format( $a / 1e6, 2 ) . 'M'; }
	elseif ( $compact && $a >= 1e5 ) { $s = number_format( $a / 1e3, 0 ) . 'K'; }
	elseif ( $compact && $a >= 1e4 ) { $s = number_format( $a / 1e3, 1 ) . 'K'; }
	elseif ( $a >= 1 ) { $s = number_format( $a, 2 ); }
	elseif ( $a == 0 ) { $s = '0.00'; }
	else {
		// Four significant digits for sub-dollar prices.
		$digits = max( 2, (int) ceil( -log10( $a ) ) + 3 );
		$s      = rtrim( rtrim( number_format( $a, min( $digits, 12 ), '.', '' ), '0' ), '.' );
	}
	return ( $neg ? BDD_MINUS : '' ) . '$' . $s;
}

/** Signed percent with a real minus sign: +0.29% / −6.33% */
function bdd_pct( $p, $dp = 2 ) {
	if ( ! is_numeric( $p ) ) { return "\u{2014}"; }
	$p = (float) $p;
	$s = number_format( abs( $p ), $dp );
	if ( (float) $s == 0.0 ) { return '0.' . str_repeat( '0', $dp ) . '%'; }
	return ( $p > 0 ? '+' : BDD_MINUS ) . $s . '%';
}

/** CSS class for a change: up / dn / flat */
function bdd_dir( $p ) {
	if ( ! is_numeric( $p ) || round( (float) $p, 2 ) == 0 ) { return 'flat'; }
	return $p > 0 ? 'up' : 'dn';
}

function bdd_num( $v, $dp = 0 ) {
	return is_numeric( $v ) ? number_format( (float) $v, $dp ) : "\u{2014}";
}

/** ISO-8601 UTC string -> unix seconds, or 0 */
function bdd_ts( $iso ) {
	if ( ! is_string( $iso ) || $iso === '' ) { return 0; }
	$t = strtotime( $iso );
	return $t ? $t : 0;
}

/** Site-local clock time, e.g. "14:10, 4 Dec" (GMT+7 from WordPress settings) */
function bdd_local_time( $ts, $gmt_offset, $with_date = true ) {
	if ( ! $ts ) { return "\u{2014}"; }
	$local = $ts + (int) round( (float) $gmt_offset * 3600 );
	return gmdate( $with_date ? 'H:i, j M' : 'H:i', $local );
}

/** Short timezone label for the site offset: ICT for +7, else UTC±n */
function bdd_tz_label( $gmt_offset ) {
	$o = (float) $gmt_offset;
	if ( $o == 7.0 ) { return 'ICT'; }
	if ( $o == 0.0 ) { return 'UTC'; }
	return 'UTC' . ( $o > 0 ? '+' : BDD_MINUS ) . rtrim( rtrim( number_format( abs( $o ), 1 ), '0' ), '.' );
}

/** Rough "x ago" used only as server fallback for feed items. */
function bdd_ago( $ts, $now ) {
	if ( ! $ts ) { return ''; }
	$d = max( 0, $now - $ts );
	if ( $d < 3600 ) { return max( 1, (int) floor( $d / 60 ) ) . ' min ago'; }
	if ( $d < 86400 ) { return (int) floor( $d / 3600 ) . ' h ago'; }
	$days = (int) floor( $d / 86400 );
	return $days === 1 ? 'yesterday' : $days . ' days ago';
}

/** Human label for a risk flag key. */
function bdd_flag_label( $flag ) {
	$map = array(
		'low_liquidity'         => 'Low liquidity',
		'new_pool'              => 'New pool',
		'high_fdv_vs_liquidity' => 'FDV ≫ liquidity',
		'heavy_selling'         => 'Heavy selling',
	);
	return isset( $map[ $flag ] ) ? $map[ $flag ] : '';
}

function bdd_flag_title( $flag ) {
	$map = array(
		'low_liquidity'         => 'Less than $50k of liquidity: prices can swing hard on small trades',
		'new_pool'              => 'Pool created in the last 24 hours',
		'high_fdv_vs_liquidity' => 'Fully diluted value is more than 100 times the pool liquidity',
		'heavy_selling'         => 'More than twice as many sells as buys in the last hour',
	);
	return isset( $map[ $flag ] ) ? $map[ $flag ] : '';
}

/** Pretty DEX name from a GeckoTerminal dex id. */
function bdd_dex_name( $id ) {
	$map = array(
		'raydium' => 'Raydium', 'raydium-clmm' => 'Raydium CLMM', 'orca' => 'Orca',
		'meteora' => 'Meteora', 'meteora-damm-v2' => 'Meteora DAMM', 'pumpswap' => 'PumpSwap',
		'lifinity' => 'Lifinity', 'phoenix' => 'Phoenix', 'fluxbeam' => 'FluxBeam',
	);
	$id = (string) $id;
	return isset( $map[ $id ] ) ? $map[ $id ] : ucwords( str_replace( array( '-', '_' ), ' ', $id ) );
}

/** Short flag tag for tight screens; the sticky note on the desk explains each one. */
function bdd_flag_short( $flag ) {
	$map = array(
		'low_liquidity'         => 'Low liq',
		'new_pool'              => 'New',
		'high_fdv_vs_liquidity' => 'FDV ≫ liq',
		'heavy_selling'         => 'Sell-off',
	);
	return isset( $map[ $flag ] ) ? $map[ $flag ] : '';
}
