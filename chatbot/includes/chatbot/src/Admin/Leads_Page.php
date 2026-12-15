<?php
/**
 * ChatBot → Leads & visitor details (lead capture plan, step 3): everything a visitor is asked, on one
 * screen, with a preset. Same place and order in WPBot Free and Pro; Pro-only parts show as locked
 * when the host does not enable them (qcld_wpbot_chat/lead_feature).
 *
 * Settings live in Leads\Lead_Settings (one option). The greeting's own email question (the hosts'
 * ask_email_wp_greetings / enable_asking_for_email) is switched off when the email is asked another
 * way, so the visitor is never asked twice. Thumbs up and down write the hosts' existing option
 * skip_chat_reactions_menu ("1" = shown).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Admin;

use QuantumCloud\Chatbot\Leads\Lead_Capture;
use QuantumCloud\Chatbot\Leads\Lead_Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Leads & visitor details page.
 */
final class Leads_Page {

	const SLUG   = 'qcld-wpbot-leads';
	const ACTION = 'qcld_wpbot_leads_save';
	const NOTICE = 'qcld_wpbot_lead_notice_done';

	/**
	 * Hook in (admin only).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_post_qcld_wpbot_leads_recommend', array( __CLASS__, 'recommend' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_filter( 'qcld_wpbot_chat/admin_pages', array( __CLASS__, 'register' ) );
	}

	/**
	 * Capability.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'qcld_wpbot_chat/leads_capability', 'manage_options' );
	}

	/**
	 * Add to the module's admin pages (the hosts' ChatBot menu).
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public static function register( $pages ) {
		$pages   = (array) $pages;
		$pages[] = array(
			'slug'       => self::SLUG,
			'title'      => __( 'Leads & visitor details', 'chatbot' ),
			'icon'       => 'dashicons-id',
			'capability' => self::capability(),
		);
		return $pages;
	}

	/**
	 * Menu item.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( Train_Page::parent(), esc_html__( 'Leads & visitor details', 'chatbot' ), esc_html__( 'Leads & visitor details', 'chatbot' ), self::capability(), self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Page URL.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) );
	}

	/**
	 * Presets: label and one line.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function presets() {
		return array(
			'answers_first' => array( __( 'Answers first', 'chatbot' ), __( 'No questions. Visitors can ask for an answer or the chat by email.', 'chatbot' ) ),
			'recommended'   => array( __( 'Recommended', 'chatbot' ), __( 'Ask for the email once, after the bot has helped.', 'chatbot' ) ),
			'leads_first'   => array( __( 'Leads first', 'chatbot' ), __( 'A short form before the chat starts.', 'chatbot' ) ),
			'custom'        => array( __( 'Custom', 'chatbot' ), __( 'Your own choices below.', 'chatbot' ) ),
		);
	}

	/**
	 * Where leads go: label => URL (AI Marketing, User Data, Notifications; hosts add theirs).
	 *
	 * @return array<string,string>
	 */
	public static function destinations() {
		$links = array();
		if ( class_exists( '\QuantumCloud\AiMarketing\Admin\Admin_Controller' ) ) {
			$links[ __( 'Email and Outreach: capture and double opt-in', 'chatbot' ) ] = add_query_arg( 'page', \QuantumCloud\AiMarketing\Admin\Admin_Controller::SLUG, admin_url( 'admin.php' ) );
		}
		/**
		 * Where chat leads go, shown as links on Leads & visitor details.
		 *
		 * @param array<string,string> $links Label => URL.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/lead_destinations', $links );
	}

	/**
	 * The page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$s      = Lead_Settings::all();
		$stored = get_option( Lead_Settings::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$preset = Lead_Settings::preset();
		$thumbs = '1' === (string) get_option( 'skip_chat_reactions_menu', '' );
		$coupon = Lead_Settings::feature( 'coupon' );
		$pages  = Lead_Settings::feature( 'form_pages' );
		$saved  = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$locked = '<span class="qcld-leads-pro">' . esc_html__( 'Pro', 'chatbot' ) . '</span>';
		Admin_Pages::header( self::SLUG, __( 'Leads & visitor details', 'chatbot' ) );
		?>
		<p class="qcld-leads-lead"><?php esc_html_e( 'What the chat asks visitors for, and when. The bot helps first; visitors share their email when they get something for it.', 'chatbot' ); ?></p>
		<?php if ( '' !== $saved ) : ?>
			<div class="wpb-strip notice notice-success"><p><?php echo 'preset' === $saved ? esc_html__( 'Preset applied.', 'chatbot' ) : esc_html__( 'Settings saved.', 'chatbot' ); ?></p></div>
		<?php endif; ?>
		<div class="qcld-leads-layout">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="qcld-leads-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<?php wp_nonce_field( self::ACTION ); ?>

			<section class="qcld-leads-section">
				<div class="qcld-leads-intro"><h2><?php esc_html_e( 'Preset', 'chatbot' ); ?></h2><p><?php esc_html_e( 'Start from a preset; changing anything below makes it Custom.', 'chatbot' ); ?></p></div>
				<div class="qcld-leads-fields qcld-leads-presets" role="radiogroup" aria-label="<?php esc_attr_e( 'Preset', 'chatbot' ); ?>">
					<?php foreach ( self::presets() as $id => $preset_text ) : ?>
						<label class="qcld-leads-preset<?php echo $id === $preset ? ' is-on' : ''; ?>">
							<input type="radio" name="preset" value="<?php echo esc_attr( $id ); ?>" <?php checked( $id, $preset ); ?>>
							<strong><?php echo esc_html( $preset_text[0] ); ?></strong>
							<span><?php echo esc_html( $preset_text[1] ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="qcld-leads-section">
				<div class="qcld-leads-intro"><h2><?php esc_html_e( 'What to ask', 'chatbot' ); ?></h2><p><?php esc_html_e( 'A known name or email is never asked again.', 'chatbot' ); ?></p></div>
				<div class="qcld-leads-fields">
					<label for="qcld-ask-name"><?php esc_html_e( 'Name', 'chatbot' ); ?></label>
					<select id="qcld-ask-name" name="s[ask_name]">
						<option value="no" <?php selected( 'no', $s['ask_name'] ); ?>><?php esc_html_e( "Don't ask", 'chatbot' ); ?></option>
						<option value="optional" <?php selected( 'optional', $s['ask_name'] ); ?>><?php esc_html_e( 'Optional', 'chatbot' ); ?></option>
						<option value="required" <?php selected( 'required', $s['ask_name'] ); ?>><?php esc_html_e( 'Required', 'chatbot' ); ?></option>
					</select>
					<label class="qcld-leads-check"><input type="checkbox" name="s[use_logged_in]" value="1" <?php checked( 1, $s['use_logged_in'] ); ?>> <?php esc_html_e( 'Use the details of logged-in users', 'chatbot' ); ?></label>
					<?php $phone_on = Lead_Settings::feature( 'phone' ); ?>
					<label class="qcld-leads-check"><input type="checkbox" name="host[ask_phone_wp_greetings]" value="1" <?php checked( '1', (string) get_option( 'ask_phone_wp_greetings', '' ) ); ?> <?php disabled( ! $phone_on ); ?>> <?php esc_html_e( 'Phone, in the greeting', 'chatbot' ); ?> <?php echo $phone_on ? '' : $locked; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></label>
					<?php if ( $phone_on ) : ?>
						<div class="qcld-leads-sub"><label class="qcld-leads-check"><input type="checkbox" name="phone_check" value="1" <?php checked( '' === (string) get_option( 'disable_phone_validity', '' ) ); ?>> <?php esc_html_e( 'Check that the answer is a phone number (turn off to collect something else, such as a location)', 'chatbot' ); ?></label></div>
					<?php endif; ?>
				</div>
			</section>

			<section class="qcld-leads-section">
				<div class="qcld-leads-intro"><h2><?php esc_html_e( 'When to ask', 'chatbot' ); ?></h2><p><?php esc_html_e( 'At most one question per visit, never during a form, an AI Action, a product search or live chat.', 'chatbot' ); ?></p></div>
				<div class="qcld-leads-fields">
					<?php
					$whens = array(
						'after_help'  => __( 'After the bot has helped', 'chatbot' ),
						'greeting'    => __( 'In the greeting (Start & greeting)', 'chatbot' ),
						'before_chat' => __( 'Before the chat starts (a short form)', 'chatbot' ),
						'visitor'     => __( 'Only when the visitor asks', 'chatbot' ),
					);
					foreach ( $whens as $id => $label ) :
						?>
						<label class="qcld-leads-check"><input type="radio" name="s[ask_when]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $id, $s['ask_when'] ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php if ( 'greeting' === $id ) : ?>
							<div class="qcld-leads-sub">
								<label class="qcld-leads-check"><input type="checkbox" name="host[ask_email_wp_greetings]" value="1" <?php checked( '1' === (string) get_option( 'ask_email_wp_greetings', '' ) || '1' === (string) get_option( 'enable_asking_for_email', '' ) ); ?>> <?php esc_html_e( 'Ask for the email in the greeting', 'chatbot' ); ?></label>
							</div>
						<?php elseif ( 'after_help' === $id ) : ?>
							<div class="qcld-leads-sub">
								<label for="qcld-after-answers"><?php esc_html_e( 'After this many good answers', 'chatbot' ); ?></label>
								<input id="qcld-after-answers" type="number" min="1" max="20" name="s[after_answers]" value="<?php echo esc_attr( (string) $s['after_answers'] ); ?>">
								<label class="qcld-leads-check"><input type="checkbox" name="s[after_thumbs_up]" value="1" <?php checked( 1, $s['after_thumbs_up'] ); ?>> <?php esc_html_e( 'Or right after a thumbs up', 'chatbot' ); ?></label>
							</div>
						<?php elseif ( 'before_chat' === $id ) : ?>
							<div class="qcld-leads-sub">
								<label for="qcld-form-title"><?php esc_html_e( 'Form title', 'chatbot' ); ?></label>
								<input id="qcld-form-title" type="text" name="s[form_title]" value="<?php echo esc_attr( $s['form_title'] ); ?>" placeholder="<?php esc_attr_e( 'Before we start', 'chatbot' ); ?>">
								<label for="qcld-form-text"><?php esc_html_e( 'Form text', 'chatbot' ); ?></label>
								<input id="qcld-form-text" type="text" name="s[form_text]" value="<?php echo esc_attr( $s['form_text'] ); ?>">
								<fieldset class="qcld-form-styles" style="<?php echo esc_attr( self::preview_palette() ); ?>">
									<legend><?php esc_html_e( 'Form style', 'chatbot' ); ?></legend>
									<?php foreach ( self::form_styles() as $style_id => $style ) : ?>
										<label class="qcld-form-style<?php echo $style_id === $s['form_style'] ? ' is-on' : ''; ?>">
											<input type="radio" name="s[form_style]" value="<?php echo esc_attr( $style_id ); ?>" <?php checked( $style_id, $s['form_style'] ); ?>>
											<span class="qcld-fs-th qcld-fs-th-<?php echo esc_attr( $style_id ); ?>" aria-hidden="true"><i></i><b></b><em></em></span>
											<strong><?php echo esc_html( $style['name'] ); ?></strong>
											<small><?php echo esc_html( $style['text'] ); ?></small>
										</label>
									<?php endforeach; ?>
								</fieldset>
								<p class="qcld-leads-note"><?php esc_html_e( 'Every style takes its colours, fonts and corners from your chat window design (Light and Dark).', 'chatbot' ); ?></p>
								<label for="qcld-form-reply"><?php esc_html_e( 'Reply time line on the welcome styles (empty = hidden)', 'chatbot' ); ?></label>
								<input id="qcld-form-reply" type="text" name="s[form_reply]" value="<?php echo esc_attr( $s['form_reply'] ); ?>" placeholder="<?php esc_attr_e( 'Usually replies in a few minutes', 'chatbot' ); ?>">
								<label for="qcld-form-contact"><?php esc_html_e( 'Link under the form: "Prefer not to share? Contact us" (your contact page; empty = no link)', 'chatbot' ); ?></label>
								<input id="qcld-form-contact" type="url" name="s[form_contact_url]" value="<?php echo esc_attr( $s['form_contact_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/contact/' ) ); ?>">
								<label for="qcld-form-requires"><?php esc_html_e( 'To start the chat, the visitor needs', 'chatbot' ); ?></label>
								<select id="qcld-form-requires" name="s[form_requires]">
									<option value="any" <?php selected( 'any', $s['form_requires'] ); ?>><?php esc_html_e( 'Any email', 'chatbot' ); ?></option>
									<option value="valid" <?php selected( 'valid', $s['form_requires'] ); ?>><?php esc_html_e( 'A valid email (no made-up or temporary addresses)', 'chatbot' ); ?></option>
									<option value="code" <?php selected( 'code', $s['form_requires'] ); ?>><?php esc_html_e( 'An email verified with a code', 'chatbot' ); ?></option>
								</select>
								<p class="qcld-leads-note"><?php esc_html_e( 'Each stricter level means fewer chats. Logged-in users skip the form.', 'chatbot' ); ?></p>
								<label class="qcld-leads-check"><input type="checkbox" name="s[form_skip]" value="1" <?php checked( 1, $s['form_skip'] ); ?>> <?php esc_html_e( 'Let visitors skip the form with "No thanks, just chat" (no lead is saved)', 'chatbot' ); ?></label>
								<label for="qcld-form-pages"><?php esc_html_e( 'Only on these pages (IDs, comma separated; empty = every page)', 'chatbot' ); ?> <?php echo $pages ? '' : $locked; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></label>
								<input id="qcld-form-pages" type="text" name="s[form_pages]" value="<?php echo esc_attr( isset( $stored['form_pages'] ) ? (string) $stored['form_pages'] : '' ); ?>" <?php disabled( ! $pages ); ?>>
							</div>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="qcld-leads-section">
				<div class="qcld-leads-intro"><h2><?php esc_html_e( 'Reasons to share', 'chatbot' ); ?></h2><p><?php esc_html_e( 'Visitors share their email when they get something for it.', 'chatbot' ); ?></p></div>
				<div class="qcld-leads-fields">
					<label class="qcld-leads-check"><input type="checkbox" name="s[email_answer]" value="1" <?php checked( 1, $s['email_answer'] ); ?>> <?php esc_html_e( '"Email me this answer" under long answers', 'chatbot' ); ?></label>
					<div class="qcld-leads-sub"><label for="qcld-answer-min"><?php esc_html_e( 'Answers longer than (characters)', 'chatbot' ); ?></label><input id="qcld-answer-min" type="number" min="0" max="5000" name="s[email_answer_min]" value="<?php echo esc_attr( (string) $s['email_answer_min'] ); ?>"></div>
					<?php $transcript_on = 1 === (int) $s['transcript_on_close'] || '1' !== (string) get_option( 'disable_email_transcript', '' ); ?>
					<input type="hidden" name="transcript_was" value="<?php echo $transcript_on ? '1' : '0'; ?>">
					<label class="qcld-leads-check"><input type="checkbox" name="s[transcript_on_close]" value="1" <?php checked( $transcript_on ); ?>> <?php esc_html_e( 'Transcript: "Email me this chat" in the chat menu, a copy offered when the chat closes, and after GoodBye', 'chatbot' ); ?></label>
					<div class="qcld-leads-sub"><label for="qcld-transcript-min"><?php esc_html_e( 'After this many visitor messages', 'chatbot' ); ?></label><input id="qcld-transcript-min" type="number" min="1" max="50" name="s[transcript_min]" value="<?php echo esc_attr( (string) $s['transcript_min'] ); ?>"></div>
					<label class="qcld-leads-check"><input type="checkbox" name="thumbs" value="1" <?php checked( $thumbs ); ?>> <?php esc_html_e( 'Thumbs up and down on answers (also feeds Train)', 'chatbot' ); ?></label>
					<label class="qcld-leads-check"><input type="checkbox" name="s[coupon]" value="1" <?php checked( 1, $coupon ? $s['coupon'] : ( isset( $stored['coupon'] ) ? (int) $stored['coupon'] : 0 ) ); ?> <?php disabled( ! $coupon ); ?>> <?php esc_html_e( 'Thumbs up: offer a coupon', 'chatbot' ); ?> <?php echo $coupon ? '' : $locked; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></label>
					<?php if ( $coupon ) : ?>
						<div class="qcld-leads-sub">
							<label for="qcld-coupon-code"><?php esc_html_e( 'Coupon code', 'chatbot' ); ?></label>
							<?php $coupons = self::shop_coupons(); ?>
							<input id="qcld-coupon-code" type="text" name="s[coupon_code]" value="<?php echo esc_attr( $s['coupon_code'] ); ?>"<?php echo $coupons ? ' list="qcld-shop-coupons"' : ''; ?>>
							<?php if ( $coupons ) : ?>
								<datalist id="qcld-shop-coupons">
									<?php foreach ( $coupons as $coupon ) : ?>
										<option value="<?php echo esc_attr( $coupon ); ?>"></option>
									<?php endforeach; ?>
								</datalist>
								<p class="qcld-leads-note"><?php esc_html_e( 'Pick one of your WooCommerce coupons, or type any code.', 'chatbot' ); ?></p>
							<?php endif; ?>
							<label for="qcld-coupon-delivery"><?php esc_html_e( 'How the visitor gets it', 'chatbot' ); ?></label>
							<select id="qcld-coupon-delivery" name="s[coupon_delivery]">
								<option value="show" <?php selected( 'show', $s['coupon_delivery'] ); ?>><?php esc_html_e( 'Show the code in the chat', 'chatbot' ); ?></option>
								<option value="email" <?php selected( 'email', $s['coupon_delivery'] ); ?>><?php esc_html_e( 'Email it (collects the email)', 'chatbot' ); ?></option>
							</select>
						</div>
					<?php endif; ?>
				</div>
			</section>

			<section class="qcld-leads-section">
				<div class="qcld-leads-intro"><h2><?php esc_html_e( 'Consent and checks', 'chatbot' ); ?></h2><p><?php esc_html_e( 'A lead is a newsletter subscriber only when the visitor ticks the box or asks to subscribe.', 'chatbot' ); ?></p></div>
				<div class="qcld-leads-fields">
					<label class="qcld-leads-check"><input type="checkbox" name="s[consent]" value="1" <?php checked( 1, $s['consent'] ); ?>> <?php esc_html_e( 'Show a consent checkbox (unticked), linked to the privacy policy', 'chatbot' ); ?></label>
					<label for="qcld-consent-text"><?php esc_html_e( 'Consent text', 'chatbot' ); ?></label>
					<input id="qcld-consent-text" type="text" name="s[consent_text]" value="<?php echo esc_attr( $s['consent_text'] ); ?>" placeholder="<?php esc_attr_e( 'Email me news and offers. You can unsubscribe at any time.', 'chatbot' ); ?>">
					<?php if ( Lead_Settings::feature( 'gdpr' ) ) : ?>
					<label class="qcld-leads-check"><input type="checkbox" name="host[enable_wp_chatbot_gdpr_compliance]" value="1" <?php checked( '1', (string) get_option( 'enable_wp_chatbot_gdpr_compliance', '' ) ); ?>> <?php esc_html_e( 'Privacy notice in the greeting (GDPR; its text is in the Language Center)', 'chatbot' ); ?></label>
					<?php endif; ?>
					<label for="qcld-keep-days"><?php esc_html_e( 'Keep website chats for (days; 0 = keep them)', 'chatbot' ); ?></label>
					<input id="qcld-keep-days" type="number" min="0" max="3650" name="keep_days" value="<?php echo esc_attr( (string) \QuantumCloud\Chatbot\Sessions\Web_Retention::days() ); ?>">
					<label for="qcld-verify"><?php esc_html_e( 'Verify with a 6-digit code', 'chatbot' ); ?></label>
					<select id="qcld-verify" name="s[verify_code]">
						<option value="off" <?php selected( 'off', $s['verify_code'] ); ?>><?php esc_html_e( 'Off', 'chatbot' ); ?></option>
						<option value="value" <?php selected( 'value', $s['verify_code'] ); ?>><?php esc_html_e( 'Only before giving something of value', 'chatbot' ); ?></option>
						<option value="all" <?php selected( 'all', $s['verify_code'] ); ?>><?php esc_html_e( 'For every address', 'chatbot' ); ?></option>
					</select>
					<p class="qcld-leads-note"><?php esc_html_e( 'Every address is checked for typos, a mail server and temporary domains, at no cost.', 'chatbot' ); ?></p>
				</div>
			</section>

			<?php
			$checker_on = \QuantumCloud\Chatbot\Leads\Lead_Settings::feature( 'checker' );
			$checker    = \QuantumCloud\Chatbot\Leads\Email_Checker::settings();
			$exit_on    = \QuantumCloud\Chatbot\Leads\Lead_Settings::feature( 'exit_survey' );
			$results    = get_option( 'qcld_wpbot_exit_results', array() );
			$results    = is_array( $results ) ? $results : array();
			?>
			<section class="qcld-leads-section">
				<div class="qcld-leads-intro"><h2><?php esc_html_e( 'Email checking service', 'chatbot' ); ?> <?php echo $checker_on ? '' : $locked; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></h2><p><?php esc_html_e( 'Confirms that a mailbox exists and flags catch-all domains and spam traps. For sites that send campaigns.', 'chatbot' ); ?></p></div>
				<div class="qcld-leads-fields">
					<label for="qcld-checker-service"><?php esc_html_e( 'Service', 'chatbot' ); ?></label>
					<select id="qcld-checker-service" name="checker_service" <?php disabled( ! $checker_on ); ?>>
						<?php foreach ( \QuantumCloud\Chatbot\Leads\Email_Checker::services() as $service_id => $service ) : ?>
							<option value="<?php echo esc_attr( $service_id ); ?>" <?php selected( $service_id, $checker['service'] ); ?>><?php echo esc_html( isset( $service['label'] ) ? $service['label'] : $service_id ); ?></option>
						<?php endforeach; ?>
					</select>
					<label for="qcld-checker-key"><?php esc_html_e( 'API key', 'chatbot' ); ?></label>
					<input id="qcld-checker-key" type="text" autocomplete="off" spellcheck="false" name="checker_key" value="<?php echo esc_attr( \QuantumCloud\Chatbot\Leads\Email_Checker::mask( $checker['key'] ) ); ?>" <?php disabled( ! $checker_on ); ?>>
					<p class="qcld-leads-note"><?php esc_html_e( 'Each address is sent to the service: name it in your privacy policy. Addresses it confirms are Valid; catch-all and unknown are Risky.', 'chatbot' ); ?></p>
				</div>
			</section>

			<section class="qcld-leads-section">
				<div class="qcld-leads-intro"><h2><?php esc_html_e( 'Exit survey', 'chatbot' ); ?> <?php echo $exit_on ? '' : $locked; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></h2><p><?php esc_html_e( 'When a visitor is leaving the page (desktop), one question with answer buttons, then "Want us to email you when that changes?". Each answer tags the lead in Email and Outreach.', 'chatbot' ); ?></p></div>
				<div class="qcld-leads-fields">
					<label class="qcld-leads-check"><input type="checkbox" name="s[exit_survey]" value="1" <?php checked( 1, (int) $s['exit_survey'] ); ?> <?php disabled( ! $exit_on ); ?>> <?php esc_html_e( 'Ask when the visitor is leaving', 'chatbot' ); ?></label>
					<label for="qcld-exit-question"><?php esc_html_e( 'Question', 'chatbot' ); ?></label>
					<input id="qcld-exit-question" type="text" name="s[exit_question]" value="<?php echo esc_attr( $s['exit_question'] ); ?>" placeholder="<?php esc_attr_e( 'Before you go: what stopped you today?', 'chatbot' ); ?>" <?php disabled( ! $exit_on ); ?>>
					<label for="qcld-exit-answers"><?php esc_html_e( 'Answers (comma separated, up to 6)', 'chatbot' ); ?></label>
					<input id="qcld-exit-answers" type="text" name="s[exit_answers]" value="<?php echo esc_attr( $s['exit_answers'] ); ?>" placeholder="<?php esc_attr_e( 'Price, Still comparing, Missing a feature, Just looking', 'chatbot' ); ?>" <?php disabled( ! $exit_on ); ?>>
					<label for="qcld-exit-followup"><?php esc_html_e( 'After the answer', 'chatbot' ); ?></label>
					<input id="qcld-exit-followup" type="text" name="s[exit_followup]" value="<?php echo esc_attr( $s['exit_followup'] ); ?>" placeholder="<?php esc_attr_e( 'Thanks! Want us to email you when that changes?', 'chatbot' ); ?>" <?php disabled( ! $exit_on ); ?>>
					<?php if ( $results ) : ?>
						<p class="qcld-leads-note"><strong><?php esc_html_e( 'Results', 'chatbot' ); ?></strong></p>
						<ul class="qcld-leads-results">
							<?php
							arsort( $results );
							foreach ( $results as $answer => $count ) :
								?>
								<li><?php echo esc_html( $answer ); ?>: <?php echo esc_html( number_format_i18n( (int) $count ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</section>

			<?php $links = self::destinations(); ?>
			<section class="qcld-leads-section">
				<div class="qcld-leads-intro"><h2><?php esc_html_e( 'Where leads go', 'chatbot' ); ?></h2><p><?php esc_html_e( 'Every lead is tagged with where in the chat it came from.', 'chatbot' ); ?></p></div>
				<div class="qcld-leads-fields">
					<label class="qcld-leads-check"><input type="checkbox" name="host[qc_email_subscription_offer]" value="1" <?php checked( '1', (string) get_option( 'qc_email_subscription_offer', '' ) ); ?>> <?php esc_html_e( 'Welcome email to new subscribers (its text, with a coupon or another offer, is in the Language Center: Newsletter, "Subscription offer subject" and "Subscription offer")', 'chatbot' ); ?></label>
					<?php if ( $links ) : ?>
						<ul class="qcld-leads-links">
							<?php foreach ( $links as $label => $link ) : ?>
								<li><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $label ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</section>

			<div class="qcld-leads-bar"><?php submit_button( __( 'Save', 'chatbot' ), 'primary', 'submit', false ); ?></div>
		</form>
		<aside class="qcld-leads-preview" aria-label="<?php esc_attr_e( 'Preview', 'chatbot' ); ?>" style="<?php echo esc_attr( self::preview_palette() ); ?>"
			data-strings="<?php echo esc_attr( wp_json_encode( self::preview_strings() ) ); ?>"
			data-ask="<?php esc_attr_e( 'Glad I could help! Want us to keep in touch? Leave your email and we will send you updates when it matters.', 'chatbot' ); ?>"
			data-title="<?php esc_attr_e( 'Before we start', 'chatbot' ); ?>"
			data-text="<?php esc_attr_e( 'Tell us who you are, so we can follow up if we get cut off.', 'chatbot' ); ?>"
			data-consent="<?php esc_attr_e( 'Email me news and offers. You can unsubscribe at any time.', 'chatbot' ); ?>"
			data-greeting="<?php esc_attr_e( 'The greeting asks for the email, as set on Start & greeting.', 'chatbot' ); ?>"
			data-visitor="<?php esc_attr_e( 'The chat asks only when the visitor wants to be contacted.', 'chatbot' ); ?>">
			<p class="qcld-leads-preview-label"><?php esc_html_e( 'Preview', 'chatbot' ); ?></p>
			<div class="qcld-leads-preview-chat" data-preview></div>
		</aside>
		</div>
		<script>
		( function () {
			var form = document.querySelector( '.qcld-leads-form' );
			if ( ! form ) { return; }
			// Live preview of what the visitor sees (the owner's mockup).
			var aside = document.querySelector( '.qcld-leads-preview' );
			var esc = function ( t ) { var d = document.createElement( 'div' ); d.textContent = String( t ); return d.innerHTML; };
			var val = function ( name ) { var el = form.querySelector( '[name="' + name + '"]' ); return el ? String( el.value || '' ).trim() : ''; };
			var on = function ( name ) { var el = form.querySelector( '[name="' + name + '"]' ); return !! ( el && el.checked ); };
			// The other form styles, in a small window with the chat window's own colours.
			var S = JSON.parse( aside ? aside.getAttribute( 'data-strings' ) || '{}' : '{}' );
			var styled = function ( style, askName, consent ) {
				var t = function ( k ) { return esc( S[ k ] || '' ); };
				var title = val( 's[form_title]' );
				var text = val( 's[form_text]' );
				var reply = val( 's[form_reply]' );
				var f = function ( label, ph ) { return '<span class="qcld-pv-f">' + ( label ? '<small>' + esc( label ) + '</small>' : '' ) + '<span>' + esc( ph ) + '</span></span>'; };
				var nameF = 'no' === askName ? '' : f( 'required' === askName ? S.nameLabel : S.nameOptLabel, S.name );
				var mailF = f( S.emailLabel, S.email );
				var skip = on( 's[form_skip]' ) ? '<span class="qcld-pv-skip">' + t( 'sheet' === style ? 'notNow' : 'justChat' ) + '</span>' : '';
				var head = '<div class="qcld-pv-whead"><i></i><b>' + t( 'bot' ) + '</b></div>';
				var replyLine = reply ? '<p class="qcld-pv-reply"><i></i>' + esc( reply ) + '</p>' : '';
				var chips = '<div class="qcld-pv-chips">' + ( S.topicList || [] ).slice( 0, 3 ).map( function ( c ) { return '<span>' + esc( c ) + '</span>'; } ).join( '' ) + '</div>';
				var body = '';
				if ( 'sheet' === style ) {
					body = '<div class="qcld-pv-wbody"><div class="qcld-pv-bot">' + t( 'greeting' ) + '</div></div><div class="qcld-pv-dim"></div><div class="qcld-pv-sheet"><span class="qcld-pv-grab"></span><strong>' + esc( title || S.sheetTitle ) + '</strong><p>' + esc( text || S.sheetText ) + '</p><div class="qcld-pv-group">' + nameF + mailF + '</div>' + consent + '<span class="qcld-pv-btn qcld-pv-btn-wide">' + t( 'startChat' ) + '</span>' + skip + '</div>';
				} else if ( 'hello' === style ) {
					body = '<div class="qcld-pv-wbody qcld-pv-hello"><span class="qcld-pv-hav">AL</span><strong>' + esc( title || S.helloTitle ) + '</strong><p>' + esc( text || S.helloText ) + '</p>' + nameF + mailF + consent + '<span class="qcld-pv-btn qcld-pv-btn-wide">' + esc( S.helloStart ) + '</span>' + skip + '</div>';
				} else if ( 'departures' === style ) {
					var rows = ( S.topicList || [] ).slice( 0, 3 ).map( function ( c, i ) { return '<li><span>' + t( 'depNow' ) + '</span><span>' + esc( c ) + '</span><span>' + t( 0 === i ? 'depBoarding' : 'depOnTime' ) + '</span></li>'; } ).join( '' );
					body = '<div class="qcld-pv-board"><small>' + t( 'depGate' ) + '</small><strong>' + esc( title || S.depTitle ) + '</strong><ul>' + rows + '</ul>' + replyLine + '</div><div class="qcld-pv-wbody"><strong>' + t( 'getPass' ) + '</strong><div class="qcld-pv-row">' + f( '', S.email ) + '<span class="qcld-pv-btn">' + t( 'printPass' ) + '</span></div>' + ( 'optional' === askName ? '<span class="qcld-pv-add">' + t( 'addName' ) + '</span>' : nameF ) + consent + skip + '</div>';
				} else {
					var hero = '<div class="qcld-pv-hero"><strong>' + ( title ? esc( title ) : t( 'welcomeHi' ) + '<br>' + t( 'pass' === style ? 'welcomeWhere' : 'welcomeHelp' ) ) + '</strong>' + ( text || 'ticket' === style ? '<p>' + esc( text || S.welcomeText ) + '</p>' : '' ) + replyLine + '</div>';
					var cardIn = 'pass' === style
						? '<p class="qcld-pv-brand"><b>' + t( 'chatPass' ) + '</b><span>#4821</span></p>' + nameF + mailF + '<div class="qcld-pv-route"><span><small>' + t( 'from' ) + '</small>' + t( 'you' ) + '</span><span><small>' + t( 'to' ) + '</small>' + t( 'bot' ) + '</span></div>' + consent + '<span class="qcld-pv-btn qcld-pv-btn-wide">' + t( 'board' ) + ' &rarr;</span><span class="qcld-pv-barcode"></span>'
						: '<strong>' + t( 'startConversation' ) + '</strong>' + nameF + mailF + consent + '<span class="qcld-pv-btn qcld-pv-btn-wide">' + t( 'startChat' ) + ' &rarr;</span>';
					body = hero + '<div class="qcld-pv-ticket qcld-pv-t-' + style + '"><div class="qcld-pv-tmain">' + cardIn + '</div>' + ( 'ticket' === style ? '<span class="qcld-pv-stub">' + t( 'admitOne' ) + ' · #4821</span>' : '' ) + '</div>' + ( ( S.topicList || [] ).length ? '<p class="qcld-pv-dlabel">' + t( 'pass' === style ? 'destinations' : 'topics' ) + '</p>' + chips : '' ) + skip;
				}
				return '<div class="qcld-pv-win qcld-pv-s-' + style + '">' + head + body + '</div>';
			};
			var preview = function () {
				if ( ! aside ) { return; }
				var when = form.querySelector( '[name="s[ask_when]"]:checked' );
				when = when ? when.value : 'greeting';
				var askName = val( 's[ask_name]' );
				var name = 'no' === askName ? '' : '<span class="qcld-pv-field">' + esc( 'required' === askName ? <?php echo wp_json_encode( __( 'Your name', 'chatbot' ) ); ?> : <?php echo wp_json_encode( __( 'Your name (optional)', 'chatbot' ) ); ?> ) + '</span>';
				var consent = on( 's[consent]' ) ? '<label class="qcld-pv-consent"><span class="qcld-pv-box"></span>' + esc( val( 's[consent_text]' ) || aside.getAttribute( 'data-consent' ) ) + '</label>' : '';
				var card = '<div class="qcld-pv-card">' + name + '<span class="qcld-pv-field">' + esc( <?php echo wp_json_encode( __( 'Your email', 'chatbot' ) ); ?> ) + '</span>' + consent + '<span class="qcld-pv-btn">' + esc( 'before_chat' === when ? <?php echo wp_json_encode( __( 'Start chat', 'chatbot' ) ); ?> : <?php echo wp_json_encode( __( 'Send', 'chatbot' ) ); ?> ) + '</span></div>';
				var html;
				var styleEl = form.querySelector( '[name="s[form_style]"]:checked' );
				var style = styleEl ? styleEl.value : 'card';
				var picks = form.querySelectorAll( '.qcld-form-style' );
				for ( var p = 0; p < picks.length; p++ ) { picks[ p ].classList.toggle( 'is-on', picks[ p ].contains( styleEl ) ); }
				if ( 'before_chat' === when && 'card' !== style ) {
					html = styled( style, askName, consent );
				} else if ( 'before_chat' === when ) {
					// The form before the chat as the visitor sees it (owner's design A): the bot asks in a
					// bubble, the form is a card under it, and the message box waits until the visitor starts.
					var label = function ( t ) { return '<span class="qcld-pv-label">' + esc( t ) + '</span>'; };
					var gateName = 'no' === askName ? '' : label( 'required' === askName ? <?php echo wp_json_encode( __( 'Name', 'chatbot' ) ); ?> : <?php echo wp_json_encode( __( 'Name (optional)', 'chatbot' ) ); ?> ) + '<span class="qcld-pv-field">' + esc( <?php echo wp_json_encode( __( 'Your name', 'chatbot' ) ); ?> ) + '</span>';
					var gateCard = '<div class="qcld-pv-card qcld-pv-gate-card">' + gateName + label( <?php echo wp_json_encode( __( 'Email', 'chatbot' ) ); ?> ) + '<span class="qcld-pv-field">' + esc( <?php echo wp_json_encode( __( 'Your email', 'chatbot' ) ); ?> ) + '</span>' + consent + '<span class="qcld-pv-btn qcld-pv-btn-wide">' + esc( <?php echo wp_json_encode( __( 'Start chat', 'chatbot' ) ); ?> ) + ' &rarr;</span>' + ( on( 's[form_skip]' ) ? '<span class="qcld-pv-skip">' + esc( <?php echo wp_json_encode( __( 'No thanks, just chat', 'chatbot' ) ); ?> ) + '</span>' : '' ) + '</div>';
					html = '<div class="qcld-pv-gate"><div class="qcld-pv-bot"><strong>' + esc( val( 's[form_title]' ) || aside.getAttribute( 'data-title' ) ) + '</strong><br>' + esc( val( 's[form_text]' ) || aside.getAttribute( 'data-text' ) ) + '</div>' + gateCard + ( val( 's[form_contact_url]' ) ? '<p class="qcld-pv-alt">' + esc( <?php echo wp_json_encode( __( 'Prefer not to share? Contact us', 'chatbot' ) ); ?> ) + '</p>' : '' ) + '<div class="qcld-pv-locked">' + esc( <?php echo wp_json_encode( __( 'Add your email to start...', 'chatbot' ) ); ?> ) + '</div></div>';
				} else if ( 'after_help' === when ) {
					html = '<div class="qcld-pv-user">' + esc( <?php echo wp_json_encode( __( 'Do you ship to Canada?', 'chatbot' ) ); ?> ) + '</div><div class="qcld-pv-bot">' + esc( <?php echo wp_json_encode( __( 'Yes, in 5 to 7 days.', 'chatbot' ) ); ?> ) + '</div><div class="qcld-pv-bot">' + esc( aside.getAttribute( 'data-ask' ) ) + card + '</div>';
				} else {
					html = '<div class="qcld-pv-bot">' + esc( aside.getAttribute( 'data-' + ( 'visitor' === when ? 'visitor' : 'greeting' ) ) ) + '</div>';
				}
				aside.querySelector( '[data-preview]' ).innerHTML = html;
			};
			form.addEventListener( 'input', preview );
			form.addEventListener( 'change', preview );
			preview();
			var toCustom = function ( ev ) {
				if ( 'preset' === ev.target.name ) {
					return;
				}
				var custom = form.querySelector( 'input[name="preset"][value="custom"]' );
				if ( custom ) { custom.checked = true; }
				var cards = form.querySelectorAll( '.qcld-leads-preset' );
				for ( var i = 0; i < cards.length; i++ ) { cards[ i ].classList.toggle( 'is-on', cards[ i ].contains( custom ) ); }
			};
			form.addEventListener( 'change', toCustom );
			form.addEventListener( 'input', toCustom );
			form.addEventListener( 'change', function ( ev ) {
				if ( 'preset' !== ev.target.name ) { return; }
				var cards = form.querySelectorAll( '.qcld-leads-preset' );
				for ( var i = 0; i < cards.length; i++ ) { cards[ i ].classList.toggle( 'is-on', cards[ i ].contains( ev.target ) ); }
			} );
		}() );
		</script>
		<?php
		Admin_Pages::footer();
	}

	/**
	 * The looks of the form before the chat, for the picker.
	 *
	 * @return array<string, array{name: string, text: string}>
	 */
	public static function form_styles() {
		return array(
			'ticket'     => array(
				'name' => __( 'Welcome ticket', 'chatbot' ),
				'text' => __( 'A calm welcome with a ticket. Default for new sites.', 'chatbot' ),
			),
			'pass'       => array(
				'name' => __( 'Welcome pass', 'chatbot' ),
				'text' => __( 'A chat pass with a route and topics.', 'chatbot' ),
			),
			'departures' => array(
				'name' => __( 'Departures', 'chatbot' ),
				'text' => __( 'A departures board of your start menu.', 'chatbot' ),
			),
			'sheet'      => array(
				'name' => __( 'Bottom sheet', 'chatbot' ),
				'text' => __( 'Slides up over the chat.', 'chatbot' ),
			),
			'hello'      => array(
				'name' => __( 'Say hi', 'chatbot' ),
				'text' => __( 'Greets the visitor by name as they type.', 'chatbot' ),
			),
			'card'       => array(
				'name' => __( 'Card in the chat', 'chatbot' ),
				'text' => __( 'The bot asks; the form is a card under it.', 'chatbot' ),
			),
		);
	}

	/**
	 * The chat window's colours as CSS variables for the preview (the mode the window opens in).
	 *
	 * @return string
	 */
	private static function preview_palette() {
		if ( ! class_exists( '\\QuantumCloud\\Chatbot\\Window\\Window_Theme' ) ) {
			return '';
		}
		$theme  = \QuantumCloud\Chatbot\Window\Window_Theme::effective();
		$mode   = isset( $theme['mode'] ) && 'dark' === $theme['mode'] ? 'dark' : 'light';
		$colors = isset( $theme['colors'][ $mode ] ) && is_array( $theme['colors'][ $mode ] ) ? $theme['colors'][ $mode ] : array();
		$map    = array(
			'accent'   => '--pv-accent',
			'accentFg' => '--pv-accent-fg',
			'head'     => '--pv-head',
			'headFg'   => '--pv-head-fg',
			'bg'       => '--pv-bg',
			'fg'       => '--pv-fg',
			'bot'      => '--pv-bot',
			'border'   => '--pv-border',
		);
		$css    = '';
		foreach ( $map as $token => $var ) {
			$hex = isset( $colors[ $token ] ) ? sanitize_hex_color( (string) $colors[ $token ] ) : '';
			if ( $hex ) {
				$css .= $var . ':' . $hex . ';';
			}
		}
		$radius = isset( $theme['radius'] ) ? max( 0, min( 28, (int) $theme['radius'] ) ) : 16;
		return $css . '--pv-r:' . $radius . 'px;';
	}

	/**
	 * Texts for the preview of the form styles.
	 *
	 * @return array
	 */
	private static function preview_strings() {
		$texts = Lead_Capture::style_texts();
		$bot   = '';
		if ( class_exists( '\\QuantumCloud\\Chatbot\\Window\\Window_Render' ) ) {
			$bot = (string) \QuantumCloud\Chatbot\Window\Window_Render::text( 'qlcd_wp_chatbot_agent', '' );
		}
		$texts['bot']          = '' !== $bot ? $bot : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$texts['depTitle']     = sprintf( $texts['depTitle'], $texts['bot'] );
		$texts['helloStart']   = sprintf( $texts['helloStart'], $texts['bot'] );
		$texts['greeting']     = __( 'Hi! How can I help?', 'chatbot' );
		$texts['name']         = __( 'Your name', 'chatbot' );
		$texts['email']        = __( 'Your email', 'chatbot' );
		$texts['nameLabel']    = __( 'Name', 'chatbot' );
		$texts['nameOptLabel'] = __( 'Name (optional)', 'chatbot' );
		$texts['emailLabel']   = __( 'Email', 'chatbot' );
		$texts['startChat']    = __( 'Start chat', 'chatbot' );
		$texts['justChat']     = __( 'No thanks, just chat', 'chatbot' );
		$topics                = Lead_Capture::topics();
		$texts['topicList']    = $topics ? $topics : array( __( 'Shipping', 'chatbot' ), __( 'Returns', 'chatbot' ), __( 'Talk to us', 'chatbot' ) );
		return $texts;
	}

	/**
	 * Save: a newly chosen preset replaces the values; otherwise the fields are stored as Custom.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'chatbot' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : 'custom';
		$posted = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? map_deep( wp_unslash( $_POST['s'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- map_deep sanitizes.
		update_option( 'skip_chat_reactions_menu', ! empty( $_POST['thumbs'] ) ? '1' : '' );
		if ( isset( $_POST['keep_days'] ) ) {
			\QuantumCloud\Chatbot\Sessions\Web_Retention::save( absint( wp_unslash( $_POST['keep_days'] ) ) );
		}
		// One switch for the transcript (lead capture plan): the hosts' disable_email_transcript drives the
		// menu item and the GoodBye transcript, transcript_on_close the offer when the chat closes. Only a
		// change of the box changes them, so saving an existing site does not add the close offer
		// (reviewer, round 2).
		$transcript_now = ! empty( $posted['transcript_on_close'] );
		$transcript_was = isset( $_POST['transcript_was'] ) && '1' === sanitize_key( wp_unslash( $_POST['transcript_was'] ) );
		if ( $transcript_now === $transcript_was ) {
			$posted['transcript_on_close'] = (int) Lead_Settings::get( 'transcript_on_close' );
		} elseif ( 'custom' === $preset || Lead_Settings::preset() === $preset ) {
			update_option( 'disable_email_transcript', $transcript_now ? '' : '1' );
		}
		self::save_host_fields( isset( $_POST['host'] ) && is_array( $_POST['host'] ) ? array_map( 'sanitize_key', array_keys( wp_unslash( $_POST['host'] ) ) ) : array(), ! empty( $_POST['phone_check'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the keys are used, sanitized.
		if ( Lead_Settings::feature( 'checker' ) && isset( $_POST['checker_key'] ) ) {
			\QuantumCloud\Chatbot\Leads\Email_Checker::save( isset( $_POST['checker_service'] ) ? sanitize_key( wp_unslash( $_POST['checker_service'] ) ) : 'zerobounce', sanitize_text_field( wp_unslash( $_POST['checker_key'] ) ) );
		}
		$saved = 'settings';
		if ( 'custom' !== $preset && Lead_Settings::preset() !== $preset ) {
			Lead_Settings::apply_preset( $preset );
			$saved = 'preset';
		} else {
			self::store_fields( $posted );
		}
		Lead_Settings::sync_greeting();
		wp_safe_redirect( add_query_arg( 'saved', $saved, self::url() ) );
		exit;
	}

	/**
	 * The hosts' greeting options that moved here from Greeting & visitor details (lead capture plan,
	 * "What moves where"): option names stay, so nothing changes for existing sites. The phone options
	 * are kept as they are when the host does not offer the phone ask.
	 *
	 * @param string[] $on          Option names whose box was ticked.
	 * @param bool     $phone_check Whether "Check that the answer is a phone number" was ticked.
	 * @return void
	 */
	public static function save_host_fields( array $on, $phone_check ) {
		// WPBot Free's chat reads enable_asking_for_email, WPBot Pro's ask_email_wp_greetings: both move together.
		$email = in_array( 'ask_email_wp_greetings', $on, true ) ? '1' : '';
		update_option( 'ask_email_wp_greetings', $email );
		update_option( 'enable_asking_for_email', $email );
		$boxes = array( 'qc_email_subscription_offer' );
		if ( Lead_Settings::feature( 'gdpr' ) ) {
			$boxes[] = 'enable_wp_chatbot_gdpr_compliance';
		}
		if ( Lead_Settings::feature( 'phone' ) ) {
			$boxes[] = 'ask_phone_wp_greetings';
			update_option( 'disable_phone_validity', $phone_check ? '' : '1' );
		}
		foreach ( $boxes as $box ) {
			update_option( $box, in_array( $box, $on, true ) ? '1' : '' );
		}
	}

	/**
	 * WooCommerce coupon codes for the thumbs-up coupon (lead capture plan: the coupon picker, where the
	 * host answers lead_feature 'coupon_picker'; WPBot Pro Professional and Master). Published coupons
	 * only, newest first, at most 100.
	 *
	 * @return string[]
	 */
	public static function shop_coupons() {
		if ( ! Lead_Settings::feature( 'coupon_picker' ) || ! function_exists( 'get_posts' ) || ! post_type_exists( 'shop_coupon' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'all',
			)
		);
		$codes = array();
		foreach ( (array) $posts as $post ) {
			$code = isset( $post->post_title ) ? trim( (string) $post->post_title ) : '';
			if ( '' !== $code ) {
				$codes[] = $code;
			}
		}
		return array_values( array_unique( $codes ) );
	}

	/**
	 * Store the posted fields as Custom (checkboxes not posted are off).
	 *
	 * @param array $posted Posted values.
	 * @return void
	 */
	public static function store_fields( array $posted ) {
		foreach ( array( 'use_logged_in', 'after_thumbs_up', 'email_answer', 'transcript_on_close', 'consent', 'coupon', 'exit_survey', 'form_skip' ) as $box ) {
			$posted[ $box ] = empty( $posted[ $box ] ) ? 0 : 1;
		}
		$stored = get_option( Lead_Settings::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		if ( ! Lead_Settings::feature( 'coupon' ) ) {
			// A locked part keeps what was stored (a downgrade does not lose the owner's code).
			foreach ( array( 'coupon', 'coupon_code', 'coupon_delivery' ) as $key ) {
				unset( $posted[ $key ] );
			}
		}
		if ( ! Lead_Settings::feature( 'form_pages' ) ) {
			unset( $posted['form_pages'] );
		}
		if ( ! Lead_Settings::feature( 'exit_survey' ) ) {
			foreach ( array( 'exit_survey', 'exit_question', 'exit_answers', 'exit_followup' ) as $key ) {
				unset( $posted[ $key ] );
			}
		}
		$before = Lead_Settings::clean( array_merge( Lead_Settings::preset_values( Lead_Settings::preset() ), $stored ) );
		$after  = Lead_Settings::clean( array_merge( $before, $posted ) );
		// Saved without a change: the preset stays (reviewer, round 2: no "Custom" and no notice again).
		if ( $after === $before ) {
			return;
		}
		update_option( Lead_Settings::OPTION, $after );
		update_option( Lead_Settings::PRESET_OPTION, 'custom' );
	}

	/**
	 * One-time notice on existing sites: offer the Recommended preset.
	 *
	 * @return void
	 */
	public static function notice() {
		if ( ! current_user_can( self::capability() ) || get_option( self::NOTICE ) || 'custom' !== Lead_Settings::preset() ) {
			return;
		}
		$use  = wp_nonce_url( add_query_arg( array( 'action' => 'qcld_wpbot_leads_recommend' ), admin_url( 'admin-post.php' ) ), 'qcld_wpbot_leads_recommend' );
		$skip = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'qcld_wpbot_leads_recommend',
					'skip'   => 1,
				),
				admin_url( 'admin-post.php' )
			),
			'qcld_wpbot_leads_recommend'
		);
		echo '<div class="notice notice-info qcld-leads-notice"><p><strong>' . esc_html__( 'Get more leads from your chatbot', 'chatbot' ) . '</strong> ' .
			esc_html__( 'Ask for the email after the bot has helped, instead of before. Visitors answer more questions and share their email more often.', 'chatbot' ) .
			' <a class="button button-primary" href="' . esc_url( $use ) . '">' . esc_html__( 'Use Recommended', 'chatbot' ) . '</a> <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'See the settings', 'chatbot' ) . '</a> · <a href="' . esc_url( $skip ) . '">' . esc_html__( 'Not now', 'chatbot' ) . '</a></p></div>';
	}

	/**
	 * The notice's buttons.
	 *
	 * @return void
	 */
	public static function recommend() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'chatbot' ), 403 );
		}
		check_admin_referer( 'qcld_wpbot_leads_recommend' );
		update_option( self::NOTICE, 1, false );
		if ( empty( $_GET['skip'] ) ) {
			// Also switches the transcript on (one switch).
			Lead_Settings::apply_preset( 'recommended' );
			Lead_Settings::sync_greeting();
			wp_safe_redirect( add_query_arg( 'saved', 'preset', self::url() ) );
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
