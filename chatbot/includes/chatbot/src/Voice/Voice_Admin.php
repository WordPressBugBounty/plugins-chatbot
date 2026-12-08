<?php
/**
 * Voice settings in ChatBot › Voice (owner, 4 December 2026: "voice settings should go under ChatBot
 * not AI / Settings"), the voice preview and the Notices-bell messages.
 *
 * The hosts print the menu entry and the section inside their ChatBot settings form with
 * `do_action( 'qcld_wpbot_chat/settings_tabs', $action )` and `do_action( 'qcld_wpbot_chat/settings_sections' )`;
 * the section saves with that form (its own nonce). WPBot Pro adds its tabs (Voice chat) with the
 * filter `qcld_wpbot_chat/voice_settings_tabs`. The old AI Settings › Voice address redirects here.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\Admin\Admin_Pages;
use QuantumCloud\Chatbot\Admin\Ai_Settings_Page;
use QuantumCloud\Chatbot\Ai\Provider_Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Voice admin.
 */
final class Voice_Admin {

	const ID      = 'voice';
	const PAGE    = 'wpbot-panel';
	const NONCE   = 'qcld_wpbot_voice_nonce';
	const ACTION  = 'qcld_wpbot_voice_save';
	const DISMISS = 'qcld_wpbot_voice_notice_dismiss';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/settings_tabs', array( __CLASS__, 'nav' ) );
		add_action( 'qcld_wpbot_chat/settings_sections', array( __CLASS__, 'section' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_save' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'redirect_old' ), 1 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'qcld_wpbot_chat/ai_settings_providers_after', array( __CLASS__, 'providers_note' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_' . self::DISMISS, array( __CLASS__, 'dismiss' ) );
	}

	/**
	 * Who may change the voice settings.
	 *
	 * @return bool
	 */
	public static function can() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * The Voice settings address (ChatBot › Voice).
	 *
	 * @param string $tab Voice tab (listen, chat…); empty for the first.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$args = array(
			'page' => self::PAGE,
			'tab'  => self::ID,
		);
		if ( '' !== $tab ) {
			$args['vtab'] = sanitize_key( $tab );
		}
		/**
		 * The Voice settings address.
		 *
		 * @param string $url Address.
		 * @param string $tab Voice tab.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/voice_settings_url', add_query_arg( $args, admin_url( 'admin.php' ) ), $tab );
	}

	/**
	 * The Voice tabs: id => label. "listen" is always first.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		/**
		 * Tabs on ChatBot › Voice after "Speak & listen" (WPBot Pro adds "Voice chat"); "Voice messages"
		 * comes last when voice messages are available.
		 *
		 * @param array<string,string> $tabs id => label.
		 */
		$extra = apply_filters( 'qcld_wpbot_chat/voice_settings_tabs', array() );
		$tabs  = array( 'listen' => __( 'Speak & listen', 'chatbot' ) );
		foreach ( is_array( $extra ) ? $extra : array() as $id => $label ) {
			$id = sanitize_key( (string) $id );
			if ( '' !== $id && ! isset( $tabs[ $id ] ) && is_string( $label ) ) {
				$tabs[ $id ] = $label;
			}
		}
		if ( Messages::available() ) {
			$tabs[ Message_Admin::TAB ] = __( 'Voice messages', 'chatbot' );
		}
		return $tabs;
	}

	/**
	 * Every tab on ChatBot › Voice: the real tabs, then the Pro tabs this package lacks as information
	 * tabs (Voice_Pro_Teaser).
	 *
	 * @return array{tabs: array<string,string>, teasers: array<string,string>}
	 */
	public static function all_tabs() {
		$tabs    = self::tabs();
		$teasers = Voice_Pro_Teaser::missing( $tabs );
		return array(
			'tabs'    => array_merge( $tabs, $teasers ),
			'teasers' => $teasers,
		);
	}

	/**
	 * Whether this request is the ChatBot settings screen.
	 *
	 * @return bool
	 */
	private static function on_settings_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the page slug.
		return in_array( $page, array( self::PAGE, 'wpbot' ), true );
	}

	/**
	 * The module's admin look on the ChatBot settings screen (the Voice section uses it).
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! self::on_settings_screen() || ! self::can() ) {
			return;
		}
		wp_enqueue_style( Admin_Pages::STYLE, plugins_url( 'assets/admin/pages.css', defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 2 ) . '/chatbot.php' ), array( 'dashicons' ), defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1' );
	}

	/**
	 * The menu entry (in the host's ChatBot settings menu, under Chat).
	 *
	 * @param string $action The settings page address the host's entries use (admin.php?page=…).
	 * @return void
	 */
	public static function nav( $action = '' ) {
		if ( ! self::can() ) {
			return;
		}
		$action = is_string( $action ) && 0 === strpos( $action, 'admin.php?page=' ) ? $action : 'admin.php?page=' . self::PAGE;
		echo '<li tab-data="' . esc_attr( self::ID ) . '" data-section="#section-flip-voice"><a href="' . esc_attr( $action . '&tab=' . self::ID ) . '"> <span class="wpwbot-admin-tab-icon"><span class="dashicons dashicons-microphone" aria-hidden="true"></span></span> <span class="wpwbot-admin-tab-name">' . esc_html__( 'Voice', 'chatbot' ) . '</span> </a></li>';
	}

	/**
	 * The section (the same position as the menu entry; the host's menu opens sections by position).
	 *
	 * @return void
	 */
	public static function section() {
		if ( ! self::can() ) {
			return;
		}
		$all     = self::all_tabs();
		$tabs    = $all['tabs'];
		$teasers = $all['teasers'];
		$current = isset( $_GET['vtab'] ) ? sanitize_key( wp_unslash( $_GET['vtab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A tab.
		$current = isset( $tabs[ $current ] ) ? $current : 'listen';
		$s       = Voice_Settings::get();
		echo '<section id="section-flip-voice" class="qcld-settings-section"><div class="qcld-wpbot-page qcld-voice-settings">';
		echo '<h2 class="qcld-voice-title">' . esc_html__( 'Voice', 'chatbot' ) . '</h2>';
		echo '<p class="qcwp-lead">' . esc_html__( 'Let visitors speak to the chatbot and hear its answers. Voice uses the AI providers in AI / Settings (OpenAI, Gemini or Mistral); without one, the visitor\'s browser listens and speaks for free.', 'chatbot' ) . '</p>';
		wp_nonce_field( self::ACTION, self::NONCE );
		echo '<input type="hidden" name="qcld_wpbot_voice_form" value="1">';
		if ( count( $tabs ) > 1 ) {
			echo '<div class="qcwp-tabs qcld-voice-tabs" role="tablist" aria-label="' . esc_attr__( 'Voice sections', 'chatbot' ) . '">';
			foreach ( $tabs as $id => $label ) {
				echo '<button type="button" role="tab" class="qcwp-tab' . ( $id === $current ? ' is-active' : '' ) . '" id="qcld-voice-tab-' . esc_attr( $id ) . '" aria-controls="qcld-voice-panel-' . esc_attr( $id ) . '" aria-selected="' . ( $id === $current ? 'true' : 'false' ) . '" data-vtab="' . esc_attr( $id ) . '">' . esc_html( $label ) . ( isset( $teasers[ $id ] ) ? ' ' . Voice_Pro_Teaser::pill() : '' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pill() escapes.
			}
			echo '</div>';
		}
		foreach ( $tabs as $id => $label ) {
			echo '<div class="qcld-voice-panel" role="tabpanel" id="qcld-voice-panel-' . esc_attr( $id ) . '" aria-labelledby="qcld-voice-tab-' . esc_attr( $id ) . '"' . ( $id === $current ? '' : ' hidden' ) . '>';
			if ( 'listen' === $id ) {
				self::render_listen( $s );
				Voice_Pro_Teaser::pointer( $teasers );
			} elseif ( isset( $teasers[ $id ] ) ) {
				Voice_Pro_Teaser::render( $id );
			} elseif ( Message_Admin::TAB === $id && Messages::available() ) {
				Message_Admin::render();
			} else {
				/**
				 * Print a Voice tab's fields (inside the ChatBot settings form).
				 *
				 * @param string $id       Tab id.
				 * @param array  $settings Core voice settings.
				 */
				do_action( 'qcld_wpbot_chat/voice_settings_tab', $id, $s );
			}
			echo '</div>';
		}
		echo '</div></section>';
		self::tabs_script();
		self::preview_script();
	}

	/**
	 * Save with the ChatBot settings form (its own nonce and capability check).
	 *
	 * @return void
	 */
	public static function maybe_save() {
		if ( empty( $_POST['qcld_wpbot_voice_form'] ) || empty( $_POST[ self::NONCE ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::ACTION ) || ! self::can() ) {
			return;
		}
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every value is checked by Voice_Settings::sanitize() and the add-ons' own sanitizers.
		self::save( is_array( $post ) ? $post : array() );
	}

	/**
	 * Save posted values (the caller checked the user and the nonce).
	 *
	 * @param array $post Posted values (unslashed).
	 * @return void
	 */
	public static function save( array $post ) {
		$values = isset( $post['voice'] ) && is_array( $post['voice'] ) ? $post['voice'] : array();
		// Unticked boxes are not posted.
		foreach ( array( 'dictate', 'read', 'cache' ) as $box ) {
			$values[ $box ] = empty( $values[ $box ] ) ? 0 : 1;
		}
		Voice_Settings::save( $values );
		if ( ! empty( $values['dictate'] ) || ! empty( $values['read'] ) ) {
			delete_option( Voice_Migration::NOTICE );
		}
		if ( Messages::available() ) {
			Message_Admin::save( $post );
		}
		/**
		 * After the Voice settings were saved (WPBot Pro saves its Voice chat fields).
		 *
		 * @param array $post Posted values (unslashed).
		 */
		do_action( 'qcld_wpbot_chat/voice_settings_save', $post );
	}

	/**
	 * The old address (AI / Settings › Voice) opens ChatBot › Voice.
	 *
	 * @return void
	 */
	public static function redirect_old() {
		if ( wp_doing_ajax() || 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET' ) ) {
			return;
		}
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the address.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the address.
		if ( strtolower( Ai_Settings_Page::SLUG ) === $page && self::ID === $section && self::can() ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	/**
	 * A line under AI / Settings › Providers: voice uses these providers.
	 *
	 * @return void
	 */
	public static function providers_note() {
		echo '<p class="qcwp-help qcld-voice-providers-note">' . esc_html__( 'Voice (speak to ask, read answers aloud) uses OpenAI, Gemini or Mistral from here.', 'chatbot' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Voice settings', 'chatbot' ) . ' &rsaquo;</a></p>';
	}

	/**
	 * Provider choices with whether each is ready.
	 *
	 * @return array<string,string>
	 */
	public static function choices() {
		$labels = array(
			'openai'  => 'OpenAI',
			'gemini'  => 'Gemini',
			'mistral' => 'Mistral',
		);
		$out    = array(
			/* translators: %s: provider name, or "the browser". */
			'auto'    => __( 'Same as AI Settings (now: %s)', 'chatbot' ),
			'browser' => __( 'The visitor\'s browser (free, no key)', 'chatbot' ),
		);
		foreach ( $labels as $id => $label ) {
			$out[ $id ] = Provider_Settings::is_set_up( $id )
				? $label
				/* translators: %s: provider name. */
				: sprintf( __( '%s (add its key in AI Settings first)', 'chatbot' ), $label );
		}
		return $out;
	}

	/**
	 * Name of what "auto" uses for a kind.
	 *
	 * @param string $kind stt or tts.
	 * @return string
	 */
	private static function now_using( $kind ) {
		$names = array(
			'openai'  => 'OpenAI',
			'gemini'  => 'Gemini',
			'mistral' => 'Mistral',
			'browser' => __( 'the browser', 'chatbot' ),
		);
		$id    = Voice_Settings::resolve( $kind );
		return isset( $names[ $id ] ) ? $names[ $id ] : $id;
	}

	/**
	 * Print "Speak & listen".
	 *
	 * @param array $s Voice settings.
	 * @return void
	 */
	private static function render_listen( array $s ) {
		$n = 'voice';

		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Voice in the chat window', 'chatbot' ) . '</h2>';
		self::check( $n . '[dictate]', ! empty( $s['dictate'] ), __( 'Speak to ask (mic in the message box)', 'chatbot' ), __( 'Visitors tap the mic and speak; their words appear in the box and the question is sent when they pause. Everything the chatbot can answer works by voice.', 'chatbot' ) );
		self::check( $n . '[read]', ! empty( $s['read'] ), __( 'Read answers aloud', 'chatbot' ), __( 'A speaker button under each answer, and "Read replies aloud" in the chat window menu so visitors can turn it off.', 'chatbot' ) );
		echo '<label class="qcwp-label" for="qcwp-voice-when">' . esc_html__( 'Read answers aloud automatically', 'chatbot' ) . '</label>';
		self::select(
			'qcwp-voice-when',
			$n . '[read_when]',
			$s['read_when'],
			array(
				'spoken' => __( 'Only after a spoken question (recommended)', 'chatbot' ),
				'always' => __( 'Every answer', 'chatbot' ),
			)
		);
		echo '</div>';

		$choices = self::choices();
		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Who listens and speaks', 'chatbot' ) . '</h2><p class="qcwp-help">' . esc_html__( 'OpenAI, Gemini and Mistral can listen and speak with the keys in AI Settings; Claude, DeepSeek and the others cannot. The browser is free, works in Chrome, Edge and Safari, and sends the visitor\'s voice to the browser maker (for example Google) to turn it into text.', 'chatbot' ) . '</p><div class="qcwp-two">';
		foreach ( array(
			'stt' => __( 'Listening (speech to text)', 'chatbot' ),
			'tts' => __( 'Speaking (text to speech)', 'chatbot' ),
		) as $kind => $label ) {
			$options         = $choices;
			$options['auto'] = sprintf( $choices['auto'], self::now_using( $kind ) );
			echo '<div><label class="qcwp-label" for="qcwp-voice-' . esc_attr( $kind ) . '">' . esc_html( $label ) . '</label>';
			self::select( 'qcwp-voice-' . $kind, $n . '[' . $kind . ']', $s[ $kind ], $options );
			echo '</div>';
		}
		echo '</div></div>';

		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Voice', 'chatbot' ) . '</h2><div class="qcwp-two">';
		echo '<div><label class="qcwp-label" for="qcwp-voice-openai">' . esc_html__( 'OpenAI voice', 'chatbot' ) . '</label>';
		self::select( 'qcwp-voice-openai', $n . '[voice_openai]', $s['voice_openai'], array_combine( Openai_Speech::VOICES, array_map( 'ucfirst', Openai_Speech::VOICES ) ) );
		echo '</div><div><label class="qcwp-label" for="qcwp-voice-gemini">' . esc_html__( 'Gemini voice', 'chatbot' ) . '</label>';
		self::select( 'qcwp-voice-gemini', $n . '[voice_gemini]', $s['voice_gemini'], array_combine( Gemini_Speech::VOICES, Gemini_Speech::VOICES ) );
		echo '</div><div><label class="qcwp-label" for="qcwp-voice-mistral">' . esc_html__( 'Mistral voice', 'chatbot' ) . '</label>';
		echo '<input class="qcwp-input" id="qcwp-voice-mistral" name="' . esc_attr( $n ) . '[voice_mistral]" value="' . esc_attr( $s['voice_mistral'] ) . '" placeholder="' . esc_attr( Mistral_Speech::DEFAULT_VOICE ) . '"><p class="qcwp-help">' . esc_html__( 'A voice id or slug from your Mistral account; empty for the default voice.', 'chatbot' ) . '</p>';
		echo '</div><div><label class="qcwp-label" for="qcwp-voice-browser">' . esc_html__( 'Browser voice', 'chatbot' ) . '</label>';
		echo '<input class="qcwp-input" id="qcwp-voice-browser" name="' . esc_attr( $n ) . '[voice_browser]" value="' . esc_attr( $s['voice_browser'] ) . '" list="qcwp-voice-browser-list"><datalist id="qcwp-voice-browser-list"></datalist><p class="qcwp-help">' . esc_html__( 'Empty: the best voice the visitor\'s browser has for the language.', 'chatbot' ) . '</p></div>';
		echo '<div><label class="qcwp-label" for="qcwp-voice-speed">' . esc_html__( 'Speed', 'chatbot' ) . '</label><input type="number" class="qcwp-input" style="width:100px" step="0.05" min="0.7" max="1.5" id="qcwp-voice-speed" name="' . esc_attr( $n ) . '[speed]" value="' . esc_attr( (string) $s['speed'] ) . '"></div>';
		echo '<div><label class="qcwp-label" for="qcwp-voice-lang">' . esc_html__( 'Language', 'chatbot' ) . '</label><input class="qcwp-input" style="width:140px" id="qcwp-voice-lang" name="' . esc_attr( $n ) . '[language]" value="' . esc_attr( $s['language'] ) . '" placeholder="en-US"><p class="qcwp-help">' . esc_html__( 'Empty: the page\'s language.', 'chatbot' ) . '</p></div>';
		echo '</div><label class="qcwp-label" for="qcwp-voice-tone">' . esc_html__( 'Tone (OpenAI and Gemini)', 'chatbot' ) . '</label><input class="qcwp-input" id="qcwp-voice-tone" name="' . esc_attr( $n ) . '[tone]" value="' . esc_attr( $s['tone'] ) . '">';
		echo '<div class="qcwp-row" style="margin-top:12px"><input class="qcwp-input" id="qcwp-voice-sample" value="' . esc_attr__( 'Hello! I can help you find a product, check an order or answer a question.', 'chatbot' ) . '" aria-label="' . esc_attr__( 'Preview text', 'chatbot' ) . '"><button type="button" class="button" id="qcwp-voice-preview">' . esc_html__( 'Preview voice', 'chatbot' ) . '</button></div><p class="qcwp-help" id="qcwp-voice-preview-note" role="status"></p>';
		echo '</div>';

		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Limits', 'chatbot' ) . '</h2><div class="qcwp-two">';
		self::number( $n . '[pause_ms]', $s['pause_ms'], 500, 4000, __( 'Send after a pause of', 'chatbot' ), __( 'milliseconds', 'chatbot' ) );
		self::number( $n . '[max_dictation]', $s['max_dictation'], 10, 120, __( 'Longest spoken question', 'chatbot' ), __( 'seconds', 'chatbot' ) );
		self::number( $n . '[daily_minutes]', $s['daily_minutes'], 0, 240, __( 'Voice minutes per visitor per day', 'chatbot' ), __( 'minutes (0 = no limit)', 'chatbot' ) );
		/**
		 * Extra voice limit fields (WPBot Pro prints the longest voice chat).
		 *
		 * @param array $settings Voice settings.
		 */
		do_action( 'qcld_wpbot_chat/voice_settings_fields', $s );
		echo '</div>';
		self::check( $n . '[cache]', ! empty( $s['cache'] ), __( 'Keep audio of phrases spoken again and again', 'chatbot' ), __( 'The greeting, start menu answers and saved answers are spoken once and then played from your site, which is faster and costs nothing. Answers with a visitor\'s own details are never kept.', 'chatbot' ) );
		echo '<p class="qcwp-help">' . esc_html__( 'Voice calls count towards the AI spending limits (group "Voice").', 'chatbot' ) . '</p></div>';

		echo '<details class="qcwp-card"><summary><strong>' . esc_html__( 'Models (advanced)', 'chatbot' ) . '</strong></summary><div class="qcwp-two" style="margin-top:12px">';
		foreach ( array(
			'model_openai_stt'  => __( 'OpenAI listening model', 'chatbot' ),
			'model_openai_tts'  => __( 'OpenAI speaking model', 'chatbot' ),
			'model_gemini_stt'  => __( 'Gemini listening model', 'chatbot' ),
			'model_gemini_tts'  => __( 'Gemini speaking model', 'chatbot' ),
			'model_mistral_stt' => __( 'Mistral listening model', 'chatbot' ),
			'model_mistral_tts' => __( 'Mistral speaking model', 'chatbot' ),
		) as $key => $label ) {
			echo '<div><label class="qcwp-label" for="qcwp-voice-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><input class="qcwp-input" id="qcwp-voice-' . esc_attr( $key ) . '" name="' . esc_attr( $n . '[' . $key . ']' ) . '" value="' . esc_attr( $s[ $key ] ) . '" placeholder="' . esc_attr( Voice_Settings::DEFAULTS[ $key ] ) . '"></div>';
		}
		echo '</div></details>';
	}

	/**
	 * The Voice tabs switch without leaving the page; the address keeps the open tab.
	 *
	 * @return void
	 */
	private static function tabs_script() {
		?>
		<style>
		.qcld-voice-settings { max-width: 1100px; }
		.qcld-voice-settings .qcld-voice-title { font-size: 20px; font-weight: 700; margin: 0 0 6px; padding: 0; }
		.qcld-voice-settings .qcwp-lead { margin-bottom: 16px; }
		.qcld-voice-settings .qcwp-tabs { margin-bottom: 16px; }
		.qcld-voice-settings button.qcwp-tab { cursor: pointer; font-family: inherit; }
		.qcld-voice-settings .qcwp-card h2 { font-size: 16px; }
		.qcld-voice-settings .qcwp-tabs { float: none; width: auto; clear: both; }
		.qcld-voice-settings .qcwp-input, .qcld-voice-settings .qcwp-select { font-size: 14px; line-height: 1.4; min-height: 38px; }
		.qcld-voice-settings .qcld-voice-pro { background: var(--wpb-accent-soft, #e9f6ee); color: var(--wpb-accent-text, #137a3a); margin-right: 6px; font-size: 11px; font-weight: 600; }
		.qcld-voice-settings .qcwp-tab .qcld-voice-pro { margin: 0 0 0 4px; }
		.qcld-voice-teaser-benefits { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 24px; margin: 8px 0 20px; }
		.qcld-voice-teaser-benefits h3 { margin: 0 0 6px; font-size: 15px; }
		.qcld-voice-teaser-benefits .qcwp-help { margin: 0; }
		.qcld-voice-teaser-features { list-style: disc; padding-left: 20px; }
		.qcld-voice-teaser-features li { margin-bottom: 6px; }
		.qcld-voice-teaser-pointer { margin: 4px 0 16px; }
		</style>
		<script>
		( function () {
			var root = document.querySelector( '.qcld-voice-settings' );
			if ( ! root ) {
				return;
			}
			root.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest ? e.target.closest( '[data-vtab]' ) : null;
				if ( ! btn ) {
					return;
				}
				var id = btn.getAttribute( 'data-vtab' );
				if ( 'A' === btn.tagName ) {
					e.preventDefault();
				}
				root.querySelectorAll( 'button[data-vtab]' ).forEach( function ( b ) {
					var on = b.getAttribute( 'data-vtab' ) === id;
					b.classList.toggle( 'is-active', on );
					b.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				} );
				root.querySelectorAll( '.qcld-voice-panel' ).forEach( function ( p ) {
					p.hidden = p.id !== 'qcld-voice-panel-' + id;
				} );
				try {
					var url = new URL( window.location.href );
					url.searchParams.set( 'tab', 'voice' );
					url.searchParams.set( 'vtab', id );
					window.history.replaceState( null, '', url.toString() );
					var form = root.closest( 'form' );
					if ( form ) {
						var act = new URL( form.getAttribute( 'action' ) || window.location.href, window.location.href );
						act.searchParams.set( 'tab', 'voice' );
						act.searchParams.set( 'vtab', id );
						form.setAttribute( 'action', act.pathname.replace( /^.*\//, '' ) + act.search );
					}
				} catch ( err ) {}
			} );
		}() );
		</script>
		<?php
	}

	/**
	 * Notices-bell message after the update: voice is new, or Google/Azure moved to AI Settings.
	 *
	 * @return void
	 */
	public static function notice() {
		$kind = (string) get_option( Voice_Migration::NOTICE, '' );
		if ( '' === $kind || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::url();
		$dismiss  = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS ), self::DISMISS );
		if ( 'provider_changed' === $kind ) {
			$text  = __( 'Voice now uses the AI providers in AI / Settings (OpenAI, Gemini or Mistral) or the visitor\'s browser. Google Cloud Speech and Azure are no longer used, so check how your chatbot sounds.', 'chatbot' );
			$class = 'notice-warning';
		} else {
			$text  = __( 'New: visitors can speak to your chatbot and hear its answers. Turn it on in ChatBot › Voice.', 'chatbot' );
			$class = 'notice-info';
		}
		echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( $text ) . ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Voice settings', 'chatbot' ) . '</a> · <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'chatbot' ) . '</a></p></div>';
	}

	/**
	 * Dismiss the message.
	 *
	 * @return void
	 */
	public static function dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'chatbot' ) );
		}
		check_admin_referer( self::DISMISS );
		delete_option( Voice_Migration::NOTICE );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * A checkbox.
	 *
	 * @param string $name  Field name.
	 * @param bool   $on    Ticked.
	 * @param string $label Label.
	 * @param string $help  Help.
	 * @return void
	 */
	public static function check( $name, $on, $label, $help ) {
		echo '<label class="qcwp-check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . ( $on ? ' checked' : '' ) . '><span><strong>' . esc_html( $label ) . '</strong><small>' . esc_html( $help ) . '</small></span></label>';
	}

	/**
	 * A select.
	 *
	 * @param string $id      Id.
	 * @param string $name    Name.
	 * @param string $current Current value.
	 * @param array  $options value => label.
	 * @return void
	 */
	private static function select( $id, $name, $current, array $options ) {
		echo '<select class="qcwp-select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . ( (string) $value === (string) $current ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * A number field with a unit.
	 *
	 * @param string $name  Name.
	 * @param int    $value Value.
	 * @param int    $min   Min.
	 * @param int    $max   Max.
	 * @param string $label Label.
	 * @param string $unit  Unit.
	 * @return void
	 */
	public static function number( $name, $value, $min, $max, $label, $unit ) {
		$id = 'qcwp-' . sanitize_html_class( str_replace( array( '[', ']' ), array( '-', '' ), $name ) );
		echo '<div><label class="qcwp-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><div class="qcwp-row"><input type="number" class="qcwp-input" style="width:110px" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"><span class="qcwp-help" style="margin:0">' . esc_html( $unit ) . '</span></div></div>';
	}

	/**
	 * Preview: plays the sample with the chosen speaking provider (the browser speaks in the browser).
	 *
	 * @return void
	 */
	private static function preview_script() {
		$data = array(
			'url'     => esc_url_raw( rest_url( \QuantumCloud\Chatbot\Rest\Routes::NS . '/voice/preview' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'working' => __( 'Speaking…', 'chatbot' ),
			'browser' => __( 'This is the visitor\'s browser voice; each browser sounds a little different.', 'chatbot' ),
		);
		?>
		<script>
		( function () {
			var D = <?php echo wp_json_encode( $data ); ?>;
			var btn = document.getElementById( 'qcwp-voice-preview' );
			var note = document.getElementById( 'qcwp-voice-preview-note' );
			var list = document.getElementById( 'qcwp-voice-browser-list' );
			if ( list && window.speechSynthesis ) {
				var fill = function () {
					list.innerHTML = '';
					window.speechSynthesis.getVoices().forEach( function ( v ) {
						var o = document.createElement( 'option' );
						o.value = v.name;
						o.label = v.lang;
						list.appendChild( o );
					} );
				};
				fill();
				window.speechSynthesis.onvoiceschanged = fill;
			}
			if ( ! btn ) {
				return;
			}
			function val( id ) {
				var el = document.getElementById( id );
				return el ? el.value : '';
			}
			btn.addEventListener( 'click', function () {
				var text = val( 'qcwp-voice-sample' );
				note.textContent = D.working;
				fetch( D.url, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': D.nonce },
					body: JSON.stringify( {
						text: text,
						provider: val( 'qcwp-voice-tts' ),
						voice_openai: val( 'qcwp-voice-openai' ),
						voice_gemini: val( 'qcwp-voice-gemini' ),
						voice_mistral: val( 'qcwp-voice-mistral' ),
						speed: val( 'qcwp-voice-speed' ),
						tone: val( 'qcwp-voice-tone' )
					} )
				} ).then( function ( r ) {
					return r.json().then( function ( j ) {
						return { ok: r.ok, j: j };
					} );
				} ).then( function ( res ) {
					if ( res.ok && res.j.audio ) {
						var a = new Audio( 'data:' + res.j.mime + ';base64,' + res.j.audio );
						a.play();
						note.textContent = res.j.label || '';
					} else if ( res.j && 'qcld_wpbot_voice_browser' === res.j.code && window.speechSynthesis ) {
						var u = new SpeechSynthesisUtterance( text );
						u.lang = val( 'qcwp-voice-lang' ) || document.documentElement.lang || 'en-US';
						u.rate = parseFloat( val( 'qcwp-voice-speed' ) ) || 1;
						var name = val( 'qcwp-voice-browser' );
						window.speechSynthesis.getVoices().forEach( function ( v ) {
							if ( v.name === name ) {
								u.voice = v;
							}
						} );
						window.speechSynthesis.cancel();
						window.speechSynthesis.speak( u );
						note.textContent = D.browser;
					} else {
						note.textContent = ( res.j && res.j.message ) || 'Error';
					}
				} ).catch( function ( e ) {
					note.textContent = String( e );
				} );
			} );
		}() );
		</script>
		<?php
	}
}
