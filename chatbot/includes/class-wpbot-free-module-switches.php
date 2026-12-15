<?php
/**
 * Features page switches for the suite modules WPBot Free bundles: AI Writer, SEO & AI Search,
 * AI Marketing, Site Insight and Asset Cache (Off-grid mode round 1, owner 7 December 2026),
 * the same way Social and Help Center have one.
 *
 * Off = the module does not load at all: its loader skips the module's files, so it adds no
 * menus, REST routes, cron jobs, front-end output, dashboard cards or notifications, and it is
 * gone from the Master Control top bar and the settings search (both are built from the menu).
 * Its data is kept; switching it on again picks up where it was.
 *
 * Every switch is stored like the other Module Manager switches (option wpbot_master_addons),
 * under a path with no file in addons/, and is on for every site until the owner (or the setup
 * wizard's first step) switches it off.
 *
 * Names and descriptions are registered as plain strings: the registry is read while plugins
 * load, before `init`, and translating there triggers WordPress's
 * "_load_textdomain_just_in_time" notice (support ticket 6541). They are translated where they
 * are shown, once `init` has run (qcld_wpbot_free_module_switch_text()).
 *
 * Loaded from qcld-wpwbot.php before the module loaders. WPBot Pro has the same switches
 * (botmaster includes/class-wpbot-pro-module-switches.php); WPBot Free stops when Pro is active.
 *
 * @package WPBot Free
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_free_module_switches' ) ) {
	/**
	 * The switches: id => path (stored), order, and the plain English name, description and
	 * warning (what stops when the module is switched off).
	 *
	 * @return array<string,array>
	 */
	function qcld_wpbot_free_module_switches() {
		return array(
			'ai-writer'     => array(
				'path'        => 'ai-writer/ai-writer.php',
				'order'       => 80,
				'name'        => 'AI Writer',
				'description' => 'Write posts, pages and product texts with AI.',
				'warning'     => 'Business Context loses its Brand & Business details.',
			),
			'seo-ai-search' => array(
				'path'        => 'seo-ai-search/seo-ai-search.php',
				'order'       => 82,
				'name'        => 'SEO & AI Search',
				'description' => 'SEO checks, schema, llms.txt and sitemaps.',
				'warning'     => 'Schema, llms.txt and the sitemaps stop.',
			),
			'ai-marketing'  => array(
				'path'        => 'ai-marketing/ai-marketing.php',
				'order'       => 84,
				'name'        => 'Email and Outreach',
				'description' => 'Email campaigns, journeys and subscribers.',
				'warning'     => 'Chatbot leads stop going to your campaigns.',
			),
			'site-insight'  => array(
				'path'        => 'insights/insights.php',
				'order'       => 86,
				'name'        => 'Site Insight',
				'description' => 'Session recordings, heatmaps and insights.',
				'warning'     => 'Recordings and heatmaps stop.',
			),
			'asset-cache'   => array(
				'path'        => 'asset-optimizer/asset-optimizer.php',
				'order'       => 88,
				'name'        => 'Asset Cache',
				'description' => 'Combine and cache your site\'s scripts and styles.',
				'warning'     => 'Cached scripts and styles are served from their original files again.',
			),
		);
	}
}

if ( ! function_exists( 'qcld_wpbot_free_module_switch_text' ) ) {
	/**
	 * A switch's name, description or warning in the site's language. Before `init` the plain
	 * English text is returned (no translation is loaded that early).
	 *
	 * @param string $id    Switch id.
	 * @param string $field name, description or warning.
	 * @return string
	 */
	function qcld_wpbot_free_module_switch_text( $id, $field ) {
		$switches = qcld_wpbot_free_module_switches();
		if ( ! isset( $switches[ $id ][ $field ] ) ) {
			return '';
		}
		if ( ! did_action( 'init' ) ) {
			return $switches[ $id ][ $field ];
		}
		// Literal calls, so the strings are found by translation tools.
		$texts = array(
			'ai-writer'     => array(
				'name'        => __( 'AI Writer', 'chatbot' ),
				'description' => __( 'Write posts, pages and product texts with AI.', 'chatbot' ),
				'warning'     => __( 'Business Context loses its Brand & Business details.', 'chatbot' ),
			),
			'seo-ai-search' => array(
				'name'        => __( 'SEO & AI Search', 'chatbot' ),
				'description' => __( 'SEO checks, schema, llms.txt and sitemaps.', 'chatbot' ),
				'warning'     => __( 'Schema, llms.txt and the sitemaps stop.', 'chatbot' ),
			),
			'ai-marketing'  => array(
				'name'        => __( 'Email and Outreach', 'chatbot' ),
				'description' => __( 'Email campaigns, journeys and subscribers.', 'chatbot' ),
				'warning'     => __( 'Chatbot leads stop going to your campaigns.', 'chatbot' ),
			),
			'site-insight'  => array(
				'name'        => __( 'Site Insight', 'chatbot' ),
				'description' => __( 'Session recordings, heatmaps and insights.', 'chatbot' ),
				'warning'     => __( 'Recordings and heatmaps stop.', 'chatbot' ),
			),
			'asset-cache'   => array(
				'name'        => __( 'Asset Cache', 'chatbot' ),
				'description' => __( 'Combine and cache your site\'s scripts and styles.', 'chatbot' ),
				'warning'     => __( 'Cached scripts and styles are served from their original files again.', 'chatbot' ),
			),
		);
		return isset( $texts[ $id ][ $field ] ) ? $texts[ $id ][ $field ] : $switches[ $id ][ $field ];
	}
}

if ( ! function_exists( 'qcld_wpbot_free_module_on' ) ) {
	/**
	 * Whether a module is switched on. Read straight from the stored Module Manager state, because
	 * the modules load before the chatbot module's registry: on unless its path is stored as off.
	 *
	 * @param string $id Switch id.
	 * @return bool
	 */
	function qcld_wpbot_free_module_on( $id ) {
		$switches = qcld_wpbot_free_module_switches();
		$on       = true;
		if ( isset( $switches[ $id ] ) ) {
			$state = get_option( 'wpbot_master_addons' );
			$on    = ! ( is_array( $state ) && isset( $state['inactive'] ) && is_array( $state['inactive'] ) && array_key_exists( $switches[ $id ]['path'], $state['inactive'] ) );
		}

		/**
		 * Whether a bundled module loads (the Module Manager switch).
		 *
		 * @param bool   $on On.
		 * @param string $id Switch id: ai-writer, seo-ai-search, ai-marketing, site-insight, asset-cache.
		 */
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WPBot hook names put a slash after the prefix.
		return (bool) apply_filters( 'qcld_wpbot_free/module_on', $on, $id );
	}
}

if ( ! function_exists( 'qcld_wpbot_free_module_switches_register' ) ) {
	/**
	 * Register the switches with the chatbot module's feature registry (plain strings; see the
	 * file header).
	 *
	 * @param \QuantumCloud\Chatbot\Modules\Registry $registry Registry.
	 * @return void
	 */
	function qcld_wpbot_free_module_switches_register( $registry ) {
		foreach ( qcld_wpbot_free_module_switches() as $id => $switch ) {
			$registry->register(
				array(
					'id'          => $id,
					'name'        => qcld_wpbot_free_module_switch_text( $id, 'name' ),
					'description' => qcld_wpbot_free_module_switch_text( $id, 'description' ),
					'default'     => true,
					'path'        => $switch['path'],
					'order'       => $switch['order'],
				)
			);
		}
	}
	add_action( 'qcld_wpbot_chat/register_modules', 'qcld_wpbot_free_module_switches_register' );
}

if ( ! function_exists( 'qcld_wpbot_free_module_switch_warnings' ) ) {
	/**
	 * What stops when a module is switched off, keyed by switch id, in the site's language. The
	 * Help Center and Social switches are included so the Module Manager can warn for them too.
	 *
	 * @return array<string,string>
	 */
	function qcld_wpbot_free_module_switch_warnings() {
		$warnings = array();
		foreach ( array_keys( qcld_wpbot_free_module_switches() ) as $id ) {
			$warnings[ $id ] = qcld_wpbot_free_module_switch_text( $id, 'warning' );
		}
		$warnings['help-center'] = __( 'The chatbot stops answering from your Help Center articles.', 'chatbot' );

		/**
		 * Warnings shown before a module is switched off (switch id => text).
		 *
		 * @param array $warnings Warnings.
		 */
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WPBot hook names put a slash after the prefix.
		return (array) apply_filters( 'qcld_wpbot_free/module_switch_warnings', $warnings );
	}
}

if ( ! function_exists( 'qcld_wpbot_free_module_switch_paths' ) ) {
	/**
	 * Stored path => switch id, for every switch with a warning (ours, Social, Help Center).
	 *
	 * @return array<string,string>
	 */
	function qcld_wpbot_free_module_switch_paths() {
		$paths = array( 'help-center/help-center.php' => 'help-center' );
		foreach ( qcld_wpbot_free_module_switches() as $id => $switch ) {
			$paths[ $switch['path'] ] = $id;
		}
		if ( function_exists( 'qcld_wpbot_chat_modules' ) && qcld_wpbot_chat_modules() ) {
			$help = qcld_wpbot_chat_modules()->get( 'help-center' );
			if ( $help ) {
				$paths[ $help['path'] ] = 'help-center';
			}
		}
		return $paths;
	}
}

if ( ! function_exists( 'qcld_wpbot_free_module_switch_warn_script' ) ) {
	/**
	 * Module Manager: ask before a module with dependents is switched off. The page posts the
	 * ticked features (features[] = switch id); the script compares with what was on when the page
	 * loaded and lists what stops.
	 *
	 * @return void
	 */
	function qcld_wpbot_free_module_switch_warn_script() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'wpbot' ) ) {
			return;
		}
		$data  = array(
			'warnings' => qcld_wpbot_free_module_switch_warnings(),
			'intro'    => __( 'Switching these off stops other features:', 'chatbot' ),
			'outro'    => __( 'Their data is kept. Switch them off?', 'chatbot' ),
		);
		$names = array( 'help-center' => __( 'Help Center', 'chatbot' ) );
		foreach ( array_keys( qcld_wpbot_free_module_switches() ) as $id ) {
			$names[ $id ] = qcld_wpbot_free_module_switch_text( $id, 'name' );
		}
		$data['names'] = $names;
		$data['paths'] = qcld_wpbot_free_module_switch_paths();
		?>
		<script>
		( function ( data ) {
			// WPBot Pro's Modules screen posts addons[] = stored path; WPBot Free's Features page features[] = id.
			var boxes = document.querySelectorAll( 'input[type="checkbox"][name="features[]"], input[type="checkbox"][name="addons[]"]' );
			var idOf = function ( box ) {
				return 'addons[]' === box.name ? ( data.paths[ box.value ] || box.value ) : box.value;
			};
			if ( ! boxes.length ) {
				return;
			}
			var form = boxes[ 0 ].form;
			var wasOn = {};
			boxes.forEach( function ( box ) {
				wasOn[ idOf( box ) ] = box.checked;
			} );
			form.addEventListener( 'submit', function ( event ) {
				var lines = [];
				boxes.forEach( function ( box ) {
					var id = idOf( box );
					if ( wasOn[ id ] && ! box.checked && data.warnings[ id ] ) {
						lines.push( '• ' + ( data.names[ id ] || id ) + ': ' + data.warnings[ id ] );
					}
				} );
				if ( lines.length && ! window.confirm( data.intro + '\n\n' + lines.join( '\n' ) + '\n\n' + data.outro ) ) {
					event.preventDefault();
				}
			} );
		} )( <?php echo wp_json_encode( $data ); ?> );
		</script>
		<?php
	}
	add_action( 'admin_print_footer_scripts', 'qcld_wpbot_free_module_switch_warn_script' );
}

if ( ! function_exists( 'qcld_wpbot_free_module_switch_notifications' ) ) {
	/**
	 * Notification settings: a module that is switched off has no notifications to list.
	 *
	 * @param array $groups Notification groups (group id => group).
	 * @return array
	 */
	function qcld_wpbot_free_module_switch_notifications( $groups ) {
		$map = array(
			'ai-writer'     => 'writer',
			'seo-ai-search' => 'seo',
			'ai-marketing'  => 'marketing',
			'site-insight'  => 'insights',
		);
		foreach ( $map as $id => $group ) {
			if ( ! qcld_wpbot_free_module_on( $id ) ) {
				unset( $groups[ $group ] );
			}
		}
		return $groups;
	}
	add_filter( 'qcld_wpbot_notification_catalog', 'qcld_wpbot_free_module_switch_notifications' );
}

if ( ! function_exists( 'qcld_wpbot_free_suite_feature_warnings' ) ) {
	/**
	 * What switching an extra feature off stops, for the AI / Settings › Features panel.
	 *
	 * @param array $warnings id => sentence.
	 * @return array
	 */
	function qcld_wpbot_free_suite_feature_warnings( $warnings ) {
		return array_merge( (array) $warnings, array_filter( qcld_wpbot_free_module_switch_warnings() ) );
	}
	add_filter( 'qcld_wpbot_chat/suite_feature_warnings', 'qcld_wpbot_free_suite_feature_warnings' );
}
