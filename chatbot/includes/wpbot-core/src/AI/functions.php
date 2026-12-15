<?php
/**
 * Public AI functions shared by every module.
 *
 * @package QuantumCloud\WPBotCore
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_core_ai_readiness' ) ) {
	/**
	 * Whether AI is ready for a module, and how to fix it when it is not.
	 *
	 * @param string $module Module id (for example seo or writer).
	 * @return array status (offgrid, ready, no_key, not_enabled, no_model, failing, budget_reached), ready, cause, message, action, action_label, provider, provider_label, url, warning.
	 */
	function qcld_wpbot_core_ai_readiness( $module ) {
		return \QuantumCloud\WPBotCore\AI\AI_Readiness::check( $module );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_search' ) ) {
	/**
	 * Search the knowledge base.
	 *
	 * @param string $query Question.
	 * @param array  $args  top_k, min_score, types, labels (the visitor's access labels; see Kb_Access).
	 * @return array[] Each: title, url, content, score, source_type, source_id, heading_path, anchor.
	 */
	function qcld_wpbot_core_kb_search( $query, array $args = array() ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb::search( $query, $args );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_context' ) ) {
	/**
	 * Knowledge base results for a question as one text block for a prompt.
	 *
	 * @param string $query Question.
	 * @param array  $args  See qcld_wpbot_core_kb_search().
	 * @return string
	 */
	function qcld_wpbot_core_kb_context( $query, array $args = array() ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Search::context( \QuantumCloud\WPBotCore\Knowledge\Kb::search( $query, $args ) );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_store' ) ) {
	/**
	 * Add or update one item (modules with their own content: answers, files, sheets).
	 *
	 * @param string $source Source id (registered through qcld_wpbot_core/kb_sources).
	 * @param array  $item   id, title, url, content, language; optional access (labels), html (text with
	 *                       headings, for heading-aware chunks) and chunks (see Kb_Store::upsert()).
	 * @return string "stored", "unchanged" or "empty".
	 */
	function qcld_wpbot_core_kb_store( $source, array $item ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Sources::store( (string) $source, $item );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_access' ) ) {
	/**
	 * An item's stored access labels ([] = public; null when it is not in the knowledge base).
	 *
	 * @param string $source Source id.
	 * @param string $id     Item id.
	 * @return string[]|null
	 */
	function qcld_wpbot_core_kb_access( $source, $id ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Store::access( (string) $source, (string) $id );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_set_access' ) ) {
	/**
	 * Change one item's access labels without re-embedding it (chatbot features CB1c).
	 *
	 * @param string          $source Source id.
	 * @param string          $id     Item id.
	 * @param string|string[] $labels Labels: public, logged_in, role:*, membership:*, course:*, purchased:* ([] = public).
	 * @return bool Whether the item exists.
	 */
	function qcld_wpbot_core_kb_set_access( $source, $id, $labels ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Store::set_access( (string) $source, (string) $id, $labels );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_remove' ) ) {
	/**
	 * Remove one item.
	 *
	 * @param string $source Source id.
	 * @param string $id     Item id.
	 * @return bool
	 */
	function qcld_wpbot_core_kb_remove( $source, $id ) {
		$removed = \QuantumCloud\WPBotCore\Knowledge\Kb_Store::remove( (string) $source, (string) $id );
		if ( $removed ) {
			\QuantumCloud\WPBotCore\Knowledge\Kb_Sources::removed( (string) $source, (string) $id );
		}
		return $removed;
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_exclude_post' ) ) {
	/**
	 * Leave a post out of the chatbot's knowledge base (it stays published), or include it again.
	 * Sets the post meta _qcld_wpbot_kb_exclude, the post's "Leave out of the chatbot's knowledge
	 * base" box. Left out: its item is removed at once. Included: it is synced again at the end of
	 * the request, also while automatic sync is off. Callers check the user's capability
	 * (Knowledge\Kb_Exclude::can_change(): edit_post, filter qcld_wpbot_core/kb_exclude_capability).
	 *
	 * @param int  $post_id Post id.
	 * @param bool $exclude True to leave out (default), false to include.
	 * @return bool Whether the post exists.
	 */
	function qcld_wpbot_core_kb_exclude_post( $post_id, $exclude = true ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Exclude::set( (int) $post_id, (bool) $exclude );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_post_excluded' ) ) {
	/**
	 * Whether a post is left out of the chatbot's knowledge base (its box, then the
	 * qcld_wpbot_core/kb_post_excluded filter).
	 *
	 * @param int|\WP_Post $post Post or post id.
	 * @return bool
	 */
	function qcld_wpbot_core_kb_post_excluded( $post ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Exclude::is_excluded( $post );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_excluded_posts' ) ) {
	/**
	 * Posts left out of the chatbot's knowledge base with their box, for a "Left out" list.
	 * Posts left out only by the qcld_wpbot_core/kb_post_excluded filter are not listed.
	 *
	 * @param array $args post_type (string or list; default every type the knowledge base reads),
	 *                    per_page (default 50, at most 200), page (default 1).
	 * @return array[] Each: id, title, post_type, status, url, edit_link ('' when the user may not change it).
	 */
	function qcld_wpbot_core_kb_excluded_posts( array $args = array() ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Exclude::excluded_posts( $args );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_remove_type' ) ) {
	/**
	 * Remove every item of a source type, or of every type starting with a prefix ending in ":"
	 * (a connected site was removed: "site:3:").
	 *
	 * @param string $type Source type or prefix.
	 * @return int Items removed.
	 */
	function qcld_wpbot_core_kb_remove_type( $type ) {
		$type = (string) $type;
		return ':' === substr( $type, -1 ) ? \QuantumCloud\WPBotCore\Knowledge\Kb_Store::remove_prefix( $type ) : \QuantumCloud\WPBotCore\Knowledge\Kb_Store::remove_type( $type );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_type_stats' ) ) {
	/**
	 * Counts for one source type or prefix ending in ":" (health views): sources, chunks, ready
	 * (pieces with a vector of the current model), pending, errors, updated_at (newest, GMT).
	 *
	 * @param string $type Source type or prefix.
	 * @return array{sources: int, chunks: int, ready: int, pending: int, errors: int, updated_at: string}
	 */
	function qcld_wpbot_core_kb_type_stats( $type ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Store::type_stats( (string) $type, \QuantumCloud\WPBotCore\Knowledge\Kb_Embedder::model_id() );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_find_url' ) ) {
	/**
	 * The knowledge base item stored for a page address, with its text, when the visitor may see it
	 * (page context on pages of connected sites). Fragments, letter case of the host and a trailing
	 * slash do not matter.
	 *
	 * @param string   $url    Page URL.
	 * @param string[] $labels Visitor labels (default: public only).
	 * @param int      $max    Most characters of text (default 4000).
	 * @return array|null source_type, source_id, title, url, language, source_modified, updated_at, content.
	 */
	function qcld_wpbot_core_kb_find_url( $url, array $labels = array( 'public' ), $max = 4000 ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Store::find_by_url( (string) $url, $labels, (int) $max );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_remove_all' ) ) {
	/**
	 * Empty the knowledge base: every item of every source, its pieces and its waiting
	 * jobs. Resets the migration bookkeeping (qcld_wpbot_core_kb_state migrated_to and
	 * migrated_count to 0), so rows added to rag_documents later are moved again.
	 *
	 * @return int Items removed.
	 */
	function qcld_wpbot_core_kb_remove_all() {
		return \QuantumCloud\WPBotCore\Knowledge\Kb::remove_all();
	}
}

if ( ! function_exists( 'qcld_wpbot_core_kb_items' ) ) {
	/**
	 * What the knowledge base holds, newest first (settings screens; read only).
	 *
	 * @param array $args page, per_page (max 100), search (title or source id), type (source type, or prefix ending in ":").
	 * @return array{items: array[], total: int, page: int, per_page: int} Each item: source_type, source_id, title, url,
	 *               chunks, ready (pieces ready for search with the current embedding model), status, error, updated_at.
	 */
	function qcld_wpbot_core_kb_items( array $args = array() ) {
		return \QuantumCloud\WPBotCore\Knowledge\Kb_Store::items( $args, \QuantumCloud\WPBotCore\Knowledge\Kb_Embedder::model_id() );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_offgrid' ) ) {
	/**
	 * Whether Off-grid mode is on (no AI calls; answers from the site's own content).
	 *
	 * @return bool
	 */
	function qcld_wpbot_core_offgrid() {
		return \QuantumCloud\WPBotCore\AI\Offgrid::is_on();
	}
}

if ( ! function_exists( 'qcld_wpbot_core_set_offgrid' ) ) {
	/**
	 * Turn Off-grid mode on or off. Keys and AI settings are kept.
	 *
	 * @param bool $on On.
	 * @return bool Whether the stored value changed.
	 */
	function qcld_wpbot_core_set_offgrid( $on ) {
		return \QuantumCloud\WPBotCore\AI\Offgrid::set( $on );
	}
}

if ( ! function_exists( 'qcld_wpbot_core_connect_ai_url' ) ) {
	/**
	 * Where "Connect AI →" goes (the AI Wizard when the chatbot module is loaded).
	 *
	 * @return string
	 */
	function qcld_wpbot_core_connect_ai_url() {
		return \QuantumCloud\WPBotCore\AI\Offgrid::connect_ai_url();
	}
}

if ( ! function_exists( 'qcld_wpbot_core_needs_ai_html' ) ) {
	/**
	 * The "Needs AI · Connect AI →" mark (style: the shared AI readiness stylesheet).
	 *
	 * @param string $extra Optional escaped HTML after the link.
	 * @return string
	 */
	function qcld_wpbot_core_needs_ai_html( $extra = '' ) {
		return \QuantumCloud\WPBotCore\AI\Offgrid::needs_ai_html( $extra );
	}
}

if ( ! function_exists( 'qcld_wpbot_off_grid' ) ) {
	/**
	 * Whether Off-grid mode is on: the stable check for add-ons in WPBot Free and Pro (for example
	 * Conversational Forms stops its own AI calls). Same as qcld_wpbot_core_offgrid(); filter
	 * qcld_wpbot/off_grid. Callers check function_exists() first.
	 *
	 * @return bool
	 */
	function qcld_wpbot_off_grid() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Suite-wide name shared with add-ons.
		return \QuantumCloud\WPBotCore\AI\Offgrid::is_on();
	}
}
