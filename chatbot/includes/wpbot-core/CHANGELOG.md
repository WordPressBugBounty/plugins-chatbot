# Changelog

## Unreleased (Knowledge base: pages built with page builders and shortcodes)
Customer report, 4 December 2026 (via the Customer support session): on a Divi 5 site, "Embed All Selected Sources" indexed 0 pages, because `Kb_Sources::post_item()` read the saved content with its shortcodes removed and never rendered the page. Divi 4, WPBakery and Avada keep their text inside their shortcodes (removed with their content, or left in as `[vc_row]` codes when not registered), Divi 5 keeps it in block attributes, Bricks, Oxygen and Breakdance keep it in post meta, and pages that are only a shortcode (a sitemap) were empty too. Additive: one new class, two filters, one post meta key.
- New `Knowledge\Kb_Render`. `post_item()` renders a post when its saved text is empty or near-empty (under 80 characters), still holds unrendered `[shortcode]` codes, or is mostly shortcode or block markup (`Kb_Render::needs_render()`). Elementor's HTML copy and normal block content keep the existing path, with no extra cost.
- Rendering: first in PHP (`do_blocks()`, then `do_shortcode()`, codes left over removed while their text stays). When that still gives under 80 characters, the published page is fetched from the site itself (`wp_safe_remote_get()`, 8 s, 2 redirects) and its main content kept: `<main>`, `#main-content`, `<article>`, `.entry-content`, `#content`, else `<body>`, without header, footer, nav, aside, scripts, styles and the chatbot's own markup.
- The fetch only runs for published posts without a password that visitors can see (`is_post_publicly_viewable()`), and only during a sync: admin, cron, WP-CLI or an editor's REST request, never while a visitor's page is served (filter `qcld_wpbot_core/kb_render_fetch`).
- Cached in post meta `_qcld_wpbot_kb_rendered` (`array( key, html )`; the key changes when the post's content, modified time or last editor changes), removed on uninstall with data deletion.
- New filter `qcld_wpbot_core/kb_render_post` (null|false|string $html, WP_Post $post, string $text): `false` keeps the saved text, a string of HTML replaces the rendering.
- Headings in the rendered HTML keep the heading-aware chunks. Exclusions (`Kb_Exclude`) and access labels are unchanged: only posts the knowledge base includes are rendered.
- Tests: `KnowledgeRenderTest` (plain content unchanged, Elementor-style HTML copy not fetched, shortcode-only page, WPBakery codes registered and not, Divi 5 style blocks, a Bricks-style page through the published page with header, footer, nav and chatbot markup dropped and the result cached, protected and private posts never fetched, the fetch filter, the render filter).

## Unreleased (Automator removed)
Owner, 2 December 2026: "remove automator completely from WPBot free and pro" (owner's go to remove the public pieces outright, no deprecation round).
- **Removed:** the `automator` spending group (`Spend\Features::all()`, `group_of_module()`) and the `automator` path group in `Spend\Net::group_of_file()`. Calls from a file under an `automator` folder now count as other AI calls.
- Spending report: a group that no longer exists (old Automator rows) is labelled "Other AI calls" instead of its raw id (`Spend\Report`).
- Tests: `SpendNetTest` uses the Voice add-on's path.

## Unreleased (Knowledge base: per-post "Leave out" option)
Owner, 30 November 2026: a published page could only be kept out of the chatbot's knowledge base by unpublishing it (15 pages on wpbot.pro were set to Draft) or with the developer filter `qcld_wpbot_core/kb_post_text`. Additive: one new class, three functions, two filters, one post meta key.
- New `Knowledge\Kb_Exclude`: a "Leave out of the chatbot's knowledge base" box in the editor sidebar of every post type the knowledge base reads (`qcld_wpbot_core/kb_post_types`), in the block and classic editor (nonce and `edit_post` checked). List tables get the bulk actions "Leave out of the chatbot's knowledge base" / "Include in the chatbot's knowledge base" and a "Left out of the chatbot's knowledge base" post state.
- Stored as post meta `_qcld_wpbot_kb_exclude` = `'1'` (registered with `show_in_rest`, boolean, `edit_post` auth). New filter `qcld_wpbot_core/kb_post_excluded` (bool $excluded, WP_Post $post).
- Sync: `Kb_Sources` skips posts left out on save, at the end of the request and in "Sync now" (their stored item is removed); ticking the box removes the item at once, also while automatic sync is off; unticking syncs the post again at the end of the request (automatic sync on) or at the next "Sync now". New `Kb_Sources::included( $post )`; `indexable()` is unchanged.
- New functions `qcld_wpbot_core_kb_exclude_post( $post_id, $exclude = true )` and `qcld_wpbot_core_kb_post_excluded( $post )`, for the "What the chatbot knows" list's "Leave out" action in the chatbot module.
- Tests: `KnowledgeExcludeTest`.
- Review fixes (R23, R25): posts left out no longer come back through the move of the previous version's `rag_documents` (the host's catch-up after every old knowledge screen, and after "Empty the knowledge base"): new `Kb_Migration::skip( $item )` skips posts left out, unpublished, password protected or deleted. Search drops posts left out even while an old item is still stored (new `Kb_Search::drop_left_out()`; also `Kb_Store::find_by_url()`). Saving or bulk "Leave out" with the box already ticked removes the item (no meta hook runs then; new `Kb_Exclude::after_save()` on `save_post` 30). Unticking syncs the post at the end of the request also while automatic sync is off (new `Kb_Sources::include_later()`). "Sync now" removes left-out posts and announces it with `qcld_wpbot_core/kb_item_removed` like other removals; its step result adds `removed`, and it reads the posts and their meta in two queries. REST saves that carry the flag are followed by the save_post sync (`rest_pre_insert_{type}`), so they are not stored first and removed after. The editor box and the post state read one helper (`Kb_Exclude::state()`; the box tells when a site rule leaves the post out). Wording: box "Chatbot knowledge base", "It stays published", one phrasing "Leave out of the chatbot's knowledge base". New filter `qcld_wpbot_core/kb_exclude_capability` (default `edit_post`), new function `qcld_wpbot_core_kb_excluded_posts( $args )` for a "Left out" list. Uninstall with data deletion deletes the `_qcld_wpbot_kb_exclude` post meta.
- Known limit: in the block editor the classic meta box is saved in a second request after the post, so ticking the box there still stores the post briefly before removing it.

## Unreleased (Inbox channel filters)
Owner (29 November 2026): the Inbox shows messages by channel, with a Connect prompt for channels that are not connected. Additive; adopter: the channels track (WPBot › Inbox).
- `Inbox::query()` takes `channel`.
- New `Inbox::channel_counts( $tab, $statuses = null, $user_id = null )`: channel => count on one tab, one grouped query with the same visibility as the list.

## Unreleased (Instagram Login: scopes per module)
Reported by the WPBOT.PRO website session: Social's Instagram sign-in also asked for Channels' `instagram_business_manage_messages` and `_manage_comments`. That gave "Invalid Scopes" when the Meta app lacked them, and contradicted Social's screen ("asks only for what you turn on"). Additive.
- `Instagram_Login::permissions( $module = '' )` passes the signing-in module to `qcld_wpbot_core/instagram_permissions` as a second argument.
- `Instagram_Logins::scopes_for_login( $login_id = '', $module = '' )` and `auth_url()` pass the module on.
- Filters that don't check the module behave as before. Modules should add scopes only when the module is their own.
- Tests: `test_each_module_asks_only_for_its_own_scopes`.

## Unreleased (Global Inbox item list)
Owner decision D4 (24 November 2026): one WPBot › Inbox with a Conversations tab and a Comments & reviews tab, built on the Live Chat Inbox. Agreed with the Live Chat and Social tracks on 27 November 2026. Additive: a new table on its own migration track; nothing existing changes. Adopters: Live Chat (conversations), the channels track (the screen and channel threads), Social (comments, mentions, reviews).
- New `Inbox\Inbox`: `register_source()`, `upsert()`, `remove_by_owner()`, `remove_source()`, `query()`, `counts()`, `url()`, `tabs()`, `reconcile()`.
- Visibility is checked in SQL, source by source: everything, items in the viewer's scopes (optionally only unassigned ones), and items assigned to them. Counts use the same rule in one grouped query, so the badge matches the list.
- A source that is not registered or not available (for example Master only) is hidden; its rows are kept.
- Daily reconcile `qcld_wpbot_core_inbox_reconcile`: each source's `exists` callback drops items whose record is gone. Modules still call `remove_by_owner()` on delete, retention and privacy erasure.
- New table `qcld_wpbot_core_inbox_items`, migration option `qcld_wpbot_core_inbox_db_version`. New filter `qcld_wpbot_core/inbox_tabs`.
- Two writes for one record at once (Social's poller, listener and replier): when the unique key refuses the second insert, it updates the existing row (Social review).
- Privacy: the owner module calls `remove_by_owner()` from its privacy eraser; Core keeps no other copy of the title, excerpt and contact.
- Tests: `InboxTest` (7 tests) on an in-memory SQLite database; test stubs gain `user_can()` and `wp_list_pluck()`.

## Unreleased (Instagram Login, shared connection)
Owner, 26–27 November 2026 (Social plan IGL; support case: an app made with "API setup with Instagram Login" refused Facebook Login's `instagram_basic`). Additive; no version bump, no migration (options only). Adopters: WPBot Social and the channels track (CH3).
- New `Connections\Instagram_Login`: OAuth at `www.instagram.com`, code exchange at `api.instagram.com`, then `ig_exchange_token`, `ig_refresh_token`, `request()` with status, code, subcode and headers, `me()` and `hint()`. Pinned to v27.0. Checked against Meta's docs on 27 November 2026.
- New `Connections\Instagram_Logins`: the shared login records (`qcld_wpbot_core_instagram_logins`, autoload off, tokens encrypted).
  - API: `attach()`, `detach()`, `find_by_remote_id()`, `has_scope()`, `token()`, `scopes_for_login()`, `auth_url()`.
  - `import_token( $token, $scopes, $module )` for tokens carried over from an older add-on (channels CH3 review). `save_from_tokens()` takes an optional `$module`, attached in the same write.
  - A daily refresher, `qcld_wpbot_core_instagram_refresh`.
- New filter `qcld_wpbot_core/instagram_permissions`. New app `instagram` in `Social_Apps` and `Own_App_Auth::endpoints()`.
- The social login callback handles `instagram`: long-lived token, then the record, then `login_id` to the module (no token).
- `Social_Http`:
  - Errors in the `api.instagram.com` shape (`error_message`, `code`) keep their text and code.
  - `scrub()` also removes Instagram tokens (`IGAA…`, `IGQV…`).
- Uninstall (Core's own opt-in) also removes `qcld_wpbot_core_instagram_logins` and the refresh event.
- Tests: `InstagramLoginTest` (13 tests). The test stubs gain `wp_remote_retrieve_headers`, `wp_next_scheduled` and `wp_schedule_event`.

## Unreleased (Admin design: hidden More button, readable "Shortcut added")
Owner, 24 November 2026 (Free staging).
- **More menu:** `body.wpbot-design .qcwpbot-shell__menu li` (a flex item) beat `.wpb-more[hidden]`, so on a tab row that fits (AI Marketing in WPBot Free) an empty More button showed and opened an empty menu. `.wpb-more[hidden]` and `.wpb-more__menu[hidden]` are now `display: none !important`.
- **Shortcut added:** in the band, the added state took the page button's pale accent background from `shortcuts.css` (`--qa-accent-soft`, mint in the Light and WordPress looks) under the band's light text. The band button now uses the band's own fill (`--wpb-band-soft`). Dark and the GRID were already readable.
- CSS only; no API change.

## Unreleased (admin design: section tabs with the light trace)
Owner, 22 November 2026 (mockups: option C, then the light trace). Additive: CSS tokens and a script inside `design.js`; no PHP or markup change.
- Section tabs (`Design::subnav()`, and `Shell::render()` menus on WPBot pages) read more clearly: idle tabs in the new `--wpb-text-soft` at 13.5px, the open tab bold with a 4px underline in the new `--wpb-tab-bar` (Core's accent text colour, brighter in Dark), and counts as a soft red pill instead of a solid dot.
- **Light trace:** a thin line with a bright head runs from the open tab to the tab under the pointer or keyboard focus, front edge first and back edge 110 ms later (220 ms each). In Light and Dark it shows only while it is away from the open tab and fades back into it. In the GRID it is cyan with a white head along the bottom of the glass bar and always shown. It is `aria-hidden`, takes no clicks, ignores tabs moved under "More", and jumps without animating under `prefers-reduced-motion`.

## Unreleased (admin design: the footer names no product by default)
The footer's version text (filter `qcld_wpbot_core/design_version`) is empty by default instead of "WPBot Core x.y.z", so a second host that is not WPBot (R8, e.g. SEO Help) shows no WPBot name. The WPBot hosts already pass their own ("WPBot Pro 15.8.2"), so nothing changes for them. Tests: `DesignTest::test_footer_without_host_version_names_no_product`.

## Unreleased (the GRID: live status tiles; fixes)
Owner, 21 November 2026. Additive: one new class, filters and an admin-ajax action.
- WPBot Core's admin styles and scripts (design and GRID) carry the file's time in their `?ver=`, after WPBot Core's version, so browsers load the new files after an update, also from a test build that keeps the version number. Before, a browser could keep using the old files.
- New `Admin\Hud_Stats`: the GRID's five status tiles with live numbers on the pages a host chooses (filter `qcld_wpbot_core/design_hud_tiles`, bool, page). The tiles show conversations and AI answers in the last 24 hours (with the change from the 24 hours before), leads, the share of conversations the AI resolved without a handoff in the last 7 days, and the bot's status (AI readiness, setup checks, errors in 7 days).
  - WPBot Core adds the status; hosts and modules add the chat numbers through `qcld_wpbot_core/hud_stats`.
  - `assets/js/scifi.js` loads the numbers only while the GRID is on (admin-ajax `qcld_wpbot_core_hud_stats`, nonce, capability filter `qcld_wpbot_core/hud_stats_capability`, default `manage_options`). It refreshes them every minute; the server caches them for a minute.
  - Real values only: a number nobody provides stays empty.
  - `Hud_Stats::setup()` gives the setup checks (AI provider, knowledge base, Business Context, notification emails) for anyone who needs them.
- Fixes:
  - the Notices panel and the tabs' "More" menu are no longer cut off by the band's and the tab bar's cut corners, which now sit on a `::before` layer;
  - with "WPBot dashboard only" the screen frame starts after WordPress's (classic) menu.
- Tests: `HudStatsTest`.

## Unreleased (admin design: the GRID look)
Owner, 21 November 2026: a GRID theme for every WPBot page, switched from the admin bar and the header band beside Light and Dark. Additive: new assets and one new public method; nothing changes in Light or Dark.
- New `assets/css/scifi.css` and `assets/js/scifi.js`, loaded with the design on every WPBot page. They apply only while the admin theme's GRID look is on (`html.qa-scifi`, admin theme module 1.1.0 in the hosts): GRID tokens for `--wpb-*` and `--qa-*` on WPBot pages, Orbitron / Exo 2 / Share Tech Mono (bundled by the admin theme), a floating chamfered header band, a breadcrumb above the page title, a readout beside it (node ring, build, link, live clock), glass section tabs with a cyan current tab, a tick ruler, cyan counts and a frame around the screen with a status plate (version, clock, errors in the last 7 days). Decorative parts are hidden from screen readers; animations stop for reduced motion.
- New `Design::hud()`: what the readouts show (band title, menu name, open tab and its number, version, errors in the last 7 days), passed to the script as `qcldWpbotDesign.hud`. Real values only.
- Tests: `DesignTest::test_hud`.

## Unreleased (admin design: no tab row in the header band; the product logo in the band)
Owner, 20 November 2026: "remove all the menu items at the top on all pages" and "bring back my WPBot animated gif logo". Additive: one new filter.
- The header band no longer prints the row of tabs (one per page of the host's menu). New filter `qcld_wpbot_core/design_band_tabs` (bool, default false) shows it again. `Design::tabs()` and the filters `design_tabs` and `design_active_tab` are unchanged: the band's search still offers every page, and the logo leads to the first one.
- The band's logo fills a 42 px rounded tile, so the host's logo (the animated WPBot logo, or White Label's) shows instead of the small mark. Hosts pass it with `qcld_wpbot_core/design_logo`.
- Tests: `DesignTest` (no tab row, the logo, the tab row turned on).

## Unreleased (admin design: the shortcut button has a label)
Owner, 20 November 2026: the star alone was easy to miss. In the header band, the shortcut button shows "Add shortcut" (or "Shortcut added") next to the star on wide screens; phones keep the star. The full sentence stays in the tooltip and for screen readers. New strings in `qcldWpbotShortcuts.i18n` (`short`, `shorted`). No API change.

## Unreleased (admin design: header band, Notices bell, section tabs, footer)
Owner, 20 November 2026: one uniform admin design for every WPBot page ("Premium Studio", emerald accent; Light and Dark; no custom font; no WordPress or other plugins' notices inside WPBot pages). Additive: new class, assets, filters and actions; `Shell` keeps its markup and API. Guide: `docs/admin-design.md`.
- New `Admin\Design`: header band (menu name, "Master Control", search with WordPress's command palette, host controls, Notices bell, shortcut star, host links, one tab per page of the host's menu with "More"), Notices bell (admin notices kept out of the page; feedback notices as one line under the band), `page_head()` and `subnav()` (underlined section tabs), footer line. Tokens `--wpb-*` in `assets/css/design.css`; `assets/js/design.js`.
- `Shell::render()`'s left menu shows as underlined tabs above the content on design pages (CSS only); the shortcut button sits in the band as a star (`assets/js/shortcuts.js`).
- New filters `qcld_wpbot_core/design_page`, `design_title`, `design_logo`, `design_links`, `design_footer_links`, `design_version`, `design_tabs`, `design_active_tab`; actions `qcld_wpbot_core/design_actions`, `design_page_top`.
- Hosts: WPBot Pro and WPBot Free add their links, version, light/dark switch and page heads (host PRs). Modules: nothing to do for the band, bell and footer; replace your own page header with `Design::page_head()` and keep page parts out of the notice hooks (see the guide).
- Tests: `DesignTest`.

## Unreleased (error log: a rejected key or an expired Google connection is not retried)
Owner, 20 November 2026: staging's error log repeated the same failures from screens and background jobs. Additive.
- New `AI\Rejected_Keys`: after a provider answers "invalid key", the same key is not sent to that provider again for six hours (filter `qcld_wpbot_core/rejected_key_ttl`); `Provider_Client` returns the same error at once. "Test key" and saving a key option check again. Option `qcld_wpbot_core_rejected_keys` (keyed hashes only, not autoloaded).
- `Connections\Google::access_token()`: after `invalid_grant` (Google revoked the connection), no more token requests with the same refresh token until the owner connects again.
- `Diagnostics\Error_Capture`: a PHP warning raised inside WordPress (wp-includes, wp-admin) whose nearest caller is WPBot's code is recorded at WPBot's file and line, marked WPBot, with WordPress's place in `raised_in` (staging's "Array to string conversion in formatting.php" said nothing about where to fix it). A warning whose nearest caller is another plugin stays outside.
- Tests: `RejectedKeysTest`, `GoogleExpiredGrantTest`, `ErrorOriginTest` (caller of a warning raised in WordPress).

## Unreleased (notification emails and WPBot Shortcuts)
Owner, 20 November 2026. Additive.
- **AI / Settings → Notifications** (`Notifications\Notification_Emails`, `Notifications\Settings_Section`): one list of addresses for every WPBot email to staff, prefilled with WordPress's admin email, the hosts' staff addresses (new filter `qcld_wpbot_core/notification_default_emails`) and every administrator; the owner adds more. Once saved, WPBot's emails to those addresses go to the whole list (`wp_mail` filter; only emails sent from WPBot files; visitors' emails untouched). New `qcld_wpbot_core_notification_emails()`, filters `qcld_wpbot_core/notification_emails` and `qcld_wpbot_core/route_notification`, option `qcld_wpbot_core_notification_emails`. Needs wpbot-chatbot 0.39.0+ for the section.
- **WPBot Shortcuts** (`Admin\Shortcuts`): "Visit this page often? Add shortcut to the Admin Bar" on every WPBot page; a per-user "WPBot Shortcuts" admin bar menu (shown once there is a shortcut) with "Manage shortcuts…" (`admin.php?page=wpbot-shortcuts`). New REST `GET|POST|DELETE wpbot-core/v1/shortcuts`, user meta `qcld_wpbot_core_shortcuts`, filter `qcld_wpbot_core/shortcut_page`.
- Tests: `NotificationEmailsTest`, `ShortcutsTest`.

## Unreleased (shared knowledge base SK2: push hooks)
The shared knowledge base is a WPBot Pro feature (Professional and Master; owner, 19 November 2026); its code lives in wpbot-chatbot-pro. Core only adds two general knowledge base events. Additive. Builds on the SK1 entry below.
- New actions `qcld_wpbot_core/kb_item_stored` ($source, $item; only when the content changed) and `qcld_wpbot_core/kb_item_removed` ($source, $id), fired by `Kb_Sources` (post saves, unpublish, delete), `qcld_wpbot_core_kb_store()` and `qcld_wpbot_core_kb_remove()`. New `Kb_Sources::removed()`.

## Unreleased (shared knowledge base SK1-1: per-source rules in search)
Shared knowledge base across sites (botmaster `docs/help-center/plan.md` section 8; owner's go, 18 November 2026). Additive; existing searches behave as before. api-change issue to follow.
- `qcld_wpbot_core_kb_search()` / `Kb_Search::search()`: `types` entries ending in `:` are prefixes (`site:3:` = every type from connected site 3); new `exclude_types` (same format) and `weights` (source type or prefix => multiplier 0–5, the longest match counts). Weights apply after `min_score`, so they reorder results and never hide one, except a weight of 0.
- New filters `qcld_wpbot_core/kb_search_args` (per-source rules for every caller) and `qcld_wpbot_core/kb_pre_search` (a connected site asks its hub; results are cleaned with `Kb_Search::clean_results()`).
- New `qcld_wpbot_core_kb_remove_type( $type )` (`Kb_Store::remove_prefix()` for prefixes) and `qcld_wpbot_core_kb_type_stats( $type )` (`Kb_Store::type_stats()`), for removing and checking one connected site.
- New pure helpers `Kb_Search::type_sql()`, `clean_weights()`, `weight()`. Tests: `KnowledgeSourceRulesTest`.
- **Kb schema 3** (own option `qcld_wpbot_core_kb_db_version`, additive): sources get `url_hash` (indexed; sha1 of the normalised URL) and `source_modified` (GMT). Rows stored before get their `url_hash` on install (`Kb_Schema::fill_url_hashes()`, batches, safe to run twice). Items may carry `modified`; an unchanged item still gets its new `source_modified`.
- New `qcld_wpbot_core_kb_find_url( $url, $labels, $max )` (`Kb_Store::find_by_url()`): the item stored for a page address with its text in order, only when the visitor's labels allow it. For page context on pages of connected sites. Helpers `Kb_Store::url_hash()` and `Kb_Store::modified()`.

## Unreleased (fix: password-protected posts in the knowledge base sync)
Found while planning the shared knowledge base (botmaster `docs/help-center/plan.md` section 8, ticket SK2-0). Saving a post already left password-protected posts out of the knowledge base, but a full sync ("Sync now", job step `core_kb_sync`) stored their text: `get_posts()` with `post_status => publish` includes them, and `Kb_Sources::post_item()` does not check the password. The chatbot could then quote that text to any visitor.
- New `Kb_Sources::indexable( $post )` (published and no password), used by `on_save()` and the sync.
- New `Kb_Sources::sync_item( $post_id )`: the sync's item for a post. A post that may not be stored gives only its id, so `Kb_Store::upsert()` removes an item stored by an earlier sync.
- `Kb_Sources::post_item()` is unchanged. Additive; no change to existing behaviour apart from the fix.

## Unreleased (error log: every error, marked "WPBot" or "Outside WPBot")
Owner, 19 November 2026, after a support report asking whether Jetpack's "HTTP 401 from public-api.wordpress.com … /waf-rules" was a hacking attempt: "I do want error log to log all errors. But we should clearly mark which errors are coming from WPBot and which ones from outside WPBot." The earlier fix (`Net::origin()` looks past `Error_Capture.php`) stopped recording other plugins' failures; this records them again, marked.
- **New `Diagnostics\Origin`.** `Origin::of_file( $file )` says where a file belongs: `origin` `wpbot` (inside `Error_Capture::paths()`) or `outside`, `component` (`wpbot`, `plugin`, `mu-plugin`, `theme`, `wordpress`, `other`) and `slug` (the WPBot part, or the plugin or theme folder). Symlinked plugins are matched through `$wp_plugin_paths`; WordPress's own root files (`index.php`, `wp-cron.php`, …) count as WordPress. `Origin::label( $item )` and `Origin::part( $item )` give the words ("Outside WPBot", "Jetpack (plugin)", "Foodie Blocks (theme)", "WordPress").
- **`Error_Capture` records errors from anywhere** (PHP warnings and errors, crashes, failed outside requests, failed emails) with their origin. WPBot's own errors are always recorded. Outside errors follow the new setting `outside` (on by default) and the new filter `qcld_wpbot_core/error_log_outside`. An uncaught exception whose trace names WPBot code still counts as WPBot's. New `Error_Capture::outside_on()` and `Error_Capture::reset()`.
- **`Error_Log`: schema version 2** adds the `origin` column (indexed). On upgrade, rows from version 1 are marked `wpbot`, except failed requests and emails that named `Error_Capture.php` as their file: those were recorded for any plugin, so their origin stays `''` (not known). `Error_Log::add()` takes `origin` (default `wpbot`, so modules' own calls to `qcld_wpbot_core_log_error()` are unchanged) and `component` in `$detail`. `items()` takes `origin` (`wpbot`, `outside`, `unknown`) and returns `origin` on each item. New `Error_Log::origin_counts()`. The fingerprint includes the origin.
- **Settings:** `Error_Log::settings()` adds `outside`. `save_settings()` keeps the saved `record` and `outside` when not given (or given `null`). `Support_Report::posted_settings()` changes `outside` only when the form posts `outside_sent=1` and recording is on, so an older screen cannot turn it off. With "Record errors" off nothing is recorded, WPBot's or outside.
- **Support report:** the error log comes in two parts, "Errors from WPBot" and "Errors from outside WPBot (other plugins, the theme, WordPress)", plus "Errors recorded before WPBot told them apart" when there are any. Each line is tagged, for example `[outside WPBot: Jetpack (plugin)]` or `[WPBot: chatbot]`. New `Support_Report::error_lines( $item )`.
- **REST:** `GET /errors` takes `origin`.
- **Hosts where WordPress's folders go through a symlink** (support report, blog-puzzle-welt.de, 19 November 2026: the log showed `/homepages/8/…/wp-content/plugins/chatbot/…` in full, under WP-CLI). PHP reports real paths, while `ABSPATH`, `WP_CONTENT_DIR` and the plugin and theme folders kept the linked path, so three things went wrong:
  - `Spend\Net::origin()` did not look past WordPress's own files and returned `wp-includes/class-wp-hook.php` (or `class-wp-http.php`) as the caller. Failed requests were blamed on WordPress, and the AI spend safety net did not recognise WPBot's own unrouted AI requests. It now also skips the real path of `wp-includes`.
  - `Diagnostics\Origin` now matches each folder (must-use plugins, plugins, themes, `wp-includes`, `wp-admin`, WordPress's root files) by its configured and its real path.
  - `Scrub::paths()` shortens both forms, so the log and the support report show `wp-content/…` instead of the server's full path.
- Tests: `ErrorOriginTest` (new: folders sorted into WPBot, plugins, must-use plugins, themes and WordPress; labels; filter and counts by origin; report lines; crash traces; folders behind a symlink, including `Net::origin()` and `Scrub::path()`), and `ErrorLogTest` updated to the new behaviour (outside errors recorded and marked, the `outside` setting, `outside_sent`). The errors `$wpdb` stub stores and filters `origin`.

## Unreleased (error log: "Record errors" switch)
Owner's brief, 19 November 2026: a customer wanted to switch WPBot's error log off without touching the chatbot; it needed a mu-plugin with four filters.
- **New setting `record`** in `qcld_wpbot_core_errors_settings` (on when the key is missing, so nothing changes on existing sites). `Error_Log::settings()` returns it; the option is now saved with autoload on (it is read on every request).
- **New `Error_Log::enabled()`**: `settings()['record']` through the new filter `qcld_wpbot_core/error_log_enabled`, the official way to force the log off or on from code.
- **Enforced everywhere:** `Error_Log::add()` returns `false` when off (covers AI errors, job failures, add-ons and `qcld_wpbot_core_log_error()`); `Error_Capture::hook()` installs no PHP error handler, shutdown function, `http_api_debug` or `wp_mail_failed` hook; `Js_Reporter` loads on neither the front end nor admin, and `receive()` answers `stored: false`; the support report says "Error log: off" instead of an empty list.
- **Saving:** `Support_Report::save_settings()` and `Error_Log::save_settings()` keep all three keys. `record` changes only when the form also posts `record_sent=1`, so an older chatbot module (which posts without it) never turns the log off. While recording is off, the greyed-out browser and notices boxes keep their saved values. New `Support_Report::posted_settings( $post )`.
- Existing entries stay until the owner clears the log; the daily prune and the table are unchanged; uninstall already deletes the option.
- The filters `qcld_wpbot_core/error_log_php`, `qcld_wpbot_core/error_paths` and `qcld_wpbot_core/error_reporter_front` keep working (the customer mu-plugin workaround).
- **Public API: additive.** See the `api-change` issue.

## Unreleased (QA: stale product prices, emptying the knowledge base, uninstall)
QA pass on WPBot Free 9.1, 18 November 2026.
- **Stale or missing product prices.** WooCommerce writes `_price` and the other product meta after `save_post`, and a price-only change (quick and bulk edit, REST, variations, scheduled sales, `$product->save()`) fires no `save_post` at all, so the knowledge base kept the old price (or none). `Knowledge\Kb_Sources` now also listens to `woocommerce_new_product`, `woocommerce_update_product`, `woocommerce_new_product_variation`, `woocommerce_update_product_variation` (a variation stands for its product), the stock hooks, and `added_post_meta` / `updated_post_meta` / `deleted_post_meta` for the keys in the new filter `qcld_wpbot_core/kb_resync_meta_keys` (default `_price`, `_regular_price`, `_sale_price`, `_stock_status`, `_stock`). Each product is synced again once at `shutdown`, through the same checks as saving. A product that `save_post` already handled after WooCommerce saved it is not synced twice.
  - New `Kb_Sources::resync_later( $post_id )` (queue a post for the end-of-request sync), `Kb_Sources::auto_sync_types()` (the `qcld_wpbot_core/kb_post_types` filter as it answers during `save_post`, so a host's "automatic sync off" setting, such as the chatbot module's `rag_auto_sync_enabled`, also stops these syncs), `Kb_Sources::flush_resync()` and `Kb_Sources::pending_resync()`.
- **Emptying the knowledge base.** New `qcld_wpbot_core_kb_remove_all()` / `Knowledge\Kb::remove_all()`: removes every item and piece of every source, cancels waiting knowledge base jobs (embedding, sync, migration), resets `qcld_wpbot_core_kb_state` (`migrated_to` and the new `migrated_count` to 0; `job` removed; `migrated` kept or set, so later uploads on the old screens are caught up), fires the new action `qcld_wpbot_core/kb_emptied` and returns the number of items removed. `Knowledge\Kb_Store::remove_all()` empties only the two tables.
- **Uploads after the old table was emptied were never moved.** `TRUNCATE rag_documents` starts its ids at 1 again, and `Kb_Migration::catch_up()` only moved rows above the old `migrated_to`. New `Kb_Migration::resume_after( $after )` and `Kb_Migration::legacy_max_id()`: when the old table's highest id is below `migrated_to` (or the table is empty), catch-up and migration steps start again from 0.
- **"Moved from the previous version" on a new site.** The migration now records how many rows it moved in `qcld_wpbot_core_kb_state['migrated_count']` (0 when there was nothing to move; rows caught up later do not count). `Kb::status()['migration']['moved']` and `Kb_Migration::moved()` return it; for sites migrated before this, the last moved row id stands in (above 0 exactly when something was moved). Modules show the message only when it is above 0.
- **Uninstall:** `qcld_wpbot_core_uninstall_for_host( $host_id, $delete_data = false )` takes an optional second argument. A host passes `true` when its owner chose to delete data on uninstall; WPBot Core's data is then deleted when it is the last host, even though Core's own `delete_on_uninstall` setting (no screen) is off.
- **Error log quoted another site's page title.** `Error_Capture::service_message()` stripped the tags from any HTML answer and logged the rest, so a site's own 404 page showed up as the error text (for example "Page not found - Libriana"). A whole HTML page (`<!doctype html` or `<html`) now gives no service message; the entry keeps the HTTP status. No public API change.

## Unreleased (fix: error log blamed other plugins' failed requests on WPBot)
Support report, 18 November 2026: the error log showed "HTTP 403 from demo.creativethemes.com: Attention Required! | Cloudflare", with `src/Diagnostics/Error_Capture.php` as the file. That request came from a theme's demo importer, not from WPBot. `Error_Capture::http()` and `::mail()` asked `Spend\Net::origin()` which file started the request, and `origin()` only looked past `Net.php` and WordPress core. So it took `Error_Capture.php` itself, which is inside WPBot's folder, for the caller: every failed outside request and every failed email on the site was logged as WPBot's.
- `Spend\Net::origin()` takes an optional list of extra files to look past; `Error_Capture` passes its own file. Failed requests and emails are logged only when WPBot code started them, and name that file.
- No public API change (`Net::origin()` is not in the README API; the new argument is optional).

## Unreleased (support report: no half letters in non-Latin text)
Support report, 14 November 2026: Bulgarian chatbot replies showed "??" in place of letters (fixed in the chatbot module 0.18.3). WPBot Core cut text by bytes in the same way: in Cyrillic, Greek, accented letters, Arabic, CJK and emoji a cut could fall inside a letter, which then showed as "?" or made the text invalid UTF-8.
- New internal `Text\Utf8` helper (`boundary()`, `cut_bytes()`, `cut()`, `length()`), marked `@internal`; not part of the public API.
- These now cut only between letters, with the same byte limits as before: knowledge base titles and anchors (`Knowledge\Kb_Store`, `Knowledge\Chunker`), long pages and documents read for the knowledge base (`Library\Page_Reader`, `Library\Document_Text`; before, the half letter became "?" at the end), job and experiment titles and labels, Vault notes, competitor suggestions, keyword provider errors, the error log's paths and browser errors, and the short quotes in `Persuasion\Honesty`.
- No public API change.

## Unreleased (fix: OpenAI function tools on GPT-5.4 and later)
- GPT-5.4 and later (gpt-5.4, gpt-5.4-mini, gpt-5.4-nano, gpt-5.5, …) reject function tools on `/v1/chat/completions` unless `reasoning_effort` is `none` ("Function tools with reasoning_effort are not supported for gpt-5.4 in /v1/chat/completions"). Every chatbot request with tools to those models failed. `AI\Tool_Calls::apply()` now sends `reasoning_effort: none` when it attaches function tools for those models. GPT-5.2 and earlier keep `low`/`medium` (GPT-5 and GPT-5 mini do not accept `none`); requests without tools are unchanged. No public API change.

## Unreleased (Business Context tag fields, SEO Help tester report, owner's go 13 November 2026)
- **A comma adds the tag** (issue #40) in the short-item fields (Products and services, What you do better, Never say, Words and phrases you use), typed or pasted, like WordPress's own tag box. Facts and customer questions are whole sentences that often hold commas, so they still add on Enter only, and their help text now says "Press Enter after each one."

## Unreleased (chatbot features round 6: R10, retired embedding model)
Owner's go, 12 November 2026.
- Google retired `text-embedding-004`. It is no longer in `AI\Embeddings::all()`. New `Embeddings::RETIRED` (provider => [ retired model => replacement ]) and `Embeddings::current_model( $provider, $model )`. `Knowledge\Kb_Embedder::profile()` and `Provider_Client::embed()` use the replacement (`gemini-embedding-001`), so a profile that still names the old model keeps working: its stored vectors carry the old model id and are embedded again (as after any model change), with keyword search until then.
- **Plugin Check (issue #47, owner's go 12 November 2026):** 0 findings left apart from the `AIProvider.DirectIntegration` notices, which are advice only. Checked with Plugin Check 2.2.0 on the copy the hosts ship. No behaviour change:
  - 106 `PluginCheck.Security.DirectDB.UnescapedDBParameter` warnings: every query was reviewed. Table names come from code (the `$wpdb` prefix plus a constant). Column names come from allow-lists, and values go through placeholders or `prepare()` fragments. Each line's `phpcs:ignore` now also names this code, or gets a one-line ignore with the reason. No query is rewritten (no `%i`), so the change stays comment-only, as in Site Insight.
  - `Knowledge\Kb_Sources`: `get_posts()` no longer passes `suppress_filters => true`. It is the default already, and Plugin Check counts it as an error.
  - `Jobs\Job_Runner` (`set_time_limit`) and `Diagnostics\Error_Capture` (read-only `error_reporting()`): their ignores name Plugin Check's codes.

## Unreleased (support report: contact only on request)
Owner, 12 November 2026.
- Send to WPBot support: the owner's email address goes with the report only when they tick "Should we contact you after we fix the issue?" (POST `contact`, `contact_email`; the address they typed, checked with `is_email()`, else `need_email`). Without it the email has no Reply-To and says "Contact: not requested"; the result is `sent_no_contact`.
- New `Diagnostics\Support_Report::message( $description, $report, $attached, $contact = '', $name = '' )`: the email's body and headers (line breaks and angle brackets are removed from the name).

## Unreleased (R8: SEO Help as a second host)
Owner's go, 11 November 2026. Plan: https://github.com/qcld/botmaster/blob/feature/chatbot-features/docs/chatbot-features/r8-plan.md
- **One primary host for every module:** `Core::primary_host_id()` returns, of the hosts registered in this request, the one stored first in `qcld_wpbot_core_hosts` (the plugin installed first). `Core::host()` uses it, so activating a second plugin that bundles WPBot Core no longer depends on plugin load order. The filter `qcld_wpbot_core/primary_host` is kept; its default is now that host. For WPBot-only sites nothing changes.
- `Core::hosts()`: every registered host, primary first, then in install order.
- `Core::ai_host()`: the host whose AI Settings hold the keys. This is the primary host when it has AI Settings (an AI settings page or providers to import), else the first other host that does. AI key sets follow it. With no such host (SEO Help on its own), `Keys::follows_settings()` is false and modules use their own keys.
- `Core::module_pages()`: the shared module pages with their URLs under the primary host, for a host that isn't primary to link to (filter `qcld_wpbot_core/module_pages`). WPBot Core adds Business Context and Permissions.
- `Host\Brand::product()`: the product name modules show. It is the brand name, else the primary host's `get_name()`, else "WPBot" (filter `qcld_wpbot_core/product_name`). `Brand::pro_product()` returns the brand's `pro_name`, else "<product> Pro". `Brand::agent_token()` is a user-agent token.
- WPBot Core's own texts no longer say "WPBot" literally. They use `Brand::product()` or neutral wording: A/B tests label, Permissions intro, Business Context notice and screen, YouTube reconnect, Google access, cron schedule name, "Set up AI first", "copy it from the main AI Settings".
- User agents (`Page_Reader`, competitor check) and the OpenRouter `X-Title` header use the product. Page_Reader honours robots.txt groups for both `wpbot` and the product token.

## Unreleased (shared form controls, owner 11 Nov 2026)
- New `Admin\Controls` and `assets/css/controls.css`: one look for checkboxes, radio buttons and on/off switches on every WPBot screen. Plain ticks and radio buttons on screens under the host's menu (body class `qcwpbot-ui`) and inside the shell get the brand-coloured style automatically; the tick is a background image, so screens' own switches keep their knobs. Opt-in `.wpbot-switch` and `.wpbot-check`; `.wpbot-native` keeps WordPress's look. More screens via `qcld_wpbot_core/ui_screen`. `Shell::enqueue()` loads it.

## Unreleased (error log and support report, owner 11 Nov 2026)
- New `Diagnostics\Error_Log` (table `qcld_wpbot_core_errors`, own version option): one row per distinct error with a count and first/last seen; 30 days and 1,000 rows (filters `qcld_wpbot_core/error_log_days`, `/error_log_rows`), pruned daily (`qcld_wpbot_core_errors_daily`). At most 25 writes per request.
- New `Diagnostics\Error_Capture`: PHP warnings and errors in WPBot's own files (notices and deprecations only when turned on; @-silenced errors skipped; the previous error handler and WordPress still get every error), fatal errors in WPBot's files at shutdown, failed outside requests started by WPBot code (no answer or HTTP 400+, with the service's own message), and emails WPBot could not send. Folders: `qcld_wpbot_core/error_paths` (each WPBot plugin adds its own).
- Job steps that throw or fail are logged (`Job_Runner`).
- New `Diagnostics\Js_Reporter` and `assets/js/error-reporter.js`: browser errors of WPBot's own scripts on the front end (chat widget) and WPBot's admin screens, to `POST wpbot-core/v1/errors/js` (public; only WPBot script URLs; 10 per visitor per 10 minutes, 100 per site per hour). Setting "browser" (on by default).
- New `Diagnostics\Scrub`: API keys, tokens, passwords, authorization headers, secret query parameters and email addresses are removed before anything is stored or sent; paths shortened to wp-content.
- New `Diagnostics\Support_Report`: a text report with the owner's description, WordPress/server/WPBot setup, active plugins, module sections (`qcld_wpbot_core/support_report`) and the error log. Admin actions: download, send to help@wpbot.pro (`qcld_wpbot_core/support_email`; consent required; Reply-To the admin; the report attached), clear the log, save the settings.
- `qcld_wpbot_core_log_error( $source, $message, $detail )` and the action `qcld_wpbot_core/log_error`. REST: `GET|DELETE /errors`.
- Uninstall removes the table, options and event.

## Unreleased (AI spend, rebuild 6: M3 alerts, REST, retention, privacy)
- New `Spend\Alerts`: global threshold emails (default 50/80/100%) and a feature-limit email, each once per period. They go to the admins plus extra recipients, with an optional subject prefix. An admin notice (dismissible per period), hourly and daily WP-Cron events, and the `qcld_wpbot_core/spend_hourly` and `qcld_wpbot_core/spend_weekly` actions.
- `Spend::raise( $scope )`: one-click +50% for the current period. `Spend::capability()`.
- New `Spend\Report` (`group()`, `report()`, `rows()`, `sections()`), `Spend\Rollup` (retention), `Spend\Privacy` (exporter and eraser) and `Spend_Urls`.
- New REST routes: `GET /spend`, `GET /spend/group/{id}`, `GET /spend/report`, `GET|POST /spend/settings`, `POST /spend/raise`.
- `AI_Readiness`: for `budget_reached`, the button is now "Raise limit" and opens Spending and limits. The message no longer says "this month's budget".

## Unreleased (AI spend, rebuild 6: M2 safety net)
- New `Spend\Net`, hooked on `pre_http_request` and `http_api_debug`. It records WPBot's own unmetered `wp_remote_*` requests to AI hosts (`source` `net`), and refuses them at the global limit or for a paused group. Other plugins are never touched. Filters `qcld_wpbot_core/spend_ai_hosts`, `qcld_wpbot_core/spend_own_paths`, `qcld_wpbot_core/spend_path_groups`.
- `Spend::allow()` takes an optional group, and `Spend::record()` meta takes `group`.

## Unreleased (AI spend, rebuild 6: M1 metering, prices, periods and limits)
Owner request (11 November 2026): show what AI costs per feature and in total, with weekly or monthly limits. Additive; the plan is at https://github.com/qcld/botmaster/blob/feature/ai-spend/docs/ai-spend/feature-plan.md
- New `Spend\Spend` (`allow()`, `record()`, `wrap()`, `estimate_job()`, `status()`, `limit()`), `Spend\Features` (11 groups plus `other`), `Spend\Spend_Settings`, `Spend\Period`, `Spend\Prices` and `Spend\Usage_Reader`. Functions `qcld_wpbot_core_spend_*`. See the README.
- `AI_Service::generate()` checks `Spend::allow()` (global limit, group limit, paused group) instead of the module's monthly budget. It takes an optional `estimate` argument. The refusal keeps the error code `qcld_wpbot_core_budget_reached` and adds `reason`, `scope` and `resets_at` to the data.
- `Usage::record()` writes through `Spend::record()`: group, channel, cached / cache-write / reasoning tokens, web searches, and daily totals. The cost now includes cached-input discounts, and a cost OpenRouter reports wins. `Usage::budget_reached()` means "Spend refuses this module's calls now".
- `Settings::budget( $module )` returns the module's group limit. Saved module budgets became group limits once, and saving a budget the old way sets the group limit.
- `AI\Response` gains `tokens_cached`, `tokens_cache_write`, `tokens_reasoning`, `web_searches` and `provider_cost`, filled by `Provider_Client` for every provider, streams included (`Stream_Parser`). `Provider_Client::usage_details()`.
- Anthropic: `tokens_in` now includes cache reads and writes, so it means every input token for every provider.
- Knowledge base embeddings (`Kb_Embedder`), before uncounted, are now checked and recorded (module `knowledge_base`). Gemini, which reports no tokens, is estimated at four characters per token. When over the limit, a question's vector is skipped and search uses keywords.
- Jobs: a step stopped by a spending limit no longer fails. The job pauses (`awaiting` `spend_limit`, `Job_Store::wait_for_spend()`) and resumes when the settings change or the limit resets (`Job_Store::resume_spend_waiting()`).
- `Provider_Client` marks its requests (`qcld_wpbot_spend` = `metered`) so the spend safety net (M2) does not count them twice.
- Schema: own track `qcld_wpbot_core_spend_db_version` (version 1). The usage table gains `grp`, `task`, `source`, `channel`, `tokens_cached`, `tokens_cache_write`, `tokens_reasoning`, `audio_seconds`, `characters` and `price_known`. New table `qcld_wpbot_core_usage_daily`. Older rows get their group, and 13 months of daily totals are built once.
- Uninstall (only when the owner opted in): the daily table and the spend options.

## Unreleased (chatbot features R9: current models, live model lists)
Owner request (10 November 2026): show every model the account can use, with recommended models highlighted.
- Fix: OpenAI models newer than GPT-5 (GPT-6, GPT-6.1, chat-latest) were sent `max_tokens` and `temperature`, which they reject ("max_tokens is not supported"). Only the GPT-4 and GPT-3.5 families keep them; every other OpenAI model gets `max_completion_tokens`, and `reasoning_effort` only where accepted. `Provider_Client::openai_legacy_params()` and `openai_reasoning_effort()`.
- Catalogue (`AI\Providers`) brought up to date with each provider's current models and list prices (checked against the providers' model lists, 10 November 2026). Models sites saved before keep their prices. New `pick` per model: `value` (best value, now the default model), `quality` (best quality), `cheap` (cheapest); recommended models come first. `default_text_model()` returns the best value pick.
- `gpt-image-1`, `dall-e-3` and `dall-e-2` no longer exist at OpenAI: the catalogue offers GPT Image 2 and 1.5, and `Model_Routing::replacement()` maps the old ids to `gpt-image-2`.
- New `AI\Model_Catalog`: `available( $provider, $key, $base_url, $refresh )` reads the provider's own model list with the saved key (server side), keeps chat models only, drops dated copies, newest first, cached a day (an hour after an error; the key is never stored); `cached()`, `offered()` (true, false or null when unknown, never asks the provider), `forget()`, `picks()`, `pick_label()`, `chat_models()` (filter `qcld_wpbot_core/non_chat_models`).
- Prices for models the catalogue doesn't list: `Model_Catalog::maybe_refresh_prices()` reads OpenRouter's public model list (no key, nothing about the site is sent) at most once a week from admin screens, stored in `qcld_wpbot_core_model_prices` (autoload off). `Providers::model_info()` uses it for models not in the catalogue. Filter `qcld_wpbot_core/model_price_feed` (false turns it off).

## Unreleased (chatbot features R3: keys follow AI Settings)
- `qcld_wpbot_core_kb_items()` / `Kb_Store::items()` take `status`: `ready` (every piece has a vector of the current embedding model) or `waiting`. Additive; without it nothing changes.
- Switching a module back to "Use own keys" restores the keys it had before it followed AI Settings (else a copy of AI Settings).
Owner decision (10 November 2026): AI Settings in the host is the one place for AI keys; every feature uses it unless the owner gives that feature its own keys.
- `AI\Keys` sets have a `source`: `settings` (default) follows the host's AI Settings live, `own` keeps the module's own keys. Sets saved before this change follow AI Settings (no module had been released, so nothing is detected). Nothing is copied while following, so a key changed in AI Settings reaches every module at once.
- `Keys::update()` accepts `source`; a key, switch or primary/backup change while following switches to `own`, starting from a copy of AI Settings. Image models can be chosen while following.
- `Keys::follows_settings()`, `Keys::flush()`, `Keys::SOURCE_SETTINGS` / `SOURCE_OWN`; `public_view()` adds `source`, `source_name` and `source_url`; `reimport()` and `repair_unsaved()` leave following sets alone. `POST /keys/{module}` accepts `source`.
- `Host_Adapter::get_ai_import()` may return `secondary` (the host's backup provider). When the host has keys but AI switched off, following sets still get one provider on, as a fresh import did.

## Unreleased (chatbot features: review fixes)
- Knowledge search without `labels` now searches public knowledge only (labelled knowledge, new in KB schema 2, never reaches a caller that did not say who the visitor is). `'labels' => false` searches everything, for admin tools. Unlabelled knowledge is found exactly as before.
- `qcld_wpbot_core_kb_access( $source, $id )` / `Kb_Store::access()`: an item's stored labels (null when it is not in the knowledge base).
- Changing only a chunk's labels, heading path or anchor is now stored (it is part of the item's hash).
- A label made only of characters outside a–z, 0–9 and `_ : . -` is kept as a stable hash instead of becoming empty (which read as public).
- Price for OpenAI `gpt-4o` (added after the existing models; the default model is unchanged).

## Unreleased (chatbot features CB1d: Brand service)
Additive.
- AI errors from a provider's answer carry the provider's own message as `detail` in the error data (one line, at most 300 characters, keys masked; `Provider_Client::detail()`), so hosts can show site admins the real cause. The error message itself is unchanged.
- `Host\Brand::name()`, `logo()`, `url()`, `is_white_label()`, `all()` (filter `qcld_wpbot_core/brand`), `styles()`. One source: the host adapter's `get_brand()`, which gains the keys `name` (default "WPBot"), `logo` and `url` in `Abstract_Host_Adapter`. A white-label add-on changes the name once, through the host.
- The Permissions and Business Context screens turn only the style values into CSS variables (`Brand::styles()`), so the new keys never become CSS.

## Unreleased (chatbot features CB1c: access labels and heading chunks)
Additive. Knowledge base schema version 2 on `qcld_wpbot_core_kb_db_version` (dbDelta, safe to run twice): `access` on sources and chunks, `heading_path` and `anchor` on chunks, an `access` index on both.
- `Knowledge\Kb_Access`: labels such as `public`, `logged_in`, `role:*`, `membership:*`, `course:*`, `purchased:*`. No labels (or `public`) = everyone; a chunk's labels win over its source's.
- `qcld_wpbot_core_kb_search( $query, array( 'labels' => … ) )` leaves out what the visitor may not see in SQL, before scoring. Without `labels` nothing is filtered (as before).
- `qcld_wpbot_core_kb_store()` items take `access`, `html` (text with headings) and `chunks` as arrays (content, heading_path, anchor, access). `qcld_wpbot_core_kb_set_access( $source, $id, $labels )` changes labels without re-embedding; so does storing an unchanged item with new labels.
- `Chunker::split_headings()`: HTML (h1–h4) or Markdown headings; each piece starts with its heading path and keeps an anchor (the heading's id, else a slug). Posts with headings use it, so they are chunked and embedded again once, the next time they sync. Search results and `qcld_wpbot_core_kb_context()` carry `heading_path` and `anchor` (URL#anchor, "Section:").
- Filter `qcld_wpbot_core/kb_post_access` ( labels, post ) for membership, course and store adapters.

## Unreleased (chatbot features CB1b: tool calling)
Additive; requests without tools are built exactly as before.
- `AI\Tool_Calls`: native tool calling in one internal format for OpenAI-compatible providers (OpenAI, Grok, OpenRouter, Mistral, DeepSeek), Anthropic and Gemini. `Request->tools`, `Request->tool_choice`; tool calls and results in `Request->messages`; `Response->tool_calls`, `Response->finish_reason`. Through `Provider_Client::send()` only (stream the final answer after the tool round).
- `AI\Providers::supports_tools()` (filter `qcld_wpbot_core/supports_tools`; Ollama and custom endpoints off by default).
- `AI\Model_Routing`: retired models and their replacements (`replacement()`, filter `qcld_wpbot_core/retired_models`), `route()` with filter `qcld_wpbot_core/route_model`, `fallback()` with filter `qcld_wpbot_core/fallback_provider`.

## Unreleased (chatbot features CB1a: cost display)
Additive.
- `AI\Providers::price_known( $provider, $model )`: whether a model has a price in the catalogue, so a $0 estimate can be told apart from "no price". `model_info()` and every catalogue model carry `price_known` (false for models typed by hand; Ollama counts as known).
- Prices for the chatbot's default models, so their replies are not counted as free: OpenAI `gpt-4o-mini`, OpenRouter `openai/gpt-4o-mini`, xAI `grok-3-latest`. They are added after each provider's existing models, so `default_text_model()` is unchanged; they appear in model lists that read the catalogue.

## Unreleased (WPBot Social in WPBot Free: uninstall)
Additive; no API change. `qcld_wpbot_core_uninstall_for_host()` also deletes `qcld_wpbot_core_social_apps` (Social's own-app IDs and encrypted secrets) and `qcld_wpbot_core_connection_status` with the other Core options, i.e. only when no host is left and the owner turned on Core's delete-on-uninstall.

## 0.16.0 (9 November 2026)
Version bump only, so hosts that bundle different WPBot Core commits no longer tie at 0.15.0 (the loader boots the highest version). Bumped by the chatbot track with the owner's go (9 Nov 2026); the AI Writer track remains the default version owner. Contains everything that was listed under "Unreleased":

### chatbot rebuild: knowledge base list
Additive. `qcld_wpbot_core_kb_items( $args )` / `Knowledge\Kb_Store::items()`: what the knowledge base holds, newest first, paginated, with search (title or source id) and a source type filter, and how many pieces of each item are ready for search with the current embedding model. Read only; for settings screens (the chatbot's knowledge base screen lists synced posts with it).
- Fix: `Kb_Migration::catch_up()` removes items whose old row was deleted also when the old table is now empty (deleting the last uploaded file left it in the knowledge base). New `Kb_Migration::legacy_table_exists()`.

### WPBot Social: social connections
Additive; nothing existing changes behaviour. No version bump (the AI Writer track owns it). Options only, no tables: `qcld_wpbot_core_social_apps`, `qcld_wpbot_core_connection_status` (autoload off). Announced in https://github.com/qcld/wpbot-core/issues/24.
- Added: `qcld_wpbot_core/google_write_scopes` filter and `Google::WRITE_SCOPES` (only `https://www.googleapis.com/auth/youtube.upload`), for WPBot Social's YouTube Shorts after the owner turns them on. Read-only scopes behave as before.
- `Social_Http::scrub()` also redacts HTTP Basic credentials and `code_verifier`.
- Added: `qcld_wpbot_core/social_oauth_endpoints` entries accept `client_param` (default `client_id`; TikTok uses `client_key`) and `basic_auth` (the app id and secret go in an HTTP Basic header on the token request, as X and Pinterest require). Existing apps are unchanged.
- `Connections\Social_Apps`: the owner's own app ID and secret per network app, encrypted and masked; a masked value keeps the stored secret.
- `Connections\Auth_Provider`, `Own_App_Auth`, `Social_Auth`: one OAuth callback for every social app (`admin-post.php?action=qcld_wpbot_core_social_oauth`), one-time user-bound state (`Oauth_State`, 10 minutes, optional PKCE with the verifier kept server-side), capability check from the caller, admin-only return URLs. Tokens go to the module through `qcld_wpbot_core/social_authorized`.
- `Connections\Meta`: pinned Graph version, header tokens with `appsecret_proof`, long-lived user tokens, Page tokens with linked Instagram accounts, token checks, and a read-merge-write helper for Page subscriptions that never drops existing fields.
- `Connections\Threads`: long-lived exchange and refresh on `graph.threads.net`.
- `Connections\Connection_Status` and the `qcld_wpbot_core/connection_status_changed` action.
- Review fixes (chatbot rebuild, QA): `merge_subscribed_fields()` matches the token's own app (`GET /app`) and writes nothing when it cannot; optional `$app_secret` for tokens of another app; `Meta::connection_in_use()` with filter `qcld_wpbot_core/meta_connection_in_use`; `Meta::channel_app_mismatch()` with filter `qcld_wpbot_core/channel_meta_app_id`; both mask styles keep the stored secret; `auth_url()` takes an optional `$owner` handed back in the payload; `Oauth_State::consume()` is single-winner under a persistent object cache.

### chatbot rebuild M3: knowledge base
Additive. New tables `qcld_wpbot_core_kb_sources` and `qcld_wpbot_core_kb_chunks` (own migration option `qcld_wpbot_core_kb_db_version`, dropped on opt-in uninstall).
- `Knowledge\Kb_Store`: items split into ~500-token pieces with overlap (`Chunker`), unchanged items skipped by content hash, vectors stored as 8-bit (`Vector_Codec`, a quarter of float32; same top-10 ranking in tests) with their model and size.
- `Knowledge\Kb_Embedder`: background embedding through WPBot Core jobs (32 pieces per step), cost estimate, cached question vectors. Model from the `qcld_wpbot_core/kb_embedding` filter; none = keyword search only.
- `Knowledge\Kb_Search`: small-talk skip, FULLTEXT first pass plus recent pieces of the same model (`qcld_wpbot_core/kb_scan_limit`), cosine + keyword boost, minimum score, two pieces per source, keyword fallback.
- `Knowledge\Kb_Sources`: post types from `qcld_wpbot_core/kb_post_types` (stay in sync on save, unpublish, trash, delete; text filter `qcld_wpbot_core/kb_post_text`), other sources from `qcld_wpbot_core/kb_sources`, "sync everything" job.
- `Knowledge\Kb_Migration`: moves WPBot's `rag_documents` rows, one piece each, keeping old vectors whose size matches the model.
- Functions: `qcld_wpbot_core_kb_search()`, `qcld_wpbot_core_kb_context()`, `qcld_wpbot_core_kb_store()`, `qcld_wpbot_core_kb_remove()`.
- Embeddings catalogue: Gemini `gemini-embedding-001` at 3072 dimensions and Voyage `voyage-4` (what WPBot stored before), OpenRouter embeddings.

### chatbot rebuild M2: AI client
Additive; nothing existing changes behaviour.
- AI client: `Provider_Client::stream()` writes answers as they arrive (server-sent events) for every provider format (OpenAI-compatible, Anthropic, Gemini), with usage, truncation, refusals and errors classified like `send()`. Uses WordPress' HTTP API (`requests-request.progress`), so proxies and certificates still apply.
- AI client: `Provider_Client::embed()` (OpenAI, Gemini, Mistral, Voyage, Ollama) and `Provider_Client::list_models()`.
- New `Embeddings` catalogue (models and vector sizes), filter `qcld_wpbot_core/embedding_providers`.
- Providers: DeepSeek and Ollama (owner's server, OpenAI-compatible `/v1`, no key).
- `Request`: optional explicit `temperature` (default unchanged: by mode). Included in the cache fingerprint only when set.

### Permissions: no Menu Access link
- Permissions: areas that are not on the grid yet no longer link to `admin.php?page=wpbot-menu-capabilities`. That old Menu Access page has been replaced by Permissions, and WPBot Free never had it, so every "Open Menu Access" link went to the wrong page. They now say "Only administrators can change access to this area for now. It moves here when the module is updated."



### Business Context: how to start
- Overview: two clear ways to start instead of one button at the top. **Let AI write it** says what AI reads ("40 pages and 5 other data sources", no typing needed first) and, without an AI key, says so with a "Set up AI" link; with nothing to read, it says to publish pages or connect a source. **Write it yourself** opens Your business. Once there is a summary: "Check my summary" and "Update it from my website with AI".
- Your business: the AI button shows only before there is a summary, as a short hint.
- Documents: says that AI must be set up first when it is not.
- The website source reads "40 pages" (products only when there are some).

### Business Context layout
- **WPBot > Business Context** now uses the shared WPBot layout (`Admin\Shell`: the host's header and a left menu with the purple highlight, like the ChatBot and AI Marketing pages), split into short sections: Overview (explanation, "Build with AI", progress, "Used by"), Your business, Facts & rules, Customer questions, Documents, Data sources and Settings. Each section has its own address (`&tab=`); the menu switches in place.
  - Lists (products, strengths, questions, words, facts, never say) are tag inputs; one "Save changes" bar on the editing sections.
  - Data sources: missing ones first as cards with their set-up button; sources in use fold into one line. Documents: summaries open on demand.
  - Buttons and switches in the host's brand colour.

### Business Context
- **WPBot > Business Context** (`Context\Business_Context_Page`), after AI Settings: one shared screen where the owner tells WPBot about the business once, for every AI feature. Explanation at the top; the summary is built with AI (cost shown first, using the first module whose AI is ready, filter `qcld_wpbot_core/context_ai_modules`), then edited and saved. The Site Context data (option `qcld_wpbot_core_context`) carries over.
  - New summary fields **Facts to always get right** and **Never say**: in every prompt (`Context::text()`), kept when the AI builds the summary again.
  - **Data you already have** (`Context\Context_Sources`): website, WooCommerce products, chatbot knowledge base, customer chat questions, competitors, Brand & Business, plus what modules add (filter `qcld_wpbot_core/context_sources`). A missing source says why it helps and links to where it is set up. Filter `qcld_wpbot_core/context_brand_url` for the Brand & Business link.
  - Permission row **Business Context** (section `context`; View, Use, Manage settings).
  - REST `wpbot-core/v1/context` (`/scan`, `/summarize`, `/save`, `/settings`, `/knowledge`).
  - Plain JS on `wp.element` (`assets/js/business-context.js`), no build step.
- **Fill-in notice** (`Context\Context_Notice`) on AI Marketing, AI Writer, SEO & AI Search and Social Media (filter `qcld_wpbot_core/context_notice_pages`) until the context is saved once; "Not now" hides it per user (user meta removed on uninstall).
- **Your documents** (`Context\Context_Documents`): upload up to 10 files of 10 MB (PDF, DOCX, TXT, MD, CSV). Each is read once with the shared readers (`Library\Document_Text`; a PDF is sent to the AI provider when it reads PDFs), summarised by AI (cost shown first; personal data removed from text before the call), and the file is deleted. The summary is shown and editable, feeds the business summary (it becomes out of date, so the screen offers to build it again) and every prompt (`Context::text()`). Option `qcld_wpbot_core_context_docs`, removed on uninstall. Routes `/context/docs` (upload), `/context/docs/{id}` (edit), `/summarize`, `/delete`.
- `Context::saved()`, `Context::ai_module()`.
- Competitor suggestions read the business context.
### CR-15: imports for Brand & Business
- `Library\Page_Reader::read( $url )`: reads one page the owner named. It respects robots.txt (rules for WPBot, then `*`; cached a day), refuses private addresses (`wp_safe_remote_get`), and applies a 15 s timeout, a 2 MB cap and a User-Agent that names WPBot. It returns the title and readable text (scripts, menus, forms, header and footer removed; 40,000 characters at most). Filter `qcld_wpbot_core/page_reader_args`. `Page_Reader::html_to_text()` and `clean_text()` are public.
- `Library\Document_Text::read( $path, $name )`: text from .docx (PHP zip), .txt, .md and .csv (Windows-1252 converted to UTF-8), with no new library.
- AI requests carry **PDF documents** like images (`application/pdf`, up to 10 MB), sent in each provider's own format. `Providers::reads_pdf( $id )` lists OpenAI, Claude, Gemini and OpenRouter (filter `qcld_wpbot_core/providers_reading_pdf`).
- `qcld_wpbot_core_voc_add( $phrases, $source = 'import' )`: adds approved phrases to the voice-of-customer bank (redacted; repeats raise the weight). New source "Imported from your content".
- Unit test `ImportReadersTest`.

### Business Profile, round 3 I
- **Google Business Profile** (`Connections\Business_Profile`), through the owner's Google connection:
  - accounts and locations (cached an hour);
  - a location's profile: name, address, phone, website, hours, special hours, category, place ID;
  - reviews, and a reply posted only on the owner's click (`reply()`);
  - performance: calls, website clicks, direction requests, views; and the searches that found the profile.
  - `status()` is off, not_connected, reconnect, pending or connected. "Pending" means Google hasn't given the owner's Cloud project API access yet; `explain()` gives the access-request link.
- **Scope:** `business.manage` (no read-only scope exists) is asked for only when a module turns Business Profile on (`qcld_wpbot_core/business_profile_enabled`), like the Google Ads exception.
- **Google:**
  - new endpoint names `gbpaccount`, `gbpinfo`, `gbpreviews`, `gbpperf`;
  - `Google::request( $method, ... )` for PUT (`api()` now calls it);
  - Business Profile errors never flag the Search Console connection.
- `review_link( $place_id )`.

- **Google's organic results** as an optional keyword operation: `Keyword_Data::research( 'serp', $search )`, with position, address, title and domain.
  - DataForSEO implements it (`serp()`, Live Regular, priced at $0.002 a search in `qcld_wpbot_core/keyword_prices`); other providers say it isn't offered.
  - Same budget, spend and health checks as other paid lookups; cached 30 days; never stored as keyword volumes.

### free data, round 3 B
- **Bing (free) keyword data** (`Keywords\Providers\Bing_Free`):
  - weekly Bing impressions (GetKeywordStats) become "Bing searches a month" and a monthly trend;
  - related searches come from GetRelatedKeywords;
  - free, never counted as paid, labelled "Bing (free)".
  - `Keyword_Keys::for_op()` falls back to it for volumes and ideas when no paid provider and no Keyword Planner is set (`Keyword_Keys::free()`, filter `qcld_wpbot_core/free_keyword_data`).
  - WPBot Core keeps no Bing key: a module supplies the call through `qcld_wpbot_core/bing_webmaster_call`.
- **YouTube search** (`Connections\YouTube`, `qcld_wpbot_core_youtube_search()`):
  - videos for a search, with channel, date and views, through the owner's Google connection (read-only), cached 7 days;
  - the permission is asked for only when a module turns it on (`qcld_wpbot_core/youtube_enabled`);
  - quota and "API not enabled" errors are explained.
- **Google:** errors keep Google's own reason (`reason` in the error data). `Google::api()` takes an optional fourth argument `$mark` (default true); optional APIs pass false, so a refusal there never flags the Search Console connection.
- PHPUnit: `BingFreeTest`.

### context
- **Site Context** (`Context\Context`, additive, no version bump). One shared, short profile of the business for every module, built in layers:
  1. **site scan** (`Site_Scan`): database only, no AI;
  2. **facts modules add** (filter `qcld_wpbot_core/context_facts`), plus the shared competitor list, the voice of customer bank (`qcld_wpbot_core_voice_of_customer()`) and, when it exists, AI Writer's planned Business Profile (`qcld_wpbot_core_profile`, text fields only; owner facts win);
  3. **the chatbot's knowledge base** (`Knowledge`, through the host's existing `get_knowledge_search` / `get_knowledge_writer`; "build" is a job, step `core_context_knowledge_add`);
  4. **customer questions** from chat sessions (`Customer_Questions`, opt-in, through `Chat_Source`, redacted);
  5. **AI summary** (`summarize( $module )`, feature `context_summary`), which includes 3–5 focus ideas, each with its source.
- Owner edits are kept, and the weekly refresh never overwrites them. A switched-off layer is forgotten at once.
- Public functions: `qcld_wpbot_core_context()`, `qcld_wpbot_core_context_text()`, `qcld_wpbot_core_context_refresh( $module )`, `qcld_wpbot_core_context_post_ids()`.
- Action `qcld_wpbot_core/context_changed`; filter `qcld_wpbot_core/context_important_posts`.
- Option `qcld_wpbot_core_context` (autoload off) and cron `qcld_wpbot_core_context_weekly`, both removed on uninstall.
- PHPUnit: `ContextTest`.

## 0.15.0 (round 3, P4: Experiments service)
- **Experiments service** (`src/Experiments/`): one engine for A/B tests across modules. Tables `qcld_wpbot_core_experiments`, `_experiment_variants`, `_experiment_stats` (daily counts per variant and metric, no personal data) and `_technique_results`; schema version 3.
- Methods: split per visitor (sticky), before and after (search titles; labelled "Less reliable"), by time or channel (labelled "Indicator"). One running test per page.
- **Cache-safe splitting:** every variant is in the page, hidden by CSS; a small inline script in `<head>` picks the visitor's variant before the body is painted (no flicker). The control shows without JavaScript.
- Suggested privacy policy text (Settings → Privacy) describes the `qcx_a` cookie.
- **Consent** follows Site Insight's consent mode (filter `qcld_wpbot_core/experiments_consent_mode`) and the WP Consent API. Without consent nothing is stored or counted.
- **Measurement:** a public beacon `wpbot-core/v1/experiments/beacon` (views, impressions, clicks, calls to action, scroll, engaged time; running tests only; rate limited), WooCommerce add to cart and orders, and leads through `do_action( 'qcld_wpbot_core/experiment_goal', 'leads', $post_id )`. Other sources use the filter `qcld_wpbot_core/experiment_counts`.
- **Reliability:** a two-proportion z-test against the control, with the level split between versions (Bonferroni); a minimum sample per version; a duration estimate from traffic; "Not enough data yet", "Not enough traffic" and "No clear difference" in plain words. Never a fake winner. Each test has a maximum run time; the winner is applied automatically or by click.
- **Learning:** wins, losses and ties per technique, kind of copy and reader stage.
- **Time and channel tests** (social versions): tracked links `qcld_wpbot_core_experiment_link()` (`?qcx_s=` counts `link_clicks`, nothing stored about the visitor) and an "Indicator" assessment that names the version ahead once enough clicks are in, never a winner, and is never applied automatically.
- When a test starts or ends, the tested pages' post cache is cleaned and `qcld_wpbot_core/experiments_changed` fires, so page caches can purge their copies.
- API: `qcld_wpbot_core_experiment_create/start/stop/apply/record/markup/estimate`, `qcld_wpbot_core_experiment()`, `qcld_wpbot_core_experiments()`, `qcld_wpbot_core_experiments_running()`, `qcld_wpbot_core_technique_results()`, `qcld_wpbot_core_technique_winners()`. Actions `qcld_wpbot_core/experiment_apply` and `qcld_wpbot_core/experiment_switch`. REST `experiments`, `experiments/{id}`, `/stop`, `/apply`, `experiments/learning` (module-scoped).

## 0.14.0 (AI Writer round 3, P1: persuasion foundations)
- **Persuasion Kit** (`Persuasion\Kit`, table `qcld_wpbot_core_kit`, schema 2): the owner's real proof in 13 types (review, testimonial, customer count, case study, certification or award, media mention, years in business, free offer, guarantee or return policy, offer or deadline, founder story, values, local identity). Reviews and testimonials carry "permission to quote"; an offer needs its end date and is never returned for writing after it; live WooCommerce price, regular price, sale end and stock per product. API `qcld_wpbot_core_persuasion_kit()`, `qcld_wpbot_core_kit_save()`, `qcld_wpbot_core_kit_delete()`; action `qcld_wpbot_core/kit_changed`.
- **Technique library** (`Persuasion\Techniques`): one PHP data file per technique in `src/Persuasion/techniques/` (29 entries, including "No specific technique"), with plain label, tooltip method name, "why this works", where it fits and must not be used, AI instructions, examples, proof needed and edition. Schema validation refuses NLP, hypnosis, subliminal and fake fear-of-missing-out instructions and trademarks in labels. Filter `qcld_wpbot_core/techniques`. API `qcld_wpbot_core_techniques()`, `qcld_wpbot_core_technique()`. **Reader stages** (`Persuasion\Stages`, five awareness levels) with mapping from search intent and content type: `qcld_wpbot_core_reader_stages()`.
- **Voice of customer** (`Persuasion\Voice_Of_Customer`, table `qcld_wpbot_core_voc`): sources by filter `qcld_wpbot_core/voc_sources` (WooCommerce reviews and kit reviews here; modules add more), every text redacted with `Privacy\Redactor` before storing and again in the AI grouping request; background job steps `core_voc_collect` and `core_voc_group` (grouping only on request, with an estimate). API `qcld_wpbot_core_voice_of_customer()`, `qcld_wpbot_core_voc_refresh()`.
- **Honesty checks** (`Persuasion\Honesty`, `qcld_wpbot_core_honesty_check()`): invented proof, fake urgency, expired deadline, price mismatch, quote without permission, engagement bait.
- REST `wpbot-core/v1/kit`, `kit/{id}`, `techniques`, `voc`, `voc/refresh`, `voc/{id}` (module-scoped levels).
- Uninstall drops the two new tables and `qcld_wpbot_core_voc_state` (with the existing opt-in rule).
- PHPUnit: `PersuasionKitTest`, `TechniqueLibraryTest`, `HonestyTest`, `VoiceOfCustomerTest`.

## Unreleased (competitor-focus)
- **Competitor suggestions take the owner's brief** (`Competitors\Suggest`, `qcld_wpbot_core_suggest_competitors()`). Two optional arguments, additive:
  - `focus`: the product, service or topic to compete on (plain text, up to 120 characters);
  - `kind`: `any` (default), `local`, `online` or `content`.
  - Both go into the AI prompt, and the result echoes them back as `focus` and `kind`. Without them, suggestions work exactly as before (AI Writer is unaffected).
- New helpers `Suggest::focus()`, `Suggest::kind()`, `Suggest::brief()` and the constant `Suggest::KINDS`. PHPUnit: `CompetitorsTest::test_brief`.

## Unreleased (google-ads-no-developer-token)
- **No developer token** (`Connections\Google_Ads`). Google retired developer tokens on 9 September 2026; API access now belongs to the Google Cloud project of the owner's OAuth app.
  - The connection is on with just the customer ID (and the manager ID if used).
  - No `developer-token` header is sent: Google ignores it now and will reject it in a future API version.
  - A stored token is deleted at the next save, and `status()` no longer returns `token_hint`.
- **Clearer access errors:**
  - Test access only (`CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION`, or `ACTION_NOT_PERMITTED` before v25): apply for Explorer access.
  - Keyword Planner refused: Basic or Standard access is needed, after brand verification.
  - Both point to the project's Google Ads API Overview page in Google Cloud Console.

## 0.13.0 (AI Writer round 2: images on AI requests)
This version also carries the SEO & AI Search round 2 and uninstall changes listed under "Unreleased" below (merged into `dev` before it).

- **Images on AI requests.** `Request::make()` takes an optional `images` argument (up to 4; PNG, JPEG, WebP or GIF; base64; 5 MB each; anything else is left out). They go with the last user message in each format: OpenAI and OpenRouter (`image_url` data URLs; `input_image` on the Responses API), Anthropic (`image` blocks with a base64 source) and Gemini (`inline_data`). Requests without images are sent exactly as before and keep their cache fingerprint. Used by AI Writer Pro to read a pasted ad screenshot. Unit test: `RequestImagesTest`.

## Unreleased (uninstall fix)
- **Uninstall:** with "Delete data on uninstall" on and no host left, the keyword map and topic tables (`qcld_wpbot_core_keyword_map`, `qcld_wpbot_core_topics`) are now dropped with the others. A unit test checks the drop list against `Schema::all_tables()` and `Seo_Schema::all_tables()`.

## Unreleased (seo round 2)
- **Google Keyword Planner (R5).**
  - **Connector:** `Connections\Google_Ads::planner()` calls only `generateKeywordIdeas` and `generateKeywordHistoricalMetrics`. These are read-only planning data; nothing in the Ads account changes.
    - The reporting allow-list adds Google's `geo_target_constant` and `language_constant` lookup lists.
    - One shared, quota-counted request helper.
    - A clear message when the developer token lacks Basic or Standard access. Google's access-levels page lists Keyword Planner among the services Explorer access cannot use.
  - **Provider** (`Keywords\Providers\Keyword_Planner`, id `google_ads_planner`):
    - Supplies the volume (12-month average), a 12-month trend (oldest first), competition (level and 0–100 index as 0–1), the top-of-page bid range (low and high) and the average CPC.
    - Close variants share their keyword's numbers.
    - Ideas come from a seed keyword. Ideas for a site come from Google's site seed and are marked `site_ideas`, with no position: they are not rankings.
    - No backlinks, no cost per keyword. Places and languages are looked up once and cached (`qcld_wpbot_core_ads_constants`).
  - **Source per operation** (`Keyword_Keys::for_op()`):
    - Keyword Planner supplies volumes and ideas when it is turned on (filter `qcld_wpbot_core/keyword_planner_enabled`, set by SEO & AI Search Pro) and Google Ads is connected.
    - The paid provider supplies domain keywords (rankings) and backlinks.
    - The paid budget, balance and health never apply to Keyword Planner.
    - `qcld_wpbot_core_keyword_provider()` now describes the volumes source and adds `planner`, `rankings` and `backlinks`.
  - **Keyword data and Vault columns** (additive): `competition_level`, `bid_low` and `bid_high` on keyword data; `trend`, `competition`, `bid_low` and `bid_high` on the Vault.
    - Vault filters: `trend`, `competition` and `min_volume`. Vault order: `bid_high`. `google_ads_planner` counts as a real source.
  - `Keyword_Data::forget()` drops cached numbers, so monthly refreshes ask again.
  - `Keyword_Data::trend_direction()` returns rising, steady or falling from the last three months against the first three.
- **Shared competitor list (R2), `Competitors\Competitors`.**
  - Stored in option `qcld_wpbot_core_competitors` (autoload off, removed on uninstall). Up to 20 domains, each with `domain`, `reason`, `source` and `added_at`.
  - Domains are cleaned from URLs or hosts. IP addresses, localhost and the site itself are refused.
  - Action `qcld_wpbot_core/competitors_changed`.
- **AI competitor suggestions, `Competitors\Suggest`.**
  - The module's AI names direct competitors, using web search when the model can.
  - Filter `qcld_wpbot_core/competitor_candidates` adds more candidates; filter `qcld_wpbot_core/competitor_context` adds facts about the site (no personal data).
  - Every candidate is verified before it is shown:
    - Marketplaces, directories, social networks and large general sites are dropped (filter `qcld_wpbot_core/competitor_skip_hosts`).
    - The site must load with status 200–399 on its own domain. The home pages are checked in parallel, with an 8-second timeout, a safe URL check and the WordPress proxy settings.
  - Filter `qcld_wpbot_core/competitor_check_url` sets the address that is checked (used by the tests).
  - Nothing is saved until the owner saves.
- **Public functions:** `qcld_wpbot_core_competitors()`, `qcld_wpbot_core_suggest_competitors( $args )` and `qcld_wpbot_core_save_competitors( $items )`. Callers check the user's permission before saving.

## Unreleased (ai-setup-clarity)
- Copied keys arrive turned on: when the host reports every copied provider as off (WPBot Pro's own switches), the host's active provider, or else the first copied provider with a key, becomes the primary with the host's model or the provider's default. Other copied providers keep their keys and stay off. "Copy again" never changes a set the owner saved.
- `owner_saved` flag per module set (set by `Keys::update()`); `Keys::repair_unsaved()` runs once on `admin_init` (option `qcld_wpbot_core_ai_setup_repaired`) and turns a provider on in copied, never-saved sets that ended up with none. Owner-saved sets are never changed.
- `Keys::public_view()` adds `status` per provider (`ready`, `off`, `failing`, `no_key`), `status_reason`, `owner_saved` and `imported_summary` ("Copied from WPBot Pro > AI Settings on {date}. {Provider} is on as your main AI."). Every existing field is unchanged.
- New `AI\AI_Readiness::check( $module )` and `qcld_wpbot_core_ai_readiness( $module )`: `status` (`ready`, `no_key`, `not_enabled`, `no_model`, `failing`, `budget_reached`), `cause`, `message`, `action` (`set_up`, `turn_on`, `pick_model`, `update_key`, `add_funds`, `raise_budget`, `wait`), `action_label`, `provider`, `url` (the module's AI settings page, filter `qcld_wpbot_core/ai_settings_url`) and `warning` (the backup is answering for a failing primary). REST `GET /wpbot-core/v1/ai-readiness/{module}` (View level); the keys view includes `readiness`.
- Shared notice: `AI_Readiness::notice_html()` / `admin_notice()` for PHP screens, and the script `qcld-wpbot-core-ai-readiness` (plain JS on `wp.element`, registered on `admin_enqueue_scripts`) exposing `window.qcldWpbotCore.AiReadyNotice` and `window.qcldWpbotCore.aiDisabledReason`, with the style of the same handle.
## Unreleased (seo-followups)
- Google Ads, read only (S13, `Connections\Google_Ads`): the owner's developer token (encrypted, masked), customer id and optional manager id; the `adwords` scope (Google Ads has no read-only scope) joins the shared Google connection only after the owner turns the connection on; the only call is the reporting method `googleAds:search` with a SELECT on `search_term_view`, `keyword_view`, `customer` or `campaign`; quota counter `google_ads` (2,800 a day, under Explorer access's 2,880). Filters `qcld_wpbot_core/google_ads_api_version` (default v26; v21 is retired) and `qcld_wpbot_core/google_endpoint` (`googleads`).
- Keyword Vault (S14): table `qcld_wpbot_core_vault` on the SEO migration track; `Vault\Vault` with statuses researched, targeted, ranking (real rank data only) and archived; numbers kept only with a real source; targeted keywords without a page are planned entries in the shared keyword map (`vault-{id}`). Public API `qcld_wpbot_core_vault_query/get/add/update/delete`, actions `qcld_wpbot_core/vault_changed` and `qcld_wpbot_core/vault_rank_changed`.

## Unreleased (seo-ai-search)
Additive changes from the SEO & AI Search build (branch `feature/seo-ai-search`); the version constant is unchanged, the AI Writer build owns releases.
- Google connection: scopes list with the filter `qcld_wpbot_core/google_scopes` (read-only scopes only), granted scopes recorded, `has_scope()` and `missing_scopes()` so a module can ask the owner to reconnect, `api()` takes an endpoint base (`searchconsole`, `analyticsdata`, `analyticsadmin`), Google Analytics property saved with the connection.
- `Connections\Search_Console`: `rows()` (paging with `startRow`, dimension filters, data state, search type; not cached), `sitemaps()`, `inspect()` (URL Inspection).
- `Connections\Analytics`: GA4 properties, key events and Data API reports (read-only).
- `Connections\Quota`: per-API request counters per day and minute (filter `qcld_wpbot_core/quota_limits`); jobs get a retryable error before a limit.
- `Storage\Seo_Schema`: own migration track (`qcld_wpbot_core_seo_db_version`); table `qcld_wpbot_core_keyword_data`.
- Keyword data on the owner's own key (`Keywords\`): provider interface with DataForSEO (Google Ads volumes, ideas, ranked keywords, backlinks; "login:password"), Keywords Everywhere (credits) and Semrush (API units); filters `qcld_wpbot_core/keyword_providers`, `qcld_wpbot_core/keyword_prices`, `qcld_wpbot_core/keyword_endpoint`.
- `Keywords\Keyword_Keys` (option `qcld_wpbot_core_keyword_keys`, autoload off): provider, encrypted key (masked, never returned), monthly budget and spend, balance, health; bold notice for a refused key or empty balance in the same shape as AI key notices.
- `Keywords\Keyword_Data`: cached reads (never cost anything), estimates before each lookup, 30-day cache per keyword, country and language (keywords without data cached too), monthly budget, batched lookups in the job queue (step `core_keyword_lookup`), ideas, domain keywords and backlinks (cached 30 and 7 days); `Keywords\Countries` (Google Ads location codes; default from the site locale).
- Public API: `qcld_wpbot_core_keyword_data( $keywords, $args )` (cached data for AI Writer) and `qcld_wpbot_core_keyword_provider()`. REST `/wpbot-core/v1/keyword-data` and `/keyword-data/balance` (Settings level of the calling module).

## 0.12.0 (CR-2: one primary and one secondary AI provider)
- `AI\Keys`: at most two providers are on per module, a primary (`active`) and an optional `secondary` that is tried only when the primary fails (bad key, no credit, rate limit, outage, as before). Every other provider keeps its key and model but stays off. `call_order()` returns at most `[primary, secondary]`.
- `Keys::update()` takes `secondary`. Turning a provider on fills the primary, then the secondary; a third is refused with `qcld_wpbot_core_two_providers` (HTTP 400) and nothing is saved. Turning the primary off promotes the secondary. A provider switched off in the same change is never made primary or secondary. `fallback` is now derived (true when a secondary is set); `fallback => false` removes the secondary.
- Existing sites are converted on first read: the main provider stays primary; if fallback was on, the first other enabled provider becomes secondary; the rest are switched off with keys kept. Copying keys from the host again keeps the owner's choices.
- `public_view()` and `GET /wpbot-core/v1/keys/{module}` return `secondary`; `POST` accepts it.
- The key test (`POST /keys/{module}/test`) can check a provider that is off, so a key can be tested before it is chosen.

## 0.11.0 (M13 Authority and reach: shared map read API finalised)
- `Map\Topic_Map`: `all()`, `children()`, `delete()` (owner action; pages lose the topic, subtopics move up), `coverage_for()` (covered: 3+ live pages or a live pillar and one more; thin: 1-2; planned: drafts or planned pages only; missing: nothing), `refresh_coverage()` (skips locked topics), `links_to()`, `missing_links()` (pillar to every live page of the topic and back).
- `Map\Keyword_Map`: `set_topic()` (automatic moves keep manual or locked pages; a manual move marks the page manual, so a regroup keeps it), `unmapped_posts()` (published pages with no main query, for a backfill).
- Fix: `Topic_Map::pages()` and the page counts in `topics()` count main entries only (supporting searches were counted as extra pages).

## 0.10.0 (shared SEO adapter, request R-1 from SEO & AI Search)
- `Seo\Seo_Adapter`: `detect()` (Yoast SEO, Rank Math, All in One SEO, SEOPress, Slim SEO, The SEO Framework; filter `qcld_wpbot_core/seo_plugin`), `active()` (writable: the first three), `label()`, `outputs_schema()`, `read_field()` / `write_field()` for title, description, focus keyword, noindex and canonical in each plugin's own storage (All in One SEO through its model when available), `write_meta()`.

## 0.9.0 (M11: web search)
- `Request` takes `web_search`; OpenAI uses the Responses API with the `web_search` tool, Anthropic Claude the `web_search` tool, Gemini `google_search` grounding and OpenRouter `:online` models. Cited pages come back in `Response::sources` (also cached). Calls that need web search use only providers that support it, or fail with `qcld_wpbot_core_ai_no_web_search` and a clear message.

## 0.8.0 (M8 Pro power)
- Job budgets: a job's budget can be held by its parent (a bulk job and its articles share one budget); `Job_Store::spent()`, `budget_holder()`, `set_budget()`, `pause_for_budget()`; the runner pauses before a step once the budget is reached; `POST /wpbot-core/v1/jobs/{id}/budget` raises it and resumes paused jobs (children included). `parent_id` on jobs.
- Steps run as the job's owner, so WP-Cron (no logged-in user) has that person's rights, checked again at run time. Fixes drafts failing when a bulk job ran with no browser open.

## 0.7.0 (CR-1: shared keyword and topic map, brief 7.10)
- Tables `qcld_wpbot_core_keyword_map` (page or planned page → main and supporting searches, topic, source ai/manual/search_console/title, locked) and `qcld_wpbot_core_topics` (name, parent, pillar page, coverage covered/thin/missing/planned, source, locked); forward-only.
- `Map\Keyword_Map`: set_post(), set_planned(), attach_planned(), remove_planned(), forget_post() (on deleted_post), main_query(), posts_for_query(), entries(), normalise(). Manual or locked entries are never overwritten by automatic updates. `Map\Topic_Map`: ensure(), get(), find(), topics() with page counts, pages(), update(). Actions `qcld_wpbot_core/keyword_map_changed`, `qcld_wpbot_core/topic_map_changed`.

## 0.6.0 (brief 2.4: admin layout)
- Shared admin shell `Admin\Shell` for every module: host page header, WordPress's notices marker, a left menu inside the page (white rounded panel, icon and label per item, the current item a filled pill, in the look of WPBot's AI Marketing screen) and the content area. Items are real links with their own URLs; a single-page app takes over clicks through the cancelable `wpbot-shell:navigate` event and the address and back button still work (`assets/js/shell.js`, `window.wpbotShell`). Count badges, inactive "Pro" items, visible keyboard focus, and a select menu on narrow screens. Colours from the host's brand values.

## 0.5.0 (M7 Visitor questions and Topic Finder)
- Shared Google connection through the owner's own OAuth client (`Connections\Google`): Client ID and encrypted secret, consent with a one-time state, encrypted tokens with refresh, revoke on disconnect, failing state for bold notices. Read-only Search Console scope.
- `Connections\Search_Console`: properties, property matching for this site, Search Analytics queries cached for a day.
- `Connections\YouTube_Key`: the owner's YouTube Data API key, encrypted and masked.
- `Privacy\Redactor`: removes emails, phone numbers, card numbers, street addresses, postcodes, links with personal paths and chat names (filter `qcld_wpbot_core/redact_patterns`); unit-tested with fixtures.
- REST `/connections/google`, `/connections/google/connect`, `/connections/google/disconnect`, `/connections/google/sites`, `/connections/youtube` (administrators).

## 0.4.0 (M4 Improve existing content)
- Content Library items keep backslashes in titles, content and data (input is slashed before `wp_insert_post()`, which unslashes it).

## 0.3.0 (M3 Edit-screen writing)
- Content Library items API (`Library\Items`): create, update, get, query and delete private items with revisions.

## 0.2.0 (M2 Write something new)
- Shared stock image keys (Pexels, Pixabay, Unsplash switch) in `qcld_wpbot_core_connections`, encrypted and masked; REST `/connections/stock` for administrators.
- Jobs waiting for owner input (payload `awaiting`) are not resumed by the generic Resume; progress reports `awaiting`.

## 0.1.0 (M1 Foundations)
- Newest-copy loader, host adapter contract, schema with forward-only signature upgrades.
- AI client for OpenAI, Anthropic Claude, Google Gemini, OpenRouter, xAI Grok, Mistral and custom OpenAI-compatible endpoints.
- Per-module keys encrypted at rest (libsodium), copied once from the host's main AI settings, masked in every response.
- Failing-key status with plain-language cause and fix; cleared after the next successful call.
- Usage log with cost estimates, monthly budgets per module, result cache.
- Job queue with atomic step claims, attempt IDs and expiring locks; browser runner (REST tick) and WP-Cron runner.
- Suite-wide permissions grid (sections × levels × roles) applied through `user_has_cap`; WPBot > Permissions screen with presets.
- Content Library: private `wpbot_content_item` post type and content packages table.
