<?php
/**
 * /the-monster/: the BlockDesk monster and the rights notice. Linked only from the footer, kept out of search results.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const BDD_MONSTER_NOTICE_DATE = '7 December 2026';

function bdd_is_monster_page() {
	return get_query_var( 'bdd_view' ) === 'monster';
}

add_action( 'init', function () {
	add_rewrite_rule( '^the-monster/?$', 'index.php?bdd_view=monster', 'top' );
} );

add_action( 'wp', function () {
	if ( ! bdd_is_monster_page() ) { return; }
	remove_all_actions( 'rank_math/head' );
	remove_action( 'wp_head', 'rel_canonical' );
	add_filter( 'wp_robots', function () { return array( 'noindex' => true, 'nofollow' => true ); }, 999 );
	add_filter( 'rank_math/frontend/robots', function () { return array( 'index' => 'noindex', 'follow' => 'nofollow' ); }, 999 );
	add_filter( 'pre_get_document_title', function () { return 'The BlockDesk monster | ' . get_bloginfo( 'name' ); }, 1000 );
} );

add_action( 'template_redirect', function () {
	if ( ! bdd_is_monster_page() ) { return; }
	global $wp_query;
	$wp_query->is_404  = false;
	$wp_query->is_home = false;
	status_header( 200 );
	header( 'X-Robots-Tag: noindex, nofollow' );
	wp_enqueue_style( 'blockdesk-monster', BDD_URL . 'assets/monster.css', array(), BDD_VER );
	get_header();
	echo bdd_monster_page( BDD_URL . 'assets/art/monster-h15.webp', home_url( '/desk/solana/' ) ); // escaped inside
	get_footer();
	exit;
}, 0 );

function bdd_monster_page( $img, $desk_url ) {
	ob_start();
	?>
<article class="bdd-monster">
 <div class="bdd-monster__art"><img src="<?php echo esc_url( $img ); ?>" alt="The BlockDesk monster, wearing a BlockDesk News paper hat" width="600" height="721"></div>
 <div class="bdd-monster__text">
  <p class="bdd-monster__kicker">About us</p>
  <h1>Meet the BlockDesk monster</h1>
  <p>He is the mascot of BlockDesk News. He lives at <a href="<?php echo esc_url( $desk_url ); ?>">The Desk</a>, wears a hat folded from our own newspaper, and keeps an eye on the market with you. Tap him on The Desk and he tells you something useful.</p>

  <h2>Ownership and rights</h2>
  <p>The BlockDesk monster character belongs to BlockDesk News. That covers his name, his design and look, his poses, his hats and every picture or animation of him. <strong>BlockDesk News reserves all rights</strong> in the character.</p>
  <p>Nobody may copy, reproduce, imitate, adapt, sell or use the BlockDesk monster, or a character made to look like him, for any purpose, paid or free, without our written permission.</p>
  <p>Anyone found using, copying or imitating the character without permission may face legal action, including claims for damages and licence fees.</p>
  <p>To ask for permission, write to <a href="mailto:info@blockdesk.news">info@blockdesk.news</a>.</p>
  <p class="bdd-monster__date">&copy; 2026 BlockDesk News. All rights reserved. Notice dated <?php echo esc_html( BDD_MONSTER_NOTICE_DATE ); ?>.</p>
 </div>
</article>
	<?php
	return ob_get_clean();
}
