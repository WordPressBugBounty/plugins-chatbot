<?php
/**
 * Knowledge base status on the existing knowledge base settings page.
 *
 * Shows what the knowledge base holds, the move from the previous version, and
 * the pieces waiting for vectors with what embedding them would cost, with
 * "Sync now" and "Update vectors" buttons. The host prints it with
 * do_action( 'qcld_wpbot_chat/kb_settings_panel' ) on its knowledge base screen.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Knowledge base panel.
 */
final class Kb_Panel {

	/**
	 * AJAX action and nonce action.
	 */
	const ACTION = 'qcld_wpbot_chat_kb';

	/**
	 * WPBot Core's knowledge base state option (migration and embedding state).
	 */
	const CORE_STATE = 'qcld_wpbot_core_kb_state';

	/**
	 * Transient prefix: items a Sync now job reads (by job id).
	 */
	const SYNC_TOTAL = 'qcld_wpbot_chat_kb_sync_total_';

	/**
	 * Hook in (admin only).
	 *
	 * @return void
	 */
	public static function init() {
		// The settings page shows a one-line status; the list has its own section (owner, 10 November 2026).
		add_action( 'qcld_wpbot_chat/kb_settings_panel', array( __CLASS__, 'render_compact' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
	}

	/**
	 * Status text lines (also returned by the AJAX action).
	 *
	 * @return array
	 */
	public static function status() {
		$kb     = '\QuantumCloud\WPBotCore\Knowledge\Kb';
		$status = $kb::status();
		$lines  = array();
		/* translators: 1: pieces, 2: items. */
		$lines[] = sprintf( __( 'The knowledge base holds %1$d pieces from %2$d items.', 'chatbot' ), $status['counts']['chunks'], $status['counts']['sources'] );
		if ( $status['embedding'] ) {
			/* translators: 1: pieces, 2: model. */
			$lines[] = sprintf( __( '%1$d pieces are ready for search with %2$s.', 'chatbot' ), $status['counts']['ready'], $status['embedding']['provider'] . ' / ' . $status['embedding']['model'] );
		} else {
			$lines[] = __( 'No AI provider with embeddings is set up, so the knowledge base uses keyword search.', 'chatbot' );
		}
		if ( $status['estimate']['chunks'] > 0 && $status['embedding'] ) {
			/* translators: 1: pieces, 2: tokens, 3: cost in US dollars. */
			$lines[] = sprintf( __( '%1$d pieces are waiting for vectors (about %2$s tokens, about $%3$s). They are prepared in the background after you click Update vectors.', 'chatbot' ), $status['estimate']['chunks'], number_format_i18n( $status['estimate']['tokens'] ), number_format_i18n( $status['estimate']['usd'], 2 ) );
		}
		if ( $status['migration']['needed'] ) {
			$lines[] = __( 'Moving the knowledge from the previous version in the background…', 'chatbot' );
		} elseif ( '' !== $status['migration']['migrated'] && self::moved_from_previous( get_option( self::CORE_STATE, array() ) ) ) {
			// Only when something was moved: a new site has nothing from a previous version (QA 9.1).
			$lines[] = __( 'Knowledge from the previous version has been moved; saved vectors were kept where possible.', 'chatbot' );
		}
		return array(
			'lines'   => $lines,
			'waiting' => (int) $status['estimate']['chunks'],
		);
	}

	/**
	 * Whether the move from the previous version actually moved items. Newer WPBot Core versions
	 * keep a count ("migrated_count"); older ones only the last moved row id.
	 *
	 * @param mixed $state WPBot Core's knowledge base state.
	 * @return bool
	 */
	public static function moved_from_previous( $state ) {
		if ( ! is_array( $state ) ) {
			return false;
		}
		foreach ( array( 'migrated_count', 'moved' ) as $key ) {
			if ( array_key_exists( $key, $state ) ) {
				return (int) $state[ $key ] > 0;
			}
		}
		return isset( $state['migrated_to'] ) && (int) $state['migrated_to'] > 0;
	}

	/**
	 * The status in one line: pieces, ready, waiting.
	 *
	 * @return string
	 */
	public static function summary() {
		$kb     = '\QuantumCloud\WPBotCore\Knowledge\Kb';
		$status = $kb::status();
		$ready  = $status['embedding'] ? (int) $status['counts']['ready'] : 0;
		$parts  = array(
			/* translators: %d: pieces of knowledge. */
			sprintf( _n( '%d piece', '%d pieces', (int) $status['counts']['chunks'], 'chatbot' ), (int) $status['counts']['chunks'] ),
			/* translators: %d: pieces ready for search. */
			$status['embedding'] ? sprintf( __( '%d ready for search', 'chatbot' ), $ready ) : __( 'keyword search (no embeddings set up)', 'chatbot' ),
		);
		if ( $status['embedding'] && (int) $status['estimate']['chunks'] > 0 ) {
			/* translators: %d: pieces waiting for vectors. */
			$parts[] = sprintf( __( '%d waiting for vectors', 'chatbot' ), (int) $status['estimate']['chunks'] );
		}
		return implode( ' · ', $parts );
	}

	/**
	 * The settings page's status: one line, Sync now, Update vectors and a link to the list.
	 *
	 * @return void
	 */
	public static function render_compact() {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( '\QuantumCloud\WPBotCore\Knowledge\Kb' ) ) {
			return;
		}
		$list_url = class_exists( Ai_Settings_Page::class ) ? Ai_Settings_Page::url( 'known' ) : '';
		?>
		<div class="qcld-wpbot-chat-kb-panel qcld-wpbot-chat-kb-compact qcwp-card" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;">
			<strong><?php esc_html_e( 'Knowledge base', 'chatbot' ); ?></strong>
			<span class="qcld-wpbot-chat-kb-summary"><?php echo esc_html( self::summary() ); ?></span>
			<span style="flex:1"></span>
			<button type="button" class="button" data-kb-do="sync"><?php esc_html_e( 'Sync now', 'chatbot' ); ?></button>
			<button type="button" class="button button-primary" data-kb-do="embed"><?php esc_html_e( 'Update vectors', 'chatbot' ); ?></button>
			<?php if ( '' !== $list_url ) : ?>
				<a class="button" href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'What the chatbot knows', 'chatbot' ); ?></a>
			<?php endif; ?>
			<span class="qcld-wpbot-chat-kb-result" role="status" aria-live="polite" style="flex-basis:100%;"></span>
		</div>
		<?php
		self::script();
	}

	/**
	 * Print the panel.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( '\QuantumCloud\WPBotCore\Knowledge\Kb' ) ) {
			return;
		}
		$status = self::status();
		?>
		<div class="qcld-wpbot-chat-kb-panel" style="border:1px solid #dcdcde;border-radius:6px;padding:12px 16px;margin:12px 0;background:#fff;">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Knowledge base status', 'chatbot' ); ?></h3>
			<ul class="qcld-wpbot-chat-kb-lines" style="margin:0 0 10px 18px;list-style:disc;">
				<?php foreach ( $status['lines'] as $line ) : ?>
					<li><?php echo esc_html( $line ); ?></li>
				<?php endforeach; ?>
			</ul>
			<button type="button" class="button" data-kb-do="sync"><?php esc_html_e( 'Sync now', 'chatbot' ); ?></button>
			<button type="button" class="button button-primary" data-kb-do="embed"><?php esc_html_e( 'Update vectors', 'chatbot' ); ?></button>
			<button type="button" class="button button-link-delete" data-kb-do="empty" data-kb-confirm="<?php esc_attr_e( 'Remove everything from the knowledge base? The chatbot forgets all synced pages, posts, products, uploads and answers until you sync again. This cannot be undone.', 'chatbot' ); ?>" style="margin-left:8px;"><?php esc_html_e( 'Empty the knowledge base', 'chatbot' ); ?></button>
			<span class="qcld-wpbot-chat-kb-result" role="status" aria-live="polite" style="margin-left:8px;"></span>
			<?php self::render_items(); ?>
		</div>
		<?php
		self::script();
	}

	/**
	 * The panel's script (once per page). Sync now polls the sync job's progress every few
	 * seconds ("12 of 80 items read…", then "Finished at 15:42") and refreshes the summary.
	 *
	 * @return void
	 */
	private static function script() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		$config  = array(
			'url'      => admin_url( 'admin-ajax.php' ),
			'action'   => self::ACTION,
			'nonce'    => wp_create_nonce( self::ACTION ),
			'failed'   => __( 'That did not work. Reload the page and try again.', 'chatbot' ),
			'interval' => 3000,
			// Stop asking after ten minutes; the job goes on in the background.
			'timeout'  => 600000,
			'later'    => __( 'The sync goes on in the background. Reload the page later to see the result.', 'chatbot' ),
		);
		$script  = <<<'QCLD_JS'
(function(){
	var c = window.qcldWpbotChatKb;
	function send(fields){
		var d = new FormData();
		d.append("action", c.action);
		d.append("_ajax_nonce", c.nonce);
		Object.keys(fields).forEach(function(k){ d.append(k, fields[k]); });
		return fetch(c.url, {method: "POST", credentials: "same-origin", body: d}).then(function(r){ return r.json(); });
	}
	function show(p, r){
		var out = p.querySelector(".qcld-wpbot-chat-kb-result");
		out.textContent = r && r.data && r.data.message ? r.data.message : c.failed;
		if (!r || !r.success) { return; }
		var ul = p.querySelector(".qcld-wpbot-chat-kb-lines");
		if (ul && r.data.lines) {
			ul.textContent = "";
			r.data.lines.forEach(function(t){ var li = document.createElement("li"); li.textContent = t; ul.appendChild(li); });
		}
		var sm = p.querySelector(".qcld-wpbot-chat-kb-summary");
		if (sm && r.data.summary) { sm.textContent = r.data.summary; }
	}
	function poll(p, b, job, started){
		if (Date.now() - started > c.timeout) {
			p.querySelector(".qcld-wpbot-chat-kb-result").textContent = c.later;
			b.disabled = false;
			return;
		}
		setTimeout(function(){
			send({"do": "progress", job: job}).then(function(r){
				show(p, r);
				if (r && r.success && !r.data.finished) { poll(p, b, job, started); } else { b.disabled = false; }
			}).catch(function(){ poll(p, b, job, started); });
		}, c.interval);
	}
	document.addEventListener("click", function(e){
		var b = e.target.closest(".qcld-wpbot-chat-kb-panel [data-kb-do]");
		if (!b) { return; }
		if (b.dataset.kbConfirm && !window.confirm(b.dataset.kbConfirm)) { return; }
		var p = b.closest(".qcld-wpbot-chat-kb-panel"), what = b.dataset.kbDo, polling = false;
		b.disabled = true;
		send(b.dataset.kbId ? {"do": what, id: b.dataset.kbId, type: b.dataset.kbType || ""} : {"do": what}).then(function(r){
			show(p, r);
			if (r && r.success && r.data.job && "sync" === what) {
				polling = true;
				poll(p, b, r.data.job, Date.now());
			}
			if (r && r.success && r.data.reload) {
				setTimeout(function(){ window.location.reload(); }, 1500);
			}
		}).catch(function(){
			p.querySelector(".qcld-wpbot-chat-kb-result").textContent = c.failed;
		}).finally(function(){ if (!polling) { b.disabled = false; } });
	});
})();
QCLD_JS;
		wp_print_inline_script_tag( 'window.qcldWpbotChatKb=' . wp_json_encode( $config ) . ';' . $script );
	}

	/**
	 * Source filter choices: source type (or prefix ending in ":") => label.
	 *
	 * @return array<string,string>
	 */
	public static function type_filters() {
		$types      = array( '' => __( 'All sources', 'chatbot' ) );
		$post_types = array( 'page', 'post', 'product' );
		if ( class_exists( '\\QuantumCloud\\Chatbot\\Knowledge\\Kb_Bridge' ) ) {
			// The post types ticked under "Choose Data Sources to Embed" (Divi's project…): each one a filter.
			$post_types = array_values( array_unique( array_merge( $post_types, \QuantumCloud\Chatbot\Knowledge\Kb_Bridge::chosen_post_types() ) ) );
		}
		foreach ( $post_types as $post_type ) {
			$object = function_exists( 'get_post_type_object' ) ? get_post_type_object( $post_type ) : null;
			if ( $object ) {
				$types[ 'post:' . $post_type ] = (string) $object->labels->name;
			}
		}
		$types['str']     = __( 'Simple Text Responses', 'chatbot' );
		$types['legacy:'] = __( 'Uploaded files', 'chatbot' );
		/**
		 * Source filter choices of "What the chatbot knows".
		 *
		 * @param array<string,string> $types Source type (or prefix ending in ":") => label.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/kb_type_filters', $types );
	}

	/**
	 * Label of a source type.
	 *
	 * @param string $type Source type (post:page, str, legacy:pdf...).
	 * @return string
	 */
	public static function source_label( $type ) {
		if ( 0 === strpos( $type, 'post:' ) ) {
			$object = get_post_type_object( substr( $type, 5 ) );
			return $object ? (string) $object->labels->singular_name : substr( $type, 5 );
		}
		if ( 'str' === $type ) {
			return __( 'Simple Text Response', 'chatbot' );
		}
		if ( 0 === strpos( $type, 'legacy:' ) ) {
			/* translators: %s: file or source type, such as pdf or csv. */
			return sprintf( __( 'Uploaded (%s)', 'chatbot' ), substr( $type, 7 ) );
		}
		return $type;
	}

	/**
	 * Status of one item in plain words.
	 *
	 * @param array $item Item from qcld_wpbot_core_kb_items().
	 * @return string
	 */
	public static function status_label( array $item ) {
		if ( '' !== (string) $item['error'] || 'error' === $item['status'] ) {
			/* translators: %s: the error. */
			return '' !== (string) $item['error'] ? sprintf( __( 'Error: %s', 'chatbot' ), $item['error'] ) : __( 'Error', 'chatbot' );
		}
		if ( (int) $item['chunks'] > 0 && (int) $item['ready'] >= (int) $item['chunks'] ) {
			return __( 'Ready', 'chatbot' );
		}
		return __( 'Waiting for search vectors (keyword search until then)', 'chatbot' );
	}

	/**
	 * What the knowledge base holds: a searchable, paginated list (synced posts and pages,
	 * uploads, Simple Text Responses). Read only.
	 *
	 * @return void
	 */
	public static function render_items() {
		if ( ! function_exists( 'qcld_wpbot_core_kb_items' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$search = isset( $_GET['kb_s'] ) ? sanitize_text_field( wp_unslash( $_GET['kb_s'] ) ) : '';
		$paged  = isset( $_GET['kb_paged'] ) ? max( 1, absint( $_GET['kb_paged'] ) ) : 1;
		// Keep the case: the AI Settings slug is wpbot_openAi (sanitize_key() would lowercase it).
		$screen  = isset( $_GET['page'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		$type    = isset( $_GET['kb_type'] ) ? sanitize_text_field( wp_unslash( $_GET['kb_type'] ) ) : '';
		$state   = isset( $_GET['kb_status'] ) ? sanitize_key( wp_unslash( $_GET['kb_status'] ) ) : '';
		// phpcs:enable
		$types  = self::type_filters();
		$type   = isset( $types[ $type ] ) ? $type : '';
		$states = array(
			''        => __( 'Any status', 'chatbot' ),
			'ready'   => __( 'Ready', 'chatbot' ),
			'waiting' => __( 'Waiting for vectors', 'chatbot' ),
		);
		$state  = isset( $states[ $state ] ) ? $state : '';
		$list   = qcld_wpbot_core_kb_items(
			array(
				'search'   => $search,
				'type'     => $type,
				'status'   => $state,
				'page'     => $paged,
				'per_page' => 20,
			)
		);
		$pages  = max( 1, (int) ceil( $list['total'] / max( 1, $list['per_page'] ) ) );
		$base   = add_query_arg(
			array_filter(
				array(
					'page'      => $screen,
					'section'   => $section,
					'kb_s'      => $search,
					'kb_type'   => $type,
					'kb_status' => $state,
				),
				'strlen'
			),
			admin_url( 'admin.php' )
		);
		?>
		<div class="qcld-wpbot-chat-kb-items qcld-wpbot-chat-kb-panel" style="margin-top:14px;">
			<p class="qcld-wpbot-chat-kb-result" role="status" aria-live="polite"></p>
			<?php self::render_skipped(); ?>
			<h4 style="margin:0 0 6px;"><?php esc_html_e( 'Items in the knowledge base', 'chatbot' ); ?></h4>
			<p class="description" style="margin:0 0 8px;"><?php esc_html_e( 'Pages and posts appear here when they are published or updated with Auto Sync on, or after Sync now. Answers come from this list.', 'chatbot' ); ?></p>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="qcld-wpbot-chat-kb-filters" style="margin:0 0 8px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
				<input type="hidden" name="page" value="<?php echo esc_attr( $screen ); ?>" />
				<?php if ( '' !== $section ) : ?>
					<input type="hidden" name="section" value="<?php echo esc_attr( $section ); ?>" />
				<?php endif; ?>
				<label class="screen-reader-text" for="qcld-wpbot-chat-kb-search"><?php esc_html_e( 'Search the knowledge base', 'chatbot' ); ?></label>
				<input type="search" id="qcld-wpbot-chat-kb-search" name="kb_s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by title', 'chatbot' ); ?>" />
				<label class="screen-reader-text" for="qcld-wpbot-chat-kb-type"><?php esc_html_e( 'Source', 'chatbot' ); ?></label>
				<select id="qcld-wpbot-chat-kb-type" name="kb_type">
					<?php foreach ( $types as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="screen-reader-text" for="qcld-wpbot-chat-kb-status"><?php esc_html_e( 'Status', 'chatbot' ); ?></label>
				<select id="qcld-wpbot-chat-kb-status" name="kb_status">
					<?php foreach ( $states as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $state, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'chatbot' ); ?></button>
			</form>
			<table class="widefat striped qcld-wpbot-chat-kb-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Title', 'chatbot' ); ?></th>
						<th><?php esc_html_e( 'Source', 'chatbot' ); ?></th>
						<th><?php esc_html_e( 'Ready for search', 'chatbot' ); ?></th>
						<th><?php esc_html_e( 'Status', 'chatbot' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'chatbot' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( array() === $list['items'] ) : ?>
						<tr><td colspan="5"><?php echo '' !== $search || '' !== $type || '' !== $state ? esc_html__( 'Nothing matches your search.', 'chatbot' ) : esc_html__( 'The knowledge base is empty. Turn on pages or posts above, then click Sync now.', 'chatbot' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $list['items'] as $item ) : ?>
						<tr>
							<td>
								<?php if ( '' !== $item['url'] ) : ?>
									<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( '' !== $item['title'] ? $item['title'] : $item['url'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( '' !== $item['title'] ? $item['title'] : $item['source_id'] ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( self::source_label( $item['source_type'] ) ); ?></td>
							<td>
								<?php
								/* translators: 1: pieces ready, 2: all pieces. */
								echo esc_html( sprintf( __( '%1$d of %2$d pieces', 'chatbot' ), $item['ready'], $item['chunks'] ) );
								?>
							</td>
							<td>
								<?php echo esc_html( self::status_label( $item ) ); ?>
								<?php
								// Leave a page or post out of the knowledge base, like the editor's checkbox (owner, 30 November 2026).
								$post_id = ctype_digit( (string) $item['source_id'] ) ? (int) $item['source_id'] : 0;
								// Only this site's own posts (reviewer, round 2: hub items and other sources have ids too).
								if ( $post_id && function_exists( 'qcld_wpbot_core_kb_exclude_post' ) && self::is_local_post( (string) $item['source_type'], $post_id ) && current_user_can( 'edit_post', $post_id ) ) :
									?>
									<button type="button" class="button-link qcld-wpbot-chat-kb-leave" data-kb-do="leave_out" data-kb-id="<?php echo esc_attr( (string) $post_id ); ?>" data-kb-type="<?php echo esc_attr( (string) $item['source_type'] ); ?>"><?php esc_html_e( 'Leave out', 'chatbot' ); ?></button>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( '' !== $item['updated_at'] ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['updated_at'] ) : '' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
				<p class="qcld-wpbot-chat-kb-pages" style="margin:8px 0 0;">
					<?php
					/* translators: 1: page, 2: pages, 3: items. */
					echo esc_html( sprintf( __( 'Page %1$d of %2$d (%3$d items)', 'chatbot' ), $list['page'], $pages, $list['total'] ) ) . ' ';
					if ( $list['page'] > 1 ) {
						echo '<a class="button" href="' . esc_url(
							add_query_arg( 'kb_paged', $list['page'] - 1, $base )
						) . '">' . esc_html__( 'Previous', 'chatbot' ) . '</a> ';
					}
					if ( $list['page'] < $pages ) {
						echo '<a class="button" href="' . esc_url(
							add_query_arg( 'kb_paged', $list['page'] + 1, $base )
						) . '">' . esc_html__( 'Next', 'chatbot' ) . '</a>';
					}
					?>
				</p>
			<?php endif; ?>
			<?php self::render_left_out(); ?>
		</div>
		<?php
	}

	/**
	 * Pages and posts left out of the knowledge base, with a link to each editor where the box can be
	 * unticked (reviewer, round 2: an owner had no way to find them again).
	 *
	 * @return void
	 */
	public static function render_left_out() {
		if ( ! function_exists( 'qcld_wpbot_core_kb_excluded_posts' ) ) {
			return;
		}
		$posts = (array) qcld_wpbot_core_kb_excluded_posts( array( 'per_page' => 50 ) );
		if ( ! $posts ) {
			return;
		}
		?>
		<details class="qcld-wpbot-chat-kb-left-out" style="margin-top:16px;">
			<summary>
				<?php
				/* translators: %d: number of pages and posts left out. */
				echo esc_html( sprintf( _n( 'Left out of the chatbot\'s knowledge base (%d)', 'Left out of the chatbot\'s knowledge base (%d)', count( $posts ), 'chatbot' ), count( $posts ) ) );
				?>
			</summary>
			<p class="description"><?php esc_html_e( 'The chatbot does not answer from these. Untick "Leave out of the chatbot\'s knowledge base" in the editor to bring one back.', 'chatbot' ); ?></p>
			<ul>
				<?php foreach ( $posts as $post ) : ?>
					<li>
						<?php if ( ! empty( $post['edit_link'] ) ) : ?>
							<a href="<?php echo esc_url( (string) $post['edit_link'] ); ?>"><?php echo esc_html( '' !== (string) $post['title'] ? (string) $post['title'] : '#' . (int) $post['id'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( (string) $post['title'] ); ?>
						<?php endif; ?>
						<span class="description">(<?php echo esc_html( (string) $post['post_type'] ); ?>)</span>
					</li>
				<?php endforeach; ?>
			</ul>
		</details>
		<?php
	}

	/**
	 * Run an action (AJAX): sync, progress (of a sync job), embed, empty or status.
	 *
	 * @return void
	 */
	public static function ajax() {
		check_ajax_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'status';
		$extra = array();
		if ( 'sync' === $do ) {
			$job = \QuantumCloud\WPBotCore\Knowledge\Kb_Sources::sync();
			if ( is_wp_error( $job ) ) {
				$message = $job->get_error_message();
			} else {
				$total = self::sync_total();
				set_transient( self::SYNC_TOTAL . (int) $job, $total, DAY_IN_SECONDS );
				$extra['job'] = (int) $job;
				$message      = self::sync_message(
					array(
						'status' => 'queued',
						'done'   => 0,
						'total'  => 1,
					),
					$total
				)['message'];
			}
		} elseif ( 'progress' === $do ) {
			$job      = isset( $_POST['job'] ) ? absint( wp_unslash( $_POST['job'] ) ) : 0;
			$progress = $job && class_exists( '\QuantumCloud\WPBotCore\Jobs\Job_Runner' ) ? \QuantumCloud\WPBotCore\Jobs\Job_Runner::progress( $job ) : null;
			if ( ! is_array( $progress ) || 'kb_sync' !== (string) $progress['type'] ) {
				wp_send_json_error( array( 'message' => __( 'That sync was not found.', 'chatbot' ) ), 404 );
			}
			$state             = self::sync_message( $progress, (int) get_transient( self::SYNC_TOTAL . $job ) );
			$message           = $state['message'];
			$extra['finished'] = $state['finished'];
		} elseif ( 'empty' === $do ) {
			$removed = self::empty_store();
			if ( is_wp_error( $removed ) ) {
				wp_send_json_error( array( 'message' => $removed->get_error_message() ), 500 );
			}
			/* translators: %d: items removed from the knowledge base. */
			$message         = sprintf( _n( 'The knowledge base is empty: %d item was removed.', 'The knowledge base is empty: %d items were removed.', $removed, 'chatbot' ), $removed );
			$extra['reload'] = true;
		} elseif ( 'leave_out' === $do ) {
			$post_id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
			$type    = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';
			if ( ! $post_id || ! function_exists( 'qcld_wpbot_core_kb_exclude_post' ) || ! self::is_local_post( $type, $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				wp_send_json_error( array( 'message' => __( 'You cannot change that page.', 'chatbot' ) ), 403 );
			}
			qcld_wpbot_core_kb_exclude_post( $post_id, true );
			$message         = __( 'Left out: the chatbot no longer answers from this page. Untick "Leave out of the chatbot\'s knowledge base" in its editor to bring it back.', 'chatbot' );
			$extra['reload'] = true;
		} elseif ( 'embed' === $do ) {
			$job     = \QuantumCloud\WPBotCore\Knowledge\Kb_Embedder::schedule();
			$message = $job ? __( 'Vectors are being prepared in the background.', 'chatbot' ) : __( 'Nothing is waiting, or no AI provider with embeddings is set up.', 'chatbot' );
		} else {
			$message = '';
		}//end if
		$status            = self::status();
		$status['summary'] = self::summary();
		$status['message'] = $message;
		wp_send_json_success( array_merge( $status, $extra ) );
	}

	/**
	 * Items Sync now reads: the sum of every source's count.
	 *
	 * @return int
	 */
	public static function sync_total() {
		$total = 0;
		foreach ( \QuantumCloud\WPBotCore\Knowledge\Kb_Sources::all() as $source ) {
			$total += isset( $source['count'] ) && is_callable( $source['count'] ) ? max( 0, (int) call_user_func( $source['count'] ) ) : 0;
		}
		return $total;
	}

	/**
	 * Progress of a sync job in plain words.
	 *
	 * @param array $progress WPBot Core job progress { status, done, total, last_completed_at }.
	 * @param int   $items    Items the sync reads (0 = unknown: steps are counted instead).
	 * @return array{message: string, finished: bool}
	 */
	public static function sync_message( array $progress, $items ) {
		$status = isset( $progress['status'] ) ? (string) $progress['status'] : '';
		$done   = isset( $progress['done'] ) ? (int) $progress['done'] : 0;
		$steps  = max( 1, isset( $progress['total'] ) ? (int) $progress['total'] : 1 );
		$items  = (int) $items;
		if ( 'done' === $status ) {
			$time = ! empty( $progress['last_completed_at'] ) ? strtotime( (string) $progress['last_completed_at'] . ' UTC' ) : time();
			/* translators: %s: time, such as 15:42. */
			$message = sprintf( __( 'Finished at %s.', 'chatbot' ), self::time( $time ? $time : time() ) );
			$skipped = count( self::skipped() );
			if ( $skipped > 0 ) {
				/* translators: %d: number of pages or posts the sync could not read. */
				$message .= ' ' . sprintf( _n( '%d item could not be read: see the list below.', '%d items could not be read: see the list below.', $skipped, 'chatbot' ), $skipped );
			}
			return array(
				'message'  => $message,
				'finished' => true,
			);
		}
		if ( in_array( $status, array( 'failed', 'cancelled' ), true ) ) {
			$error = isset( $progress['error'] ) ? trim( (string) $progress['error'] ) : '';
			return array(
				/* translators: %s: the error. */
				'message'  => '' !== $error ? sprintf( __( 'The sync stopped: %s', 'chatbot' ), $error ) : __( 'The sync stopped.', 'chatbot' ),
				'finished' => true,
			);
		}
		if ( 'paused' === $status ) {
			return array(
				'message'  => __( 'The sync is paused.', 'chatbot' ),
				'finished' => true,
			);
		}
		if ( $items > 0 ) {
			// Each step reads up to one batch; the last one may read fewer.
			$read = $done >= $steps ? $items : min( $items, (int) round( $items * $done / $steps ) );
			/* translators: 1: items read so far, 2: all items. */
			$message = sprintf( __( '%1$d of %2$d items read…', 'chatbot' ), $read, $items );
		} else {
			/* translators: 1: steps done, 2: all steps. */
			$message = sprintf( __( '%1$d of %2$d steps done…', 'chatbot' ), min( $done, $steps ), $steps );
		}
		return array(
			'message'  => $message,
			'finished' => false,
		);
	}

	/**
	 * Items the syncs could not read (WPBot Core 0.16+): one row each with source, title and reason.
	 *
	 * @return array[] { source, id, title, reason }
	 */
	public static function skipped() {
		if ( ! class_exists( '\\QuantumCloud\\WPBotCore\\Knowledge\\Kb_Sources' ) || ! method_exists( '\\QuantumCloud\\WPBotCore\\Knowledge\\Kb_Sources', 'skipped' ) ) {
			return array();
		}
		$rows = array();
		foreach ( (array) \QuantumCloud\WPBotCore\Knowledge\Kb_Sources::skipped() as $source => $items ) {
			foreach ( (array) $items as $id => $info ) {
				$rows[] = array(
					'source' => (string) $source,
					'id'     => (string) $id,
					'title'  => isset( $info['title'] ) ? (string) $info['title'] : '',
					'reason' => isset( $info['reason'] ) ? (string) $info['reason'] : '',
				);
			}
		}
		return $rows;
	}

	/**
	 * Why an item could not be read, for the owner.
	 *
	 * @param string $reason Reason code from WPBot Core.
	 * @return string
	 */
	public static function skipped_reason( $reason ) {
		$reason = (string) $reason;
		if ( in_array( $reason, array( 'not_fetched', 'busy' ), true ) ) {
			return __( 'Not read yet: the next sync reads it.', 'chatbot' );
		}
		if ( 0 === strpos( $reason, 'http_' ) || 'fetch_error' === $reason ) {
			$code = 0 === strpos( $reason, 'http_' ) ? ' (HTTP ' . (int) substr( $reason, 5 ) . ')' : '';
			/* translators: %s: an HTTP status in brackets, such as " (HTTP 403)", or nothing. */
			return sprintf( __( 'It is built with a page builder, and the site could not load its published page%s. Check that the site can open its own pages (a firewall or a "coming soon" mode can block it), then sync again.', 'chatbot' ), $code );
		}
		return __( 'No readable text: add some text to it, or leave it out.', 'chatbot' );
	}

	/**
	 * The list of items the syncs could not read, above "Items in the knowledge base".
	 *
	 * @return void
	 */
	public static function render_skipped() {
		$rows = self::skipped();
		if ( array() === $rows ) {
			return;
		}
		$count = count( $rows );
		?>
		<div class="wpb-strip notice notice-warning qcld-wpbot-chat-kb-skipped">
			<p><strong>
			<?php
			/* translators: %d: number of pages or posts. */
			echo esc_html( sprintf( _n( '%d item could not be read', '%d items could not be read', $count, 'chatbot' ), $count ) );
			?>
			</strong></p>
			<ul style="margin:0 0 6px 18px;list-style:disc;">
				<?php foreach ( array_slice( $rows, 0, 20 ) as $row ) : ?>
					<li><?php echo esc_html( ( '' !== $row['title'] ? $row['title'] : '#' . $row['id'] ) . ' (' . self::source_label( $row['source'] ) . '): ' . self::skipped_reason( $row['reason'] ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * A time of day in the site's time format.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	private static function time( $timestamp ) {
		$format = (string) get_option( 'time_format', 'H:i' );
		return function_exists( 'wp_date' ) ? (string) wp_date( '' !== $format ? $format : 'H:i', $timestamp ) : gmdate( 'H:i', $timestamp );
	}

	/**
	 * Remove everything from WPBot Core's knowledge base.
	 *
	 * @return int|\WP_Error Items removed.
	 */
	public static function empty_store() {
		if ( function_exists( 'qcld_wpbot_core_kb_remove_all' ) ) {
			return (int) qcld_wpbot_core_kb_remove_all();
		}
		$store  = '\QuantumCloud\WPBotCore\Knowledge\Kb_Store';
		$schema = '\QuantumCloud\WPBotCore\Storage\Kb_Schema';
		if ( ! class_exists( $store ) || ! class_exists( $schema ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_kb_missing', __( 'The knowledge base is not available.', 'chatbot' ) );
		}
		global $wpdb;
		$types   = (array) $wpdb->get_col( 'SELECT DISTINCT source_type FROM ' . $schema::table( $schema::SOURCES ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- WPBot Core's table; name from code.
		$removed = 0;
		foreach ( $types as $type ) {
			$removed += (int) $store::remove_type( (string) $type );
		}
		// Newer WPBot Core fires qcld_wpbot_core/kb_emptied, which clears it; here it is done directly.
		\QuantumCloud\Chatbot\Knowledge\Kb_Bridge::emptied();
		return $removed;
	}

	/**
	 * Whether a knowledge base item is this site's own post: source type "post:<its post type>" and
	 * the post exists.
	 *
	 * @param string $source_type Source type.
	 * @param int    $post_id     Source id.
	 * @return bool
	 */
	public static function is_local_post( $source_type, $post_id ) {
		$post = $post_id ? get_post( (int) $post_id ) : null;
		return $post && 'post:' . $post->post_type === (string) $source_type;
	}
}
