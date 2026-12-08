<?php
/**
 * ChatBot → Train (chatbot features CB1c): knowledge gaps, most asked first, with Add answer,
 * Write article and Ignore; a count badge on the menu item and a dashboard card.
 *
 * The page sits under the host's chatbot menu (WPBot Pro "wpbot-panel", WPBot Free
 * "wpbot_openAi"; filter qcld_wpbot_chat/admin_parent).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Admin;

use QuantumCloud\Chatbot\Abilities\Changes;
use QuantumCloud\Chatbot\Train\Gaps;

defined( 'ABSPATH' ) || exit;

/**
 * Train page.
 */
final class Train_Page {

	/**
	 * Page slug.
	 */
	const SLUG = 'qcld-wpbot-train';

	/**
	 * AJAX action and nonce action.
	 */
	const ACTION = 'qcld_wpbot_chat_train';

	/**
	 * Changes handled per bulk request (the screen loops until all are done).
	 */
	const BATCH = 20;

	/**
	 * Hook in (admin only).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ) );
	}

	/**
	 * Capability for the page.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'qcld_wpbot_chat/train_capability', Permission_Sections::cap( 'view' ) );
	}

	/**
	 * The host's chatbot menu.
	 *
	 * @return string
	 */
	public static function parent() {
		$parent = isset( $GLOBALS['admin_page_hooks']['wpbot-panel'] ) ? 'wpbot-panel' : ( isset( $GLOBALS['admin_page_hooks']['wpbot_openAi'] ) ? 'wpbot_openAi' : '' );
		/**
		 * Parent menu of the module's admin pages ('' = none: the page is reachable by URL only).
		 *
		 * @param string $parent Menu slug.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/admin_parent', $parent );
	}

	/**
	 * Open gaps, cached for the menu badge.
	 *
	 * @return int
	 */
	public static function open_count() {
		$count = get_transient( 'qcld_wpbot_chat_gaps_open' );
		if ( false === $count ) {
			$count = Gaps::open_count() + Changes::pending_count();
			set_transient( 'qcld_wpbot_chat_gaps_open', $count, 10 * MINUTE_IN_SECONDS );
		}
		return (int) $count;
	}

	/**
	 * Add the menu item, with a badge when questions wait.
	 *
	 * @return void
	 */
	public static function menu() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$count = self::open_count();
		$label = esc_html__( 'Train', 'chatbot' );
		if ( $count > 0 ) {
			$label .= ' <span class="awaiting-mod count-' . (int) $count . '"><span class="pending-count">' . esc_html( number_format_i18n( $count ) ) . '</span></span>';
		}
		$parent = self::parent();
		add_submenu_page( $parent, esc_html__( 'Train the chatbot', 'chatbot' ), $label, self::capability(), self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Page URL.
	 *
	 * @param string $status Tab.
	 * @return string
	 */
	public static function url( $status = 'open' ) {
		return add_query_arg(
			array(
				'page'   => self::SLUG,
				'status' => $status,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Reason labels.
	 *
	 * @return array<string,string>
	 */
	public static function reasons() {
		return array(
			'no_answer'   => __( 'No answer', 'chatbot' ),
			'not_sure'    => __( 'Not sure', 'chatbot' ),
			'search'      => __( 'Site search found nothing', 'chatbot' ),
			'thumbs_down' => __( 'Thumbs down', 'chatbot' ),
			'handoff'     => __( 'Asked for a person', 'chatbot' ),
			'docs_search' => __( 'Help Center search found nothing', 'chatbot' ),
			'ai_search'   => __( 'AI assistant found nothing in your docs', 'chatbot' ),
			'not_helpful' => __( 'Article marked not helpful', 'chatbot' ),
		);
	}

	/**
	 * The page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( function_exists( 'wp_enqueue_editor' ) ) {
			wp_enqueue_editor();
		}
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A tab.
		$status  = in_array( $status, Gaps::STATUSES, true ) || 'changes' === $status ? $status : 'open';
		$page    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Paging.
		$sites   = 'changes' === $status ? array() : Gaps::sites();
		$site    = isset( $_GET['site'] ) && count( $sites ) > 1 ? sanitize_text_field( wp_unslash( $_GET['site'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A filter.
		$site    = null !== $site && ( 'here' === $site || in_array( $site, $sites, true ) ) ? ( 'here' === $site ? '' : $site ) : null;
		$list    = 'changes' === $status ? Changes::items( '', $page, 20 ) : Gaps::items( $status, $page, 20, $site );
		$tabs    = array(
			'open'     => __( 'Knowledge gaps', 'chatbot' ),
			'answered' => __( 'Answered', 'chatbot' ),
			'article'  => __( 'Article written', 'chatbot' ),
			'ignored'  => __( 'Ignored', 'chatbot' ),
			/* translators: %s: number of changes waiting for approval. */
			'changes'  => sprintf( __( 'Changes (%s waiting)', 'chatbot' ), number_format_i18n( Changes::pending_count() ) ),
		);
		$reasons = self::reasons();
		Admin_Pages::header( self::SLUG, __( 'Train the chatbot', 'chatbot' ) );
		echo '<p class="qcwp-lead">' . esc_html__( 'Questions your visitors asked that the chatbot could not answer, most asked first. Add an answer and the chatbot uses it from now on, write an article about it, or ignore it.', 'chatbot' ) . '</p>';
		echo '<nav class="qcwp-tabs" aria-label="' . esc_attr__( 'Train sections', 'chatbot' ) . '">';
		foreach ( $tabs as $key => $label ) {
			printf( '<a href="%1$s" class="qcwp-tab%2$s" data-tab="%5$s"%4$s>%3$s</a>', esc_url( self::url( $key ) ), $key === $status ? ' is-active' : '', esc_html( $label ), $key === $status ? ' aria-current="page"' : '', esc_attr( $key ) );
		}
		echo '</nav>';
		if ( 'changes' === $status ) {
			self::render_changes( $list );
			Admin_Pages::footer();
			self::script();
			return;
		}
		echo '<div class="qcwp-card">';
		if ( array() === $list['items'] ) {
			echo '<p class="qcwp-empty">' . esc_html( 'open' === $status ? __( 'No knowledge gaps. When the chatbot cannot answer a question, it shows up here.', 'chatbot' ) : __( 'Nothing here yet.', 'chatbot' ) ) . '</p></div>';
			Admin_Pages::footer();
			return;
		}
		$by_site = count( $sites ) > 1;
		if ( $by_site ) {
			// A shared knowledge base hub: questions come from several sites.
			echo '<p class="qcwp-row">' . esc_html__( 'Site:', 'chatbot' ) . ' ';
			printf( '<a href="%1$s" class="qcwp-tab%2$s">%3$s</a>', esc_url( remove_query_arg( 'site', self::url( $status ) ) ), null === $site ? ' is-active' : '', esc_html__( 'All', 'chatbot' ) );
			foreach ( $sites as $key ) {
				printf( '<a href="%1$s" class="qcwp-tab%2$s">%3$s</a>', esc_url( add_query_arg( 'site', '' === $key ? 'here' : $key, self::url( $status ) ) ), $site === $key ? ' is-active' : '', esc_html( Gaps::site_label( $key ) ) );
			}
			echo '</p>';
		}
		echo '<div class="qcwp-table-wrap"><table class="qcwp-table"><thead><tr><th>' . esc_html__( 'Question', 'chatbot' ) . '</th><th style="width:140px">' . esc_html__( 'Why', 'chatbot' ) . '</th><th style="width:100px">' . esc_html__( 'Times asked', 'chatbot' ) . '</th><th style="width:140px">' . esc_html__( 'Last asked', 'chatbot' ) . '</th><th style="width:320px">' . esc_html__( 'Actions', 'chatbot' ) . '</th></tr></thead><tbody>';
		foreach ( $list['items'] as $gap ) {
			$id = (int) $gap['id'];
			echo '<tr class="qcld-gap" data-id="' . esc_attr( (string) $id ) . '">';
			echo '<td><strong class="qcld-gap-question">' . esc_html( $gap['question'] ) . '</strong>';
			if ( $by_site ) {
				echo ' <span class="qcwp-pill">' . esc_html( Gaps::site_label( isset( $gap['site'] ) ? (string) $gap['site'] : '' ) ) . '</span>';
			}
			if ( 'answered' === $status && '' !== (string) $gap['answer'] ) {
				// The answer with its paragraphs and line breaks, as the chatbot gives it.
				echo '<div class="qcwp-help qcld-gap-answer-text">' . wp_kses_post( \QuantumCloud\Chatbot\Text\Owner_Text::html( (string) $gap['answer'] ) ) . '</div>';
			}
			echo '<div class="qcld-gap-answer" hidden><textarea rows="6" class="qcwp-textarea" id="qcld_gap_answer_' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr__( 'Answer', 'chatbot' ) . '"></textarea><p class="qcwp-help">' . esc_html__( 'The chatbot answers with your words, as you format them here: line breaks, bold, italic, links and lists.', 'chatbot' ) . '</p><div class="qcwp-row" style="margin-top:8px"><button type="button" class="qcwp-btn is-primary is-small qcld-gap-save">' . esc_html__( 'Save answer', 'chatbot' ) . '</button></div></div></td>';
			echo '<td><span class="qcwp-pill">' . esc_html( isset( $reasons[ $gap['reason'] ] ) ? $reasons[ $gap['reason'] ] : $gap['reason'] ) . '</span></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $gap['hits'] ) ) . '</td>';
			/* translators: %s: how long ago, for example "5 mins". */
			echo '<td>' . esc_html( sprintf( __( '%s ago', 'chatbot' ), human_time_diff( (int) strtotime( $gap['last_seen'] . ' UTC' ) ) ) ) . '</td><td><div class="qcwp-row">';
			if ( 'open' === $status ) {
				echo '<button type="button" class="qcwp-btn is-small qcld-gap-add">' . esc_html__( 'Add answer', 'chatbot' ) . '</button>';
				echo '<button type="button" class="qcwp-btn is-small qcld-gap-op" data-op="article">' . esc_html__( 'Write article', 'chatbot' ) . '</button>';
				echo '<button type="button" class="qcwp-btn is-small is-danger qcld-gap-op" data-op="ignore">' . esc_html__( 'Ignore', 'chatbot' ) . '</button>';
			} else {
				echo '<button type="button" class="qcwp-btn is-small qcld-gap-op" data-op="reopen">' . esc_html__( 'Move back to gaps', 'chatbot' ) . '</button>';
			}
			echo '<span class="qcld-gap-status qcwp-help" role="status"></span></div></td></tr>';
		}//end foreach
		echo '</tbody></table></div>';
		$pages = (int) ceil( $list['total'] / 20 );
		if ( $pages > 1 ) {
			echo '<div class="qcwp-pager">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', self::url( $status ) ),
						'current' => $page,
						'total'   => $pages,
					)
				)
			) . '</div>';
		}
		echo '</div>';
		Admin_Pages::footer();
		self::script();
	}

	/**
	 * The Changes tab: what AI assistants (Abilities, MCP) proposed or did, with approve, reject and undo.
	 *
	 * @param array $changes Changes::items().
	 * @return void
	 */
	private static function render_changes( array $changes ) {
		echo '<div class="qcwp-card"><p class="qcwp-help" style="margin:0 0 4px">' . esc_html__( 'What AI assistants (WordPress Abilities, MCP) asked to change. Approve or reject what waits; undo what was applied.', 'chatbot' ) . '</p>';
		if ( array() === $changes['items'] ) {
			echo '<p class="qcwp-empty">' . esc_html__( 'No changes yet.', 'chatbot' ) . '</p></div>';
			return;
		}
		$labels       = self::change_labels();
		$groups       = Changes::pending_groups();
		$waiting      = (int) array_sum( wp_list_pluck( $groups, 'count' ) );
		$kinds        = array_unique( wp_list_pluck( $groups, 'kind' ) );
		$vias         = array_unique( wp_list_pluck( $groups, 'via' ) );
		$page_waiting = in_array( 'pending', wp_list_pluck( $changes['items'], 'status' ), true );
		$kind_labels  = Changes::kinds();
		if ( $waiting > 0 ) {
			// Bulk actions (owner, 30 November 2026): approve or reject what is selected, or everything waiting that matches the filters.
			echo '<div class="qcld-change-bulk qcwp-row" role="group" aria-label="' . esc_attr__( 'Bulk actions', 'chatbot' ) . '">';
			echo '<select class="qcld-change-filter" data-filter="kind" aria-label="' . esc_attr__( 'Type', 'chatbot' ) . '"><option value="">' . esc_html__( 'All types', 'chatbot' ) . '</option>';
			foreach ( $kinds as $kind ) {
				echo '<option value="' . esc_attr( $kind ) . '">' . esc_html( isset( $kind_labels[ $kind ]['label'] ) ? $kind_labels[ $kind ]['label'] : $kind ) . '</option>';
			}
			echo '</select><select class="qcld-change-filter" data-filter="via" aria-label="' . esc_attr__( 'Source', 'chatbot' ) . '"><option value="">' . esc_html__( 'All sources', 'chatbot' ) . '</option>';
			$via_labels = array(
				'mcp'     => __( 'Claude / MCP', 'chatbot' ),
				'ability' => __( 'WordPress Abilities', 'chatbot' ),
				'admin'   => __( 'An admin', 'chatbot' ),
			);
			foreach ( $vias as $via ) {
				echo '<option value="' . esc_attr( $via ) . '">' . esc_html( isset( $via_labels[ $via ] ) ? $via_labels[ $via ] : $via ) . '</option>';
			}
			echo '</select>';
			echo '<button type="button" class="qcwp-btn is-primary is-small qcld-change-bulk-op" data-op="approve" disabled>' . esc_html__( 'Approve selected', 'chatbot' ) . '</button>';
			echo '<button type="button" class="qcwp-btn is-small is-danger qcld-change-bulk-op" data-op="reject" disabled>' . esc_html__( 'Reject selected', 'chatbot' ) . '</button>';
			/* translators: %s: number of waiting changes that match the filters, on every page. */
			echo '<button type="button" class="qcwp-btn is-small qcld-change-bulk-op" data-op="approve_all" data-count="' . esc_attr( (string) $waiting ) . '">' . esc_html( sprintf( __( 'Approve all waiting (%s)', 'chatbot' ), number_format_i18n( $waiting ) ) ) . '</button>';
			echo '<span class="qcld-change-bulk-status qcwp-help" role="status" aria-live="polite"></span></div>';
			echo '<p class="qcwp-help">' . esc_html__( 'Approve all applies to every waiting change that matches the type and source filters, on every page, never to changes the filters hide. When one article or question has several waiting changes of the same type, only the newest is applied; the older ones are marked as replaced, and wait again if the newest is undone.', 'chatbot' ) . '</p>';
		}//end if
		$tones = array(
			'pending' => ' is-warn',
			'applied' => ' is-good',
			'done'    => ' is-good',
		);
		echo '<div class="qcwp-table-wrap"><table class="qcwp-table"><thead><tr><th style="width:28px">' . ( $page_waiting ? '<input type="checkbox" class="qcld-change-all" aria-label="' . esc_attr__( 'Select all waiting changes shown', 'chatbot' ) . '">' : '' ) . '</th><th>' . esc_html__( 'Change', 'chatbot' ) . '</th><th style="width:110px">' . esc_html__( 'Status', 'chatbot' ) . '</th><th style="width:170px">' . esc_html__( 'By', 'chatbot' ) . '</th><th style="width:130px">' . esc_html__( 'When', 'chatbot' ) . '</th><th style="width:230px">' . esc_html__( 'Actions', 'chatbot' ) . '</th></tr></thead><tbody>';
		foreach ( $changes['items'] as $change ) {
			$input  = json_decode( (string) $change['input'], true );
			$result = json_decode( (string) $change['result'], true );
			$user   = get_userdata( (int) $change['user_id'] );
			$state  = (string) $change['status'];
			$note   = '';
			if ( 'superseded' === $state && Changes::superseded_by( $change ) ) {
				/* translators: %s: id of the newer change. */
				$note = sprintf( __( 'Replaced by #%s', 'chatbot' ), (string) Changes::superseded_by( $change ) );
			} elseif ( in_array( $state, array( 'pending', 'failed' ), true ) && is_array( $result ) && ! empty( $result['error'] ) ) {
				$note = (string) $result['error'];
			}
			echo '<tr class="qcld-change" data-id="' . esc_attr( (string) (int) $change['id'] ) . '" data-kind="' . esc_attr( (string) $change['kind'] ) . '" data-via="' . esc_attr( (string) $change['via'] ) . '" data-state="' . esc_attr( $state ) . '"><td>';
			if ( 'pending' === $state ) {
				/* translators: %s: change summary. */
				echo '<input type="checkbox" class="qcld-change-pick" aria-label="' . esc_attr( sprintf( __( 'Select: %s', 'chatbot' ), $change['summary'] ) ) . '">';
			}
			/* translators: %s: change id. */
			echo '</td><td><strong>' . esc_html( $change['summary'] ) . '</strong> <span class="qcwp-help">' . esc_html( sprintf( __( '#%s', 'chatbot' ), (string) (int) $change['id'] ) ) . '</span>';
			if ( is_array( $input ) && ( isset( $input['content'] ) || isset( $input['answer'] ) ) ) {
				echo '<p class="qcwp-help">' . esc_html( isset( $input['content'] ) ? (string) $input['content'] : (string) $input['answer'] ) . '</p>';
			}
			echo '</td><td><span class="qcwp-pill qcld-change-state' . esc_attr( isset( $tones[ $state ] ) ? $tones[ $state ] : '' ) . '">' . esc_html( isset( $labels[ $state ] ) ? $labels[ $state ] : $state ) . '</span></td>';
			echo '<td>' . esc_html( ( $user ? $user->display_name : __( 'Unknown', 'chatbot' ) ) . ' (' . $change['via'] . ')' ) . '</td>';
			/* translators: %s: how long ago, for example "5 mins". */
			echo '<td>' . esc_html( sprintf( __( '%s ago', 'chatbot' ), human_time_diff( (int) strtotime( $change['created'] . ' UTC' ) ) ) ) . '</td><td><div class="qcwp-row">';
			if ( 'pending' === $state ) {
				echo '<button type="button" class="qcwp-btn is-primary is-small qcld-gap-op" data-op="approve">' . esc_html__( 'Approve', 'chatbot' ) . '</button>';
				echo '<button type="button" class="qcwp-btn is-small is-danger qcld-gap-op" data-op="reject">' . esc_html__( 'Reject', 'chatbot' ) . '</button>';
			} elseif ( 'applied' === $state && '' !== (string) $change['undo_data'] && 'null' !== (string) $change['undo_data'] ) {
				echo '<button type="button" class="qcwp-btn is-small qcld-gap-op" data-op="undo">' . esc_html__( 'Undo', 'chatbot' ) . '</button>';
			}
			echo '<span class="qcld-gap-status qcwp-help' . ( 'failed' === $state || ( 'pending' === $state && '' !== $note ) ? ' is-error' : '' ) . '" role="status">' . esc_html( $note ) . '</span></div></td></tr>';
		}//end foreach
		echo '</tbody></table></div></div>';
	}

	/**
	 * Status labels on the Changes tab.
	 *
	 * @return array<string,string>
	 */
	public static function change_labels() {
		return array(
			'pending'    => __( 'Waiting', 'chatbot' ),
			'applying'   => __( 'Applying', 'chatbot' ),
			'undoing'    => __( 'Undoing', 'chatbot' ),
			'applied'    => __( 'Applied', 'chatbot' ),
			'rejected'   => __( 'Rejected', 'chatbot' ),
			'undone'     => __( 'Undone', 'chatbot' ),
			'failed'     => __( 'Failed', 'chatbot' ),
			'done'       => __( 'Done', 'chatbot' ),
			'superseded' => __( 'Replaced', 'chatbot' ),
		);
	}

	/**
	 * Page script.
	 *
	 * @return void
	 */
	private static function script() {
		$labels = self::change_labels();
		$data   = array(
			'url'           => admin_url( 'admin-ajax.php' ),
			'nonce'         => wp_create_nonce( self::ACTION ),
			'batch'         => self::BATCH,
			'error'         => __( 'Could not save. Reload the page and try again.', 'chatbot' ),
			'expired'       => __( 'This page has been open too long and nothing was saved. Reload the page, then try again.', 'chatbot' ),
			/* translators: %s: number of changes. */
			'confirm'       => __( 'Approve all %s waiting changes that match the filters?', 'chatbot' ),
			/* translators: %s: number of changes. */
			'confirmReject' => __( 'Reject %s selected changes?', 'chatbot' ),
			/* translators: %s: number of waiting changes that match the filters. */
			'allLabel'      => __( 'Approve all waiting (%s)', 'chatbot' ),
			/* translators: %s: number of changes waiting for approval. */
			'tab'           => __( 'Changes (%s waiting)', 'chatbot' ),
			/* translators: %s: id of the newer change. */
			'replacedBy'    => __( 'Replaced by #%s', 'chatbot' ),
			'undo'          => __( 'Undo', 'chatbot' ),
			'counts'        => Changes::pending_groups(),
			'states'        => array(
				'applied'    => $labels['applied'],
				'rejected'   => $labels['rejected'],
				'superseded' => $labels['superseded'],
				'skipped'    => __( 'Skipped', 'chatbot' ),
				'failed'     => $labels['failed'],
			),
			// The visual editor for answers (support ticket 6515), started when "Add answer" opens one.
			'editor'        => array(
				'tinymce'      => array(
					'wpautop'  => false,
					'toolbar1' => Owner_Editor::settings()['tinymce']['toolbar1'],
					'toolbar2' => '',
				),
				'quicktags'    => Owner_Editor::settings()['quicktags'],
				'mediaButtons' => false,
			),
			/* translators: 1: changes handled so far, 2: changes to handle. */
			'progress'      => __( 'Working… %1$s of %2$s', 'chatbot' ),
			/* translators: 1: applied or rejected, 2: skipped or replaced, 3: failed. */
			'summary'       => __( '%1$s done, %2$s skipped, %3$s failed.', 'chatbot' ),
		);
		?>
		<script>
		( function ( $, cfg ) {
			var action = '<?php echo esc_js( self::ACTION ); ?>';
			// A 200 answer that is not a success (old handlers answered "-1" or "0" for an expired nonce).
			function answerText( r ) {
				return r && r.data && r.data.message ? r.data.message : ( '-1' === String( r ) || 0 === r || '0' === String( r ) ? cfg.expired : cfg.error );
			}
			// A failed request: the server's own message (403 for an expired nonce or no permission).
			function failText( xhr ) {
				var r = xhr && xhr.responseJSON;
				if ( r && r.data && r.data.message ) { return r.data.message; }
				if ( xhr && ( 403 === xhr.status || '-1' === String( xhr.responseText ) ) ) { return cfg.expired; }
				return cfg.error;
			}
			function send( $row, op, extra ) {
				var $s = $row.find( '.qcld-gap-status' ).removeClass( 'is-error' ).text( '…' );
				return $.post( cfg.url, $.extend( { action: action, nonce: cfg.nonce, id: $row.data( 'id' ), op: op }, extra || {} ) )
					.done( function ( r ) {
						if ( ! r || ! r.success ) { $s.addClass( 'is-error' ).text( answerText( r ) ); return; }
						if ( r.data.url ) { window.location.href = r.data.url; return; }
						if ( $row.hasClass( 'qcld-change' ) ) { window.location.reload(); return; }
						$row.fadeOut( 200, function () { $row.remove(); } );
					} )
					.fail( function ( xhr ) { $s.addClass( 'is-error' ).text( failText( xhr ) ); } );
			}
			function editorOf( $row ) {
				return 'qcld_gap_answer_' + $row.data( 'id' );
			}
			$( document ).on( 'click', '.qcld-gap-add', function () {
				var $row = $( this ).closest( 'tr' ), id = editorOf( $row );
				$row.find( '.qcld-gap-answer' ).prop( 'hidden', false );
				if ( window.wp && wp.editor && wp.editor.initialize && ! ( window.tinymce && tinymce.get( id ) ) ) {
					wp.editor.initialize( id, cfg.editor );
				}
				var ed = window.tinymce && tinymce.get( id );
				if ( ed ) { ed.focus(); } else { $( '#' + id ).trigger( 'focus' ); }
			} );
			$( document ).on( 'click', '.qcld-gap-save', function () {
				var $row = $( this ).closest( 'tr' ), id = editorOf( $row );
				var answer = window.wp && wp.editor && wp.editor.getContent && document.getElementById( id ) ? wp.editor.getContent( id ) : $row.find( 'textarea' ).val();
				send( $row, 'answer', { answer: answer } );
			} );
			$( document ).on( 'click', '.qcld-gap-op', function () {
				send( $( this ).closest( 'tr' ), $( this ).data( 'op' ) );
			} );
			function filters() {
				var f = { kind: '', via: '' };
				$( '.qcld-change-filter' ).each( function () { f[ $( this ).data( 'filter' ) ] = $( this ).val() || ''; } );
				return f;
			}
			// Waiting changes that match the filters, on every page (counts from the server).
			function matching() {
				var f = filters(), n = 0;
				$.each( cfg.counts || [], function ( i, g ) {
					if ( ( ! f.kind || g.kind === f.kind ) && ( ! f.via || g.via === f.via ) ) { n += parseInt( g.count, 10 ) || 0; }
				} );
				return n;
			}
			function picked() {
				return $( 'tr.qcld-change:visible .qcld-change-pick:checked' ).closest( 'tr' );
			}
			function refreshBulk() {
				var n = picked().length, all = $( 'tr.qcld-change:visible .qcld-change-pick' ).length, m = matching();
				$( '.qcld-change-bulk-op[data-op="approve"], .qcld-change-bulk-op[data-op="reject"]' ).prop( 'disabled', 0 === n );
				$( '.qcld-change-bulk-op[data-op="approve_all"]' ).data( 'count', m ).text( cfg.allLabel.replace( '%s', m ) ).prop( 'disabled', 0 === m );
				$( '.qcld-change-all' ).prop( 'checked', all > 0 && n === all ).prop( 'disabled', 0 === all );
			}
			function markRow( id, res ) {
				var $row = $( 'tr.qcld-change[data-id="' + id + '"]' ), msg = res.message || '';
				if ( ! $row.length ) { return; }
				if ( 'skipped' !== res.status ) {
					$row.attr( 'data-state', res.status );
					$row.find( '.qcld-change-state' ).removeClass( 'is-warn is-good' ).toggleClass( 'is-good', 'applied' === res.status ).text( cfg.states[ res.status ] || res.status );
					$row.find( '.qcld-change-pick, .qcld-gap-op' ).remove();
				}
				if ( 'superseded' === res.status && res.by ) { msg = cfg.replacedBy.replace( '%s', res.by ); }
				var $s = $row.find( '.qcld-gap-status' ).toggleClass( 'is-error', 'failed' === res.status ).text( msg );
				if ( 'applied' === res.status && res.undo ) {
					$( '<button type="button" class="qcwp-btn is-small qcld-gap-op" data-op="undo"></button>' ).text( cfg.undo ).insertBefore( $s );
				}
			}
			$( document ).on( 'change', '.qcld-change-all', function () {
				$( 'tr.qcld-change:visible .qcld-change-pick' ).prop( 'checked', this.checked );
				refreshBulk();
			} );
			$( document ).on( 'change', '.qcld-change-pick', refreshBulk );
			$( document ).on( 'change', '.qcld-change-filter', function () {
				var f = filters();
				$( 'tr.qcld-change' ).each( function () {
					var $r = $( this );
					$r.toggle( ( ! f.kind || $r.data( 'kind' ) === f.kind ) && ( ! f.via || $r.data( 'via' ) === f.via ) );
				} );
				refreshBulk();
			} );
			$( document ).on( 'click', '.qcld-change-bulk-op', function () {
				var op = $( this ).data( 'op' ), f = filters(), ids = [], chunks = [], target, handled = 0, guard = 0;
				var c = { ok: 0, skipped: 0, failed: 0 };
				if ( 'approve_all' === op ) {
					target = parseInt( $( this ).data( 'count' ), 10 ) || 0;
					if ( ! target || ! window.confirm( cfg.confirm.replace( '%s', target ) ) ) { return; }
				} else {
					picked().each( function () { ids.push( parseInt( $( this ).data( 'id' ), 10 ) ); } );
					if ( ! ids.length ) { return; }
					if ( 'reject' === op && ! window.confirm( cfg.confirmReject.replace( '%s', ids.length ) ) ) { return; }
					// Newest first across batches, so the newest change of an item is applied before the older ones.
					ids.sort( function ( a, b ) { return b - a; } );
					while ( ids.length ) { chunks.push( ids.splice( 0, cfg.batch ) ); }
					target = 0;
					$.each( chunks, function ( i, ch ) { target += ch.length; } );
				}
				var $s = $( '.qcld-change-bulk-status' ).removeClass( 'is-error' ).text( cfg.progress.replace( '%1$s', 0 ).replace( '%2$s', target ) );
				$( '.qcld-change-bulk-op, .qcld-change-filter, .qcld-change-all' ).prop( 'disabled', true );
				function finish( error ) {
					$( '.qcld-change-filter' ).prop( 'disabled', false );
					refreshBulk();
					var text = cfg.summary.replace( '%1$s', c.ok ).replace( '%2$s', c.skipped ).replace( '%3$s', c.failed );
					$s.toggleClass( 'is-error', !! error || c.failed > 0 ).text( error ? error + ' ' + text : text );
				}
				function next() {
					var data = { action: action, nonce: cfg.nonce, op: 'bulk', bulk_op: op, kind: f.kind, via: f.via };
					if ( 'approve_all' !== op ) {
						if ( ! chunks.length ) { finish(); return; }
						data.ids = chunks.shift();
					}
					$.post( cfg.url, data )
						.done( function ( r ) {
							if ( ! r || ! r.success ) { finish( answerText( r ) ); return; }
							var n = 0;
							$.each( r.data.results || {}, function ( id, res ) {
								markRow( id, res );
								n++;
								if ( 'failed' === res.status ) { c.failed++; } else if ( 'skipped' === res.status || 'superseded' === res.status ) { c.skipped++; } else { c.ok++; }
							} );
							$.each( r.data.superseded || {}, function ( id, by ) { markRow( id, { status: 'superseded', by: by } ); } );
							cfg.counts = r.data.counts || [];
							$( '.qcwp-tab[data-tab="changes"]' ).text( cfg.tab.replace( '%s', r.data.pending ) );
							handled += n;
							$s.text( cfg.progress.replace( '%1$s', handled ).replace( '%2$s', Math.max( target, handled ) ) );
							if ( 'approve_all' === op ) {
								// Stop when nothing moved, so a change that keeps coming back never loops.
								if ( r.data.remaining > 0 && n > 0 && ++guard < 1000 ) { next(); } else { finish(); }
								return;
							}
							next();
						} )
						.fail( function ( xhr ) { finish( failText( xhr ) ); } );
				}
				next();
			} );
		} )( jQuery, <?php echo wp_json_encode( $data ); ?> );
		</script>
		<?php
	}

	/**
	 * AJAX: answer, article, ignore, reopen.
	 *
	 * @return void
	 */
	public static function ajax() {
		if ( ! check_ajax_referer( self::ACTION, 'nonce', false ) ) {
			// Said plainly: a page left open too long used to answer "-1" and look like nothing happened.
			wp_send_json_error( array( 'message' => __( 'This page has been open too long and nothing was saved. Reload the page, then try again.', 'chatbot' ) ), 403 );
		}
		if ( ! current_user_can( Permission_Sections::cap( 'publish' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'chatbot' ) ), 403 );
		}
		$id     = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$op     = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$result = false;
		$url    = '';
		switch ( $op ) {
			case 'answer':
				$result = Gaps::answer( $id, isset( $_POST['answer'] ) ? wp_unslash( $_POST['answer'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in Gaps::answer().
				break;
			case 'article':
				$result = Gaps::write_article( $id );
				$url    = is_string( $result ) ? $result : '';
				break;
			case 'ignore':
				$result = Gaps::set_status( $id, 'ignored' );
				break;
			case 'reopen':
				$result = Gaps::set_status( $id, 'open' );
				break;
			case 'approve':
				$result = Changes::apply( $id );
				break;
			case 'reject':
				$result = Changes::reject( $id );
				break;
			case 'undo':
				$result = Changes::undo( $id );
				break;
			case 'bulk':
				$ids     = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_map( 'intval', wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cast to int.
				$bulk_op = isset( $_POST['bulk_op'] ) ? sanitize_key( wp_unslash( $_POST['bulk_op'] ) ) : '';
				if ( ! in_array( $bulk_op, array( 'approve', 'reject', 'approve_all' ), true ) ) {
					wp_send_json_error( array( 'message' => __( 'Unknown action.', 'chatbot' ) ) );
				}
				// Approve all touches only waiting changes that match the type and source filters shown.
				$filters = array(
					'kind' => isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '',
					'via'  => isset( $_POST['via'] ) ? sanitize_key( wp_unslash( $_POST['via'] ) ) : '',
				);
				$out     = Changes::bulk( $ids, $bulk_op, $filters, self::BATCH );
				delete_transient( 'qcld_wpbot_chat_gaps_open' );
				wp_send_json_success(
					array(
						'results'    => (object) $out['results'],
						'superseded' => (object) $out['superseded'],
						'remaining'  => $out['remaining'],
						'pending'    => Changes::pending_count(),
						'counts'     => Changes::pending_groups(),
					)
				);
				break;
		}//end switch
		delete_transient( 'qcld_wpbot_chat_gaps_open' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		if ( false === $result ) {
			wp_send_json_error( array( 'message' => __( 'Could not save. Reload the page and try again.', 'chatbot' ) ) );
		}
		wp_send_json_success( array( 'url' => esc_url_raw( $url ) ) );
	}

	/**
	 * Dashboard card: the most asked open questions.
	 *
	 * @return void
	 */
	public static function dashboard() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		wp_add_dashboard_widget( 'qcld_wpbot_chat_gaps', esc_html__( 'Chatbot: questions it could not answer', 'chatbot' ), array( __CLASS__, 'render_card' ) );
	}

	/**
	 * Dashboard card content.
	 *
	 * @return void
	 */
	public static function render_card() {
		$list = Gaps::items( 'open', 1, 5 );
		if ( array() === $list['items'] ) {
			echo '<p>' . esc_html__( 'No knowledge gaps: the chatbot answered every question.', 'chatbot' ) . '</p>';
			return;
		}
		echo '<ul>';
		foreach ( $list['items'] as $gap ) {
			/* translators: 1: question, 2: times asked. */
			echo '<li>' . esc_html( sprintf( __( '%1$s (%2$s×)', 'chatbot' ), $gap['question'], number_format_i18n( (int) $gap['hits'] ) ) ) . '</li>';
		}
		echo '</ul><p><a href="' . esc_url( self::url() ) . '">' . esc_html(
			sprintf(
				/* translators: %s: number of open questions. */
				_n( 'Train the chatbot (%s question)', 'Train the chatbot (%s questions)', $list['total'], 'chatbot' ),
				number_format_i18n( $list['total'] )
			)
		) . '</a></p>';
	}
}
