# Changelog

## Unreleased (lead capture plan, step 1)
- **Lead source on chatbot leads:** `qcld_wpbot_chat/lead_captured` takes an optional `source` (greeting, chat form, after a helpful answer, thumbs up, Email me this answer, chat transcript, exit survey, email subscription, Send us a message, callback, live chat message, AI Action, conversational form, store, support ticket; `Capture\Chatbot::sources()`). The contact gets a "Source: …" tag next to its channel tag, a `chat_source` attribute, and the source in its `chat_lead` event. Unknown sources are ignored; `after_answers` (an earlier name) maps to `after_help`.
- Tests: `ChatbotCaptureTest` (known and unknown sources, every source has a label).

- **Risky addresses (lead capture plan, step 4):** a chatbot lead with `email_status` = `risky` (temporary, role or catch-all address) gets the tag "Email: risky (not emailed)" and is kept as a contact even when it opted in, so it is never emailed unless the admin chooses. `email_status` is also stored as an attribute.
- **Exit survey answers:** a lead's `answer` becomes an "Exit survey: <answer>" tag (system tag `exit_<answer>`) and the `exit_answer` attribute.
- **Review fixes (R15, R16, R17):**
  - Exit survey tags only for answers the owner configured: the new filter `qcld_wpbot_marketing/exit_answers` (labels, passed by the chatbot module), else the chatbot's saved setting `qcld_wpbot_lead_settings['exit_answers']` (comma or newline separated; only the option is read, never chatbot tables). At most 6 (`Capture\Chatbot::exit_answers()`, `MAX_EXIT_ANSWERS`); the tag uses the configured label. Any other answer makes no tag and no `exit_answer` attribute, so visitors can't create tags.
  - Consent first: a lead without `consent`, or with an unknown value, is now a contact request (`contact`), never a subscription. Senders that subscribe pass `consent` = `marketing` (the chatbot module and the backfill do).
  - A later capture whose `email_status` is `valid` or `verified` removes the contact from the "Email: risky (not emailed)" tag (new `Audience\Lists::system_id()` finds the tag without creating it; `Capture\Chatbot::clears_risky()`).
  - The `store` source is labelled "Shop: back-in-stock or cart email".
  - Tests: `ChatbotCaptureTest` (configured answers only, at most 6, filter over setting, missing consent is `contact`, risky cleared by valid or verified, store label).
## 2.0.0-dev.1 (in development)

MK0 Foundations of the rebuilt AI Marketing (plan: https://github.com/qcld/botmaster/blob/feature/ai-marketing-v2/docs/ai-marketing/PLAN.md).

- Newest-copy loader, module boot and run modes (essentials, master, off) read from the host.
- Host contract (`Host\Host_Adapter`, `Host\Lead_Source` for the chatbot's saved subscribers).
- New tables `qcld_wpbot_mk_*`: contacts, identities, consents, lists, memberships, events, templates, campaigns, messages (atomic claim), journeys, journey runs, suggestions (Approval inbox), activity log, suppression, legacy map.
- Copy of the old AI Marketing data (`wpbot_crm_*`): background job, idempotent, merges by email, opt-outs always win, nothing resumes sending; the old tables are never changed.
- Old email links (`?wpbot_crm=o|c|u|v`) keep working; new links `?wpbot_mk=…`.
- REST `wpbot-marketing/v1`: status, settings, migration.
- Admin page in WPBot Core's Shell with the React app; Master items shown as previews outside Master mode.
- Uninstall helper: keeps all data unless the last host is uninstalled and the owner opted in; never touches `wpbot_crm_*` or `wpbot_subscription`.
