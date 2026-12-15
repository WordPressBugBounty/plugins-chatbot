<?php
/**
 * Off-grid round 2: what off-grid answers did, for "What AI would add" (owner, 13 December 2026).
 *
 * Counts per day for 60 days: answered (a Business fact, an FAQ entry, a passage or a page),
 * search (a list of site results), suggest ("Did you mean…?") and contact (only the contact
 * options), plus the questions that got no answer with how often they were asked (the 50 most
 * recent). One option, autoload off; no visitor data beyond the question text, which Questions Not
 * Answered keeps as well.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

defined( 'ABSPATH' ) || exit;

/**
 * Off-grid counts.
 */
final class Stats {

	/**
	 * Option.
	 */
	const OPTION = 'qcld_wpbot_offgrid_stats';

	/**
	 * Days kept.
	 */
	const DAYS = 60;

	/**
	 * Unanswered questions kept.
	 */
	const MISSED = 50;

	/**
	 * Outcomes.
	 */
	const OUTCOMES = array( 'answered', 'search', 'suggest', 'contact' );

	/**
	 * Count an off-grid reply.
	 *
	 * @param string $outcome  answered|search|suggest|contact.
	 * @param string $question The visitor's question (kept for suggest and contact).
	 * @return void
	 */
	public static function record( $outcome, $question = '' ) {
		if ( ! in_array( $outcome, self::OUTCOMES, true ) ) {
			return;
		}
		$stats = self::read();
		$day   = gmdate( 'Y-m-d' );
		if ( ! isset( $stats['days'][ $day ] ) ) {
			$stats['days'][ $day ] = array_fill_keys( self::OUTCOMES, 0 );
		}
		++$stats['days'][ $day ][ $outcome ];
		ksort( $stats['days'] );
		$stats['days'] = array_slice( $stats['days'], -self::DAYS, null, true );
		$question      = trim( wp_strip_all_tags( (string) $question ) );
		if ( in_array( $outcome, array( 'suggest', 'contact' ), true ) && '' !== $question ) {
			$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $question, 'UTF-8' ) : strtolower( $question );
			$key = function_exists( 'mb_substr' ) ? mb_substr( $key, 0, 160, 'UTF-8' ) : substr( $key, 0, 160 );
			$old = isset( $stats['missed'][ $key ] ) ? $stats['missed'][ $key ] : array(
				'text'  => $question,
				'count' => 0,
			);
			unset( $stats['missed'][ $key ] );
			$old['count']            = (int) $old['count'] + 1;
			$old['last']             = time();
			$stats['missed'][ $key ] = $old;
			$stats['missed']         = array_slice( $stats['missed'], -self::MISSED, null, true );
		}
		update_option( self::OPTION, $stats, false );
	}

	/**
	 * The saved counts.
	 *
	 * @return array { days: array<string,array<string,int>>, missed: array<string,array> }
	 */
	public static function read() {
		$stats = get_option( self::OPTION, array() );
		$stats = is_array( $stats ) ? $stats : array();
		return array(
			'days'   => isset( $stats['days'] ) && is_array( $stats['days'] ) ? $stats['days'] : array(),
			'missed' => isset( $stats['missed'] ) && is_array( $stats['missed'] ) ? $stats['missed'] : array(),
		);
	}

	/**
	 * Totals for the last days.
	 *
	 * @param int $days Days (default 30).
	 * @return array<string,int> Outcome => count, plus total.
	 */
	public static function totals( $days = 30 ) {
		$since  = gmdate( 'Y-m-d', time() - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
		$totals = array_fill_keys( self::OUTCOMES, 0 );
		foreach ( self::read()['days'] as $day => $counts ) {
			if ( (string) $day < $since ) {
				continue;
			}
			foreach ( self::OUTCOMES as $outcome ) {
				$totals[ $outcome ] += isset( $counts[ $outcome ] ) ? (int) $counts[ $outcome ] : 0;
			}
		}
		$totals['total'] = array_sum( $totals );
		return $totals;
	}

	/**
	 * The most asked questions without an answer.
	 *
	 * @param int $limit How many.
	 * @return array[] Each: text, count.
	 */
	public static function missed( $limit = 5 ) {
		$missed = array_values( self::read()['missed'] );
		usort(
			$missed,
			static function ( $a, $b ) {
				return array( (int) $b['count'], (int) ( $b['last'] ?? 0 ) ) <=> array( (int) $a['count'], (int) ( $a['last'] ?? 0 ) );
			}
		);
		return array_slice( $missed, 0, max( 1, (int) $limit ) );
	}

	/**
	 * The "What AI would add" card (AI / Settings › Providers, while Off-grid mode is on).
	 *
	 * @return string
	 */
	public static function card_html() {
		$totals = self::totals( 30 );
		$html   = '<div class="qcwp-card qcwp-ai-would-add" id="what-ai-would-add"><h2>' . esc_html__( 'What AI would add', 'chatbot' ) . '</h2>';
		if ( $totals['total'] > 0 ) {
			$html .= '<p class="qcwp-help">' . esc_html(
				sprintf(
					/* translators: 1: questions in the last 30 days, 2: answered, 3: with "Did you mean…?", 4: with only the contact options. */
					_n( 'In the last 30 days your chatbot got %1$d question off-grid: %2$d answered from your site, %3$d with "Did you mean…?", %4$d with only the contact options.', 'In the last 30 days your chatbot got %1$d questions off-grid: %2$d answered from your site, %3$d with "Did you mean…?", %4$d with only the contact options.', $totals['total'], 'chatbot' ),
					$totals['total'],
					$totals['answered'] + $totals['search'],
					$totals['suggest'],
					$totals['contact']
				)
			) . '</p>';
		} else {
			$html .= '<p class="qcwp-help">' . esc_html__( 'No questions yet. Once visitors ask, you see here how many your site answered by itself.', 'chatbot' ) . '</p>';
		}
		$missed = $totals['suggest'] + $totals['contact'] > 0 ? self::missed( 5 ) : array();
		if ( $missed ) {
			$html .= '<p class="qcwp-label">' . esc_html__( 'Asked most, without an answer', 'chatbot' ) . '</p><ul class="qcwp-ai-would-add__missed">';
			foreach ( $missed as $row ) {
				/* translators: %d: times asked. */
				$html .= '<li><span>' . esc_html( (string) $row['text'] ) . '</span> <small>' . esc_html( sprintf( _n( '%d time', '%d times', (int) $row['count'], 'chatbot' ), (int) $row['count'] ) ) . '</small></li>';
			}
			$html .= '</ul>';
		}
		$html .= '<p class="qcwp-label">' . esc_html__( 'With AI, your chatbot would also', 'chatbot' ) . '</p><ul class="qcwp-ai-would-add__list">'
			. '<li>' . esc_html__( 'answer in its own words, putting together what several pages say', 'chatbot' ) . '</li>'
			. '<li>' . esc_html__( 'understand follow-up questions ("and for Spain?")', 'chatbot' ) . '</li>'
			. '<li>' . esc_html__( 'answer in your visitor\'s language', 'chatbot' ) . '</li>'
			. '<li>' . esc_html__( 'collect details for AI Actions in a conversation instead of a form', 'chatbot' ) . '</li>'
			. '</ul>';
		$html .= '<p><a class="qcwp-btn is-primary" href="' . esc_url( Offgrid::wizard_url( 'connect' ) ) . '">' . esc_html__( 'Connect AI →', 'chatbot' ) . '</a></p></div>';
		return $html;
	}
}
