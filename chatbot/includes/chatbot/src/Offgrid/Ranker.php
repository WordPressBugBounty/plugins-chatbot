<?php
/**
 * Off-grid round 2: one ranking for FAQ entries, knowledge base pieces and site pages (owner,
 * 13 December 2026).
 *
 * Every candidate is scored by the same rule, so the best one answers whatever it is:
 * - each question word is met by the candidate's title (or FAQ question, or heading) or its text,
 *   through Matcher: the word 1, another form of it 0.9, a synonym 0.8, a corrected typo 0.7;
 *   a word met only in the text counts three quarters;
 * - rare words weigh more than common ones (a word found in every candidate says little);
 * - score = the weighted share of the question's words met (0–1); FAQ entries get a small lead
 *   (the owner wrote them as answers), site pages a small handicap (no section to point to).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

use QuantumCloud\Chatbot\Conversation\Steps\Search_Step;
use QuantumCloud\Chatbot\Knowledge\Faq;

defined( 'ABSPATH' ) || exit;

/**
 * Off-grid ranking.
 */
final class Ranker {

	/**
	 * A text-only match counts this share of a title match.
	 */
	const BODY = 0.75;

	/**
	 * Small lead for FAQ entries, handicap for site pages.
	 */
	const FAQ_LEAD  = 0.05;
	const PAGE_LEAD = -0.03;

	/**
	 * Site pages looked at.
	 */
	const PAGES = 12;

	/**
	 * Ranked candidates for a question, best first. Each: type (faq|kb|page), score (0–1), met
	 * (share of the question's words met at all), label, item (the FAQ entry, knowledge base result
	 * or page { id, title, url, content }).
	 *
	 * @param string $question Question.
	 * @param array  $args     language, labels, results (knowledge base results already found),
	 *                         pages (site pages already found; tests), faq (false to leave FAQ out).
	 * @return array[]
	 */
	public static function rank( $question, array $args = array() ) {
		$language = isset( $args['language'] ) ? (string) $args['language'] : '';
		$terms    = Matcher::expand( (string) $question, $language );
		if ( ! $terms ) {
			return array();
		}
		$candidates = array();
		if ( ! isset( $args['faq'] ) || false !== $args['faq'] ) {
			foreach ( Faq::entries( $language ) as $entry ) {
				$candidates[] = array(
					'type'  => 'faq',
					'label' => (string) $entry['question'],
					'title' => (string) $entry['question'],
					'body'  => (string) $entry['answer'],
					'item'  => $entry,
				);
			}
		}
		$results = isset( $args['results'] ) ? (array) $args['results'] : Answers::search( self::query( $question, $terms ), $args );
		foreach ( $results as $result ) {
			if ( ! is_array( $result ) ) {
				continue;
			}
			$heading = isset( $result['heading_path'] ) ? (string) $result['heading_path'] : '';
			$title   = isset( $result['title'] ) ? (string) $result['title'] : '';
			$parts   = array_values( array_filter( array_map( 'trim', preg_split( '/\s*[>›»]\s*/u', $heading ) ), 'strlen' ) );
			$section = $parts ? (string) end( $parts ) : '';
			// A section counts its own heading as its title (the page title alone would make every
			// section of "Delivery and returns" answer a delivery question); the page title and the
			// headings above count as text.
			$candidates[] = array(
				'type'  => 'kb',
				'label' => trim( wp_strip_all_tags( '' !== $heading ? $heading : $title ) ),
				'title' => '' !== $section && $section !== $title ? $section : $title,
				'body'  => $title . "\n" . $heading . "\n" . ( isset( $result['content'] ) ? (string) $result['content'] : '' ),
				'item'  => $result,
			);
		}
		$pages = isset( $args['pages'] ) ? (array) $args['pages'] : self::pages( $terms );
		foreach ( $pages as $page ) {
			$candidates[] = array(
				'type'  => 'page',
				'label' => (string) $page['title'],
				'title' => (string) $page['title'],
				'body'  => (string) $page['content'],
				'item'  => $page,
			);
		}
		if ( ! $candidates ) {
			return array();
		}

		// Index every candidate once; count in how many each question word is met (for its weight).
		$found = array_fill_keys( array_keys( $terms ), 0 );
		foreach ( $candidates as $i => $candidate ) {
			$candidates[ $i ]['title_index'] = Matcher::index( $candidate['title'], $language );
			$candidates[ $i ]['body_index']  = Matcher::index( Search_Step::visible( $candidate['body'] ), $language );
			foreach ( $terms as $term => $forms ) {
				if ( Matcher::meets( $forms, $candidates[ $i ]['title_index'], $language ) > 0 || Matcher::meets( $forms, $candidates[ $i ]['body_index'], $language ) > 0 ) {
					++$found[ $term ];
				}
			}
		}
		$total   = count( $candidates );
		$weights = array();
		foreach ( $found as $term => $count ) {
			$weights[ $term ] = 1 + log( ( $total + 1 ) / ( $count + 1 ) );
		}
		$sum = array_sum( $weights );

		$ranked = array();
		foreach ( $candidates as $candidate ) {
			$score = 0.0;
			$met   = 0;
			foreach ( $terms as $term => $forms ) {
				$value = max(
					Matcher::meets( $forms, $candidate['title_index'], $language ),
					self::BODY * Matcher::meets( $forms, $candidate['body_index'], $language )
				);
				if ( $value > 0 ) {
					++$met;
				}
				$score += $weights[ $term ] * $value;
			}
			if ( 0 === $met ) {
				continue;
			}
			$score = $sum > 0 ? $score / $sum : 0.0;
			if ( 'faq' === $candidate['type'] ) {
				$score += self::FAQ_LEAD;
			} elseif ( 'page' === $candidate['type'] ) {
				$score += self::PAGE_LEAD;
			}
			$ranked[] = array(
				'type'  => $candidate['type'],
				'score' => round( max( 0.0, min( 1.0, $score ) ), 4 ),
				'met'   => $met / count( $terms ),
				'label' => $candidate['label'],
				'item'  => $candidate['item'],
				'terms' => $terms,
			);
		}//end foreach
		usort(
			$ranked,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		/**
		 * Off-grid candidates, best first.
		 *
		 * @param array[] $ranked   Candidates (type, score, met, label, item, terms).
		 * @param string  $question Question.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/offgrid_ranked', $ranked, $question );
	}

	/**
	 * Whether a candidate answers by itself: a score of 0.6 or more (Answers::STRONG), with every
	 * word met for a question of one or two words and at least half of them for a longer one.
	 *
	 * @param array $candidate From rank().
	 * @return bool
	 */
	public static function strong( array $candidate ) {
		$terms = isset( $candidate['terms'] ) ? (array) $candidate['terms'] : array();
		$share = count( $terms ) <= 2 ? 1.0 : 0.5;

		/** This filter is documented in src/Offgrid/Answers.php (is_strong). */
		$share = (float) apply_filters( 'qcld_wpbot_chat/offgrid_strong_share', $share, array_keys( $terms ) );
		return $terms && $candidate['met'] >= $share && $candidate['score'] >= Answers::STRONG;
	}

	/**
	 * The knowledge base query: the question plus its synonyms and corrected words, so a page is
	 * found when the visitor uses other words or makes a typo.
	 *
	 * @param string $question Question.
	 * @param array  $terms    From Matcher::expand().
	 * @return string
	 */
	public static function query( $question, array $terms ) {
		$extra = array_diff( Matcher::search_words( $terms ), Matcher::words( $question ) );
		return trim( (string) $question . ' ' . implode( ' ', array_slice( $extra, 0, 12 ) ) );
	}

	/**
	 * Site pages (posts, pages, products) that contain any of the question's words or their forms.
	 *
	 * @param array $terms From Matcher::expand().
	 * @return array[] Each: id, title, url, content.
	 */
	public static function pages( array $terms ) {
		if ( ! function_exists( 'get_posts' ) || ! class_exists( '\WP_Query' ) ) {
			return array();
		}
		$ids = array();
		foreach ( array_slice( Matcher::search_words( $terms ), 0, 8 ) as $word ) {
			$found = get_posts(
				array(
					's'                => $word,
					'post_type'        => Search_Step::post_types(),
					'post_status'      => 'publish',
					'posts_per_page'   => self::PAGES,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => false,
					'has_password'     => false,
				)
			);
			foreach ( (array) $found as $id ) {
				$ids[ (int) $id ] = isset( $ids[ (int) $id ] ) ? $ids[ (int) $id ] + 1 : 1;
			}
		}
		arsort( $ids );
		$pages = array();
		foreach ( array_slice( array_keys( $ids ), 0, self::PAGES ) as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$pages[] = array(
				'id'      => (int) $id,
				'title'   => html_entity_decode( (string) get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
				'url'     => (string) get_permalink( $id ),
				'content' => (string) $post->post_excerpt . "\n" . (string) $post->post_content,
			);
		}
		return $pages;
	}
}
