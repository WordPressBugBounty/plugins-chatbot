<?php
/**
 * The chat window (one markup for every design; owner, 20 November 2026).
 *
 * Every ID, class and hook below that starts with "wp-chatbot-", "qcld-" or "wpbot" is used by
 * the conversation script or an add-on (voice, live chat, forms, start screen, store,
 * Multi-Language) and must stay. New parts use the "qcw" prefix.
 *
 * Variables: $data (Window_Render::data(), filtered by qcld_wpbot_chat/window_data).
 *
 * @package QuantumCloud\Chatbot
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- included inside Window_Render::output(), so the variables are local; the hook names are the add-ons' existing ones and must not change.

$qcw_menu   = $data['menu'];
$qcw_items  = array_filter(
	array(
		'new'      => $qcw_menu['new'],
		'email'    => $qcw_menu['email'] && $data['transcript'],
		'download' => $qcw_menu['download'],
		'sound'    => $qcw_menu['sound'],
		'text'     => $qcw_menu['text'],
		'lang'     => $qcw_menu['lang'],
		'person'   => $qcw_menu['person'],
		'links'    => ! empty( $data['links'] ),
	)
);
$qcw_guide  = $data['guide'];
$qcw_flags  = array_keys( array_filter( array_intersect_key( $qcw_guide, array_flip( array( 'page', 'tryask', 'composer', 'ghost', 'nudge' ) ) ) ) );
$qcw_bottom = '';
if ( $data['bottom_menu'] && class_exists( '\QuantumCloud\Chatbot\Menu\Menu_Items' ) ) {
	$qcw_bottom = str_replace( ' data-qcld-menu="1"', '', \QuantumCloud\Chatbot\Menu\Menu_Items::render() );
}
if ( 'embedded' === $data['context'] ) {
	// On a page ([wpbot-page]): the conversation script's page path looks for this container (the app has its own).
	$qcw_style = '';
	if ( ! empty( $data['width'] ) ) {
		// !important: themes style this container (one gave it max-width:1140px !important).
		$qcw_style .= 'max-width:' . $data['width'] . ' !important;margin-inline:auto !important;--qcw-embed-w:' . $data['width'] . ';';
	}
	if ( ! empty( $data['height'] ) ) {
		// This window's height (the shortcode's height="…"), instead of the design's (at most 640px).
		$qcw_style .= '--qcw-embed-h:' . $data['height'] . ';';
	}
	echo '<div id="wp-chatbot-shortcode-template-container" class="wp-chatbot-shortcode-template-container chatbot-shortcode-template-01 qcw-page' . ( ! empty( $data['full'] ) ? ' qcw-page-full' : '' ) . '"' . ( '' !== $qcw_style ? ' style="' . esc_attr( $qcw_style ) . '"' : '' ) . '>';
	if ( ! empty( $data['scope'] ) ) {
		// This window's own design: its colour tokens apply inside this container only.
		echo '<style>' . str_replace( '.qcw', '#wp-chatbot-shortcode-template-container .qcw', $data['scope'] ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from checked hex colours and numbers only.
	}
}
?>
<div id="wp-chatbot-ball-container" role="region" aria-label="<?php echo esc_attr__( 'Chat', 'chatbot' ); ?>"<?php echo ! empty( $data['lang'] ) ? ' lang="' . esc_attr( $data['lang'] ) . '" dir="' . esc_attr( isset( $data['dir'] ) ? $data['dir'] : 'ltr' ) . '"' : ''; ?> class="wp-chatbot-template-01 <?php echo esc_attr( implode( ' ', $data['classes'] ) ); ?>" data-qcw-mode="<?php echo esc_attr( $data['mode'] ); ?>" data-qcw-design="<?php echo esc_attr( $data['theme']['design'] ); ?>" data-qcw-side="<?php echo esc_attr( $data['theme']['side'] ); ?>" data-qcw-open="<?php echo esc_attr( $data['theme']['motion']['open'] ); ?>" data-qcw-send="<?php echo esc_attr( $data['theme']['motion']['send'] ); ?>" data-qcw-tip="<?php echo $data['theme']['guide']['tip'] ? '1' : '0'; ?>" data-qcw-guide="<?php echo esc_attr( implode( ',', $qcw_flags ) ); ?>"<?php echo $qcw_guide['phrases'] ? ' data-qcw-phrases="' . esc_attr( wp_json_encode( $qcw_guide['phrases'] ) ) . '"' : ''; ?><?php echo ! empty( $qcw_guide['asks'] ) ? ' data-qcw-ask="' . esc_attr( wp_json_encode( array_values( $qcw_guide['asks'] ) ) ) . '"' : ''; ?>>

	<?php do_action( 'render_start_menu' ); ?>
	<div class="wpbot-saas-live-chat"></div>
	<div class="wp-chatbot-container">
		<?php
		// The product details panel (chat shopping: Store\Store_Front, when a store is active).
		do_action( 'qcld_wpwc_product_details_woocommerce' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- existing hook name.
		?>
		<div id="wp-chatbot-board-container" class="wp-chatbot-board-container qcw-board<?php echo $data['floating'] ? '' : ' active-chat-board'; ?>" role="dialog" aria-label="<?php echo esc_attr( $data['name'] ); ?>">
			<div class="qcw-amb" aria-hidden="true"><i></i><i></i><i></i></div>
			<div class="wp-chatbot-header qcw-head">
				<span class="qcw-av" aria-hidden="true"><img src="<?php echo esc_url( $data['agent'] ); ?>" alt="" loading="lazy" decoding="async"></span>
				<span class="qcw-id"><span class="qcw-name"><?php echo esc_html( $data['name'] ); ?></span></span>
				<?php do_action( 'render_back_to_menu_button' ); ?>
				<span class="qcw-btns">
					<?php if ( $qcw_items ) : ?>
						<button type="button" class="qcw-ib qcw-more" aria-label="<?php echo esc_attr( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'more_options' ) ); ?>" aria-haspopup="menu" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/></svg></button>
					<?php endif; ?>
					<?php if ( $data['floating'] && ! empty( $data['theme']['expand'] ) ) : ?>
						<button type="button" class="qcw-ib qcw-expand" aria-pressed="false" aria-label="<?php echo esc_attr__( 'Expand the chat to full screen', 'chatbot' ); ?>" title="<?php echo esc_attr__( 'Expand the chat to full screen', 'chatbot' ); ?>" data-restore="<?php echo esc_attr__( 'Restore the chat window', 'chatbot' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path class="qcw-x-open" d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/><path class="qcw-x-shut" d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg></button>
					<?php endif; ?>
					<?php if ( ! empty( $data['closable'] ) ) : ?>
						<button type="button" id="wp-chatbot-desktop-close" class="qcw-ib qcw-close" aria-label="<?php echo esc_attr( $data['close'] ); ?>" title="<?php echo esc_attr( $data['close'] ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
						<?php endif; ?>
				</span>
				<?php
				// The conversation script's own controls, run from the three-dot menu.
				?>
				<span class="qcw-legacy" hidden>
					<span id="wp-chatbot-desktop-reload" title="<?php echo esc_attr( $data['reset'] ); ?>"></span>
					<?php if ( $data['transcript'] ) : ?>
						<span id="wp-chatbot-email-transcript"></span>
					<?php endif; ?>
				</span>
				<?php
				if ( function_exists( 'qcld_wpbotml' ) && count( qcld_wpbotml()->languages ) > 1 ) {
					// The language picker is printed only when the host turns it on (the page decides the
					// language by default). Without a picker there is no Language item (owner, 1 December
					// 2026: "Langue" did nothing).
					ob_start();
					do_action( 'ml_render_lan_dropdown' );
					$qcw_lang_picker = trim( (string) ob_get_clean() );
					if ( '' !== $qcw_lang_picker ) {
						echo '<span class="qcw-lang-source" hidden>' . $qcw_lang_picker . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by the host's language picker.
					}
				}
				?>
			</div>
			<?php if ( $qcw_items ) : ?>
				<div class="qcw-menu" role="menu" aria-label="<?php echo esc_attr__( 'Chat options', 'chatbot' ); ?>" hidden data-items="<?php echo esc_attr( implode( ',', array_keys( $qcw_items ) ) ); ?>"<?php echo ! empty( $data['links'] ) ? ' data-links="' . esc_attr( wp_json_encode( $data['links'] ) ) . '"' : ''; ?>></div>
			<?php endif; ?>
			<div class="qcw-toast" role="status" hidden></div>

			<div class="wp-chatbot-ball-inner wp-chatbot-content qcw-body" tabindex="0">
				<?php if ( 'full' === $data['context'] ) : ?>
					<?php
					// The app ([wpwbot_app]): the conversation script shows the cart and the checkout here.
					?>
					<div class="wp-chatbot-cart-checkout-wrapper">
						<div id="wp-chatbot-cart-short-code"></div>
						<div id="wp-chatbot-checkout-short-code"></div>
					</div>
				<?php endif; ?>
				<div class="wp-chatbot-messages-wrapper">
					<ul id="wp-chatbot-messages-container" class="wp-chatbot-messages-container" aria-live="polite"></ul>
				</div>
				<?php do_action( 'wpbot_voice_record_wrapper' ); ?>
			</div>

			<div class="wp-chatbot-footer qcw-dock">
				<div class="qcw-pop" role="listbox" aria-label="<?php echo esc_attr( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'suggested_questions' ) ); ?>" data-close="<?php echo esc_attr( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'close_suggestions' ) ); ?>" hidden></div>
				<?php if ( '' !== $qcw_guide['buttons'] ) : ?>
					<?php
					// This page's suggestions, as the conversation script's own buttons (the window shows copies).
					?>
					<div class="qcw-suggest" hidden data-page-title="<?php echo esc_attr( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'popular_here' ) ); ?>" data-try-title="<?php echo esc_attr( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'try_asking' ) ); ?>" data-nudge="<?php echo esc_attr( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'first_tip' ) ); ?>"><?php echo wp_kses_post( $qcw_guide['buttons'] ); ?></div>
				<?php endif; ?>
				<?php if ( $qcw_guide['phrases'] && class_exists( '\QuantumCloud\Chatbot\Menu\Menu_Items' ) ) : ?>
					<div class="qcw-allitems" hidden><?php echo wp_kses_post( \QuantumCloud\Chatbot\Menu\Menu_Items::render() ); ?></div>
				<?php endif; ?>
				<div class="qcw-tip" hidden><span><?php echo esc_html( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'input_hint' ) ); ?></span><button type="button" class="qcw-tip-ok"><?php echo esc_html( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'got_it' ) ); ?></button></div>
				<?php if ( '' !== $qcw_bottom ) : ?>
					<div class="qcld-horizontal-scroll qcw-chipbar">
						<button type="button" class="qcw-cb qcw-cb-l" aria-label="<?php echo esc_attr__( 'Scroll the menu left', 'chatbot' ); ?>" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button>
						<div class="qcld-bottom-menu-wrapper">
							<div class="qcld-bottom-menu-item qcw-chips"><?php echo wp_kses_post( $qcw_bottom ); ?></div>
						</div>
						<button type="button" class="qcw-cb qcw-cb-r" aria-label="<?php echo esc_attr__( 'Scroll the menu right', 'chatbot' ); ?>" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></button>
					</div>
				<?php endif; ?>
				<div id="wp-chatbot-editor-container" class="wp-chatbot-editor-container qcw-composer">
					<label for="wp-chatbot-editor" class="qcw-sr"><?php echo esc_html__( 'Message', 'chatbot' ); ?></label>
					<textarea id="wp-chatbot-editor" class="wp-chatbot-editor" rows="1" maxlength="<?php echo esc_attr( (string) \QuantumCloud\Chatbot\Conversation\Message_Limit::get() ); ?>" placeholder="<?php echo esc_attr( $data['placeholder'] ); ?>"></textarea>
					<?php if ( $qcw_guide['ghost'] ) : ?>
						<div class="qcw-ghost" aria-hidden="true"></div>
					<?php endif; ?>
					<?php if ( $qcw_guide['tryask'] ) : ?>
						<button type="button" class="qcw-ib qcw-try"<?php echo empty( $data['start_menu'] ) ? ' data-qcw-try-now="1"' : ( 'chat' === $data['start_menu'] ? ' data-qcw-try-menu="1"' : '' ); ?> aria-label="<?php echo esc_attr( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'try_asking' ) ); ?>" title="<?php echo esc_attr( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'try_asking' ) ); ?>" aria-haspopup="listbox" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"/></svg></button>
					<?php endif; ?>
					<?php do_action( 'wpbot_voice_icon' ); ?>
					<button type="button" id="wp-chatbot-send-message" class="wp-chatbot-button qcw-send" aria-label="<?php echo esc_attr__( 'Send', 'chatbot' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"/></svg></button>
				</div>
			</div>
			<div class="qcw-scan" aria-hidden="true"></div>
		</div>
	</div>
</div>
<?php
if ( 'embedded' === $data['context'] ) {
	echo '</div>';
}
