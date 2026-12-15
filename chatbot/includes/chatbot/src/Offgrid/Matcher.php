<?php
/**
 * Off-grid round 2: word forms, synonyms and typos (owner, 13 December 2026).
 *
 * A visitor's words and a page's words match when they are the same word, the same word in another
 * form (English: "shipping", "shipped" and "ships" are "ship"), words that mean the same ("delivery"
 * and "shipping"; built-in groups for English sites plus the owner's own under AI / Settings ›
 * Off-grid mode), or a typo of a word that is on the site ("shiping" → "shipping").
 * No AI and no outside service: everything here runs on the site.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

use QuantumCloud\Chatbot\Conversation\Steps\Search_Step;

defined( 'ABSPATH' ) || exit;

/**
 * Word matching for off-grid answers.
 */
final class Matcher {

	/**
	 * Option: the owner's synonym groups (one group per line, words separated by commas).
	 */
	const SYNONYMS = 'qcld_wpbot_offgrid_synonyms';

	/**
	 * Option: the site's words (word => how often it appears), for typo correction. Rebuilt when
	 * content changes.
	 */
	const VOCABULARY = 'qcld_wpbot_offgrid_vocabulary';

	/**
	 * Match weights: the same word, the same stem, a synonym, a corrected typo.
	 */
	const EXACT   = 1.0;
	const STEM    = 0.9;
	const SYNONYM = 0.8;
	const TYPO    = 0.7;

	/**
	 * Most words kept in the vocabulary.
	 */
	const VOCABULARY_SIZE = 6000;

	/**
	 * Words looked up in a request (cache).
	 *
	 * @var array<string,string>
	 */
	private static $corrected = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/search_terms', array( __CLASS__, 'search_terms' ), 20, 2 );
		add_action( 'save_post', array( __CLASS__, 'forget' ), 10, 0 );
		add_action( 'deleted_post', array( __CLASS__, 'forget' ), 10, 0 );
		add_action( 'update_option_' . self::SYNONYMS, array( __CLASS__, 'forget' ), 10, 0 );
	}

	/**
	 * Whether the site's language gets the English word forms and synonym groups.
	 *
	 * @param string $language Locale or language ('' for the site's).
	 * @return bool
	 */
	public static function english( $language = '' ) {
		$language = '' !== (string) $language ? (string) $language : ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() );
		return 0 === strpos( strtolower( $language ), 'en' );
	}

	/**
	 * Lower case, accents folded ("Café" → "cafe").
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function fold( $text ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		return function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
	}

	/**
	 * A text's words (folded, two letters or more).
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function words( $text ) {
		$words = preg_split( '/[^\p{L}\p{N}]+/u', self::fold( wp_strip_all_tags( (string) $text ) ), -1, PREG_SPLIT_NO_EMPTY );
		return array_values(
			array_filter(
				(array) $words,
				static function ( $word ) {
					return self::size( $word ) >= 2;
				}
			)
		);
	}

	/**
	 * A word's stem. English: plurals, -ing, -ed, -ly and doubled end letters ("shipping",
	 * "shipped", "ships" → "ship"; "policies" → "policy"; "returned" → "return"). Other languages
	 * keep the word as it is.
	 *
	 * @param string $word     Folded word.
	 * @param string $language Locale ('' for the site's).
	 * @return string
	 */
	public static function stem( $word, $language = '' ) {
		$word = (string) $word;
		if ( self::size( $word ) <= 3 || ! preg_match( '/^[a-z]+$/', $word ) || ! self::english( $language ) ) {
			return $word;
		}
		$rules = array(
			'/([a-z]{4,})ery$/' => '$1er',
			'/ies$/'            => 'y',
			'/ied$/'            => 'y',
			'/sses$/'           => 'ss',
			'/(ch|sh|x|z)es$/'  => '$1',
			'/([^s])s$/'        => '$1',
			'/([a-z]{3,})ing$/' => '$1',
			'/([a-z]{3,})ed$/'  => '$1',
			'/([a-z]{4,})ly$/'  => '$1',
		);
		foreach ( $rules as $pattern => $replace ) {
			$stem = preg_replace( $pattern, $replace, $word, 1, $count );
			if ( $count ) {
				$word = (string) $stem;
				break;
			}
		}
		// A doubled last letter is one: shipp becomes ship, stopp becomes stop (not ll, ss or zz).
		if ( preg_match( '/([b-df-hj-km-np-rtv-y])\1$/', $word ) ) {
			$word = substr( $word, 0, -1 );
		}
		// "stor" (from "stored") and "store" are the same word: a final "e" does not count.
		if ( self::size( $word ) > 4 && 'e' === substr( $word, -1 ) ) {
			$word = substr( $word, 0, -1 );
		}
		return $word;
	}

	/**
	 * Built-in synonym groups (English sites): the questions shops and service sites get most.
	 *
	 * @return string[][]
	 */
	public static function builtin() {
		return array(
			array( 'shipping', 'ship', 'delivery', 'deliver', 'delivered', 'postage', 'shipment', 'dispatch', 'courier', 'parcel', 'package' ),
			array( 'return', 'refund', 'exchange', 'money back' ),
			array( 'price', 'cost', 'fee', 'charge', 'how much', 'pricing', 'rate' ),
			array( 'hours', 'open', 'opening', 'closed', 'close', 'schedule', 'timings' ),
			array( 'contact', 'email', 'phone', 'call', 'reach', 'talk', 'support' ),
			array( 'order', 'purchase', 'buy' ),
			array( 'track', 'tracking', 'status', 'where is my order' ),
			array( 'cancel', 'cancellation', 'stop' ),
			array( 'discount', 'coupon', 'promo', 'promo code', 'voucher', 'sale', 'deal' ),
			array( 'pay', 'payment', 'card', 'checkout', 'paypal' ),
			array( 'account', 'login', 'log in', 'sign in', 'password', 'register' ),
			array( 'size', 'sizing', 'fit', 'measurements' ),
			array( 'stock', 'available', 'availability', 'in stock', 'sold out' ),
			array( 'warranty', 'guarantee' ),
			array( 'policy', 'rules', 'terms', 'conditions' ),
			array( 'location', 'address', 'where are you', 'directions', 'located' ),
			array( 'book', 'booking', 'appointment', 'reserve', 'reservation' ),
		);
	}

	/**
	 * The owner's groups.
	 *
	 * @return string[][]
	 */
	public static function own() {
		$groups = array();
		foreach ( preg_split( '/\R+/', (string) get_option( self::SYNONYMS, '' ) ) as $line ) {
			$group = array_values( array_filter( array_map( 'trim', explode( ',', self::fold( $line ) ) ), 'strlen' ) );
			if ( count( $group ) > 1 ) {
				$groups[] = $group;
			}
		}
		return $groups;
	}

	/**
	 * Clean the owner's groups for saving: one group per line, words separated by ", ".
	 *
	 * @param string $text Posted text.
	 * @return string
	 */
	public static function clean_synonyms( $text ) {
		$lines = array();
		foreach ( preg_split( '/\R+/', sanitize_textarea_field( (string) $text ) ) as $line ) {
			$group = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $line ) ), 'strlen' ) ) );
			if ( count( $group ) > 1 ) {
				$lines[] = implode( ', ', array_slice( $group, 0, 20 ) );
			}
		}
		return implode( "\n", array_slice( $lines, 0, 200 ) );
	}

	/**
	 * Every group that applies (the owner's first; built-in ones on English sites).
	 *
	 * @param string $language Locale ('' for the site's).
	 * @return string[][]
	 */
	public static function groups( $language = '' ) {
		$groups = self::own();
		if ( self::english( $language ) ) {
			$groups = array_merge( $groups, self::builtin() );
		}

		/**
		 * Synonym groups for off-grid answers (each a list of folded words or short phrases).
		 *
		 * @param string[][] $groups   Groups.
		 * @param string     $language Locale.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/offgrid_synonyms', $groups, $language );
	}

	/**
	 * Words that mean the same as a word (stems compared; the word itself left out).
	 *
	 * @param string $word     Folded word.
	 * @param string $language Locale.
	 * @return string[]
	 */
	public static function synonyms( $word, $language = '' ) {
		$stem = self::stem( $word, $language );
		$out  = array();
		foreach ( self::groups( $language ) as $group ) {
			$found = false;
			foreach ( (array) $group as $entry ) {
				if ( false === strpos( (string) $entry, ' ' ) && self::stem( (string) $entry, $language ) === $stem ) {
					$found = true;
					break;
				}
			}
			if ( $found ) {
				foreach ( (array) $group as $entry ) {
					if ( self::stem( (string) $entry, $language ) !== $stem ) {
						$out[ (string) $entry ] = (string) $entry;
					}
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * Phrases from the groups that a question contains ("how much" → the price group), as extra
	 * words for the question.
	 *
	 * @param string $question Question.
	 * @param string $language Locale.
	 * @return string[]
	 */
	public static function phrase_synonyms( $question, $language = '' ) {
		$text = ' ' . implode( ' ', self::words( $question ) ) . ' ';
		$out  = array();
		foreach ( self::groups( $language ) as $group ) {
			foreach ( (array) $group as $entry ) {
				if ( false !== strpos( (string) $entry, ' ' ) && false !== strpos( $text, ' ' . $entry . ' ' ) ) {
					foreach ( (array) $group as $other ) {
						if ( false === strpos( (string) $other, ' ' ) ) {
							$out[ (string) $other ] = (string) $other;
						}
					}
					break;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * The site's words (word => count), built from FAQ questions, Simple Text Responses and the
	 * titles of searchable posts, pages and products. Cached until content changes.
	 *
	 * @return array<string,int>
	 */
	public static function vocabulary() {
		$saved = get_option( self::VOCABULARY );
		if ( is_array( $saved ) && isset( $saved['words'] ) && is_array( $saved['words'] ) ) {
			return $saved['words'];
		}
		$texts = array();
		if ( class_exists( '\QuantumCloud\Chatbot\Knowledge\Faq' ) ) {
			foreach ( \QuantumCloud\Chatbot\Knowledge\Faq::entries() as $entry ) {
				$texts[] = $entry['question'];
			}
		}
		global $wpdb;
		$str = is_object( $wpdb ) ? $wpdb->prefix . 'wpbot_response' : '';
		if ( '' !== $str && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $str ) ) === $str ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read once, cached in an option.
			$texts = array_merge( $texts, (array) $wpdb->get_col( "SELECT query FROM `{$str}` LIMIT 2000" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from the prefix.
		}
		$types = class_exists( '\QuantumCloud\Chatbot\Conversation\Steps\Search_Step' ) ? Search_Step::post_types() : array( 'post', 'page' );
		$ids   = ! function_exists( 'get_posts' ) ? array() : get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => 3000, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Titles only (ids), once, cached in an option.
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( (array) $ids as $id ) {
			$texts[] = get_the_title( $id );
		}
		$words = array();
		foreach ( $texts as $text ) {
			foreach ( self::words( (string) $text ) as $word ) {
				if ( self::size( $word ) >= 4 ) {
					$words[ $word ] = isset( $words[ $word ] ) ? $words[ $word ] + 1 : 1;
				}
			}
		}
		foreach ( self::groups() as $group ) {
			foreach ( (array) $group as $entry ) {
				if ( false === strpos( (string) $entry, ' ' ) && self::size( (string) $entry ) >= 4 && ! isset( $words[ $entry ] ) ) {
					$words[ (string) $entry ] = 1;
				}
			}
		}
		arsort( $words );
		$words = array_slice( $words, 0, self::VOCABULARY_SIZE, true );
		update_option(
			self::VOCABULARY,
			array(
				'words' => $words,
				'built' => time(),
			),
			false
		);
		return $words;
	}

	/**
	 * Forget the vocabulary (content changed); it is rebuilt on the next question.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_option( self::VOCABULARY );
		self::$corrected = array();
	}

	/**
	 * The site word a visitor's word stands for ('' when the word is on the site or nothing is
	 * close): another form of a site word, or a typo of one (one letter off for words of 4–7
	 * letters, two for 8 or more, starting with the same letter; the most frequent wins).
	 *
	 * @param string $word Folded word.
	 * @return string
	 */
	public static function correct( $word ) {
		$word = (string) $word;
		if ( isset( self::$corrected[ $word ] ) ) {
			return self::$corrected[ $word ];
		}
		$size = self::size( $word );
		if ( $size < 4 || ! preg_match( '/^[a-z]+$/', $word ) ) {
			self::$corrected[ $word ] = '';
			return '';
		}
		$vocabulary = self::vocabulary();
		if ( isset( $vocabulary[ $word ] ) ) {
			self::$corrected[ $word ] = '';
			return '';
		}
		$stem = self::stem( $word );
		foreach ( $vocabulary as $known => $times ) {
			if ( self::stem( (string) $known ) === $stem ) {
				self::$corrected[ $word ] = (string) $known;
				return (string) $known;
				// Another form of a site word ("shipped", or "shiping" whose stem is right): the
				// site's spelling, so the knowledge base search finds it too.
			}
		}
		$allowed = $size >= 8 ? 2 : 1;
		$best    = '';
		$count   = 0;
		foreach ( $vocabulary as $known => $times ) {
			$known = (string) $known;
			if ( $known[0] !== $word[0] || abs( strlen( $known ) - strlen( $word ) ) > $allowed ) {
				continue;
			}
			if ( levenshtein( $word, $known ) <= $allowed && $times > $count ) {
				$best  = $known;
				$count = (int) $times;
			}
		}
		self::$corrected[ $word ] = $best;
		return $best;
	}

	/**
	 * A question's words, each with the forms that match it and their weights:
	 * term => [ word => weight ] (the term itself 1, its synonyms 0.8, its correction 0.7 and the
	 * correction's synonyms 0.7 × 0.8).
	 *
	 * @param string $question Question.
	 * @param string $language Locale.
	 * @return array<string,array<string,float>>
	 */
	public static function expand( $question, $language = '' ) {
		$terms = array();
		foreach ( Search_Step::terms( (string) $question ) as $term ) {
			$term = self::fold( $term );
			if ( '' === $term || ! preg_match( '/^[\p{L}\p{N}]+$/u', $term ) ) {
				continue;
			}
			$forms = array( $term => self::EXACT );
			foreach ( self::synonyms( $term, $language ) as $synonym ) {
				$forms[ $synonym ] = max( $forms[ $synonym ] ?? 0, self::SYNONYM );
			}
			$fixed = self::correct( $term );
			if ( '' !== $fixed ) {
				$forms[ $fixed ] = max( $forms[ $fixed ] ?? 0, self::TYPO );
				foreach ( self::synonyms( $fixed, $language ) as $synonym ) {
					$forms[ $synonym ] = max( $forms[ $synonym ] ?? 0, self::TYPO * self::SYNONYM );
				}
			}
			$terms[ $term ] = $forms;
		}
		$extra = self::phrase_synonyms( $question, $language );
		if ( $extra ) {
			$forms = array();
			foreach ( $extra as $word ) {
				$forms[ $word ] = self::SYNONYM;
			}
			$terms[ '~' . $extra[0] ] = $forms;
			// "how much" asks about the price: one more term, met by any of the group's words.
		}
		return $terms;
	}

	/**
	 * The words to search for: the question's words plus their synonyms and corrections (for the
	 * knowledge base and site search queries).
	 *
	 * @param array<string,array<string,float>> $terms From expand().
	 * @return string[]
	 */
	public static function search_words( array $terms ) {
		$words = array();
		foreach ( $terms as $forms ) {
			foreach ( array_keys( $forms ) as $word ) {
				foreach ( explode( ' ', (string) $word ) as $part ) {
					if ( self::size( $part ) >= 3 ) {
						$words[ $part ] = $part;
					}
				}
			}
		}
		return array_values( $words );
	}

	/**
	 * Site search: add synonyms and corrected typos to the visitor's words (the number of words a
	 * result must match stays half of the visitor's own words).
	 *
	 * @param string[] $terms   Words.
	 * @param string   $keyword Visitor text.
	 * @return string[]
	 */
	public static function search_terms( $terms, $keyword ) {
		$terms = (array) $terms;
		foreach ( self::search_words( self::expand( (string) $keyword ) ) as $word ) {
			if ( ! in_array( $word, $terms, true ) ) {
				$terms[] = $word;
			}
		}
		return $terms;
	}

	/**
	 * A text prepared for matching: its words, their stems and the folded text (for phrases).
	 *
	 * @param string $text     Text.
	 * @param string $language Locale.
	 * @return array { words: array<string,bool>, stems: array<string,bool>, folded: string }
	 */
	public static function index( $text, $language = '' ) {
		$words = self::words( $text );
		$index = array(
			'words'  => array(),
			'stems'  => array(),
			'folded' => ' ' . implode( ' ', $words ) . ' ',
		);
		foreach ( $words as $word ) {
			$index['words'][ $word ]                          = true;
			$index['stems'][ self::stem( $word, $language ) ] = true;
		}
		return $index;
	}

	/**
	 * How well one question word is met by a text (0–1): the best weight among its forms. The word
	 * itself counts its full weight, another form of it (same stem) 0.9 of it; a phrase ("money
	 * back") needs the whole phrase.
	 *
	 * @param array<string,float> $forms    word => weight (from expand()).
	 * @param array               $index    From index().
	 * @param string              $language Locale.
	 * @return float
	 */
	public static function meets( array $forms, array $index, $language = '' ) {
		$best = 0.0;
		foreach ( $forms as $word => $weight ) {
			$word = (string) $word;
			if ( false !== strpos( $word, ' ' ) ) {
				$value = false !== strpos( $index['folded'], ' ' . $word . ' ' ) ? (float) $weight : 0.0;
			} elseif ( isset( $index['words'][ $word ] ) ) {
				$value = (float) $weight;
			} elseif ( isset( $index['stems'][ self::stem( $word, $language ) ] ) ) {
				$value = (float) $weight * self::STEM;
			} else {
				$value = 0.0;
			}
			$best = max( $best, $value );
		}
		return $best;
	}

	/**
	 * Characters in a word.
	 *
	 * @param string $word Word.
	 * @return int
	 */
	private static function size( $word ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $word, 'UTF-8' ) : strlen( (string) $word );
	}
}
