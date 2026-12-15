<?php
/**
 * AI Actions forms: the AI collects answers one question at a time and ends
 * with a __AI_FORM_DATA__{...}__AI_FORM_DATA_END__ block, which is saved as a
 * "wpbot_form_entry" post and emailed (the legacy format, same admin screen).
 *
 * The block comes from the model, so it is untrusted: only forms the owner
 * defined are saved, fields and lengths are capped, and each session saves a
 * form at most once per hour.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Leads;

use QuantumCloud\Chatbot\Text\Utf8;

defined( 'ABSPATH' ) || exit;

/**
 * AI Actions forms.
 */
final class Ai_Forms {

	/**
	 * While a form runs and the visitor asks something of their own (wpbot.pro chat review, 13
	 * December 2026: three questions during the quiz got a thin answer and the quiz's question again).
	 */
	const OWN_QUESTION = 'When the user\'s message is a question or request of its own instead of an answer (in any language), first answer it fully, as you would outside the form, with the relevant links from the VERIFIED KNOWLEDGE (give an example when they ask for one); then you may ask your last question again once, briefly, at the end.';

	/**
	 * Most fields saved from one form.
	 */
	const MAX_FIELDS = 30;

	/**
	 * Most bytes of a form's reply instructions sent to the AI.
	 */
	const REPLY_MAX = 6000;

	/**
	 * Forms the owner defined (wpbot_ai_forms): title, prompt, email, email_addresses, webhook_url, reply.
	 *
	 * @return array[]
	 */
	public static function forms() {
		$forms = get_option( 'wpbot_ai_forms', array() );
		$clean = array();
		foreach ( is_array( $forms ) ? $forms : array() as $form ) {
			if ( is_array( $form ) && ! empty( $form['title'] ) ) {
				$clean[] = $form;
			}
		}
		return $clean;
	}

	/**
	 * How many questions a form's instructions list (QA, 17 November 2026): numbered lines such as
	 * "Step 3: …", "3. …" or "3) …". 0 when the instructions do not number them.
	 *
	 * @param array $form Form (prompt).
	 * @return int
	 */
	public static function step_count( array $form ) {
		$prompt = isset( $form['prompt'] ) ? (string) $form['prompt'] : '';
		if ( '' === $prompt ) {
			return 0;
		}
		return (int) preg_match_all( '/^\s*(?:step\s*\d+\s*[:.)\-]|\d{1,2}\s*[.)]\s)/im', $prompt );
	}

	/**
	 * The sentence that tells the AI how many questions a form has ('' when not numbered).
	 *
	 * @param array $form Form.
	 * @return string
	 */
	public static function steps_rule( array $form ) {
		$steps = self::step_count( $form );
		if ( $steps < 2 ) {
			return '';
		}
		return sprintf( '"%1$s" has %2$d numbered questions: ask every one of them, in order, and finish only after question %2$d is answered. Name, email and phone alone are not the whole form.', sanitize_text_field( (string) $form['title'] ), $steps );
	}

	/**
	 * Delimiter path: how the AI answers once a form with reply instructions is complete
	 * ('' when the form has none). The answer goes before the data block, which the visitor
	 * never sees.
	 *
	 * @param array $form Form (title, reply).
	 * @return string
	 */
	public static function reply_rule( array $form ) {
		$reply = isset( $form['reply'] ) ? trim( sanitize_textarea_field( (string) $form['reply'] ) ) : '';
		if ( '' === $reply ) {
			return '';
		}
		return 'When every answer for "' . sanitize_text_field( (string) $form['title'] ) . "\" is collected, first write your answer to the user, based on their answers and following these instructions:\n" . Utf8::cut_bytes( $reply, self::REPLY_MAX ) . "\nThen output the final block.";
	}

	/**
	 * System prompt text for the forms (empty when there are none).
	 *
	 * While a form is being filled in, only that form's instructions are sent (chatbot features
	 * round 6): with every form listed, the AI could drift into another form's questions.
	 *
	 * @param bool|string $in_progress The title of the form being filled in (active_ai_action), or
	 *                                 true when one is but its title is unknown. Empty: none is.
	 * @return string
	 */
	public static function instructions( $in_progress = false ) {
		$forms  = self::forms();
		$active = is_string( $in_progress ) && '' !== trim( $in_progress ) ? self::find( $in_progress ) : null;
		if ( null !== $active ) {
			$forms = array( $active );
		}
		if ( ! $forms ) {
			return '';
		}
		$text = "You must handle the following interactive forms when the user asks for them:\n";
		foreach ( $forms as $form ) {
			$text .= "\nForm Title: " . sanitize_text_field( (string) $form['title'] ) . "\nInstructions: " . sanitize_textarea_field( isset( $form['prompt'] ) ? (string) $form['prompt'] : '' ) . "\n";
			$rule  = self::steps_rule( $form );
			$text .= '' !== $rule ? $rule . "\n" : '';
			$reply = self::reply_rule( $form );
			$text .= '' !== $reply ? $reply . "\n" : '';
		}
		$text .= "\nWhen a user triggers a form, ask exactly ONE question at a time and wait for the answer. "
			. 'Once all information is collected, output a final JSON block wrapped exactly in these delimiters, and nothing after it: '
			. '__AI_FORM_DATA__{ "form_title": "<Form Title>", "data": { "Question 1": "Answer 1" } }__AI_FORM_DATA_END__';
		if ( null !== $active ) {
			$text .= "\n\nThe form \"" . sanitize_text_field( (string) $active['title'] ) . "\" is being filled in now: the user's message usually answers your last question. Ask only this form's questions. Never repeat a question already answered; ask the next missing one, or output the final block when all are answered. " . self::OWN_QUESTION;
		} elseif ( $in_progress ) {
			$text .= "\n\nA form is being filled in now: the user's message usually answers your last question. Never repeat a question already answered; ask the next missing one, or output the final block when all are answered. " . self::OWN_QUESTION;
		} else {
			// Website session review, 8 December 2026 (session 45506): a form's questions leaked into a normal answer.
			$text .= "\n\n" . \QuantumCloud\Chatbot\Actions\Actions::NOT_STARTED;
		}
		return $text;
	}

	/**
	 * Split a reply into the visible text and the form data, if any.
	 *
	 * @param string $text AI reply.
	 * @return array { text: string, form: array|null { form_title, data } }
	 */
	public static function extract( $text ) {
		$text = (string) $text;
		if ( false === strpos( $text, 'AI_FORM_DATA' ) ) {
			return array(
				'text' => $text,
				'form' => null,
			);
		}
		$pattern = '/(?:<[^>]+>)*\s*(?:__|\*\*|<strong>|<b>)?AI_FORM_DATA(?:__|\*\*|<\/strong>|<\/b>)?([\s\S]*?)(?:__|\*\*|<strong>|<b>)?AI_FORM_DATA_END(?:__|\*\*|<\/strong>|<\/b>)?\s*(?:<\/[^>]+>)*/i';
		if ( ! preg_match( $pattern, $text, $match ) ) {
			// No end marker (the reply was cut off, or the AI left it out): everything from the
			// start marker on is the data block, never shown as raw data (session review, 30 November 2026).
			$start = preg_match( '/(?:<[^>]+>\s*)*(?:__|\*\*|<strong>|<b>)?AI_FORM_DATA/i', $text, $m, PREG_OFFSET_CAPTURE ) ? (int) $m[0][1] : strpos( $text, 'AI_FORM_DATA' );
			// The AI may only have left out the end marker: when the data after the start marker is a
			// complete form, it is still saved (reviewer, 30 November 2026).
			$form = null;
			$tail = (string) substr( $text, (int) $start );
			$open = strpos( $tail, '{' );
			$shut = strrpos( $tail, '}' );
			if ( false !== $open && false !== $shut && $shut > $open ) {
				$data = json_decode( substr( $tail, $open, $shut - $open + 1 ), true );
				if ( is_array( $data ) && isset( $data['form_title'], $data['data'] ) && is_array( $data['data'] ) ) {
					$form = array(
						'form_title' => sanitize_text_field( (string) $data['form_title'] ),
						'data'       => self::clean_fields( $data['data'] ),
					);
				}
			}
			if ( null === $form ) {
				// Never silent: the owner can find a lost submission in the error log.
				error_log( 'WPBot AI Actions: a form reply could not be read (no end marker, incomplete data); nothing was saved.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return array(
				'text' => trim( substr( $text, 0, $start ) ),
				'form' => $form,
			);
		}//end if
		$visible = trim( str_replace( $match[0], '', $text ) );
		$form    = null;
		if ( preg_match( '/\{[\s\S]*\}/', $match[1], $json ) ) {
			$data = json_decode( trim( $json[0] ), true );
			if ( is_array( $data ) && isset( $data['form_title'], $data['data'] ) && is_array( $data['data'] ) ) {
				$form = array(
					'form_title' => sanitize_text_field( (string) $data['form_title'] ),
					'data'       => self::clean_fields( $data['data'] ),
				);
			}
		}
		return array(
			'text' => $visible,
			'form' => $form,
		);
	}

	/**
	 * Wrap a stream callback so the form data block never reaches the visitor.
	 * Holds back the last few characters in case a marker starts there.
	 *
	 * @param callable $on_text Callback.
	 * @return callable[] [ wrapped callback, flush callback (call once at the end) ].
	 */
	public static function stream_guard( $on_text ) {
		$state = array(
			'buffer' => '',
			'hidden' => false,
		);
		$hold  = 20;
		$send  = static function ( $piece ) use ( $on_text, &$state, $hold ) {
			if ( $state['hidden'] ) {
				return;
			}
			$state['buffer'] .= (string) $piece;
			$at               = strpos( $state['buffer'], 'AI_FORM_DATA' );
			if ( false !== $at ) {
				$visible = rtrim( preg_replace( '/(?:__|\*\*|<strong>|<b>)\s*$/', '', substr( $state['buffer'], 0, $at ) ) );
				if ( '' !== $visible ) {
					call_user_func( $on_text, $visible );
				}
				$state['hidden'] = true;
				$state['buffer'] = '';
				return;
			}
			if ( strlen( $state['buffer'] ) > $hold ) {
				// Keep back at least $hold bytes, and never cut a letter in two (Cyrillic, accents,
				// emoji): a split letter showed as "??" in the reply.
				$cut = Utf8::boundary( $state['buffer'], strlen( $state['buffer'] ) - $hold );
				if ( $cut > 0 ) {
					call_user_func( $on_text, substr( $state['buffer'], 0, $cut ) );
					$state['buffer'] = substr( $state['buffer'], $cut );
				}
			}
		};
		$flush = static function () use ( $on_text, &$state ) {
			if ( ! $state['hidden'] && '' !== $state['buffer'] ) {
				call_user_func( $on_text, $state['buffer'] );
			}
			$state['buffer'] = '';
		};
		return array( $send, $flush );
	}

	/**
	 * Field names and values as short plain text.
	 *
	 * @param array $data Fields.
	 * @return array<string,string>
	 */
	public static function clean_fields( array $data ) {
		$clean = array();
		foreach ( $data as $key => $value ) {
			if ( count( $clean ) >= self::MAX_FIELDS ) {
				break;
			}
			$key   = substr( sanitize_text_field( (string) $key ), 0, 100 );
			$value = is_scalar( $value ) ? substr( sanitize_text_field( (string) $value ), 0, 1000 ) : '';
			if ( '' !== $key ) {
				$clean[ $key ] = $value;
			}
		}
		return $clean;
	}

	/**
	 * The owner's form with this title, or null.
	 *
	 * @param string $title Title.
	 * @return array|null
	 */
	public static function find( $title ) {
		foreach ( self::forms() as $form ) {
			if ( 0 === strcasecmp( trim( (string) $form['title'] ), trim( (string) $title ) ) ) {
				return $form;
			}
		}
		return null;
	}

	/**
	 * Save an entry and email it (legacy format).
	 *
	 * @param array  $form       { form_title, data }.
	 * @param string $session_id Session (one save per form per hour).
	 * @return int Entry post id, 0 when not saved.
	 */
	public static function save( array $form, $session_id = '' ) {
		$definition = self::find( isset( $form['form_title'] ) ? $form['form_title'] : '' );
		if ( null === $definition || empty( $form['data'] ) ) {
			return 0;
		}
		$title = sanitize_text_field( (string) $definition['title'] );
		// The same answers sent again within the hour (the AI or the widget repeating itself) are the
		// entry already saved, not a failure (QA, 17 November 2026: a repeat said "couldn't complete").
		// Different answers are a new entry.
		$once = 'qcld_wpbot_chat_form_' . md5( $title . '|' . ( '' !== $session_id ? $session_id : \QuantumCloud\Chatbot\RateLimit\Limiter::ip() ) . '|' . wp_json_encode( self::clean_fields( (array) $form['data'] ) ) );
		$seen = get_transient( $once );
		if ( $seen ) {
			return (int) $seen > 1 ? (int) $seen : 1;
		}
		set_transient( $once, 1, HOUR_IN_SECONDS );

		$post_id = wp_insert_post(
			array(
				'post_title'  => $title . ' - ' . current_time( 'mysql' ),
				'post_type'   => 'wpbot_form_entry',
				'post_status' => 'publish',
			)
		);
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			delete_transient( $once );
			return 0;
		}
		set_transient( $once, (int) $post_id, HOUR_IN_SECONDS );
		$rows     = '';
		$reply_to = '';
		foreach ( self::clean_fields( $form['data'] ) as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
			$rows .= '<tr><td style="background:#f4f4f4;width:40%;"><strong>' . esc_html( ucwords( str_replace( array( '-', '_' ), ' ', $key ) ) ) . '</strong></td><td>' . esc_html( $value ) . '</td></tr>';
			if ( '' === $reply_to && preg_match( '/([a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,})/', $value, $email ) && is_email( $email[1] ) ) {
				$reply_to = sanitize_email( $email[1] );
			}
		}

		/**
		 * Rows added to the admin email of an AI Action entry (the products shown to the visitor).
		 *
		 * @param string $rows    Table rows (HTML, escaped).
		 * @param string $title   Form title.
		 * @param int    $post_id Entry post id.
		 */
		$rows = (string) apply_filters( 'qcld_wpbot_chat/ai_form_email_rows', $rows, $title, (int) $post_id );
		$send = ! isset( $definition['email'] ) || 1 === (int) $definition['email'];
		if ( $send ) {
			$list = isset( $definition['email_addresses'] ) ? trim( (string) $definition['email_addresses'] ) : '';
			if ( '' === $list ) {
				$list = (string) get_option( 'qlcd_wp_chatbot_admin_email', '' );
			}
			$to = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $list ) ) ), 'is_email' );
			if ( ! $to ) {
				$to = array( get_option( 'admin_email' ) );
			}
			$body    = '<h2>' . esc_html__( 'New AI Actions Submission', 'chatbot' ) . '</h2><p><strong>' . esc_html__( 'Action', 'chatbot' ) . ':</strong> ' . esc_html( $title ) . '</p><table border="1" cellpadding="10" cellspacing="0" style="border-collapse:collapse;width:100%;max-width:600px;font-family:sans-serif;">' . $rows . '</table>';
			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
			if ( '' !== $reply_to ) {
				$headers[] = 'Reply-To: ' . $reply_to;
			}
			wp_mail( $to, $title . ' - ' . __( 'New AI Actions Submission', 'chatbot' ), $body, $headers );
		}

		/**
		 * An AI Actions form was saved.
		 *
		 * @param int    $post_id Entry post id.
		 * @param string $title   Form title.
		 * @param array  $data    Fields.
		 */
		do_action( 'qcld_wpbot_chat/ai_form_saved', $post_id, $title, $form['data'] );

		// The person's details reach User Data and AI Marketing as a contact lead (plan bug 3).
		$person = self::lead_from_fields( self::clean_fields( (array) $form['data'] ) );
		if ( '' !== $person['email'] || '' !== $person['phone'] ) {
			Leads::subscribe(
				array_merge(
					$person,
					array(
						'source'  => 'ai_action',
						'channel' => 'web',
					)
				)
			);
		}
		return (int) $post_id;
	}

	/**
	 * The name, email and phone in a form's answers (pure): the first field whose key says so, and
	 * for the email any answer that is an address.
	 *
	 * @param array $fields Clean answers (key => value).
	 * @return array{name:string,email:string,phone:string}
	 */
	public static function lead_from_fields( array $fields ) {
		$out = array(
			'name'  => '',
			'email' => '',
			'phone' => '',
		);
		foreach ( $fields as $key => $value ) {
			$key   = strtolower( (string) $key );
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			if ( '' === $out['email'] && ( false !== strpos( $key, 'email' ) || preg_match( '/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i', $value ) ) && is_email( $value ) ) {
				$out['email'] = sanitize_email( $value );
			} elseif ( '' === $out['phone'] && self::is_phone_field( $key ) && preg_match( '/\d{5,}/', preg_replace( '/[^\d]/', '', $value ) ) ) {
				$out['phone'] = $value;
			} elseif ( '' === $out['name'] && self::is_name_field( $key ) ) {
				$out['name'] = $value;
			}
		}
		return $out;
	}
	/**
	 * Whether a field label or key is a phone field: phone, mobile, WhatsApp, tel or telephone as a
	 * word ("hotel" and "tell us" are not) (pure).
	 *
	 * @param string $key Field key or label.
	 * @return bool
	 */
	public static function is_phone_field( $key ) {
		$key = strtolower( str_replace( array( '_', '-' ), ' ', (string) $key ) );
		return (bool) preg_match( '/phone|mobile|whatsapp|\btel\b|\btelephone\b/', $key );
	}

	/**
	 * Whether a field label or key is the person's name: "name", "your name", "full name", "first name";
	 * not "company name", "user name", "domain name" and the like (pure).
	 *
	 * @param string $key Field key or label.
	 * @return bool
	 */
	public static function is_name_field( $key ) {
		$key = strtolower( str_replace( array( '_', '-' ), ' ', (string) $key ) );
		$key = preg_replace( '/(first|full|last|user|file|domain|company)name\b/', '$1 name', $key );
		if ( ! preg_match( '/\bname\b/', $key ) ) {
			return false;
		}
		// Labels such as Name of your business or name of the company are not a person.
		if ( preg_match( '/\bname\s+of\s+(your|the|our)?\s*(company|business|organi[sz]ation|shop|store|site|website|product|event|project|team|brand|pet|street)\b/', $key ) ) {
			return false;
		}
		return ! preg_match( '/\b(company|business|organi[sz]ation|user|domain|product|site|shop|store|pet|brand|file|last|event|project|team|street|account)\s+name\b/', $key );
	}
}
