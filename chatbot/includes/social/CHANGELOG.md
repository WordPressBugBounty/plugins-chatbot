# Changelog

## 0.2.8 (unreleased)
### Removed
- Automator (owner, 2 December 2026: "remove automator completely from WPBot free and pro"): the Automator trigger and action (`Integrations\Automator`, `Integrations\Automator\Social_Action`, `Social_Trigger`) and the "From Automator" source label. Posts made by old workflows keep their content; the Posts list no longer names their source.

## 0.2.7 (unreleased)
### Fixed
- The one-minute tick (`qcld_wpbot_social_tick`) ran on every site, every minute, even with no accounts and nothing to post (customer report, 1 December 2026: 1,440 cron saves a day and "could_not_set" errors in the log). It now runs only while a post needs it:
  - `Scheduler::hook()` no longer schedules it on every request.
  - `Scheduler::ensure()` schedules it when a post is scheduled (`Post_Store::create()`), when the owner retries, posts now or reschedules (`Target_Store::owner_action()`), and on `kick()`.
  - At the end of each tick, `Scheduler::stop_if_idle()` removes it when no target is scheduled, retrying, queued, sending, unknown or reconciling (`Target_Store::has_work()`).
  - Safety net: the daily check (`qcld_wpbot_social_daily`) schedules it again when a post is waiting and nothing is scheduled, and so does Social starting again after a pause.
  - Updating sites: schema 2 removes the tick when nothing is waiting (`Schema::upgrade_steps()`).
- When the host switches Social off (mode `off`: switched off, or the license paused), Social removes its cron events. Data is kept.
- With a `pre_schedule_event` filter that refuses the tick, nothing breaks: the tick is simply never scheduled.
### Changed
- Loader version 0.2.7.
- Tests: `TickScheduleTest`.

## 0.2.6
### Fixed
- Connect › "Choose what WPBot may do": the Master-only choices (for example "Answer comments in the Inbox") never showed, because the screen checked `has_action( 'qcld_wpbot_social_pro/loaded' )` instead of `did_action()`. Reported by the WPBOT.PRO website session.
- Telegram: bots connected in ChatBot › Channels weren't shared with Social, which read only the old add-on option `tg_access_token`. `Connector::chatbot_telegram_token()` now asks the ChatBot module first, through the filter `qcld_wpbot_chat/telegram_bot_token` (server side only), and falls back to the old option.
### Changed
- Loader version 0.2.6.

## 0.2.5 (unreleased)
### Changed
- Global Inbox (owner D4): the opt-in uninstall also removes Social's items from WPBot Core's Global Inbox list (`qcld_wpbot_core_inbox_items`, sources `social_comment` and `review`, written by the Master module). Core's table and other modules' items stay.
- Loader version 0.2.5.

## 0.2.4 (unreleased)
### Added
- **Instagram Login** (support case: "Invalid Scopes: instagram_basic, instagram_content_publish"). Meta apps set up with "API setup with Instagram Login" can now connect Instagram professional accounts directly, with no Facebook Page. Needs WPBot Core with `Connections\Instagram_Logins` (https://github.com/qcld/wpbot-core/pull/89); with an older Core only Facebook Login is offered.
  - Connect screen: "How is your Meta app set up for Instagram?" (Facebook Login | Instagram Login), with how to tell them apart in the Meta dashboard. The Instagram Login steps name the redirect URI field, the Instagram app ID and secret (not the Meta app ID), and the choices `Meta_Scopes::instagram_login_options()` (`instagram_business_*`). Both Connect buttons explain the "Invalid Scopes" error.
  - Accounts connected this way have network `instagram`, kind `professional`, login `iglogin:{id}` (`Connector::IG_LOGIN`). The token stays in WPBot Core's shared record (shared with Channels); Social attaches to it and never revokes it. `Connector::release_login()` detaches on disconnect.
  - Publishing uses graph.instagram.com v27.0 with the same container flow (`Target::api()` = `instagram_login`; Bearer header, no `appsecret_proof`).
  - Health mirrors WPBot Core's refresh status (`qcld_wpbot_core/connection_status_changed`): an expired login pauses its accounts.
  - Opt-in uninstall removes Social from the shared records; records and the `instagram` app another module still uses stay.
### Fixed
- Connect Threads › Good to know said "That is enough for your own Pages"; it now says "your own Threads profile".
### Changed
- Loader version 0.2.4.

## 0.2.3 (unreleased)
### Changed
- **The Google connection is set up in Social** (owner, 12 November 2026). Connect Google Business Profile and the Master module's YouTube Shorts steps said "WPBot settings › Connections › Google", a page Social does not have. Now:
  - Accounts › Connect Google Business Profile has three steps: turn on Business Profile access (Social's own switch, option `qcld_wpbot_social_gbp_access`, through WPBot Core's `qcld_wpbot_core/business_profile_enabled`), connect Google, add your locations.
  - The new `Admin\Google_Card` shows WPBot Core's one Google connection: status (not set up, not connected, reconnect needed with the missing permissions, needs attention, connected), the OAuth client steps (redirect address with Copy, client ID and secret), Connect or Reconnect Google, and Disconnect. AI Writer and SEO & AI Search use the same connection.
  - The action `qcld_wpbot_social/google_card` ( `$purpose`: `business` or `youtube` ) prints the card, so the Master module shows it in its YouTube steps.
  - REST (`wpbot_social_settings` and `manage_options`): `GET|POST /google/connection`, `POST /google/connect`, `POST /google/disconnect`, `POST /google/business-profile`.
  - "Reconnect Google in WPBot settings" messages now point to Social › Accounts.

## 0.2.2 (unreleased)
### Changed
- Settings › Writing: Social uses the keys saved in WPBot › AI Settings (WPBot Core R3: module key sets follow AI Settings by default); the help text says so.
### Fixed
- Create post › Write with AI: "Continue with selected" stayed visible before any version was written (the results bar's `hidden` attribute was overridden by its `display: flex`), and clicking it did nothing. Elements with `hidden` now stay hidden on every Social screen; a click with nothing written explains what to do.
- Write with AI: ticking versions for networks with no connected account ended with the server's "Choose at least one account." The button now names those networks and links to Accounts, and the versions stay on the screen. Ticked versions with no text say so instead of "Tick at least one version."
- On/off switches (Settings, Accounts, and Social Pro's Inbox, Queue and Team) were plain checkboxes stretched to 36×20 px, showing as a blue box with a tick. They are now real switches in the brand colour; settings cards put one setting per row.
- QA #88: the opt-in Social uninstall ("Delete Social data", last host) also deletes the two WPBot Core options that exist only for Social: `qcld_wpbot_core_social_apps` (the owner's app IDs and encrypted secrets) and `qcld_wpbot_core_connection_status`. No other Core data is touched (`qcld_wpbot_social_core_owned_options()`).
### Changed
- Loader version 0.2.2, so WPBot Pro Master's copy is never older than WPBot Free's by version either.

## 0.2.1 (WPBot Free, unreleased; 0.2.0 was the first test build)
### Added
- Run mode: optional host interface `Host\Mode_Host::get_social_mode()` (`free` | `master` | `off`) and `Module::mode()`; `Module::MODE_FREE`, `MODE_MASTER`, `MODE_OFF`. WPBot Free reports `free`, so the core features run there. Hosts without the interface keep the Master-only rule (`get_license() === 'master'`); `Host_Adapter` is unchanged. `qcld_wpbot_social/started` now also fires in `free` mode: Master-only listeners check `Module::mode()`.
- Social's own Telegram bot: `Connector::save_telegram_bot()`, `forget_telegram_bot()`, `telegram_bot_view()` (mask only), REST `GET|POST|DELETE wpbot-social/v1/telegram/bot` (`wpbot_social_settings`). Stored in `Token_Vault` (Secret_Box, autoload off); checked with `getMe` only. `telegram_token()` uses it before the ChatBot add-on's token. "Disconnect all" removes it.
- Overview tiles on the Posts screen (`Posts\Overview`): published in the last 30 days, scheduled, waiting for you, need attention (failed, check, missed, and targets still being checked: never shown as scheduled), and published per network; from Social's own tables, no network calls; hidden for people limited to some brands.
- Uninstall host list: `Module::remember_host()` adds each host that starts Social to `qcld_wpbot_social_hosts`; `qcld_wpbot_social_uninstall_for_host()` removes the host and deletes data (and schedules) only when no host is left and the owner opted in. Sites without a list behave as before.
### Changed
- A schedule that isn't empty and isn't `YYYY-MM-DD HH:MM` (seconds allowed) is refused with a problem message instead of meaning "now" (`Composer::schedule_valid()`).
- Targets on networks that aren't registered on the site (a Master network after a move to WPBot Free) are not picked by the scheduler (`Target_Store::due_ids( $now, $limit, $networks )`): they stay scheduled, then Missed (#58) or resume when the network is back. A forced publish of such a target fails with `network_unavailable`, not "reconnect".
- Replacing or removing Social's own Telegram bot marks the channels of another bot (or of the removed bot) "needs reconnecting" (their targets wait); the REST answer has `affected` and the view `channels`; the screen asks before removing.
- Core screens name Master features (and the Master Analytics screen) only in `master` mode; in Free the tracking-tag text points to the owner's own analytics tool.
- Loader version 0.2.1.
## Unreleased (Master build)
### Added
- SM0: newest-copy loader with a WPBot Core feature check; `Network` contract with `reconcile()`; Facebook Page and Instagram (single image) adapters; Graph client pinned to v26.0 with header tokens and `appsecret_proof`; error classification (definite vs ambiguous); replay/live transports with recorded fixtures citing their sources; encrypted `Token_Vault`; `Redact`; CI (PHPCS + PHPUnit on PHP 7.4 and 8.4).
- SM1: host adapter and Master gate, storage and migrations, Accounts, Connect Facebook & Instagram, Choose Pages, Telegram and Google Business Profile, Settings › Advanced, uninstall.
- SM2: scheduler with two-phase publishing and reconcile, Create post, Posts, Calendar items, tracked links, missed-post hold, Settings › Publishing and Links.
- SM3: writing engine, Write with AI, Post yourself (WhatsApp), AI Writer bridge, auto-share, Automator trigger and action, images.
- SM4 hooks for the Master module: `network_labels`, response headers, `check_notes`, `formats`, `target_problem`, `max_images`, `video_networks`, `queue_time`, `post_saved`, Create post options, `create_tabs`, `user_brands` (`Support\Brand_Access`), `save_intercept`; Instagram carousels, Reels and Stories; Facebook multi-photo; video in Create post.
- `Posts\Composer::save_as_user()`: one save gate (approval, brand membership, Publish) for REST and bulk import; `Post_Store::query( brands )` filters the Posts screen, Calendar and REST list by brand.
- E2E helper mu-plugin routes for Master replay, writer login, Inbox and Analytics seams.

