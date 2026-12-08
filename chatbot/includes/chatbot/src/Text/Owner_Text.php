<?php
/**
 * Texts the owner writes for visitors (the "not sure" reply, Train answers): safe HTML from the
 * visual editor, shown in the chat exactly as written (support ticket 6515, 4 December 2026: "We
 * need the full coding functions to do this … else it will be either on the same line, or not what
 * we want").
 *
 * - clean(): the editor's HTML limited to paragraphs, line breaks, bold, italic, links and lists.
 * - html(): what the chat shows. Values saved before the editor (Markdown or plain text) are
 *   converted once when read: a single line break stays a line break, "- " lines become a list.
 * - markdown(): the same text as Markdown, for the knowledge base, transcripts and the AI.
 * - text(): plain text for messaging channels (links become "label (url)").
 * - faq_html(): FAQ answers only, the same HTML plus pictures (`<img src alt width height>`, web
 *   addresses only; owner, 6 December 2026). Every other text keeps pictures out.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Owner-written text.
 */
final class Owner_Text {

	/**
	 * Tags and attributes kept.
	 */
	const ALLOWED = array(
		'p'      => array(),
		'br'     => array(),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'a'      => array( 'href' => true ),
		'ul'     => array(),
		'ol'     => array(),
		'li'     => array(),
	);

	/**
	 * Whether a value is HTML (saved by the editor or the Language Center) rather than Markdown.
	 *
	 * @param string $value     Value.
	 * @param bool   $allow_img Whether pictures count (FAQ answers: an answer that is only a picture).
	 * @return bool
	 */
	public static function is_html( $value, $allow_img = false ) {
		$tags = $allow_img ? 'p|br|strong|b|em|i|a|ul|ol|li|div|h[1-6]|img' : 'p|br|strong|b|em|i|a|ul|ol|li|div|h[1-6]';
		return (bool) preg_match( '#<(' . $tags . ')\b[^>]*>#i', (string) $value );
	}

	/**
	 * Safe HTML from the editor (or from Markdown, converted).
	 *
	 * @param string $value     HTML or Markdown.
	 * @param bool   $allow_img Keep pictures (FAQ answers only; see faq_html()).
	 * @return string
	 */
	public static function clean( $value, $allow_img = false ) {
		$allow_img = (bool) $allow_img;
		$value     = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $value ) );
		if ( '' === $value ) {
			return '';
		}
		if ( ! self::is_html( $value, $allow_img ) ) {
			return self::from_markdown( $value );
		}
		if ( ! preg_match( '#<p\b#i', $value ) ) {
			// HTML typed without paragraphs (the Language Center, older saves, the FAQ editor with
			// paragraphs on): blank lines start paragraphs and line breaks count.
			$value = wpautop( $value );
		}
		return self::tidy( $value, $allow_img );
	}

	/**
	 * A FAQ answer (a text, a list, or locale => list) as safe HTML with pictures kept. The hosts'
	 * FAQ screens call this; the "not sure" reply, Train answers and Language Center texts don't.
	 *
	 * @param mixed $value Text or array.
	 * @return mixed
	 */
	public static function faq_html( $value ) {
		return self::clean_deep( $value, true );
	}

	/**
	 * The allowed tags only, with no empty paragraphs and tidy spacing.
	 *
	 * @param string $value     HTML with paragraphs.
	 * @param bool   $allow_img Keep pictures.
	 * @return string
	 */
	private static function tidy( $value, $allow_img = false ) {
		// Headings and divs from pasted text become paragraphs; everything else outside the list goes.
		$value = preg_replace( '#<(h[1-6]|div)\b[^>]*>#i', '<p>', $value );
		$value = preg_replace( '#</(h[1-6]|div)>#i', '</p>', $value );
		$value = self::filter( $value, $allow_img );
		// Empty paragraphs (the editor's blank lines) and spaces between tags.
		$value = preg_replace( '#<p>(\s|&nbsp;|<br\s*/?>)*</p>#i', '', $value );
		$value = preg_replace( '#>\s*\n\s*<#', ">\n<", $value );
		// No spaces inside lists (the editor writes each item on its own line).
		$value = preg_replace( '#\s*(</?(?:ul|ol|li)>)\s*#i', '$1', $value );
		$value = preg_replace( '#(</p>|</ul>|</ol>)(<p>|<ul>|<ol>)#i', "$1\n$2", $value );
		return trim( $value );
	}

	/**
	 * What the chat shows: clean HTML (Markdown from before the editor converted).
	 *
	 * @param string $value     Stored value.
	 * @param bool   $allow_img Keep pictures (FAQ answers only).
	 * @return string
	 */
	public static function html( $value, $allow_img = false ) {
		return self::clean( $value, $allow_img );
	}

	/**
	 * Clean a text, or every text in a list (the hosts' FAQ answers: a list, or locale => list).
	 *
	 * @param mixed $value     Text or array.
	 * @param bool  $allow_img Keep pictures (FAQ answers only; see faq_html()).
	 * @return mixed
	 */
	public static function clean_deep( $value, $allow_img = false ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ $key ] = self::clean_deep( $item, $allow_img );
			}
			return $out;
		}
		return is_scalar( $value ) ? self::clean( (string) $value, $allow_img ) : '';
	}

	/**
	 * The HTML on one line, for a chat stream that renders Markdown (an HTML block ends at a blank line).
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function one_line( $value ) {
		return trim( (string) preg_replace( '/\s*\n\s*/', '', self::html( $value ) ) );
	}

	/**
	 * Markdown or plain text into safe HTML. A single line break stays a line break; lines starting
	 * with "- ", "* " or "1. " become lists; a blank line starts a new paragraph. Bold written across
	 * line breaks (the old toolbar) is applied to each line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function from_markdown( $text ) {
		// Markdown and plain text carry no HTML: tags typed in it go (as the textarea did before).
		$text = preg_replace( '#<(script|style)\b.*?(</\1\s*>|$)#is', '', (string) $text );
		$text = trim( str_replace( array( "\r\n", "\r" ), "\n", strip_tags( $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Line breaks are kept.
		if ( '' === $text ) {
			return '';
		}
		$text = preg_replace_callback(
			'/\*\*(.+?)\*\*/s',
			static function ( $m ) {
				$lines = explode( "\n", $m[1] );
				foreach ( $lines as $i => $line ) {
					if ( '' !== trim( $line ) ) {
						$lines[ $i ] = preg_replace( '/^(\s*(?:[-*•]\s+|\d+[.)]\s+)?)(.*?)(\s*)$/u', '$1**$2**$3', $line );
					}
				}
				return implode( "\n", $lines );
			},
			$text
		);
		$out  = array();
		foreach ( preg_split( "/\n\s*\n/", $text ) as $block ) {
			$para       = array();
			$list       = array();
			$kind       = '';
			$flush_para = static function () use ( &$para, &$out ) {
				if ( $para ) {
					$out[] = '<p>' . implode( '<br>', $para ) . '</p>';
					$para  = array();
				}
			};
			$flush_list = static function () use ( &$list, &$kind, &$out ) {
				if ( $list ) {
					$out[] = '<' . $kind . '><li>' . implode( '</li><li>', $list ) . '</li></' . $kind . '>';
					$list  = array();
				}
			};
			foreach ( explode( "\n", $block ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				if ( preg_match( '/^(?:[-*•])\s+(.*)$/u', $line, $m ) || preg_match( '/^\d+[.)]\s+(.*)$/', $line, $n ) ) {
					$this_kind = isset( $m[1] ) ? 'ul' : 'ol';
					$item      = isset( $m[1] ) ? $m[1] : $n[1];
					$flush_para();
					if ( $list && $kind !== $this_kind ) {
						$flush_list();
					}
					$kind   = $this_kind;
					$list[] = self::inline( $item );
					$m      = array();
					$n      = array();
					continue;
				}
				$flush_list();
				$para[] = self::inline( $line );
			}//end foreach
			$flush_para();
			$flush_list();
		}//end foreach
		return self::tidy( implode( "\n", $out ) );
	}

	/**
	 * Markdown inside one line: links, bold and italic. A lone "**" left by the old toolbar goes.
	 *
	 * @param string $line Line.
	 * @return string HTML.
	 */
	private static function inline( $line ) {
		$line = esc_html( $line );
		$line = preg_replace_callback(
			'/\[([^\]]+)\]\(((?:https?:\/\/|mailto:|tel:)[^)\s]+)\)/i',
			static function ( $m ) {
				return '<a href="' . esc_url( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ) ) . '">' . $m[1] . '</a>';
			},
			$line
		);
		$line = preg_replace( '/(\*\*|__)(?=\S)(.+?)(?<=\S)\1/', '<strong>$2</strong>', $line );
		$line = preg_replace( '/(?<![\w*])\*(?=\S)([^*]+?)(?<=\S)\*(?![\w*])/', '<em>$1</em>', $line );
		$line = preg_replace( '/(?<![\w_])_(?=\S)([^_]+?)(?<=\S)_(?![\w_])/', '<em>$1</em>', $line );
		return str_replace( '**', '', $line );
	}

	/**
	 * The text as Markdown (the knowledge base, transcripts and the AI read Markdown).
	 *
	 * @param string $value     Stored value.
	 * @param bool   $allow_img Keep pictures as `![alt](src)` (FAQ answers only).
	 * @return string
	 */
	public static function markdown( $value, $allow_img = false ) {
		$html = self::html( $value, $allow_img );
		if ( '' === $html ) {
			return '';
		}
		$html = preg_replace_callback(
			'#<img\b([^>]*)>#i',
			static function ( $m ) {
				$src = html_entity_decode( self::attr( $m[1], 'src' ), ENT_QUOTES, 'UTF-8' );
				$alt = str_replace( array( '[', ']' ), '', html_entity_decode( self::attr( $m[1], 'alt' ), ENT_QUOTES, 'UTF-8' ) );
				return '' === $src ? '' : '![' . $alt . '](' . $src . ')';
			},
			$html
		);
		$html = preg_replace_callback(
			'#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is',
			static function ( $m ) {
				$url   = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
				$label = trim( wp_strip_all_tags( $m[2] ) );
				return '' === $label || $label === $url ? $url : '[' . $label . '](' . $url . ')';
			},
			$html
		);
		$html = preg_replace( '#<strong>(.*?)</strong>#is', '**$1**', $html );
		$html = preg_replace( '#<em>(.*?)</em>#is', '*$1*', $html );
		$html = preg_replace_callback(
			'#<ol>(.*?)</ol>#is',
			static function ( $m ) {
				$i = 0;
				return "\n" . preg_replace_callback(
					'#<li>(.*?)</li>#is',
					static function ( $li ) use ( &$i ) {
						++$i;
						return $i . '. ' . trim( $li[1] ) . "\n";
					},
					$m[1]
				) . "\n";
			},
			$html
		);
		$html = preg_replace( '#<ul>(.*?)</ul>#is', "\n$1\n", $html );
		$html = preg_replace( '#<li>(.*?)</li>#is', "- $1\n", $html );
		$html = preg_replace( '#<br\s*/?>\s*#i', "\n", $html );
		$html = preg_replace( '#</p>#i', "\n\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}

	/**
	 * Plain text for messaging channels: line breaks kept, list items with "•", links "label (url)".
	 *
	 * @param string $value     Stored value.
	 * @param bool   $allow_img Accept a FAQ answer with pictures (pictures leave no text behind).
	 * @return string
	 */
	public static function text( $value, $allow_img = false ) {
		$html = preg_replace( '#<img\b[^>]*>#i', '', self::html( $value, $allow_img ) );
		$text = \QuantumCloud\Chatbot\Channels\Parts::html_to_text( $html );
		/**
		 * An owner-written text as plain text, for messaging channels that show no HTML.
		 *
		 * @param string $text  Plain text.
		 * @param string $value The stored HTML (or Markdown from before 0.74.0).
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/owner_text_plain', $text, (string) $value );
	}

	/**
	 * Keep only the allowed tags, without attributes except a link's web, email or phone address.
	 * Everything else that looks like a tag is removed, and a stray "<" is shown as text.
	 *
	 * @param string $html      HTML.
	 * @param bool   $allow_img Keep pictures: `<img src alt width height>` with a web address only.
	 * @return string
	 */
	private static function filter( $html, $allow_img = false ) {
		$html  = preg_replace( '#<!--.*?(-->|$)#s', '', (string) $html );
		$html  = preg_replace( '#<(script|style|iframe|object|embed|noscript|template|textarea|select|svg|math|title|head)\b.*?(</\1\s*>|$)#is', '', $html );
		$parts = preg_split( '#(<[^<>]*>)#', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		$map   = array(
			'b' => 'strong',
			'i' => 'em',
		);
		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' !== $part[0] || ! preg_match( '#^<(/?)([a-z][a-z0-9]*)\b(.*)>$#is', $part, $m ) ) {
				// Text: entities stay, angle brackets are shown as text.
				$out .= str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $part );
				continue;
			}
			$tag = strtolower( $m[2] );
			$tag = isset( $map[ $tag ] ) ? $map[ $tag ] : $tag;
			if ( 'img' === $tag ) {
				$out .= ( $allow_img && '/' !== $m[1] ) ? self::img( $m[3] ) : '';
				continue;
			}
			if ( ! isset( self::ALLOWED[ $tag ] ) ) {
				continue;
			}
			if ( '/' === $m[1] ) {
				$out .= '</' . $tag . '>';
			} elseif ( 'a' === $tag ) {
				$href = preg_match( '#\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i', $m[3], $h ) ? html_entity_decode( (string) ( isset( $h[3] ) ? $h[3] : ( isset( $h[2] ) && '' !== $h[2] ? $h[2] : $h[1] ) ), ENT_QUOTES, 'UTF-8' ) : '';
				$href = trim( preg_replace( '/[\x00-\x20]+/', '', $href ) );
				$out .= preg_match( '#^(https?://|mailto:|tel:)#i', $href ) ? '<a href="' . esc_url( $href ) . '" target="_blank" rel="noopener noreferrer">' : '<a>';
			} else {
				$out .= '<' . $tag . '>';
			}
		}//end foreach
		return $out;
	}

	/**
	 * A picture with its web address, alternative text and size only; nothing when the address is
	 * not http or https.
	 *
	 * @param string $attrs The tag's attributes.
	 * @return string
	 */
	private static function img( $attrs ) {
		$src = html_entity_decode( self::attr( $attrs, 'src' ), ENT_QUOTES, 'UTF-8' );
		$src = trim( (string) preg_replace( '/[\x00-\x20]+/', '', $src ) );
		if ( ! preg_match( '#^https?://[^/\s]#i', $src ) ) {
			return '';
		}
		$src = esc_url( $src );
		if ( '' === $src ) {
			return '';
		}
		$alt = sanitize_text_field( html_entity_decode( self::attr( $attrs, 'alt' ), ENT_QUOTES, 'UTF-8' ) );
		$out = '<img src="' . $src . '" alt="' . esc_attr( $alt ) . '"';
		foreach ( array( 'width', 'height' ) as $name ) {
			$size = absint( self::attr( $attrs, $name ) );
			if ( $size > 0 ) {
				$out .= ' ' . $name . '="' . $size . '"';
			}
		}
		return $out . '>';
	}

	/**
	 * One attribute's raw value from a tag's attributes ('' when missing).
	 *
	 * @param string $attrs Attributes.
	 * @param string $name  Attribute name.
	 * @return string
	 */
	private static function attr( $attrs, $name ) {
		if ( ! preg_match( '#(?:^|\s)' . preg_quote( $name, '#' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i', (string) $attrs, $h ) ) {
			return '';
		}
		if ( isset( $h[3] ) && '' !== $h[3] ) {
			return $h[3];
		}
		return isset( $h[2] ) && '' !== $h[2] ? $h[2] : $h[1];
	}
}
