<?php
/**
 * Suggested questions from the knowledge base (Start Menu relevance SR4, owner 24 November 2026).
 *
 * One AI request per site language turns the knowledge base's main topics (the titles of the pages
 * it reads, and the FAQ questions) into 6–10 short questions visitors could ask. They are only
 * suggestions: the owner approves, edits, removes or adds questions under Start Menu > Items, and
 * only approved ones show, in "Try asking" and after "Ask a question" (the 3 that match the page
 * best). Without approved questions, FAQ questions are used as before. They never take one of the
 * 4 start menu places (owner R4).
 *
 * Written when the owner asks (Suggest questions with AI), then at most once a week while the
 * knowledge base is on (never before the owner asked once). Available when an edition says so (`qcld_wpbot_chat/menu_questions_available`,
 * WPBot Pro) and an AI provider answers. Stored in one option: locale => [ { text, on, source } ].
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Menu;

use QuantumCloud\Chatbot\Ai\Ai_Client;
use QuantumCloud\Chatbot\Knowledge\Faq;
use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Suggested questions.
 */
final class Menu_Questions {

	/**
	 * Option: the questions.
	 */
	const OPTION = 'qcld_wpbot_menu_questions';

	/**
	 * Option: when they were last written (timestamp).
	 */
	const WRITTEN = 'qcld_wpbot_menu_questions_written';

	/**
	 * Weekly cron hook.
	 */
	const CRON = 'qcld_wpbot_chat_menu_questions';

	/**
	 * Usage feature id.
	 */
	const FEATURE = 'menu_questions';

	/**
	 * Most questions kept per language, most topics sent, shown per page.
	 */
	const MAX       = 30;
	const TOPICS    = 60;
	const PER_PAGE  = 3;
	const MAX_CHARS = 120;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule' ), 30 );
		add_action( self::CRON, array( __CLASS__, 'weekly' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_save' ), 11 );
		add_action( 'wp_ajax_qcld_wpbot_menu_questions_write', array( __CLASS__, 'ajax_write' ) );
	}

	/**
	 * Whether questions can be written by AI.
	 *
	 * @return bool
	 */
	public static function available() {
		/**
		 * Whether suggested questions may be written by AI (WPBot Pro: true).
		 *
		 * @param bool $available Default false.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/menu_questions_available', false ) && Menu_Defaults::ai_answers();
	}

	/**
	 * All questions of a language.
	 *
	 * @param string $locale Locale ('' for the site's).
	 * @return array[] { text, on, source }
	 */
	public static function all( $locale = '' ) {
		$locale = '' !== $locale ? $locale : Options::locale();
		$stored = get_option( self::OPTION, array() );
		$list   = is_array( $stored ) && isset( $stored[ $locale ] ) && is_array( $stored[ $locale ] ) ? $stored[ $locale ] : array();
		return self::clean( $list );
	}

	/**
	 * Clean a list of questions.
	 *
	 * @param array $rows Questions.
	 * @return array[]
	 */
	public static function clean( array $rows ) {
		$out  = array();
		$seen = array();
		foreach ( $rows as $row ) {
			if ( is_string( $row ) ) {
				$row = array( 'text' => $row );
			}
			if ( ! is_array( $row ) ) {
				continue;
			}
			$text = isset( $row['text'] ) ? trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $row['text'] ) ) ) : '';
			$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_CHARS ) : substr( $text, 0, self::MAX_CHARS );
			$low  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
			if ( '' === $text || isset( $seen[ $low ] ) ) {
				continue;
			}
			$seen[ $low ] = true;
			$out[]        = array(
				'text'   => $text,
				'on'     => ! empty( $row['on'] ),
				'source' => isset( $row['source'] ) && 'owner' === $row['source'] ? 'owner' : 'ai',
			);
		}
		return array_slice( $out, 0, self::MAX );
	}

	/**
	 * Store a language's questions.
	 *
	 * @param string $locale Locale.
	 * @param array  $rows   Questions.
	 * @return void
	 */
	public static function store( $locale, array $rows ) {
		$stored            = get_option( self::OPTION, array() );
		$stored            = is_array( $stored ) ? $stored : array();
		$stored[ $locale ] = self::clean( $rows );
		update_option( self::OPTION, $stored, false );
	}

	/**
	 * Approved questions of a language.
	 *
	 * @param string $locale Locale ('' for the site's).
	 * @return string[]
	 */
	public static function approved( $locale = '' ) {
		$out = array();
		foreach ( self::all( $locale ) as $row ) {
			if ( $row['on'] ) {
				$out[] = $row['text'];
			}
		}
		return $out;
	}

	/**
	 * The approved questions that fit a page best (by shared words with the page title; the owner's
	 * order otherwise).
	 *
	 * @param array  $context Page context (title).
	 * @param string $locale  Locale ('' for the site's).
	 * @param int    $count   How many.
	 * @return string[]
	 */
	public static function for_page( array $context, $locale = '', $count = self::PER_PAGE ) {
		$questions = self::approved( $locale );
		if ( ! $questions ) {
			return array();
		}
		$page   = array_unique( Menu_Matcher::words( isset( $context['title'] ) ? (string) $context['title'] : '' ) );
		$scored = array();
		foreach ( $questions as $index => $text ) {
			$scored[] = array( $page ? count( array_intersect( $page, Menu_Matcher::words( $text ) ) ) : 0, $index, $text );
		}
		usort(
			$scored,
			static function ( $a, $b ) {
				return $b[0] !== $a[0] ? $b[0] - $a[0] : $a[1] - $b[1];
			}
		);
		return array_slice( array_column( $scored, 2 ), 0, max( 1, (int) $count ) );
	}

	/**
	 * The knowledge base's topics: titles of the pages it reads, then FAQ questions.
	 *
	 * @param string $locale Locale.
	 * @return string[]
	 */
	public static function topics( $locale = '' ) {
		$topics = array();
		$types  = class_exists( '\QuantumCloud\Chatbot\Knowledge\Kb_Bridge' ) ? \QuantumCloud\Chatbot\Knowledge\Kb_Bridge::chosen_post_types() : array();
		if ( $types && function_exists( 'get_posts' ) ) {
			foreach ( (array) get_posts(
				array(
					'post_type'      => $types,
					'post_status'    => 'publish',
					'posts_per_page' => 40,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
				)
			) as $id ) {
				$title = trim( wp_strip_all_tags( (string) get_the_title( $id ) ) );
				if ( '' !== $title ) {
					$topics[] = $title;
				}
			}
		}
		if ( class_exists( Faq::class ) ) {
			foreach ( Faq::entries( $locale ) as $entry ) {
				$topics[] = trim( wp_strip_all_tags( (string) $entry['question'] ) );
			}
		}
		/**
		 * Topics the suggested questions are written from.
		 *
		 * @param string[] $topics Page titles and FAQ questions.
		 * @param string   $locale Locale.
		 */
		$topics = (array) apply_filters( 'qcld_wpbot_chat/menu_question_topics', $topics, $locale );
		return array_slice( array_values( array_unique( array_filter( array_map( 'strval', $topics ) ) ) ), 0, self::TOPICS );
	}

	/**
	 * Write suggestions for a language: one AI request. Approved and the owner's own questions are
	 * kept; earlier suggestions the owner didn't approve are replaced.
	 *
	 * @param string $locale Locale ('' for the site's).
	 * @return int|\WP_Error New suggestions.
	 */
	public static function write( $locale = '' ) {
		$locale = '' !== $locale ? $locale : Options::locale();
		if ( ! self::available() ) {
			return new \WP_Error( 'qcld_wpbot_chat_menu_questions_off', __( 'Turn on an AI provider in AI Settings to suggest questions with AI.', 'chatbot' ) );
		}
		$topics = self::topics( $locale );
		if ( ! $topics ) {
			return new \WP_Error( 'qcld_wpbot_chat_menu_questions_empty', __( 'The knowledge base has no pages or FAQ questions yet.', 'chatbot' ) );
		}
		$site    = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
		$context = 'You help a website chatbot' . ( '' !== $site ? ' for the site "' . $site . '"' : '' ) . ' suggest questions to visitors. '
			. 'From the topics given (page titles and FAQ questions the chatbot can answer from), write 6 to 10 short questions a visitor would really ask, '
			. 'each under 80 characters, each answerable from the topics, no duplicates, no yes/no questions about the chatbot itself. '
			. 'Write in the language of the locale ' . $locale . '. Answer with one JSON object only: {"questions": ["...", "..."]}.';
		$reply   = Ai_Client::reply(
			wp_json_encode( array( 'topics' => $topics ) ),
			array(
				'raw'        => true,
				'json'       => true,
				'context'    => $context,
				'feature'    => self::FEATURE,
				'max_tokens' => 700,
			)
		);
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		$new = self::parse( isset( $reply['text'] ) ? (string) $reply['text'] : '' );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		return self::merge( $locale, $new );
	}

	/**
	 * Read the AI's answer.
	 *
	 * @param string $text Answer.
	 * @return string[]|\WP_Error
	 */
	public static function parse( $text ) {
		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		$data  = false !== $start && false !== $end ? json_decode( substr( $text, $start, $end - $start + 1 ), true ) : null;
		$list  = is_array( $data ) && isset( $data['questions'] ) && is_array( $data['questions'] ) ? $data['questions'] : null;
		if ( null === $list ) {
			return new \WP_Error( 'qcld_wpbot_chat_menu_questions_parse', __( 'The AI answer could not be read. Try again.', 'chatbot' ) );
		}
		return array_values( array_filter( array_map( 'strval', array_filter( $list, 'is_scalar' ) ) ) );
	}

	/**
	 * Keep approved and own questions, replace the other suggestions with new ones.
	 *
	 * @param string   $locale Locale.
	 * @param string[] $fresh  New suggestions.
	 * @return int New suggestions added.
	 */
	public static function merge( $locale, array $fresh ) {
		$keep   = array_values(
			array_filter(
				self::all( $locale ),
				static function ( $row ) {
					return $row['on'] || 'owner' === $row['source'];
				}
			)
		);
		$before = count( $keep );
		foreach ( $fresh as $text ) {
			$keep[] = array(
				'text'   => $text,
				'on'     => false,
				'source' => 'ai',
			);
		}
		self::store( $locale, $keep );
		update_option( self::WRITTEN, time(), false );
		return max( 0, count( self::all( $locale ) ) - $before );
	}

	/**
	 * Weekly while the knowledge base is on (cron).
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! self::available() || ! function_exists( 'wp_next_scheduled' ) || wp_next_scheduled( self::CRON ) ) {
			return;
		}
		if ( false === get_option( self::WRITTEN, false ) ) {
			return;
			// Weekly only after the owner asked once (Suggest questions with AI): no AI cost on its own.
		}
		wp_schedule_single_event( time() + DAY_IN_SECONDS, self::CRON );
	}

	/**
	 * The weekly run: write new suggestions when the last ones are a week old and nothing is waiting
	 * for the owner's review.
	 *
	 * @return void
	 */
	public static function weekly() {
		if ( ! self::available() || time() - (int) get_option( self::WRITTEN, 0 ) < WEEK_IN_SECONDS ) {
			return;
		}
		foreach ( self::all() as $row ) {
			if ( ! $row['on'] && 'ai' === $row['source'] ) {
				return;
				// Suggestions still wait for the owner: no new request.
			}
		}
		self::write();
	}

	/**
	 * Save the list from the Start Menu screen (with the host's settings form).
	 *
	 * @return void
	 */
	public static function maybe_save() {
		// phpcs:disable WordPress.Security.NonceVerification -- The host form's nonce, checked below.
		if ( ! isset( $_POST['qcld_wpbot_menu_questions_form'], $_POST['submit'] ) ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wp_chatbot' ) || ! self::allowed() ) {
			return;
		}
		$rows = isset( $_POST['qcld_wpbot_menu_questions'] ) && is_array( $_POST['qcld_wpbot_menu_questions'] ) ? wp_unslash( $_POST['qcld_wpbot_menu_questions'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned in clean().
		// phpcs:enable WordPress.Security.NonceVerification
		$list = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && empty( $row['remove'] ) ) {
				$list[] = array(
					'text'   => isset( $row['text'] ) ? (string) $row['text'] : '',
					'on'     => ! empty( $row['on'] ),
					'source' => isset( $row['source'] ) ? (string) $row['source'] : 'owner',
				);
			}
		}
		self::store( Options::locale(), $list );
	}

	/**
	 * Whether the current user may change the settings.
	 *
	 * @return bool
	 */
	private static function allowed() {
		$capability = function_exists( 'qcld_wpbot_get_menu_capability' ) ? qcld_wpbot_get_menu_capability( 'wpbot_settings' ) : 'manage_options';
		return current_user_can( $capability ) || current_user_can( 'manage_options' );
	}

	/**
	 * AJAX: Suggest questions with AI (site language).
	 *
	 * @return void
	 */
	public static function ajax_write() {
		check_ajax_referer( 'qcld_wpbot_menu_questions', 'nonce' );
		if ( ! self::allowed() ) {
			wp_send_json_error( array(), 403 );
		}
		$result = self::write();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'added'     => (int) $result,
				'questions' => self::all(),
			)
		);
	}
}
