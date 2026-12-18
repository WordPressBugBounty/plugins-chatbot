<?php
/**
 * Links in AI answers: only to the site and the domains the owner lists (support ticket 6557, a
 * bank: the AI gave customers a made-up online-banking address; owner, 18 December 2026).
 *
 * Before an AI answer is shown or stored, a link or a bare web address to any other domain is
 * removed: a link keeps its text, a bare address goes. Allowed: the site's own domain and its
 * subdomains, the domains in "Links in AI answers" and the domains of the knowledge the AI was
 * given for this answer (so a real address written in the knowledge base or on a page stays).
 * Each answer that lost a link is logged in Train > Changes. Streamed answers go through
 * Link_Guard_Stream, which holds back a possible link until it is complete.
 *
 * On by default; option qcld_wpbot_chat_link_guard = '0' turns it off.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Ai;

use QuantumCloud\Chatbot\Conversation\Context;
use QuantumCloud\Chatbot\Conversation\Message;
use QuantumCloud\Chatbot\Conversation\Reply;

defined( 'ABSPATH' ) || exit;

/**
 * Link guard.
 */
final class Link_Guard {

	/**
	 * Option: '0' turns the guard off.
	 */
	const ON_OPTION = 'qcld_wpbot_chat_link_guard';

	/**
	 * Option: the other allowed domains (array of hosts).
	 */
	const DOMAINS_OPTION = 'qcld_wpbot_chat_link_domains';

	/**
	 * Change log kind.
	 */
	const KIND = 'ai_link_removed';

	/**
	 * Most domains the owner can list.
	 */
	const MAX_DOMAINS = 50;

	/**
	 * Web addresses: http(s)://… or www.…
	 */
	const URL = '#(?<![\w@/.\-])(?:https?://|www\.)[^\s<>"\'`]+#iu';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/change_kinds', array( __CLASS__, 'kind' ) );
	}

	/**
	 * Train > Changes knows the kind (logged only, nothing to undo).
	 *
	 * @param array $kinds Kinds.
	 * @return array
	 */
	public static function kind( $kinds ) {
		$kinds               = (array) $kinds;
		$kinds[ self::KIND ] = array(
			'label'    => __( 'Link removed from an AI answer', 'chatbot' ),
			'apply'    => null,
			'undo'     => null,
			'approval' => false,
		);
		return $kinds;
	}

	/**
	 * A new install turns the guard on (First_Install). Existing sites have no saved value and
	 * keep it off until the owner turns it on; a saved choice is never changed.
	 *
	 * @return void
	 */
	public static function new_site() {
		add_option( self::ON_OPTION, '1', '', false );
	}

	/**
	 * Whether the guard is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Whether links in AI answers are limited to the allowed domains.
		 *
		 * @param bool $on From the setting: on for sites installed since 0.99.1 (the first install
		 *                  saves it), off on existing sites until the owner turns it on (owner, 18 December 2026).
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/link_guard', '1' === (string) get_option( self::ON_OPTION, '0' ) );
	}

	/**
	 * The owner's other allowed domains.
	 *
	 * @return string[]
	 */
	public static function domains() {
		$saved = get_option( self::DOMAINS_OPTION, array() );
		return self::parse_domains( is_array( $saved ) ? implode( "\n", $saved ) : (string) $saved );
	}

	/**
	 * Domains from the owner's text: one per line or comma separated; addresses are cut to their
	 * domain, "www." is dropped, anything that is not a domain is left out.
	 *
	 * @param string $raw Text.
	 * @return string[]
	 */
	public static function parse_domains( $raw ) {
		$out = array();
		foreach ( (array) preg_split( '/[\s,;]+/', strtolower( (string) $raw ) ) as $item ) {
			$item = trim( (string) $item );
			if ( '' === $item ) {
				continue;
			}
			$host = self::host( false === strpos( $item, '://' ) ? 'https://' . ltrim( $item, '/' ) : $item );
			if ( '' !== $host && preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $host ) ) {
				$out[ $host ] = $host;
			}
		}
		return array_slice( array_values( $out ), 0, self::MAX_DOMAINS );
	}

	/**
	 * Save the owner's domains.
	 *
	 * @param string $raw Text.
	 * @return string[]
	 */
	public static function save_domains( $raw ) {
		$domains = self::parse_domains( $raw );
		update_option( self::DOMAINS_OPTION, $domains, false );
		return $domains;
	}

	/**
	 * A web address's host, lower case, without "www.".
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function host( $url ) {
		$url  = trim( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
		$url  = 0 === stripos( $url, 'www.' ) ? 'https://' . $url : $url;
		$url  = 0 === strpos( $url, '//' ) ? 'https:' . $url : $url;
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$host = strtolower( rtrim( (string) $host, '.' ) );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * The site's own hosts.
	 *
	 * @return string[]
	 */
	public static function site_hosts() {
		$hosts = array();
		foreach ( array( home_url(), site_url() ) as $url ) {
			$host = self::host( $url );
			if ( '' !== $host ) {
				$hosts[ $host ] = $host;
			}
		}
		return array_values( $hosts );
	}

	/**
	 * Hosts of the knowledge the AI was given for this answer (the text and its sources).
	 *
	 * @param Context|null $context Context.
	 * @return string[]
	 */
	public static function context_hosts( $context ) {
		if ( ! $context instanceof Context ) {
			return array();
		}
		$notes = (array) $context->notes;
		$text  = '';
		foreach ( array( 'knowledge', 'page_context' ) as $key ) {
			if ( isset( $notes[ $key ] ) && is_string( $notes[ $key ] ) ) {
				$text .= ' ' . $notes[ $key ];
			}
		}
		$urls = array();
		foreach ( array( 'citations', 'knowledge_sources', 'knowledge_results' ) as $key ) {
			if ( empty( $notes[ $key ] ) || ! is_array( $notes[ $key ] ) ) {
				continue;
			}
			foreach ( $notes[ $key ] as $item ) {
				if ( is_array( $item ) && isset( $item['url'] ) ) {
					$urls[] = (string) $item['url'];
				} elseif ( is_string( $item ) ) {
					$text .= ' ' . $item;
				}
			}
		}
		if ( preg_match_all( self::URL, $text, $m ) ) {
			$urls = array_merge( $urls, $m[0] );
		}
		$hosts = array();
		foreach ( $urls as $url ) {
			$host = self::host( $url );
			if ( '' !== $host ) {
				$hosts[ $host ] = $host;
			}
		}
		return array_values( $hosts );
	}

	/**
	 * Every allowed host for this answer.
	 *
	 * @param Context|null $context Context.
	 * @return string[]
	 */
	public static function allowed_hosts( $context = null ) {
		$hosts = array_values( array_unique( array_merge( self::site_hosts(), self::domains(), self::context_hosts( $context ) ) ) );
		/**
		 * Hosts links in AI answers may go to (subdomains are allowed too).
		 *
		 * @param string[]     $hosts   Hosts.
		 * @param Context|null $context Context of this answer.
		 */
		return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'qcld_wpbot_chat/link_guard_hosts', $hosts, $context ) ) ) );
	}

	/**
	 * Whether a host is allowed: the same host, or a subdomain of an allowed host.
	 *
	 * @param string   $host    Host.
	 * @param string[] $allowed Allowed hosts.
	 * @return bool
	 */
	public static function host_allowed( $host, array $allowed ) {
		$host = strtolower( (string) $host );
		$host = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		if ( '' === $host ) {
			return false;
		}
		foreach ( $allowed as $ok ) {
			$ok = strtolower( (string) $ok );
			if ( $ok === $host || ( strlen( $host ) > strlen( $ok ) && substr( $host, -strlen( $ok ) - 1 ) === '.' . $ok ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a link target may stay: an address on this site (relative, #anchor), mailto: and
	 * tel:, or a web address on an allowed host. Anything else (other schemes) goes.
	 *
	 * @param string   $url     Target.
	 * @param string[] $allowed Allowed hosts.
	 * @return bool
	 */
	public static function url_allowed( $url, array $allowed ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $url || ( preg_match( '#^(?:[/?\#]|\./|\.\./)#', $url ) && 0 !== strpos( $url, '//' ) ) ) {
			return true;
		}
		if ( preg_match( '/^(?:mailto|tel):/i', $url ) ) {
			return true;
		}
		if ( ! preg_match( '#^(?:https?:)?//|^www\.#i', $url ) ) {
			// A word without a scheme ("pricing") is a relative link; another scheme is not allowed.
			return ! preg_match( '/^[a-z][a-z0-9+.\-]*:/i', $url );
		}
		return self::host_allowed( self::host( $url ), $allowed );
	}

	/**
	 * Remove links and bare web addresses to other domains from Markdown or HTML text.
	 *
	 * @param string   $text    Text.
	 * @param string[] $allowed Allowed hosts.
	 * @param string[] $removed Removed addresses (filled in).
	 * @return string
	 */
	public static function clean( $text, array $allowed, array &$removed = array() ) {
		$text = (string) $text;
		if ( '' === $text || ( false === stripos( $text, 'http' ) && false === stripos( $text, 'www.' ) && false === strpos( $text, '](' ) && false === stripos( $text, '<a' ) ) ) {
			return $text;
		}
		$kept = array();
		$keep = static function ( $piece ) use ( &$kept ) {
			$kept[] = $piece;
			return "\x1A" . ( count( $kept ) - 1 ) . "\x1A";
		};
		// HTML links: keep the text of a link that goes elsewhere.
		$text = (string) preg_replace_callback(
			'#<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a\s*>#is',
			static function ( $m ) use ( $allowed, &$removed, $keep ) {
				if ( self::url_allowed( $m[2], $allowed ) ) {
					return $keep( $m[0] );
				}
				$removed[] = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
				return $m[3];
			},
			$text
		);
		// Markdown links and images, with or without a title.
		$text = (string) preg_replace_callback(
			'#(!?)\[([^\]\n]*)\]\(\s*<?([^\s)>]+)>?(?:\s+(?:"[^"\n]*"|\'[^\'\n]*\'))?\s*\)#u',
			static function ( $m ) use ( $allowed, &$removed, $keep ) {
				if ( self::url_allowed( $m[3], $allowed ) ) {
					return $keep( $m[0] );
				}
				$removed[] = $m[3];
				return '!' === $m[1] ? '' : $m[2];
			},
			$text
		);
		// Bare addresses, outside the links kept above.
		$text = (string) preg_replace_callback(
			self::URL,
			static function ( $m ) use ( $allowed, &$removed ) {
				$url  = $m[0];
				$tail = '';
				while ( '' !== $url && ( preg_match( '/[.,;:!?*_~]$/', $url ) || ( ')' === substr( $url, -1 ) && substr_count( $url, '(' ) < substr_count( $url, ')' ) ) ) ) {
					$tail = substr( $url, -1 ) . $tail;
					$url  = substr( $url, 0, -1 );
				}
				if ( self::url_allowed( $url, $allowed ) ) {
					return $m[0];
				}
				$removed[] = $url;
				return $tail;
			},
			$text
		);
		if ( $kept ) {
			$text = (string) preg_replace_callback(
				"/\x1A(\d+)\x1A/",
				static function ( $m ) use ( $kept ) {
					return isset( $kept[ (int) $m[1] ] ) ? $kept[ (int) $m[1] ] : '';
				},
				$text
			);
		}
		if ( $removed ) {
			// What an address leaves behind: "()" and doubled spaces before punctuation.
			$text = (string) preg_replace( '/\(\s*\)|\[\s*\]|<\s*>/', '', $text );
			$text = (string) preg_replace( '/[ \t]+([.,;:!?])/', '$1', $text );
			$text = (string) preg_replace( '/[ \t]{2,}/', ' ', $text );
			// Only before a line break: a streamed piece keeps its last space.
			$text = (string) preg_replace( '/[ \t]+(?=\r?\n)/', '', $text );
		}
		$removed = array_values( array_unique( $removed ) );
		return $text;
	}

	/**
	 * An AI reply with its links checked (text and HTML), logged when one was removed.
	 *
	 * @param Reply        $reply   Reply.
	 * @param Context|null $context Context.
	 * @param Message|null $message Message.
	 * @param string[]     $removed Removed while streaming (Link_Guard_Stream).
	 * @return Reply
	 */
	public static function reply( Reply $reply, $context = null, $message = null, array $removed = array() ) {
		if ( 'ai' !== $reply->source || ! self::enabled() ) {
			return $reply;
		}
		$allowed     = self::allowed_hosts( $context );
		$reply->text = self::clean( (string) $reply->text, $allowed, $removed );
		if ( '' !== (string) $reply->html ) {
			$reply->html = self::clean( (string) $reply->html, $allowed, $removed );
		}
		$removed = array_values( array_unique( $removed ) );
		if ( $removed ) {
			$reply->data['links_removed'] = $removed;
			self::log( $removed, $message );
		}
		return $reply;
	}

	/**
	 * Train > Changes: which addresses were removed from which answer.
	 *
	 * @param string[]     $removed Addresses.
	 * @param Message|null $message Message.
	 * @return void
	 */
	public static function log( array $removed, $message = null ) {
		if ( ! class_exists( '\QuantumCloud\Chatbot\Abilities\Changes' ) ) {
			return;
		}
		$hosts = array();
		foreach ( $removed as $url ) {
			$host                                 = self::host( $url );
			$hosts[ '' !== $host ? $host : $url ] = true;
		}
		$question = $message instanceof Message ? (string) $message->text : '';
		$summary  = sprintf(
			/* translators: %s: domains, comma separated. */
			_n( 'Removed a link to %s from an AI answer (not an allowed domain).', 'Removed links to %s from an AI answer (not allowed domains).', count( $hosts ), 'chatbot' ),
			implode( ', ', array_keys( $hosts ) )
		);
		try {
			\QuantumCloud\Chatbot\Abilities\Changes::log(
				self::KIND,
				array(
					'question' => function_exists( 'mb_substr' ) ? mb_substr( $question, 0, 300 ) : substr( $question, 0, 300 ),
					'session'  => $message instanceof Message ? (string) $message->session_id : '',
				),
				$summary,
				array( 'removed' => array_slice( $removed, 0, 20 ) ),
				'chat'
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			// Logging never stops an answer.
		}
	}
}
