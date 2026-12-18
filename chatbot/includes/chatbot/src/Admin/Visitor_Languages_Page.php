<?php
/**
 * ChatBot > Visitor languages (owner, 16 and 17 December 2026): the switches for the visitor's own
 * language, and the owner's texts the AI translated, to review, edit or remove.
 *
 * The same screen in WPBot Free and WPBot Pro (Pro's Language Center links to it).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Admin;

use QuantumCloud\Chatbot\Settings\Owner_Translator;
use QuantumCloud\Chatbot\Settings\String_Registry;
use QuantumCloud\Chatbot\Settings\Visitor_Language;
use QuantumCloud\Chatbot\Settings\Wp_Locales;

defined( 'ABSPATH' ) || exit;

/**
 * Visitor languages page.
 */
final class Visitor_Languages_Page {

	const SLUG   = 'qcld-wpbot-visitor-languages';
	const ACTION = 'qcld_wpbot_visitor_languages_save';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_filter( 'qcld_wpbot_chat/admin_pages', array( __CLASS__, 'register' ) );
	}

	/**
	 * Capability.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'qcld_wpbot_chat/visitor_languages_capability', 'manage_options' );
	}

	/**
	 * Registers the page with the module's admin design.
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public static function register( $pages ) {
		$pages   = (array) $pages;
		$pages[] = array(
			'slug'       => self::SLUG,
			'title'      => __( 'Visitor languages', 'chatbot' ),
			'icon'       => 'dashicons-translation',
			'capability' => self::capability(),
		);
		return $pages;
	}

	/**
	 * Menu.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( Train_Page::parent(), esc_html__( 'Visitor languages', 'chatbot' ), esc_html__( 'Visitor languages', 'chatbot' ), self::capability(), self::SLUG, array( __CLASS__, 'render' ) );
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
	 * Saves the switches and the reviewed texts.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'chatbot' ) );
		}
		check_admin_referer( self::ACTION );
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized where it is read.
		Visitor_Language::save( isset( $post['visitor'] ) && is_array( $post['visitor'] ) ? $post['visitor'] : array() );
		$all = Owner_Translator::all();
		foreach ( isset( $post['auto'] ) && is_array( $post['auto'] ) ? $post['auto'] : array() as $locale => $rows ) {
			$locale = sanitize_text_field( (string) $locale );
			if ( ! isset( $all[ $locale ] ) || ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $id => $row ) {
				$id = sanitize_text_field( (string) $id );
				if ( ! isset( $all[ $locale ][ $id ] ) || ! is_array( $row ) ) {
					continue;
				}
				$text  = isset( $row['text'] ) ? $row['text'] : '';
				$text  = is_array( $text ) ? array_map( 'strval', $text ) : (string) $text;
				$now   = $all[ $locale ][ $id ]['text'];
				$keep  = ! empty( $row['keep'] );
				$gone  = ! empty( $row['remove'] );
				$edits = $text !== $now;
				if ( $gone ) {
					Owner_Translator::review( $locale, $id, is_array( $now ) ? array( '' ) : '' );
				} elseif ( $edits || $keep ) {
					Owner_Translator::review( $locale, $id, $text );
				}
			}
		}//end foreach
		wp_safe_redirect( add_query_arg( 'saved', '1', self::url() ) );
		exit;
	}

	/**
	 * A text id as words for the owner.
	 *
	 * @param string $id Id.
	 * @return string
	 */
	private static function label( $id ) {
		if ( 0 === strpos( $id, 'menu:' ) ) {
			return __( 'Start menu item', 'chatbot' );
		}
		if ( 0 === strpos( $id, 'faq:' ) ) {
			return __( 'FAQ', 'chatbot' );
		}
		$string = String_Registry::get( (string) substr( $id, 5 ) );
		return $string ? $string['label'] : __( 'Chat text', 'chatbot' );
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
		$s     = Visitor_Language::settings();
		$all   = Owner_Translator::all();
		$saved = isset( $_GET['saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		Admin_Pages::header( self::SLUG, __( 'Visitor languages', 'chatbot' ) );
		?>
		<style>
			.qcld-vl-table .qcld-vl-col-text { width: 34%; }
			.qcld-vl-table .qcld-vl-col-status { width: 16%; }
			@media (max-width: 782px) {
				.qcld-vl-table thead { display: none; }
				.qcld-vl-table td { display: block; width: auto; }
			}
		</style>
		<p class="qcld-vl-lead"><?php esc_html_e( 'The chat speaks each visitor\'s language: the language they write in, the page\'s translation, or their browser\'s. It knows 30 major languages; anyone else gets your site\'s language.', 'chatbot' ); ?></p>
		<?php if ( $saved ) : ?>
			<div class="wpb-strip"><p><?php esc_html_e( 'Settings saved.', 'chatbot' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="qcld-vl-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<?php wp_nonce_field( self::ACTION ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Visitor\'s language', 'chatbot' ); ?></th>
					<td>
						<label><input type="checkbox" name="visitor[detect]" value="1" <?php checked( $s['detect'] ); ?>> <?php esc_html_e( 'Detect the visitor\'s language', 'chatbot' ); ?></label>
						<p class="description"><?php esc_html_e( 'Off: every visitor gets your site\'s language, as before.', 'chatbot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Languages the chatbot may use', 'chatbot' ); ?></th>
					<td>
						<label><input type="radio" name="visitor[scope]" value="all" <?php checked( 'all', $s['scope'] ); ?>> <?php esc_html_e( 'Any of the 30 major languages', 'chatbot' ); ?></label><br>
						<label><input type="radio" name="visitor[scope]" value="site" <?php checked( 'site', $s['scope'] ); ?>> <?php esc_html_e( 'Only my site\'s languages (Language Center, WPML, Polylang)', 'chatbot' ); ?></label>
						<p class="description">
							<?php
							$names = array();
							foreach ( Visitor_Language::LOCALES as $locale ) {
								$names[] = Wp_Locales::english_name( $locale );
							}
							echo esc_html( implode( ', ', $names ) );
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Your own texts', 'chatbot' ); ?></th>
					<td>
						<label><input type="checkbox" name="visitor[translate]" value="1" <?php checked( $s['translate'] ); ?>> <?php esc_html_e( 'Translate my texts automatically', 'chatbot' ); ?></label>
						<p class="description"><?php esc_html_e( 'The chat\'s own texts are already translated. Texts you wrote (your greeting, start menu items, FAQ answers) are translated with your AI provider once per language, when the first visitor in that language opens the chat, and shown at once. Review them below. Off, or without AI: visitors see your texts in your site\'s language.', 'chatbot' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Translated with AI', 'chatbot' ); ?></h2>
			<?php if ( ! $all ) : ?>
				<p class="description"><?php esc_html_e( 'Nothing yet. Translations appear here after the first visitor in another language opens the chat.', 'chatbot' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $all as $locale => $rows ) : ?>
				<h3><?php echo esc_html( Wp_Locales::english_name( (string) $locale ) ); ?></h3>
				<table class="widefat striped qcld-vl-table">
					<thead><tr><th class="qcld-vl-col-text"><?php esc_html_e( 'Your text', 'chatbot' ); ?></th><th><?php esc_html_e( 'Translation', 'chatbot' ); ?></th><th class="qcld-vl-col-status"><?php esc_html_e( 'Status', 'chatbot' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( (array) $rows as $id => $row ) : ?>
						<?php
						$base = 'auto[' . $locale . '][' . $id . ']';
						$text = isset( $row['text'] ) ? $row['text'] : '';
						?>
						<tr>
							<td>
								<strong><?php echo esc_html( self::label( (string) $id ) ); ?></strong>
								<?php if ( isset( $row['source'] ) ) : ?>
									<div class="description qcld-vl-source"><?php echo esc_html( is_array( $row['source'] ) ? implode( ' / ', array_map( 'strval', $row['source'] ) ) : (string) $row['source'] ); ?></div>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( is_array( $text ) ) : ?>
									<?php foreach ( array_values( $text ) as $i => $line ) : ?>
										<textarea class="large-text" rows="2" name="<?php echo esc_attr( $base . '[text][' . $i . ']' ); ?>"><?php echo esc_textarea( (string) $line ); ?></textarea>
									<?php endforeach; ?>
								<?php else : ?>
									<textarea class="large-text" rows="2" name="<?php echo esc_attr( $base . '[text]' ); ?>"><?php echo esc_textarea( (string) $text ); ?></textarea>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! empty( $row['reviewed'] ) ) : ?>
									<span class="qcld-vl-ok"><?php esc_html_e( 'Reviewed', 'chatbot' ); ?></span>
								<?php else : ?>
									<span class="qcld-vl-auto"><?php esc_html_e( 'Auto, not reviewed', 'chatbot' ); ?></span><br>
									<label><input type="checkbox" name="<?php echo esc_attr( $base . '[keep]' ); ?>" value="1"> <?php esc_html_e( 'Mark as reviewed', 'chatbot' ); ?></label>
								<?php endif; ?>
								<br><label><input type="checkbox" name="<?php echo esc_attr( $base . '[remove]' ); ?>" value="1"> <?php esc_html_e( 'Remove', 'chatbot' ); ?></label>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endforeach; ?>
			<?php submit_button( __( 'Save', 'chatbot' ) ); ?>
		</form>
		<?php
		Admin_Pages::footer();
	}
}
