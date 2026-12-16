<?php
/**
 * Start Menu > Context Aware settings, printed by the host inside its settings form (moved from WPBot
 * Pro's settings page; owner, 15 December 2026: Context Aware in every edition). The form is saved by
 * Menu_Rules::maybe_save() with the host form's nonce (wp_chatbot).
 *
 * @package QuantumCloud\Chatbot
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables, local to the include.
$qcld_ca_ready = class_exists( '\\QuantumCloud\\Chatbot\\Menu\\Menu_Rules' );
$qcld_ca       = $qcld_ca_ready ? \QuantumCloud\Chatbot\Menu\Menu_Matcher::settings() : array();
?>
<section id="section-flip-context" class="qcld-settings-section">
	<div class="top-section qcld-sm-behaviour qcld-ca">
		<h3 class="qcld-settings-section-title"><?php esc_html_e( 'Start Menu: Context Aware', 'chatbot' ); ?></h3>
		<p class="qc-opt-dcs"><?php esc_html_e( 'The start menu adapts to the page and the conversation, with no extra AI call. Everything here is off until you switch it on.', 'chatbot' ); ?></p>
		<?php if ( $qcld_ca_ready ) : ?>
			<?php
			$qcld_locale = \QuantumCloud\Chatbot\Settings\Options::locale();
			$qcld_items  = array();
			foreach ( \QuantumCloud\Chatbot\Menu\Menu_Items::ordered( $qcld_locale ) as $qcld_item ) {
				// Items the chat doesn't show now (a feature switched off) or shows only through the
				// handoff rules get no AI keywords: the row says why, so the count above matches.
				$qcld_skip = '';
				if ( ! \QuantumCloud\Chatbot\Menu\Menu_Items::available( $qcld_item ) ) {
					$qcld_skip = __( 'Not in the chat now (switched off)', 'chatbot' );
				} elseif ( \QuantumCloud\Chatbot\Menu\Menu_Matcher::is_handoff( $qcld_item ) ) {
					$qcld_skip = __( 'Shown by the handoff rules', 'chatbot' );
				}
				$qcld_items[] = array(
					'id'    => (string) $qcld_item['id'],
					'key'   => (string) $qcld_item['key'],
					'label' => \QuantumCloud\Chatbot\Menu\Menu_Items::label( $qcld_item, $qcld_locale ),
					'skip'  => $qcld_skip,
				);
			}
			$qcld_types    = (array) apply_filters( 'qcld_wpbot_chat/menu_rule_types', array() );
			$qcld_profiles = get_option( \QuantumCloud\Chatbot\Menu\Menu_Matcher::PROFILES, array() );
			?>
			<input type="hidden" name="qcld_wpbot_context_menu_form" value="1">
			<fieldset class="qcld-sm-question">
				<legend class="qc-opt-title"><?php esc_html_e( 'Context Aware Start Menu', 'chatbot' ); ?></legend>
				<label class="qcld-sm-choice"><input type="checkbox" name="qcld_wpbot_context_menu[enabled]" value="1" <?php checked( ! empty( $qcld_ca['enabled'] ) ); ?>> <?php esc_html_e( 'Switch on Context Aware', 'chatbot' ); ?></label>
			</fieldset>
			<fieldset class="qcld-sm-question">
				<legend class="qc-opt-title"><?php esc_html_e( 'Page-aware start menu', 'chatbot' ); ?></legend>
				<label class="qcld-sm-choice"><input type="checkbox" name="qcld_wpbot_context_menu[page_aware]" value="1" <?php checked( ! empty( $qcld_ca['page_aware'] ) ); ?>> <?php esc_html_e( 'Use the page rules below when the chat opens', 'chatbot' ); ?></label>
				<label class="qcld-sm-choice"><input type="checkbox" name="qcld_wpbot_context_menu[order_rest]" value="1" <?php checked( ! empty( $qcld_ca['order_rest'] ) ); ?>> <?php esc_html_e( 'Order the other items by how well they match the page', 'chatbot' ); ?></label>
				<h4 class="qcld-ca-sub"><?php esc_html_e( 'Page rules', 'chatbot' ); ?></h4>
				<?php if ( $qcld_types ) : ?>
					<p class="qcld-sm-help"><?php esc_html_e( 'Show an item first, show it only, or hide it where the conditions match. A rule can also change the line above the menu.', 'chatbot' ); ?></p>
					<div class="qcld-ca-rules" aria-live="polite"></div>
					<button type="button" class="button qcld-ca-add-rule"><?php esc_html_e( 'Add a page rule', 'chatbot' ); ?></button>
					<?php if ( class_exists( '\\QuantumCloud\\Chatbot\\Menu\\Menu_Packs' ) ) : ?>
						<p class="qcld-ca-packs">
							<span class="qcld-sm-help"><?php esc_html_e( 'Or start from a pack:', 'chatbot' ); ?></span>
							<?php foreach ( \QuantumCloud\Chatbot\Menu\Menu_Packs::packs() as $qcld_pack_id => $qcld_pack ) : ?>
								<button type="button" class="button qcld-ca-pack" data-pack="<?php echo esc_attr( $qcld_pack_id ); ?>"><?php echo esc_html( $qcld_pack['label'] ); ?></button>
							<?php endforeach; ?>
							<span class="qcld-sm-help qcld-ca-pack-note" aria-live="polite"></span>
						</p>
					<?php endif; ?>
				<?php else : ?>
					<p class="qcld-sm-note"><?php esc_html_e( 'Page rules need the conditions library, which comes with the WooCommerce and Digital Downloads update of WPBot Pro. Ordering by page works now.', 'chatbot' ); ?></p>
				<?php endif; ?>
				<input type="hidden" name="qcld_wpbot_menu_page_rules" class="qcld-ca-rules-json" value="<?php echo esc_attr( wp_json_encode( \QuantumCloud\Chatbot\Menu\Menu_Rules::rules() ) ); ?>">
			</fieldset>
			<fieldset class="qcld-sm-question">
				<legend class="qc-opt-title"><?php esc_html_e( 'Buttons after answers', 'chatbot' ); ?></legend>
				<p class="qcld-sm-help">
					<?php esc_html_e( 'Switch them on under Start & greeting > After each answer ("Related buttons").', 'chatbot' ); ?>
					<?php echo ! empty( $qcld_ca['after_answers'] ) ? '<strong>' . esc_html__( 'On now.', 'chatbot' ) . '</strong>' : esc_html__( 'Off now.', 'chatbot' ); ?>
				</p>
				<label class="qcld-sm-inline"><?php esc_html_e( 'At most', 'chatbot' ); ?> <input type="number" min="1" max="4" name="qcld_wpbot_context_menu[max]" value="<?php echo esc_attr( (int) $qcld_ca['max'] ); ?>"> <?php esc_html_e( 'buttons', 'chatbot' ); ?></label>
				<label class="qcld-sm-inline"><?php esc_html_e( 'How closely they must match', 'chatbot' ); ?>
					<select name="qcld_wpbot_context_menu[threshold]">
						<?php
						foreach ( array(
							'low'    => __( 'Loosely', 'chatbot' ),
							'medium' => __( 'Medium', 'chatbot' ),
							'high'   => __( 'Closely', 'chatbot' ),
						) as $qcld_key => $qcld_label ) :
							?>
							<option value="<?php echo esc_attr( $qcld_key ); ?>" <?php selected( $qcld_ca['threshold'], $qcld_key ); ?>><?php echo esc_html( $qcld_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="qcld-sm-choice"><input type="checkbox" name="qcld_wpbot_context_menu[more]" value="1" <?php checked( ! empty( $qcld_ca['more'] ) ); ?>> <?php esc_html_e( 'Keep "More options" (the whole start menu, one tap away)', 'chatbot' ); ?></label>
				<?php
				if ( class_exists( '\\QuantumCloud\\Chatbot\\Menu\\Menu_Next' ) ) :
					$qcld_next_ai = \QuantumCloud\Chatbot\Menu\Menu_Next::ai_available();
					$qcld_ca_on   = ! empty( $qcld_ca['enabled'] );
					?>
					<h4 class="qcld-ca-sub"><?php esc_html_e( 'Which buttons', 'chatbot' ); ?></h4>
					<p class="qcld-sm-help qcld-ca-next-off"<?php echo $qcld_ca_on ? ' hidden' : ''; ?>><?php esc_html_e( 'These work once Context Aware is switched on.', 'chatbot' ); ?></p>
					<fieldset class="qcld-ca-next"<?php disabled( ! $qcld_ca_on ); ?>>
						<input type="hidden" name="qcld_wpbot_context_menu[next_shown]" value="1">
						<?php if ( $qcld_next_ai ) : ?>
							<input type="hidden" name="qcld_wpbot_context_menu[next_ai_shown]" value="1">
							<label class="qcld-sm-choice"><input type="checkbox" name="qcld_wpbot_context_menu[ai_pick]" value="1" <?php checked( ! empty( $qcld_ca['ai_pick'] ) ); ?>> <?php esc_html_e( 'Let the AI choose them in its answer (it reads the question and its own answer)', 'chatbot' ); ?></label>
						<?php endif; ?>
						<label class="qcld-sm-choice"><input type="checkbox" name="qcld_wpbot_context_menu[all_answers]" value="1" <?php checked( ! empty( $qcld_ca['all_answers'] ) ); ?>> <?php esc_html_e( 'Also after FAQ, Simple Text Response and site search answers', 'chatbot' ); ?></label>
						<?php if ( $qcld_next_ai ) : ?>
							<label class="qcld-sm-choice"><input type="checkbox" name="qcld_wpbot_context_menu[ai_check]" value="1" <?php checked( ! empty( $qcld_ca['ai_check'] ) ); ?>> <?php esc_html_e( 'Check every answer with a separate AI request', 'chatbot' ); ?></label>
							<p class="qcld-sm-help"><?php esc_html_e( 'The most accurate choice, also after FAQ and site search answers. It costs one small AI request per answer and can add up to 4 seconds before the buttons show.', 'chatbot' ); ?></p>
						<?php endif; ?>
						<p class="qcld-sm-help"><?php esc_html_e( 'Item keywords are used when the AI does not choose.', 'chatbot' ); ?></p>
					</fieldset>
				<?php endif; ?>
			</fieldset>
			<?php
			$qcld_mp       = class_exists( '\\QuantumCloud\\Chatbot\\Menu\\Menu_Profiles' );
			$qcld_mp_ai    = $qcld_mp && \QuantumCloud\Chatbot\Menu\Menu_Profiles::available();
			$qcld_estimate = $qcld_mp_ai ? \QuantumCloud\Chatbot\Menu\Menu_Profiles::estimate( true ) : array();
			?>
			<fieldset class="qcld-sm-question" id="qcld-ca-keywords" data-nonce="<?php echo esc_attr( wp_create_nonce( 'qcld_wpbot_menu_profiles' ) ); ?>">
				<legend class="qc-opt-title"><?php esc_html_e( 'Item keywords', 'chatbot' ); ?></legend>
				<p class="qcld-sm-help"><?php esc_html_e( 'What each item is about: a short description and words a visitor might use, separated by commas. They choose the related buttons after answers and the order on each page. The label always counts.', 'chatbot' ); ?></p>
				<?php if ( $qcld_mp_ai ) : ?>
					<input type="hidden" name="qcld_wpbot_context_menu[ai_profiles_shown]" value="1">
					<label class="qcld-sm-choice"><input type="checkbox" name="qcld_wpbot_context_menu[ai_profiles]" value="1" <?php checked( \QuantumCloud\Chatbot\Menu\Menu_Profiles::auto() ); ?>> <?php esc_html_e( 'Write keywords with AI when I save the start menu (only for new or renamed items; your own edits are kept)', 'chatbot' ); ?></label>
					<p class="qcld-ca-ai-row">
						<button type="button" class="button qcld-ca-ai-write"><?php esc_html_e( 'Write with AI', 'chatbot' ); ?></button>
						<span class="qcld-sm-help qcld-ca-ai-cost">
							<?php
							if ( ! empty( $qcld_estimate['known'] ) ) {
								$qcld_n_items   = (int) $qcld_estimate['items'];
								$qcld_n_locales = (int) $qcld_estimate['locales'];
								/* translators: 1: cost in USD, 2: "4 items", 3: "2 languages" */
								echo esc_html( sprintf( __( 'About $%1$s for %2$s in %3$s. One AI request per language, never per visitor message.', 'chatbot' ), number_format_i18n( max( 0.0001, (float) $qcld_estimate['cost'] ), 4 ), sprintf( /* translators: %d: number of start menu items */ _n( '%d item', '%d items', $qcld_n_items, 'chatbot' ), $qcld_n_items ), sprintf( /* translators: %d: number of languages */ _n( '%d language', '%d languages', $qcld_n_locales, 'chatbot' ), $qcld_n_locales ) ) );
							} else {
								esc_html_e( 'One AI request per language, never per visitor message. The cost shows in AI Settings > Spending.', 'chatbot' );
							}
							?>
						</span>
						<span class="qcld-ca-ai-status" aria-live="polite"></span>
					</p>
				<?php elseif ( $qcld_mp ) : ?>
					<p class="qcld-sm-note"><?php esc_html_e( 'Turn on an AI provider in AI Settings to have the keywords written for you.', 'chatbot' ); ?></p>
				<?php endif; ?>
				<table class="qcld-ca-keywords">
					<thead><tr><th scope="col"><?php esc_html_e( 'Item', 'chatbot' ); ?></th><th scope="col"><?php esc_html_e( 'Description', 'chatbot' ); ?></th><th scope="col"><?php esc_html_e( 'Keywords', 'chatbot' ); ?></th><th scope="col"></th></tr></thead>
					<tbody>
					<?php foreach ( $qcld_items as $qcld_item ) : ?>
						<?php
						$qcld_own   = isset( $qcld_profiles[ $qcld_item['key'] ] ) && is_array( $qcld_profiles[ $qcld_item['key'] ] ) ? $qcld_profiles[ $qcld_item['key'] ] : array();
						$qcld_own   = isset( $qcld_own[ $qcld_locale ] ) ? $qcld_own[ $qcld_locale ] : ( $qcld_own ? reset( $qcld_own ) : array() );
						$qcld_own   = is_array( $qcld_own ) ? $qcld_own : array();
						$qcld_words = isset( $qcld_own['keywords'] ) ? implode( ', ', (array) $qcld_own['keywords'] ) : '';
						$qcld_desc  = isset( $qcld_own['description'] ) ? (string) $qcld_own['description'] : '';
						$qcld_badge = '';
						if ( $qcld_mp && $qcld_own && \QuantumCloud\Chatbot\Menu\Menu_Profiles::is_own( $qcld_own ) ) {
							$qcld_badge = __( 'Your own', 'chatbot' );
						} elseif ( isset( $qcld_own['source'] ) && 'ai' === $qcld_own['source'] ) {
							$qcld_badge = __( 'Written by AI', 'chatbot' );
						}
						?>
						<tr data-key="<?php echo esc_attr( $qcld_item['key'] ); ?>">
							<th scope="row"><?php echo esc_html( $qcld_item['label'] ); ?></th>
							<td><input type="text" class="qcld-ca-desc" name="qcld_wpbot_menu_descriptions[<?php echo esc_attr( $qcld_item['key'] ); ?>]" value="<?php echo esc_attr( $qcld_desc ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: start menu item */ __( 'Description of %s', 'chatbot' ), $qcld_item['label'] ) ); ?>"></td>
							<td><input type="text" class="qcld-ca-words" name="qcld_wpbot_menu_keywords[<?php echo esc_attr( $qcld_item['key'] ); ?>]" value="<?php echo esc_attr( $qcld_words ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: start menu item */ __( 'Keywords for %s', 'chatbot' ), $qcld_item['label'] ) ); ?>"></td>
							<td class="qcld-ca-kw-state">
								<span class="qcld-ca-badge"><?php echo esc_html( '' !== $qcld_badge ? $qcld_badge : $qcld_item['skip'] ); ?></span>
								<?php if ( $qcld_mp && $qcld_own ) : ?>
									<button type="button" class="button-link qcld-ca-kw-reset"><?php esc_html_e( 'Reset', 'chatbot' ); ?></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</fieldset>
			<fieldset class="qcld-sm-question qcld-ca-preview">
				<legend class="qc-opt-title"><?php esc_html_e( 'Preview', 'chatbot' ); ?></legend>
				<p class="qcld-sm-help"><?php esc_html_e( 'Describe a page and type a question to see what would show. Nothing is sent to visitors; unsaved rules count.', 'chatbot' ); ?></p>
				<div class="qcld-ca-preview-form">
					<label><?php esc_html_e( 'Page type', 'chatbot' ); ?>
						<select class="qcld-ca-p-type">
							<?php foreach ( ( isset( $qcld_types['page_type']['value'] ) && is_array( $qcld_types['page_type']['value'] ) ? $qcld_types['page_type']['value'] : array( 'home', 'product', 'cart', 'checkout', 'post', 'page', 'other' ) ) as $qcld_pt ) : ?>
								<option value="<?php echo esc_attr( $qcld_pt ); ?>"><?php echo esc_html( $qcld_pt ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'Page title', 'chatbot' ); ?> <input type="text" class="qcld-ca-p-title"></label>
					<label><?php esc_html_e( 'Page address', 'chatbot' ); ?> <input type="text" class="qcld-ca-p-url" placeholder="/shop/"></label>
					<label class="qcld-sm-choice"><input type="checkbox" class="qcld-ca-p-logged"> <?php esc_html_e( 'Logged in', 'chatbot' ); ?></label>
					<label><?php esc_html_e( 'Question', 'chatbot' ); ?> <input type="text" class="qcld-ca-p-question"></label>
					<button type="button" class="button button-primary qcld-ca-p-run" data-nonce="<?php echo esc_attr( wp_create_nonce( 'qcld_wpbot_menu_preview' ) ); ?>"><?php esc_html_e( 'Preview', 'chatbot' ); ?></button>
				</div>
				<div class="qcld-ca-preview-out" aria-live="polite"></div>
			</fieldset>
			<script type="application/json" id="qcld-ca-data">
			<?php
			echo wp_json_encode(
				array(
					'items' => $qcld_items,
					'types' => $qcld_types,
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			);
			?>
																</script>
		<?php endif; ?>
	</div>
</section>
