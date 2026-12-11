<?php
/**
 * Glass Home.
 *
 * @package wpbot-chatbot
 *
 * @var array $data Home data (Glass_Data::home()).
 */

use QuantumCloud\Chatbot\Admin\Glass\Glass_Data;

defined( 'ABSPATH' ) || exit;

$qcld_wpbot_chat_g_conv   = $data['conversations'];
$qcld_wpbot_chat_g_checks = (array) $data['checks'];
if ( ! $data['store'] ) {
	$qcld_wpbot_chat_g_checks[] = array(
		'id'    => 'store',
		'label' => __( 'WooCommerce', 'chatbot' ),
		'done'  => false,
	);
}
$qcld_wpbot_chat_g_done  = count( array_filter( wp_list_pluck( $qcld_wpbot_chat_g_checks, 'done' ) ) );
$qcld_wpbot_chat_g_total = max( 1, count( $qcld_wpbot_chat_g_checks ) );
$qcld_wpbot_chat_g_next  = '';
$qcld_wpbot_chat_g_go    = $data['links']['settings'];
foreach ( $qcld_wpbot_chat_g_checks as $qcld_wpbot_chat_g_check ) {
	if ( empty( $qcld_wpbot_chat_g_check['done'] ) ) {
		$qcld_wpbot_chat_g_next = (string) $qcld_wpbot_chat_g_check['label'];
		$qcld_wpbot_chat_g_go   = $data['links']['setup'][ $qcld_wpbot_chat_g_check['id'] ?? '' ] ?? $qcld_wpbot_chat_g_go;
		break;
	}
}
$qcld_wpbot_chat_g_shop   = (array) $data['shop'];
$qcld_wpbot_chat_g_series = ! empty( $qcld_wpbot_chat_g_shop['series'] ) ? (array) $qcld_wpbot_chat_g_shop['series'] : ( isset( $qcld_wpbot_chat_g_conv['series'] ) ? (array) $qcld_wpbot_chat_g_conv['series'] : array() );
$qcld_wpbot_chat_g_path   = Glass_Data::path( $qcld_wpbot_chat_g_series );
$qcld_wpbot_chat_g_delta  = ( isset( $qcld_wpbot_chat_g_conv['now'], $qcld_wpbot_chat_g_conv['prev'] ) && null !== $qcld_wpbot_chat_g_conv['now'] && (int) $qcld_wpbot_chat_g_conv['prev'] > 0 ) ? (int) round( ( $qcld_wpbot_chat_g_conv['now'] - $qcld_wpbot_chat_g_conv['prev'] ) * 100 / $qcld_wpbot_chat_g_conv['prev'] ) : null;
?>
<div class="qcld-glass qcld-glass--home" data-qa-skip>
	<main class="qg-main">
		<header class="qg-card qg-bar">
			<div class="qg-grow">
				<h1>
				<?php
				/* translators: %s: the user's name. */
				echo esc_html( '' !== $data['name'] ? sprintf( __( 'Hello, %s', 'chatbot' ), $data['name'] ) : __( 'Hello', 'chatbot' ) );
				?>
				</h1>
				<p class="qg-muted"><?php esc_html_e( 'How your shopping assistant is doing.', 'chatbot' ); ?></p>
			</div>
			<a class="qg-btn qg-btn-accent" href="<?php echo esc_url( $data['links']['preview'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview chat', 'chatbot' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'chatbot' ); ?></span></a>
		</header>

		<section class="qg-grid qg-grid-3">
			<div class="qg-card qg-live qg-span-2">
				<span class="qg-dot<?php echo $data['live'] ? ' is-on' : ''; ?>" aria-hidden="true"></span>
				<div class="qg-grow">
					<div class="qg-k"><?php esc_html_e( 'On your store', 'chatbot' ); ?></div>
					<div class="qg-title" data-qg-live-text><?php echo $data['live'] ? esc_html( Glass_Data::live_text() ) : esc_html__( 'The chatbot is off on your store', 'chatbot' ); ?></div>
					<p class="qg-muted">
						<?php
						$qcld_wpbot_chat_g_bits   = array();
						$qcld_wpbot_chat_g_bits[] = $data['shopping'] ? __( 'Chat shopping is on.', 'chatbot' ) : ( $data['store'] ? __( 'Chat shopping is off.', 'chatbot' ) : __( 'WooCommerce is not active.', 'chatbot' ) );
						$qcld_wpbot_chat_g_bits[] = $data['ai_ready'] ? __( 'AI answers are ready.', 'chatbot' ) : __( 'No AI connected: answers come from your FAQ and pages.', 'chatbot' );
						echo esc_html( implode( ' ', $qcld_wpbot_chat_g_bits ) );
						?>
					</p>
				</div>
				<button type="button" class="qg-switch" role="switch" aria-checked="<?php echo $data['live'] ? 'true' : 'false'; ?>" data-qg-save="live" aria-label="<?php esc_attr_e( 'Chatbot on', 'chatbot' ); ?>"><span></span></button>
			</div>
			<div class="qg-card qg-setup">
				<?php $qcld_wpbot_chat_g_dash = round( 94.2 * $qcld_wpbot_chat_g_done / $qcld_wpbot_chat_g_total, 1 ); ?>
				<svg width="76" height="76" viewBox="0 0 36 36" role="img" aria-label="<?php /* translators: 1: steps done, 2: all steps. */ echo esc_attr( sprintf( __( 'Setup: %1$d of %2$d done', 'chatbot' ), $qcld_wpbot_chat_g_done, $qcld_wpbot_chat_g_total ) ); ?>"><circle cx="18" cy="18" r="15" fill="none" stroke="rgba(160,64,141,.15)" stroke-width="4"/><circle cx="18" cy="18" r="15" fill="none" stroke="var(--qg-accent)" stroke-width="4" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr( $qcld_wpbot_chat_g_dash . ' 94.2' ); ?>" transform="rotate(-90 18 18)"/><text x="18" y="21" text-anchor="middle" font-size="9" font-weight="700" fill="currentColor"><?php echo esc_html( $qcld_wpbot_chat_g_done . '/' . $qcld_wpbot_chat_g_total ); ?></text></svg>
				<div>
					<div class="qg-k"><?php esc_html_e( 'Setup', 'chatbot' ); ?></div>
					<div class="qg-strong"><?php echo '' !== $qcld_wpbot_chat_g_next ? esc_html( $qcld_wpbot_chat_g_next ) : esc_html__( 'All done', 'chatbot' ); ?></div>
					<?php if ( '' !== $qcld_wpbot_chat_g_next ) : ?>
						<a href="<?php echo esc_url( $qcld_wpbot_chat_g_go ); ?>"><?php esc_html_e( 'Continue', 'chatbot' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</section>

		<section class="qg-grid qg-grid-4" aria-label="<?php esc_attr_e( 'Numbers', 'chatbot' ); ?>">
			<div class="qg-card qg-stat"><div class="qg-k"><?php esc_html_e( 'Conversations, 24 h', 'chatbot' ); ?></div><div class="qg-num"><?php echo esc_html( Glass_Data::number( $qcld_wpbot_chat_g_conv['now'] ?? null ) ); ?></div><div class="qg-sub"><?php echo null === $qcld_wpbot_chat_g_delta ? '&nbsp;' : esc_html( sprintf( /* translators: %s: change in percent. */ __( '%s vs the day before', 'chatbot' ), ( $qcld_wpbot_chat_g_delta > 0 ? '+' : '' ) . $qcld_wpbot_chat_g_delta . '%' ) ); ?></div></div>
			<?php if ( isset( $qcld_wpbot_chat_g_shop['sales'] ) ) : ?>
				<div class="qg-card qg-stat"><div class="qg-k"><?php esc_html_e( 'Sales from chat, 30 days', 'chatbot' ); ?></div><div class="qg-num"><?php echo esc_html( ( $qcld_wpbot_chat_g_shop['currency'] ?? '' ) . Glass_Data::number( $qcld_wpbot_chat_g_shop['sales'] ) ); ?></div><div class="qg-sub"><?php echo esc_html( sprintf( /* translators: %s: orders. */ __( '%s orders', 'chatbot' ), Glass_Data::number( $qcld_wpbot_chat_g_shop['orders'] ?? null ) ) ); ?></div></div>
				<div class="qg-card qg-stat"><div class="qg-k"><?php esc_html_e( 'Added to cart, 30 days', 'chatbot' ); ?></div><div class="qg-num"><?php echo esc_html( Glass_Data::number( $qcld_wpbot_chat_g_shop['carts'] ?? null ) ); ?></div><div class="qg-sub">&nbsp;</div></div>
			<?php else : ?>
				<div class="qg-card qg-stat"><div class="qg-k"><?php esc_html_e( 'AI answers, 24 h', 'chatbot' ); ?></div><div class="qg-num"><?php echo esc_html( Glass_Data::number( $data['answers']['now'] ?? null ) ); ?></div><div class="qg-sub">&nbsp;</div></div>
				<div class="qg-card qg-stat"><div class="qg-k"><?php esc_html_e( 'Resolved by the bot, 7 days', 'chatbot' ); ?></div><div class="qg-num"><?php echo null === ( $data['resolved']['rate'] ?? null ) ? '–' : esc_html( (int) $data['resolved']['rate'] . '%' ); ?></div><div class="qg-sub">&nbsp;</div></div>
			<?php endif; ?>
			<div class="qg-card qg-stat"><div class="qg-k"><?php esc_html_e( 'Leads', 'chatbot' ); ?></div><div class="qg-num"><?php echo esc_html( Glass_Data::number( $data['leads']['total'] ?? null ) ); ?></div><div class="qg-sub"><?php echo null === ( $data['leads']['day'] ?? null ) ? '&nbsp;' : esc_html( sprintf( /* translators: %s: leads today. */ __( '%s today', 'chatbot' ), Glass_Data::number( $data['leads']['day'] ) ) ); ?></div></div>
		</section>

		<section class="qg-grid qg-grid-3">
			<div class="qg-card qg-span-2">
				<h2><?php echo ! empty( $qcld_wpbot_chat_g_shop['series'] ) ? esc_html__( 'Sales from chat, last 30 days', 'chatbot' ) : esc_html__( 'Conversations, last 24 hours', 'chatbot' ); ?></h2>
				<?php if ( '' !== $qcld_wpbot_chat_g_path ) : ?>
					<svg class="qg-chart" viewBox="0 0 600 180" preserveAspectRatio="none" role="img" aria-label="<?php esc_attr_e( 'Chart', 'chatbot' ); ?>"><path d="<?php echo esc_attr( $qcld_wpbot_chat_g_path . ' L600 180 L0 180 Z' ); ?>" class="qg-chart-fill"/><path d="<?php echo esc_attr( $qcld_wpbot_chat_g_path ); ?>" class="qg-chart-line"/></svg>
				<?php else : ?>
					<p class="qg-empty"><?php esc_html_e( 'The chart fills in as shoppers chat.', 'chatbot' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="qg-card">
				<h2><?php esc_html_e( 'Shoppers look at', 'chatbot' ); ?></h2>
				<?php if ( $data['products'] ) : ?>
					<?php $qcld_wpbot_chat_g_top = max( 1, max( wp_list_pluck( $data['products'], 'views' ) ) ); ?>
					<ul class="qg-bars">
						<?php foreach ( array_slice( $data['products'], 0, 5 ) as $qcld_wpbot_chat_g_p ) : ?>
							<li><div class="qg-row"><a href="<?php echo esc_url( $qcld_wpbot_chat_g_p['url'] ); ?>"><?php echo esc_html( $qcld_wpbot_chat_g_p['name'] ); ?></a><span class="qg-muted"><?php echo esc_html( number_format_i18n( (int) $qcld_wpbot_chat_g_p['views'] ) ); ?></span></div><div class="qg-meter"><i style="width:<?php echo esc_attr( (string) max( 4, round( 100 * (int) $qcld_wpbot_chat_g_p['views'] / $qcld_wpbot_chat_g_top ) ) ); ?>%"></i></div></li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="qg-empty"><?php esc_html_e( 'The products shoppers view and ask about appear here.', 'chatbot' ); ?></p>
				<?php endif; ?>
			</div>
		</section>

		<section class="qg-grid qg-grid-3">
			<div class="qg-card">
				<div class="qg-row"><h2><?php esc_html_e( 'Latest conversations', 'chatbot' ); ?></h2>
				<?php
				if ( $data['links']['inbox'] ) :
					?>
					<a href="<?php echo esc_url( $data['links']['inbox'] ); ?>"><?php esc_html_e( 'See all', 'chatbot' ); ?></a><?php endif; ?></div>
				<?php if ( $data['recent'] ) : ?>
					<ul class="qg-list">
						<?php foreach ( $data['recent'] as $qcld_wpbot_chat_g_r ) : ?>
							<li class="qg-pill-row"><span class="qg-grow" title="<?php echo esc_attr( $qcld_wpbot_chat_g_r['text'] ); ?>">“<?php echo esc_html( $qcld_wpbot_chat_g_r['text'] ); ?>”</span><span class="qg-muted"><?php echo esc_html( $qcld_wpbot_chat_g_r['when'] ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="qg-empty"><?php esc_html_e( 'No conversations in the last 7 days yet.', 'chatbot' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="qg-card qg-stack">
				<div class="qg-k"><?php esc_html_e( 'Knowledge', 'chatbot' ); ?></div>
				<div class="qg-title">
				<?php
				echo null === $data['kb'] ? esc_html__( 'Knowledge base', 'chatbot' ) : esc_html(
					sprintf(
						/* translators: %s: number of sources. */
						_n( '%s source learned', '%s sources learned', (int) $data['kb'], 'chatbot' ),
						number_format_i18n( (int) $data['kb'] )
					)
				);
				?>
				</div>
				<p class="qg-muted"><?php esc_html_e( 'Products, pages and FAQ the chatbot answers from.', 'chatbot' ); ?></p>
				<a class="qg-btn qg-btn-ghost" href="<?php echo esc_url( $data['links']['knowledge'] ); ?>"><?php esc_html_e( 'Open Knowledge', 'chatbot' ); ?></a>
			</div>
			<?php if ( $data['links']['studio'] ) : ?>
				<div class="qg-card qg-stack qg-tint">
					<div class="qg-k"><?php esc_html_e( 'AI Studio', 'chatbot' ); ?></div>
					<div class="qg-title"><?php esc_html_e( 'New product photos and videos', 'chatbot' ); ?></div>
					<p class="qg-muted"><?php esc_html_e( 'Replace backgrounds, place products in scenes, make a short video.', 'chatbot' ); ?></p>
					<a class="qg-btn qg-btn-dark" href="<?php echo esc_url( $data['links']['studio'] ); ?>"><?php esc_html_e( 'Open AI Studio', 'chatbot' ); ?></a>
				</div>
			<?php endif; ?>
			<?php
			/**
			 * More cards at the end of the glass Home (WoowBot Free: the WoowBot Pro card).
			 */
			do_action( 'qcld_wpbot_chat/glass_home_end' );
			?>
		</section>
	</main>
	<div class="qg-toast" role="status" aria-live="polite"></div>
</div>
