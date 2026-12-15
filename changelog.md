# Changelog

## [0.4.8] - 2026-12-16

### Fixed
- Schedule-change notification emails showed the template's HTML tags (`<p>`, `<div>`) as
  text. Moodle's `FORMAT_*` constants are strings, so the notifier's strict comparison with the
  template's integer body format never matched and every template, the default one included,
  was escaped as plain text. Formats are now compared as integers: an HTML template is sent as
  HTML, a plain-text template is still escaped, and a Moodle-format or Markdown template is
  converted with `format_text()` in the activity's context and cleaned. Placeholder values
  (speaker name, talk title, course name, rooms, times) are escaped once for every format except
  plain text (`classes/local/notifier.php`).
- A Markdown or Moodle-format template is cleaned after its conversion to HTML. Escaping leaves
  Markdown syntax alone, so a talk title written as a Markdown link to `javascript:` became a live
  link in the message sent to every speaker on the talk. Found by the 0.4.8 release preflight
  (check 2a) before any release carried it (`classes/local/notifier.php`).
- The pending-notifications list heads its last column "Last changed"; it said "Day" over cells
  that hold the date and time of the change (`pending_notifications.php`, new string
  `lastchanged`).
- Restoring an activity now keeps its notification template's body format; the same string/integer
  comparison in `api::clean_restored_notiftemplate()` marked every restored template as HTML
  (`classes/api.php`).

### Tests
- `tests/local/notifier_test.php`: an HTML, the default, a Moodle-format and a plain-text
  template, each sent and checked for rendered or escaped tags. The first three failed on the
  unfixed code. `test_markdown_template_is_cleaned` sends a Markdown template with a
  `javascript:` link in the talk title; it failed on the uncleaned code.
- `tests/api_test.php`: `test_clean_restored_notiftemplate_keeps_known_formats`, which failed on
  the unfixed code.

## [0.4.7] - 2026-12-06

### Changed
- The course's list of schedules (`index.php`) and the pending-notifications list sort by any
  column: click a header for ascending, again for descending. The pending list sorts by title,
  time and room (start time), recipients and last change; its dismiss column does not sort.
  Both tables are core `flexible_table`s; the sort choice is kept for the rest of the session.
  The schedule grid is not a table and is unchanged.
- The module is now named in sentence case: "Conference scheduler" (plural "Conference
  schedulers"), as are the suite's other plugins in its strings, README, composer description
  and camp listing ("Conference program"), on the owner's decision of 2026-12-06. This closes
  preflight 6g/C12.
- Templates, `view.php` and `amd/src/scheduler_display.js` use Bootstrap 5 classes instead of
  the Bootstrap 4 ones kept by Moodle's compatibility layer: `ml-*`/`mr-*` became `ms-*`/`me-*`,
  `sr-only` became `visually-hidden`, `form-group` became `mb-3`, and `<select>` elements use
  `form-select`/`form-select-sm` instead of `form-control`. `amd/build` was rebuilt with the 5.2
  toolchain.

### Tests
- PHPUnit tests for the row sorter (`tests/local/table_sorter_test.php`) and a Behat feature
  that sorts the list of schedules by clicking its header (`tests/behat/sortable_tables.feature`).
- Release preflight run again over the whole plugin (2026-12-06).

## [0.4.6] - 2026-12-05

### Added

- `db/uninstall.php`: uninstalling removes every `mod_confscheduler_lastday_*` user preference,
  which core's uninstall leaves behind.
- `api::delete_last_viewed_day_preferences()`, used by instance deletion, course reset and
  uninstall: it deletes the preferences and flags each affected user's preferences as changed, so
  a logged-in user's cached copy is reloaded.
- `api::clean_restored_instance()`, `api::clean_restored_notiftemplate()` and
  `api::clean_restored_daybound()`, used by the restore steps.
- `api::MAX_TEXT_LENGTH`, `api::DAY_KEY_PATTERN`, `api::LAST_VIEWED_DAY_PREFERENCE_PREFIX`, and the
  string `error:texttoolong`.
- Behat: `tests/behat/view_and_notifications.feature` (a student sees the schedule without the
  notification controls; a teacher saves the notification), with the step `the conference
  schedule "<name>" exists in course "<shortname>"` in `tests/behat/behat_mod_confscheduler.php`.
- PHPUnit tests for each fix below.

### Changed

- `set_day_bounds` and `set_last_viewed_day` take `day` as `PARAM_ALPHANUMEXT` instead of
  `PARAM_RAW_TRIMMED`. The remaining `PARAM_RAW` uses (the notification body editor, two
  `run_autoscheduler` return values and `get_grid_data`'s `daybounds.day`) carry a comment giving
  the reason.

### Fixed

- `[[starttime]]` and `[[endtime]]` in schedule-change notifications are formatted in the
  recipient's timezone (`core_date::get_user_timezone($touser)`), not the sender's.
- `add_room`, `update_room`, `add_slot` and `update_span_block` refuse a name, label or room-name
  override over 255 characters with `invalid_parameter_exception`; before, the limit was only the
  browser's `maxlength` and a longer value ended in a `dml_write_exception`. The notification form
  limits the subject to 255 characters.
- Restore clamps `pxperhour` to 60-480, `gapminutes` to 0 or more, unsets an invalid daily window,
  falls back to `closest` for an unknown `defaultdateview`, and stores the two switches as 0 or 1.
  It skips notification templates of an unknown type and per-day windows with a bad day key or
  bounds, and cleans the template subject to `PARAM_TEXT` (255 characters) and its body format to
  a known `FORMAT_*`.
- Course reset and instance deletion now clear a logged-in user's cached remembered day too.

## [0.4.5] - 2026-11-10

### Added

- `api::clean_restored_room()` and `api::clean_restored_slot()`, used by the restore step: names,
  labels and room-name overrides are cleaned to `PARAM_TEXT`, invalid colours become null, a
  negative or non-numeric room capacity becomes null (unlimited), `iscontainer` is forced to 0/1,
  and text alignment outside the allowed values falls back to `left`/`top`.
- `error:favouritesnotopen`: `toggle_favourite` refuses to add a favourite until the linked
  confprogram is in Display phase (removing one is still allowed).
- Short edit-mode cards (under 72 px, about 25 minutes) get the `mod_confscheduler-block-short`
  class and a smaller resize grip in the bottom-right corner.
- `amd/src/colour_utils.js`: `relativeLuminance()` and `contrastRatio()` (WCAG 2.x).
- New and extended PHPUnit tests for the api, the course reset, `get_grid_data`,
  `send_pending_notifications`, `toggle_favourite`, the ICS export and the privacy provider.

### Changed

- `grid_data::build()` takes a new required `$canmanage` argument (whether the user holds
  `mod/confscheduler:manageschedule`); `ics_export::build()` takes it as an optional argument
  (default false). `get_grid_data` and `export.php` pass it.
- For users without `manageschedule`: `unscheduled` is always empty, `nonpreferredday` false and
  `pendingnotifications` 0; presentation slots are left out until the confprogram is in Display
  phase; `speakers` and `track` are null when confprogram's "Show in list" display field settings
  hide them.
- `get_grid_data` returns `pendingnotifications` 0 to users without
  `mod/confscheduler:managenotifications`, so the Send notifications button stays disabled.
- `send_pending_notifications` also requires `mod/confscheduler:managenotifications` (also listed
  in `db/services.php`); the capability string is reworded to say so.
- `db/access.php`: `manageschedule` risks are now `RISK_CONFIG | RISK_DATALOSS | RISK_SPAM`,
  `managenotifications` risks `RISK_XSS | RISK_SPAM`.
- Course reset (`confscheduler_reset_userdata()`) deletes the users' last-viewed-day preferences
  for the reset instances.
- `colour_utils.contrastTextColour()` picks black or white text by the higher WCAG contrast ratio
  instead of the YIQ brightness midpoint; its `threshold` parameter and `perceivedBrightness()`
  are removed.

### Fixed

- On short presentation cards the room/time line now sits in the footer's flex row beside the
  track pill and shortens with an ellipsis, instead of wrapping below the pill where the card
  clipped it.

### Security

- Scheduled presentations, accepted-but-unscheduled submissions, speakers and preferred dates
  were returned by `get_grid_data` and the ICS export to every `viewschedule` holder (students,
  guests) while the linked confprogram was still in Review phase, bypassing its decision embargo
  and blind review.
- Restore no longer trusts room and slot values from a backup.

## [0.4.4] - 2026-10-21

### Added

- The camp listing now has screenshots with captions and links to the user manuals and the issue
  tracker.

### Fixed

- A talk's track badge no longer overlaps its room and time line in narrow columns.
- Edit mode: room names in the column headers are readable (the capacity moves to its own line),
  and the Day start / Day end fields are wide enough for the whole time.
- The room and time label on span blocks and poster-session containers is readable on every
  colour theme.
- Pages no longer repeat the activity name (and, where Moodle's activity header already shows it,
  the description) under Moodle's own page header; page headings follow the activity header's
  heading level.

## [0.4.3] - 2026-10-04

### Changed

- Maturity raised from `MATURITY_ALPHA` to `MATURITY_BETA`.
- The Japanese language pack (lang/ja) is no longer included: releases ship the English strings
  only, as the Moodle Plugins directory expects. Japanese is provided through Moodle's language
  packs.
- CI: the non-blocking moodle.git `main` jobs become blocking `MOODLE_503_STABLE` jobs now that
  Moodle 5.3 is released (PHP 8.3-8.4, PostgreSQL 17, MariaDB 11.4).

## v0.4.2

First tagged release: the in-development 0.4.1 was never tagged, so every
entry in this section ships together.

- Composer: `composer.json` now requires `moodle/composer-installer` `^1.0`
  (was `*`), `adamjenkins/moodle-mod_confprogram` `^0.1` and
  `adamjenkins/moodle-mod_confsubmissions` `^0.1`, matching the two
  dependencies in `version.php`, so `composer require` pulls them in too. The
  `moodle/moodle` constraint stays `^5.2`.
- Release infrastructure: releases are published to the camp registry by a new
  tag-triggered workflow (replacing the retired moodle.org Plugins directory
  workflow), and `.gitattributes` keeps `.github`, `.camp` and other dev files
  out of the distribution ZIP.
- Declare Moodle 5.3 support (2026-09-27): `version.php` now sets
  `$plugin->supported = [502, 503]`; `requires` stays at 5.2.
- The schedule stays a light, readable surface in Boost's dark colour mode
  (Moodle 5.3, experimental): the edit grid and the Display view render as
  one light panel (`data-bs-theme="light"` on their roots, dark text, light
  outline buttons) instead of mixing dark canvas with white cards whose
  titles were unreadable. Light mode is unchanged. A proper dark mode for
  the scheduler remains a possible later project.
- CI: two non-blocking moodle.git `main` (5.3) jobs, with PostgreSQL 17 and
  MariaDB 11.4; the MariaDB health check now uses `mariadb-admin ping`.

- Span-block modal no longer asks for a date (2026-07-10, user-requested):
  the "Add spanning block"/"Edit spanning block" modal used to render full
  year/month/day/hour/minute selects for both start and end, defaulting a
  new block to the real-world current moment regardless of which day was
  being edited in the grid. The block's day is now fixed (not pickable):
  adding uses the day currently selected in the grid, editing keeps the
  existing block's own day, shown read-only. A new block's time now
  defaults to 12:00-13:00 on that day instead of "now". Added
  `setTimeOnlySelectGroup()`/`getTimeOnlySelectGroupTimestamp()` to
  `datetime_select_utils.js` for this modal; the "Run autoscheduler" modal
  (the other consumer of that file) is unchanged.

- Notifications overhaul + modal fix (2026-07-09, user-requested):
  - **`notificationsenabled` now defaults to off** for newly created
    instances (existing instances are untouched by the upgrade step).
  - **New "Pending notifications" page** (`pending_notifications.php`,
    `mod/confscheduler:managenotifications`) lists every slot whose
    scheduling info has changed since it was last notified, with a per-row
    **Dismiss** (`api::dismiss_pending_notification()`, sets `notifiedtime`
    directly so it drops out of the pending count/list without emailing
    anyone). Linked from `view.php` and `notifications.php` next to the
    existing "Send notifications" control. No dedup fix was needed here —
    this plugin already keeps at most one pending row per presentation.
  - **Presentation-detail modal no longer truncates a long title.** Same
    root cause and fix as confprogram: core's `modal.mustache` hard-codes
    `.text-truncate` on the title; the modal is now created with a scoped
    `templateContext.classes`, with a matching CSS override in `styles.css`
    so the title wraps instead of ellipsizing.
- User-reported display fixes (2026-07-09):
  - **"My timetable" no longer dims a container holding a starred child** —
    CSS opacity multiplies down the tree, so dimming the (never-favouritable)
    container made even a starred child inside it translucent. A container with
    at least one favourited child now stays at full opacity via a `:has()`
    exemption; its non-starred children still dim individually.
  - **The favourite star sits in a child tile's top-right corner again** — a
    child block is a flex column (for the Round 2 alignment settings), where
    the star's `float: right` has no effect, so it stacked as the first flex
    item top-LEFT and drifted with the alignment setting. The star (and edit
    mode's × remove button, same root cause) are now corner-anchored with
    `position: absolute`, independent of `data-align`/`data-valign`.
- Review fixes (2026-07-09, from the four-plugin FABLE.md review — see the
  coordination repo):
  - **Privacy provider now declares and exports the last-viewed-day user
    preference** — it was a `null_provider`, written before
    `api::set_last_viewed_day()` existed; subject-access exports omitted that
    behavioural data. `confscheduler_delete_instance()` also cleans up the
    per-instance preferences it previously leaked, and the "stores no personal
    data" lang strings were corrected (en/ja).
  - **`add_slot()` rejects an already-scheduled submission** — the same guard
    `add_presentation_to_container()` always had; two organisers (or one stale
    tab) could otherwise double-schedule a talk, after which
    `get_schedule_for_submission()` silently returned only the earlier slot.
    New unit test.
  - **`update_slot()` rejects a container child** — the AJAX endpoint accepted
    any slot id, so a direct call could insert phantom slotroom rows for a
    child and corrupt the container invariant. New `error:cannotreschedulechild`
    string (en/ja) + unit test.
  - **`grid_data::build()` no longer scales queries with slots** — submissions,
    speaker names (one speakers + one user query total), date preferences,
    favourite counts and the user's favourites are all fetched in bulk, using
    `mod_confsubmissions`' and `mod_confprogram`'s new bulk read APIs. The
    favourited state (here and in `toggle_favourite`'s read-back) is now also
    confprogram-instance-scoped, resolving the long-documented RELATIONS.md
    `is_favourited()` inconsistency for this plugin's consumers.
  - **Autoscheduler track-overlap avoidance is in-memory** — it previously
    re-queried every scheduled slot PER CANDIDATE POSITION (rooms × start
    times per tracked submission); the slot set is now fetched once per
    placement.
  - **Backup no longer loses `childtextalign`/`childtextvalign`** — restores
    silently reset container tile alignment to left/top. Restore test now
    asserts the round-trip.
  - **"All days" edit mode: container delete confirms, span-block pencil
    works** — both handlers looked slots up in `state.slots`, which is
    deliberately empty in All-days mode, so × on a populated container skipped
    the "this will unschedule N presentations" prompt entirely (reproduced
    live) and ✎ did nothing. Both now use `state.allSlots`.
  - **Client-side SnapGap agrees with the server around populated containers**
    — nested children (which occupy no rooms server-side) are excluded from
    the client's conflict set, so flush placements next to a container are no
    longer wrongly nudged/rejected.
  - **Notifier escaping is centralised** — the whole placeholder context is
    escaped once per output format (HTML body vs plain subject/body), so a
    future placeholder can't be added unescaped; room names now arrive raw
    from `api::send_pending_notifications()`.
  - **Smaller items**: multi-row slot writes (add/update/delete/span-edit) are
    wrapped in transactions; `reorder_rooms()` requires the complete room set,
    not just member ids; `mod_form` rejects `conferenceend == conferencestart`
    (a window no slot could ever fit); `version.php` declares the
    `mod_confsubmissions` dependency it calls directly; `.form-row` (Bootstrap
    4) replaced with `.row` in the add-to-container modal; the grid's
    `role="table"` (which promised row/cell semantics the canvas never had)
    replaced with a labelled `role="group"`; edit-mode warning tooltips
    accumulate instead of overwriting each other; the fullscreen listener
    can't double-bind; all external tests validate return structures via
    `clean_returnvalue()`, and `send_pending_notifications` gained its missing
    endpoint test.
- User request (2026-07-09): **container blocks, round 2** -- modal usability
  and child-tile rendering polish on top of the container span blocks feature
  below. The "+" picker is now a filterable **multi-select**: a checkbox list
  (was a single-select dropdown) with client-side Track and Type filter
  dropdowns, saved in one operation by calling the existing
  `add_to_container` endpoint once per selection (no new endpoint; each call
  independently validated server-side). Nested-presentation tiles now show a
  **track pill** when the presentation has a track, and a container's own
  **text alignment** for its nested tiles (horizontal: left/center/right;
  vertical: top/middle/bottom) is now configurable via two new fields on the
  span-block form, resolved for a child the same way `roomnameoverride`
  already is. Fixed: the container's own roomtime line was visually
  colliding with the last child tile's background -- the child-holder now
  reserves its own dedicated space, leaving the roomtime line legible. Every
  presentation block in the read-only Display view is now fully clickable as
  a card (Bootstrap `stretched-link`), not just its title text -- the
  favourite star and track pill on the same block stay independently
  clickable via an explicit z-index carve-out. New schema:
  `confscheduler_slot.childtextalign`/`.childtextvalign`. A `moodle-reviewer`
  pass found one real issue, fixed in the same release: the multi-select
  save handler used `Promise.all()`, so one selection failing server-side
  validation (e.g. already scheduled elsewhere) would hide every OTHER
  selection that succeeded from the visible grid -- changed to
  `Promise.allSettled()`, always refreshing the grid and surfacing only the
  first failure afterward. Unlike the previous round, live browser
  verification found zero real product bugs this time.
- User request (2026-07-08): **container span blocks** ("poster/keynote
  sessions") -- a column-spanning block can now be marked a **container**
  that holds several nested presentations sharing the container's own time
  and room, added via a "+" button/modal picker (`add_to_container` AJAX
  endpoint, new `api::add_presentation_to_container()`). Nested
  presentations are exempt from the normal overlap/SnapGap check by
  construction (a child slot has no room rows of its own); moving/resizing
  the container cascades its new time to every child, and deleting it
  cascade-unschedules them back to the unscheduled panel (with a
  child-count confirmation dialog first). Children render as equal-width
  columns showing only title + speakers -- room/time is deliberately never
  repeated on a child block, since the container's own line already shows
  it once for the whole group. New `roomnameoverride` field also applies to
  **any** span block, container or not: optional text shown instead of the
  real joined room name(s), both in the grid and via
  `get_schedule_for_submission()` (so it also flows through to `mod_confprogram`'s
  Display-phase list, `mod_confcheckin`'s badge/certificate placeholders,
  notification emails, and `.ics` export). Full backup/restore support,
  including remapping a restored child's container reference. New schema:
  `confscheduler_slot.iscontainer`/`.parentslotid`/`.roomnameoverride`.
  Two real bugs were caught only by live browser verification after every
  other check (PHPUnit, phpcs, a full `moodle-reviewer` pass) had already
  passed, and are fixed in the same release: `get_grid_data`'s
  `execute_returns()` never declared the three new fields, so Moodle's
  `clean_returnvalue()` silently stripped them from every real AJAX
  response (the "+" button, nesting, and room overrides all silently failed
  in a browser despite the underlying logic and every unit test being
  correct); and the new `add_to_container` service was registered in
  `db/services.php` but the plugin version was never bumped, so Moodle
  never actually activated it (the "+" modal's Save button hung forever).
- Bug fix (2026-07-08): the grid's horizontal hour gridlines "seemed kind of
  random" -- they were a single CSS `repeating-linear-gradient` painted as
  each room column's own background, anchored to the column's own top edge
  (the day's timeline start) rather than to real clock hours. That start
  time is essentially never hour-aligned (the automatic case rounds down to
  the hour and then subtracts a further 30 minutes of padding; an
  organiser-configured day-start can be any arbitrary clock time), so the
  gradient's lines drifted away from the actual hour marks the time-axis
  labels are drawn at. Replaced with a new shared
  `amd/src/day_utils.js::gridlineTicks()`, generating one positioned `<div>`
  per real half-hour timestamp (solid `border-top` on the hour, dotted on
  the half-hour, per the same user request) -- both `amd/src/scheduler_grid.js`
  (edit mode) and `amd/src/scheduler_display.js` (read-only Display mode)
  now build their gridlines from this, guaranteeing alignment with the
  hour-label loop each already has, by construction. The dotted half-hour
  line needed a noticeably higher opacity (0.35 vs the hour line's 0.15) to
  actually be visible -- a dotted line reads much fainter than a solid one
  at the same low opacity, confirmed visually while fixing this.
- User request (2026-07-06): added `composer.json` so the plugin can be
  published on Packagist per the
  [Moodle Composer guide](https://moodledev.io/docs/5.2/guides/composer) --
  `moodle-mod` type, requires `moodle/moodle:^5.2` (matching this plugin's own
  `version.php` floor) and `moodle/composer-installer`. Also added the
  `.github/workflows` CI/release workflows that this plugin (unlike its three
  siblings) never had, scoped to `MOODLE_502_STABLE` only to match
  `version.php`'s requirement.
- Day-bounds display window + print/colour cleanup (2026-07-06): three
  related changes to the schedule grid, all from the same user request.
  1. **New "day start"/"day end" quick control** in the edit-mode toolbar
     (an "Automatic" checkbox + two time inputs, following the exact
     gapminutes/pxperhour pattern): new nullable `confscheduler.daystart`/
     `.dayend` columns (minutes since midnight), a new
     `api::set_day_bounds()` + its AJAX endpoint, and a new shared
     `amd/src/day_utils.js::computeDayTimelineBounds()` that replaces two
     near-duplicate per-file functions previously in `scheduler_grid.js` and
     `scheduler_display.js`. When configured, a day's axis defaults to
     exactly the configured window; if a real scheduled slot falls outside
     it, the axis quietly widens to show it in full, with the out-of-window
     portion greyed the same way the existing out-of-conference-hours bands
     already are (`outOfHoursBands()` extended, not replaced). Deliberately
     display-only -- dragging or auto-scheduling before/after the window is
     not rejected server-side.
  2. **Black & white is now a live on-screen toggle**, not print-only: the
     colour-stripping CSS moved out of `@media print`
     (`.mod_confscheduler-print-bw` renamed `.mod_confscheduler-bw`, and the
     printcolour/printbw/printcolourmode strings renamed colour/
     blackandwhite/colourmode) so it applies immediately; print now just
     reflects whatever's already on screen.
  3. **Paper-size and orientation print controls removed entirely**: per
     direct user feedback, browsers already override/ignore forced
     orientation in practice, and the browser's own print dialog already
     offers better paper-size scaling (including A2) than this plugin's
     forced `@page` rule ever did. The A4/A3/A2 `<select>`, the portrait/
     landscape `<fieldset>`, `applyPageSize()`, and the now-unused
     papersize/orientation/portrait/landscape lang strings were all removed.
  - Two real bugs caught only by live Playwright verification, not by
    PHPUnit or phpcs: (a) `db/services.php`'s new AJAX endpoint needed its
    own version bump, independent of the schema change, to actually get
    synced into Moodle's `external_functions` table -- without it, every
    call failed with "Can't find data record in table external_functions";
    (b) a lang string (`daystart_help`) contained a literal double-quote
    character that broke the `title="..."` HTML attribute it was
    interpolated into, corrupting the rendered element into a pile of bogus
    boolean attributes -- fixed by rewording the string. Also a real UX bug
    caught and fixed live: unchecking "Automatic" while both time fields
    were still empty left them stuck disabled forever, because the
    early-return path for an incomplete pair skipped re-enabling them --
    fixed by always syncing the disabled state immediately.
  - 130/130 PHPUnit passing (was 121, +9 new), phpcs clean, AMD rebuilt via
    `grunt amd --force` and confirmed stable across repeated rebuilds,
    independently re-verified live in both edit mode and read-only Display
    mode (including the "All days" view).

- Track pill colour fix (2026-07-06): a track's configured colour
  (`confsubmissions_track.colour`) never reached the schedule grid's track
  pills, which always rendered in the fixed default blue.
  `classes/local/grid_data.php`'s `$tracksbyid` previously kept only the
  track's name, discarding colour; it now keeps the full track record, and
  both the `slots` and `unscheduled` payload entries gain a `trackcolour`
  field. `buildTrackPill()` (duplicated in `amd/src/scheduler_grid.js` and
  `amd/src/scheduler_display.js` per this plugin's existing convention) now
  applies that colour via an inline `background-color` plus
  `ColourUtils.contrastTextColour()` for automatic black/white text contrast --
  the same treatment already used for room headers and span blocks -- falling
  back to the existing default when a track has no colour configured. A
  second, real bug was caught only by live browser verification, not by the
  new PHPUnit tests (which call `execute()` directly and never exercise
  Moodle's return-value schema validation):
  `classes/external/get_grid_data.php`'s `execute_returns()` never declared
  the new `trackcolour` field, so the external API layer was silently
  stripping it before it ever reached the browser; fixed by declaring it for
  both structures. 121/121 PHPUnit passing (was 119, +2 new), phpcs clean, AMD
  rebuilt via `grunt amd --force` and confirmed stable across two rebuilds,
  independently re-verified live (both the coloured and uncoloured-track
  cases, in both edit mode and read-only Display mode).

- User request (2026-07-06): "Also make sure backup/restore/reset all works fine
  with all plugins." `FEATURE_BACKUP_MOODLE2` flipped to true; new
  `backup/moodle2/*.php` step classes cover every table, all unconditional
  (never gated on "include user info" -- no table here holds personal data of
  its own; see README's "Architecture notes"). `confprogramcmid` and every
  presentation slot's `submissionid` are resolved in `after_restore()`, since
  restore order across activities in the same course backup is not guaranteed
  until every activity's main structure step has completed. New
  `confscheduler_reset_userdata()`/`_reset_course_form_definition()`/
  `_defaults()`: course reset clears the schedule (every slot and its room
  assignments) but keeps rooms as instance configuration. Verified with a real
  `backup_controller`/`restore_controller` cycle spanning all three plugins in
  the dependency chain (`tests/backup/restore_confscheduler_test.php`), not
  just a unit test of the stepslib classes. 119/119 PHPUnit passing (was 117,
  +2 new), phpcs/moodlecheck clean, EN/JA lang parity verified (111/111 keys).
- moodle-reviewer findings (2026-07-06), three fixes:
  1. `lib.php`'s `confscheduler_delete_instance()` was never updated when
     `confscheduler_notiftemplate` was added (alongside the manual "Send
     notifications" feature) -- every deleted instance left an orphaned
     template row behind forever, with no other cleanup path. Fixed by adding
     it to the existing cascade delete; `tests/confscheduler_test.php`'s
     existing `test_delete_instance_cascades()` extended to cover it.
  2. `classes/local/notifier.php`'s `notify_slot()` interpolated a recipient's
     `fullname()` value unescaped into an HTML-format notification body (same
     gap found and fixed in the sibling `mod_confsubmissions`/`mod_confprogram`
     notifiers in the same pass) -- fixed with `format_string()`, matching the
     escaping already applied to `submissiontitle`/`coursename`.
  3. `export.php`'s `Content-Disposition` filename was unquoted; since the
     filename is derived from the activity's own name (which can contain
     spaces/commas, unlike core's fixed-string calendar export filename), this
     is the more interoperable, RFC 6266-correct form. Quoted it.
  117/117 PHPUnit passing, phpcs/moodlecheck clean.
- Original request: "ICS/calendar export of a user's 'my timetable'." New
  "Export my timetable (.ics)" link in Display mode's toolbar, next to the
  existing "my timetable" toggle -- downloads the current user's own
  favourited, scheduled presentations as an iCalendar file via a new plain
  (non-AJAX) `export.php` endpoint, matching core's own
  `calendar/export_execute.php`/`mod_confcheckin`'s `badge.php` download
  pattern. New `classes/local/ics_export.php` builds the `.ics` content using
  Moodle's own Bennu library (`lib/bennu`), reusing
  `\mod_confscheduler\local\grid_data::build()`'s already-resolved slot/room/
  favourite data rather than re-querying it -- see README.md's "Architecture
  notes" for why. No schema change (favourite state already exists via
  `mod_confprogram`); `version.php` bumped to `2026070610` as a plain,
  non-savepoint version bump (no matching `install.xml`/`upgrade.php` entry
  needed). 117/117 PHPUnit passing (was 113, +4 new), phpcs/moodlecheck
  clean, EN/JA lang parity verified (110/110 keys).
- User request (2026-07-06): "Each of the four plugins should have a
  notifications master switch to disable all notifications generated by
  that plugin." New `confscheduler.notificationsenabled` (default 1,
  enabled) checkbox on the existing notifications.php template screen.
  `notifier::notify_slot()` now returns a bool (true only if a send was
  actually attempted); `api::send_pending_notifications()` only marks a
  slot's `notifiedtime` when it returns true and its own return value now
  reflects actual sends -- a slot with a pending change is never silently
  marked "notified" while notifications are disabled, so a later re-enable
  still delivers it. 113/113 PHPUnit passing (was 112), phpcs/moodlecheck
  clean, EN/JA lang parity verified (109/109 keys).
- User request (2026-07-05): "In confscheduler, also add a manually
  triggered (with a button) way to send notifications when changes are made
  to the scheduling information for a presentation. Do not send
  notifications to presentations if the scheduling information has not
  changed (need to track if a notification has been sent since last
  scheduling change)." New "Send notifications" button in the edit-mode
  toolbar, showing the live count of presentation slots with a pending
  (not-yet-notified) scheduling change; disabled at zero. Sending is never
  automatic: a slot is only notified once an organiser clicks the button,
  and only if `confscheduler_slot.notifiedtime` is 0 or older than
  `timemodified` -- an unchanged slot is silently skipped, matching the
  explicit request. New `confscheduler_notiftemplate` table (organiser-
  editable subject/body, same shape/conventions as `mod_confprogram`'s own
  notification template: a built-in default until configured, plain
  `[[name]]` placeholders, editable via a new notifications.php screen gated
  by a new `mod/confscheduler:managenotifications` capability). New
  `\mod_confscheduler\local\notifier`, `api::get_pending_notification_slots()`,
  `api::count_pending_notifications()`, `api::send_pending_notifications()`,
  and the `mod_confscheduler_send_pending_notifications` AJAX endpoint.
  112/112 PHPUnit passing (was 106), phpcs/moodlecheck/eslint clean, EN/JA
  lang parity verified (107/107 keys), AMD rebuilt and diff-verified stable.
- User request (2026-07-05): "Room-capacity field on scheduler columns with
  overbooking warnings against favourite counts." Rooms now have an optional
  capacity (`confscheduler_room.capacity`, null means unlimited), editable in
  the same add/edit room modal as name/colour and shown in the column header
  ("Capacity: N") when set. A scheduled presentation placed in exactly one
  room whose capacity is exceeded by its `mod_confprogram` favourite count is
  highlighted in the edit-mode grid (a distinct red/crimson hatched border,
  visually different from the existing amber "non-preferred day" highlight,
  with a tooltip showing the exact favourites/capacity numbers) -- same
  edit-mode-only convention as that existing highlight: the read-only
  Display mode grid never reads this field, so a flagged block still renders
  normally there. Not a hard error: nothing stops scheduling into an
  over-capacity room, it's the organiser's call whether to move it to a
  bigger room. New `mod_confprogram\api::count_favourites()` (not
  instance-scoped, matching `is_favourited()`'s own existing signature/known
  limitation). 106/106 PHPUnit passing, phpcs/moodlecheck/eslint clean, EN/JA
  lang parity verified (92/92 keys), AMD rebuilt and diff-verified stable,
  live-verified via Playwright: set a room's capacity to 1 through the real
  edit-room modal, seeded a presentation favourited by 3 people in that room,
  confirmed the overbooked highlight and capacity label both render
  correctly.
- User feedback (2026-07-05): "In the autoscheduler the date format is
  dd-mm-yyyy but it needs to be yyyy-mm-dd" (clarified: actually mm-dd-yyyy).
  Root cause: the "Run autoscheduler" and "Add/edit span block" modals used a
  plain native `<input type="datetime-local">`; its underlying value is
  always ISO (yyyy-mm-ddThh:mm), but the on-screen widget the browser draws
  for it follows the browser/OS locale, not the page -- an en-US browser
  renders it mm/dd/yyyy regardless of what the site's own language is set to.
  This is the same ambiguity this plugin's own instance-settings mform
  already avoids by using Moodle's `date_time_selector` element
  (`conferencestart`/`conferenceend` in `mod_form.php`) instead of a native
  date input. Replaced both modals' datetime-local inputs with explicit
  year/month/day/hour/minute `<select>` groups (new
  `amd/src/datetime_select_utils.js`), so the displayed order is always
  unambiguous regardless of browser locale. Also fixed a latent Bootstrap-5
  regression found live while verifying this: both templates used the
  Bootstrap-4-only `.form-row`/`.no-gutters` classes, which this site's
  Bootstrap 5 theme ships no CSS for at all -- they were silently rendering
  as unstyled stacked `<div>`s instead of a row (caught via a Playwright
  screenshot, not by any PHP-level check); replaced with Bootstrap 5's
  `.row`/`.g-2`. New lang strings `year`, `month`, `hour`, `minute` (EN+JA;
  `day` already existed). AMD rebuilt (`grunt amd --force`) and
  diff-verified stable.
- User feedback (2026-07-05): "Autoscheduler is not respecting preferred dates
  when the window is set to a dates that a presentation has set as not
  preferred. That should return a '1 could not be placed' message. In edit
  mode, there should be an option to 'ignore preferred dates'. Using this, a
  presentation could be added to a non-preferred date. If a presentation is
  thus scheduled on a non-preferred date, it should be highlighted when in
  edit mode (with edit mode off, it should display normally." Preferred dates
  are now a **hard constraint by default**: `try_place_single()` only ever
  considers candidates on one of a submission's preferred days when it has
  any recorded; if none of them have room anywhere in the window, the
  submission is skipped and reported (via the existing
  `autoschedulersummary` string, already "N could not be placed") with a new,
  distinct `autoschedulernopreferreddatefit` reason rather than silently
  falling back to a non-preferred day. A new **"Ignore preferred dates"**
  checkbox in the "Run autoscheduler" modal (`run_autoscheduler()`'s new
  `$ignorepreferreddates` parameter, threaded through the AJAX external
  function and `Repository.runAutoscheduler()`) restores the previous
  soft-preference fallback behaviour for that one run. Independently of how a
  presentation ends up on a non-preferred day (manual drag, or an
  ignore-preferred-dates autoscheduler run), `grid_data::build()` now flags
  every such slot `nonpreferredday`, and the edit-mode grid
  (`amd/src/scheduler_grid.js`) renders it with a distinct amber
  border/hatching and a tooltip; the read-only Display mode
  (`amd/src/scheduler_display.js`) deliberately never reads this field at
  all, so a flagged block still displays with plain styling there, per the
  explicit "with edit mode off, it should display normally" request. New
  tests: `test_run_autoscheduler_skips_when_preferred_day_has_no_room_by_default`,
  `test_run_autoscheduler_ignorepreferreddates_places_on_a_nonpreferred_day`,
  `test_slot_flags_nonpreferredday_correctly`,
  `test_span_block_never_flagged_nonpreferredday`. 105/105 PHPUnit passing
  (was 101), phpcs/moodlecheck/eslint clean, AMD rebuilt and diff-verified
  stable, independently verified live via a CLI harness (no browser/
  Playwright tool available this session): the modal's new checkbox renders,
  the default run correctly skips with the exact expected reason message,
  the ignore-preferred-dates run places the submission on the only day with
  room, and the resulting slot is correctly flagged `nonpreferredday` by
  `get_grid_data`.
  Root cause: `candidate_start_times_for_room()` only ever seeded the window start
  itself plus (each existing slot's endtime + gap) as candidates for a room -- there
  is no "business hours reset each day" concept anywhere in this scheduling data
  model, only one continuous `[conferencestart, conferenceend]` span. For a
  genuinely empty room (the normal case for the first submissions placed into a
  fresh, multi-day conference), day 2/3/etc. were therefore structurally
  unreachable: a room's later days only ever became reachable once its OWN existing
  slots already chained sequentially all the way there, which does not happen when
  running the autoscheduler once from scratch. This silently made a submitter's
  preferred day unreachable whenever it wasn't the window's own first day -- the
  single most common real-world use of this feature. The original feature's own
  tests never caught this: `test_run_autoscheduler_honours_preferred_dates`
  deliberately pre-occupied one room with a whole day-1 span block specifically to
  force a genuine day-1-vs-day-2 candidate choice to exist at all, and that
  workaround's own docblock already flagged (but did not itself fix) that an
  ordinary empty room has only one candidate. Fixed by having
  `candidate_start_times_for_room()` also seed one additional candidate per
  calendar day in the window, at the same time-of-day as the window start (e.g.
  window start 09:00 on day 1 seeds 09:00 on day 2, day 3, ...) -- still subject to
  the same window-bounds filter and the same authoritative overlap/gap
  re-validation (`attempt_place()`/`add_slot()`) as every other candidate, so a
  seeded time that turns out to collide with something already scheduled is simply
  skipped like any other rejected candidate. New test:
  `test_run_autoscheduler_honours_preferred_dates_in_a_fresh_multiday_conference`
  (two rooms, both empty, two submissions each preferring a different non-first
  day, looped across 5 seeds) -- reproduced the bug before the fix (both
  submissions landed on day 1 regardless of preference) and passes after it.
- User feedback (2026-07-05): "the autoscheduler should randomly shuffle the order
  in which it schedules presentations. Of course it still needs to honour the
  tracks rule ... and the preferred days if that is set, but after that, the order
  the presentations appear is should be randomized every time the autoscheduler
  runs." Previously, only which track group (and the ungrouped set) got processed
  first was shuffled -- submissions *within* a single track group were always
  attempted in ascending submission-id order, so which one landed in the earliest
  slot of that group's shared room was fully deterministic. That group's own
  member order is now shuffled too, using the same seeded random source as
  everything else, so it's reproducible under a fixed test seed but genuinely
  random in production. The two rules this must still respect are untouched by
  this change: same-track submissions still preferentially land in the same room
  (that logic doesn't depend on processing order), and a submission with a
  recorded date preference still only lands on one of its preferred days
  (try_place_single()'s day-preference partition runs per-submission, independent
  of what order submissions are processed in). New test,
  `test_run_autoscheduler_shuffles_order_within_a_track_group`, places the same
  4-submission track group across 6 seeds and asserts at least one produces a
  different chronological order. 124/124 PHPUnit passing.
- User feedback (2026-07-05): "the column widths should be responsive to fill all
  the available space (like in css grid repeat(1fr)). There should be a min-width
  of 200px." Room columns (`.mod_confscheduler-room-header`/`-room-column`) now
  use `flex: 1 1 200px; min-width: 200px` instead of a fixed `flex: 0 0 200px`, so
  a small room set stretches to fill the available width instead of leaving empty
  space, while a large one still triggers the existing horizontal scroll once
  columns hit the 200px floor. This required more than a CSS change: the drag grid
  previously assumed a fixed, hard-coded `COLUMN_WIDTH` (200px) for every pixel
  computation -- block/preview positioning now uses percentages of the columns
  container's own width instead (correct regardless of actual rendered width),
  and the two drag-time mouse-position-to-room-index conversions now measure the
  real rendered column width live via `getBoundingClientRect()` (only safe at
  drag-time, once layout is guaranteed complete, unlike at initial render). Live-
  verified: 2 rooms in a wide viewport stretch to fill it (each ~656px in a test
  at 1800px), the same 2 rooms settle just above the 200px floor in a narrow
  viewport without triggering scroll, and a debug-instrumented drag confirmed the
  live-measured room-index computation lands on the intended column. 123/123
  PHPUnit passing, eslint/AMD rebuild clean.
- User feedback (2026-07-05): "the autoscheduler should try to honor these
  [submitter-preferred] preferences (time of day should still be shuffled) and in
  edit mode, the unscheduled presentation block should not show presentations if a
  non-preferred day is selected." `api::run_autoscheduler()`'s placement search
  (`try_place_single()`) now stably partitions its candidate list by whether a
  candidate falls on one of the submission's preferred days (from
  `mod_confsubmissions\api::get_date_preferences()`) before its existing
  track-overlap-avoidance partition, so a day-preference match always outranks
  same-track-elsewhere avoidance -- without touching which candidates exist or
  their own shuffled order, so time-of-day randomisation is unaffected. A
  submission with no recorded preference (the common case) is unaffected entirely.
  The edit-mode unscheduled-submissions panel now also hides a submission outright
  when the currently-selected single day isn't one of its preferred days (still
  shows everything in "All days" mode, where dragging is disabled anyway). New
  tests: `test_run_autoscheduler_honours_preferred_dates` (across 5 seeds, to prove
  the day-preference partition isn't shuffle-order-dependent) and
  `test_run_autoscheduler_places_freely_with_no_date_preference`. Known limitation
  documented in `amd/src/scheduler_grid.js`: the unscheduled-panel filter's day-key
  comparison is subject to the same browser-local-timezone-vs-Moodle-configured-
  timezone caveat as the rest of this module's day-key handling (see
  `amd/src/day_utils.js`) -- caught live during testing (a headless browser
  defaulting to UTC against a server configured for Europe/London genuinely showed
  the inverted day), not something this feature can fix without touching that
  pre-existing, already-accepted architecture.
- Added a Japanese (`lang/ja/confscheduler.php`) language pack, translating every
  string in `lang/en/confscheduler.php` (verified live: every key present in both,
  no extras or omissions on either side; confirmed rendering correctly in-browser,
  including the newly-added row-height/"All days"/conference-date strings).
- User feedback (2026-07-05): conference start/end dates are now **required**
  (`mod_form.php` keeps the `optional => true` checkbox, unchecked by default, so a
  genuinely-unset state is still representable for validation to reject -- an earlier
  attempt that removed `optional => true` entirely was a real bug, since a
  `date_time_selector` without it always submits a real timestamp defaulting to "now",
  so a bare `empty()` check could never fire; caught live before being reverted). This
  range now drives: the day selector's list of selectable days (`DayUtils.
  selectableDayKeys()`, unioned with any day that already has a slot so legacy data is
  never hidden); a new **"All days" view** in both edit mode and read-only Display
  mode, rendering every day as its own complete table instead of one continuous
  timeline (dragging is disabled while "All days" is showing -- a viewing-only mode
  for that state; every click-based interaction still works); the autoscheduler
  modal's default time window; and a new **greyed-out out-of-conference-hours band**
  (`DayUtils.outOfHoursBands()`) with a matching **server-side rejection** in
  `api::validate_placement()` (a no-op when either date is unset, for backward
  compatibility with existing instances) and a client-side "bounce back" nudge
  (`amd/src/conference_bounds_utils.js`, mirroring the existing SnapGap pattern).
  **`moodle-reviewer` caught a real gap**: `api::update_span_block()` (the "edit span
  block" pencil-modal path) was not forwarding the new conference-bounds check at all,
  unlike `add_slot()`/`update_slot()` -- fixed, with a new covering test. 125/125
  PHPUnit passing (was 115), phpcs/moodlecheck/eslint clean, AMD rebuilt from scratch
  and diff-verified stable. Extensive live verification (Playwright): day selector
  correctly conference-range-scoped; greyed bands verified via direct DOM inspection
  at the exact expected pixel offsets; "All days" correct in both modes; autoscheduler
  defaults correct; required-date validation correctly blocks submission (this is
  what caught the `date_time_selector` bug above).
- User feedback (2026-07-05), found during a live bug-hunt session: scheduled blocks
  wasted their entire first line on just the favourite-star icon, with the title
  pushed below it by a fixed top margin. Fixed by floating the remove (×) and
  favourite (★) buttons instead of absolutely positioning them, so the title/label
  text now wraps around them starting on the same first line -- clamped to two lines
  with an ellipsis (`-webkit-line-clamp`) so a long title degrades gracefully rather
  than being hard-clipped mid-word at a very short block height. Landed together with
  a new organiser-adjustable row-height setting (`confscheduler.pxperhour`, default
  144 px/hour, range 60-480, validated server-side): a quick control in the grid
  toolbar right next to SnapGap's, following that exact same pattern (a new
  `mod_confscheduler_set_pxperhour` AJAX endpoint, no `mod_form.php` field), read by
  both edit mode and read-only Display mode from the same
  `mod_confscheduler_get_grid_data` payload so both always render at the same
  density. New tests: `tests/api_test.php::test_set_pxperhour`,
  `tests/external/set_pxperhour_test.php`; existing `tests/confscheduler_test.php`/
  `tests/external/get_grid_data_test.php` updated for the new field/payload key.
  `moodle-reviewer` pass: approved, 0 critical/high/medium findings; 2 lows both
  fixed (a stale docblock comment referencing the removed `PX_PER_MINUTE` constant,
  and the title-clipping edge case above, found only by deliberately testing a long
  title at the new minimum row height).
- Revision round 1 (user feedback, 2026-07-03): dark mode disabled, room/span-block
  colour auto-contrast text, conference start/end date settings, track-pill spacing +
  click-through, span-block colour picker + edit-in-place. Schema bumped twice
  (`2026070404` conference dates, `2026070405` span-block colour); see `db/upgrade.php`.
  - **Dark mode disabled**: `styles.css`'s `@media (prefers-color-scheme: dark)` rules
    are now wrapped under a selector that can never match, rather than deleted --
    real design work kept inert, not lost, per the explicit "may be reintroduced
    later" feedback. The plugin now always renders its light-mode styling.
  - **Room/span-block colour auto-contrast text**: a new shared, pure
    `amd/src/colour_utils.js` module (`hexToRgb()`/`perceivedBrightness()`/
    `contrastTextColour()`) picks black or white text automatically for any element
    whose background is a room's or span block's chosen hex colour, using the YIQ
    "perceived brightness" formula (not full gamma-corrected WCAG relative
    luminance -- simpler, no gamma-correction step, and sufficient for a binary
    black/white text choice; threshold 128 on the 0-255 scale). Wired into room
    column headers in both `scheduler_grid.js` and `scheduler_display.js`, and into
    span blocks (see below) in both modules.
  - **Conference start/end dates**: new nullable `confscheduler.conferencestart`/
    `conferenceend` unix-timestamp fields, settable via `date_time_selector` elements
    in `mod_form.php`'s **General** section (not a separate settings screen, per
    explicit feedback). Not derived from or validated against any scheduled slot yet
    -- purely an organiser-declared setting. Non-blocking validation (`conferenceend`
    must be after `conferencestart` when both are set) matches
    `mod_confsubmissions`'s `timeopen`/`timeclose` validation convention. The
    `date_time_selector`'s "optional" checkbox yields `0` (not `null`) when
    unchecked; `lib.php`'s new `confscheduler_normalise_conference_dates()` converts
    that to a real `null` before storage, to match the nullable column semantics.
  - **Track pill spacing + click-through**: `.mod_confscheduler-track-pill` now has
    `margin-bottom: 0.5em`. Track pills (grid blocks, the unscheduled panel, and
    Display-mode blocks) are now real `<a>` links to the linked `mod_confprogram`
    instance's accepted-submissions list, filtered to that track
    (`mod/confprogram/view.php?id=<confprogramcmid>&trackid=<id>`), with a
    descriptive `aria-label` beyond the bare track name. Requires a new
    `grid_data.php`/`get_grid_data.php` `trackid` field alongside the existing
    `track` name, and `view.php` now resolves the linked `mod_confprogram` activity's
    base URL for both edit and Display mode (previously Display-mode-only). A small,
    narrowly-scoped, additive change to the sibling `mod_confprogram` plugin makes
    this filter actually work there -- see that plugin's own changelog entry.
  - **Span-block colour picker + edit-after-creation**: new nullable
    `confscheduler_slot.colour` column (same type/length as
    `confscheduler_room.colour`), validated the same way via `api::validate_colour()`,
    applying only to label-only span-block slots (`submissionid IS NULL`) --
    `add_slot()` now rejects a non-null colour given together with a non-null
    submissionid. `templates/spanblock_form.mustache` gained a colour picker + "no
    colour" checkbox (mirroring `room_form.mustache`) and a hidden `slotid` field so
    the same modal serves both add and edit. Span blocks were previously add/delete
    only; a new `mod_confscheduler_update_span_block` AJAX endpoint (backed by a new
    `api::update_span_block()`, which refuses to operate on a presentation slot) and
    an edit (pencil) button on each span block now support editing label/colour/
    time/room-range in place, following the exact `scheduler_context_trait`
    IDOR-scoping pattern (instance-scoped slot id, identical not-found/wrong-instance
    message) every other write endpoint here already uses.

- Revision round 1 batch B (user feedback, 2026-07-03): the "session" tagging feature
  removed entirely, edit-mode gating (reusing Moodle's own site-wide Edit mode switch,
  separate from merely holding the capability), and a SnapGap UX redesign (auto-nudge
  instead of hard-reject on drag-drop). Schema bumped once (`2026070406`, dropping
  `confscheduler_sessiontag`); see `db/upgrade.php`.
  - **"Session" tagging removed**: per explicit feedback ("In the unscheduled blocks
    there is a 'session' setting, this should be removed"), this reverses part of
    Phase 3.4's autoscheduler design. This is a genuine removal, not a stop-using: the
    `confscheduler_sessiontag` table is dropped by a real `db/upgrade.php` step
    (`$dbman->table_exists()` + `$dbman->drop_table()`), not merely abandoned in the
    schema. Removed: `api::set_session_tag()`/`get_session_tags()` (and the
    now-unused `try_place_group_consecutive()` helper, confirmed unused elsewhere
    before deleting); the `mod_confscheduler_set_session_tag` AJAX endpoint
    (`classes/external/set_session_tag.php`), its `db/services.php` registration, and
    its test file; the inline session-tag `<input>` and its change handler in the
    unscheduled panel (`scheduler_grid.js`'s `renderUnscheduledPanel()`/
    `onSessionTagChange()`) and its CSS; the `sessiontag` field from
    `grid_data.php`'s payload and `get_grid_data.php`'s return schema; every
    session-tag lang string and the now-inapplicable "session-grouping labels"
    mention in `privacy:metadata`; and the session-tag-specific PHPUnit tests
    (deleted outright, not left failing or commented out).
    `api::run_autoscheduler()`'s placement priority was previously three tiers
    (same-session-tag consecutive-same-room, then same-track same-room preference,
    then unconstrained); it is now two (same-track same-room preference, then
    unconstrained), with its docblock updated accordingly. A thorough `grep -rin
    session` sweep across the whole plugin (not just the obvious files) was used to
    find every reference before starting the removal.
  - **Edit-mode gating**: whether the interactive drag-and-drop grid can be used is now
    gated on Moodle's own site-wide "Edit mode" switch (`$PAGE->user_is_editing()`),
    not purely on holding `mod/confscheduler:manageschedule`. An initial version of
    this built a plugin-bespoke "Schedule edit mode" toggle with its own persisted
    user preference and AJAX endpoint; per explicit follow-up feedback, that was
    scrapped in favour of reusing the course's existing Edit mode switch -- it is
    already visible in the page header, already restricted to roles with editing
    capabilities, and users already understand what it does, so a second, plugin-
    specific toggle would only have added confusion. `view.php` now derives
    `$editmode` as `$canmanage && $PAGE->user_is_editing()`, exactly mirroring how
    `mod_confprogram`'s own `view.php` already gates its organiser controls. A
    `manageschedule` holder sees the same read-only Display mode as everyone else
    while course editing is off; turning course editing on reveals the interactive
    grid. (An initial version of this also added a small notification pointing at
    the real switch; per further feedback that was removed too, as unnecessary --
    the switch is already visible in the page header on its own.) No new
    capability, AJAX endpoint, schema, or stored preference was needed -- this
    plugin still stores no personal data of its own, so `classes/privacy/provider.php`
    remains a `null_provider`, unchanged.
  - **SnapGap UX redesign (auto-nudge instead of hard-reject)**: per explicit feedback
    ("SnapGap should automatically have sessions 'bounce' off existing blocks without
    throwing error:gapviolation or error:timeoverlap type errors ... automatically
    nudges (or snaps) the blocks the appropriate distance away"), a drag-and-drop drop
    that would violate SnapGap or truly overlap another block in the same room is no
    longer submitted as-is to be hard-rejected. A new, pure `amd/src/gapsnap_utils.js`
    module re-implements `api::validate_placement()`'s exact overlap/gap math
    client-side (`starttime < otherend && endtime > otherstart` for overlap; `gap =
    starttime >= otherend ? starttime - otherend : otherstart - endtime` compared
    against the configured gap otherwise; both span-block-exempt the same way) --
    this is the one place in the project where the same validation logic genuinely
    needs to exist in two languages (there is no way to call PHP synchronously
    mid-drag on the client), and the two implementations cross-reference each other
    in their docblocks to stay in sync by hand. `beginScheduleDrag()`/
    `beginMoveDrag()` in `scheduler_grid.js` now compute the nearest valid position
    (searching both forward and backward in time from the raw drop position, picking
    whichever is closer, ties broken toward forward/later per the feedback's own "eg.
    5 min later" example) and submit THAT position; the server's
    `validate_placement()` is completely unchanged and remains the sole
    authoritative check, so a client-side nudge bug can at worst cause a server
    rejection, never an actually-invalid save. If no valid position exists nearby
    (room genuinely packed), the raw position is submitted and the pre-existing
    error-notification+revert path is deliberately kept as the fallback for that
    edge case. Not applied to block resizing (out of this batch's explicit scope).
    Verified live with a deliberately crowded room (see the live-verification notes
    for this round); no JS unit-test harness exists anywhere in this project, so this
    module -- like `day_utils.js`/`colour_utils.js` before it -- relies on that live
    verification rather than an automated JS unit test.

- Revision round 1, follow-up (user feedback, 2026-07-04): a live drag-position
  highlight, a visible resize handle, and per-submission-type scheduling durations.
  - **Live drag-preview highlight**: per explicit feedback ("the new start/end
    times should be highlighted, and clearly visible while dragging so that when
    dropped, the block can be exactly where the user wanted it"), `core/dragdrop`'s
    `onMove` callback (previously a no-op in both `beginMoveDrag()` and
    `beginScheduleDrag()`) now drives a live-updating dashed overlay + time-range
    label via a shared `showDragPreview()`/`clearDragPreview()` pair. Both
    functions' `onMove` and `onDrop` handlers call the identical `computeTarget()`
    closure, so the preview shown while dragging can never disagree with where a
    drop right now would actually land -- including any SnapGap auto-nudge.
    Verified live: a drop always lands exactly where the preview last showed, and
    a deliberately conflicting drag correctly showed the nudge computing a
    backward position matching the eventual drop precisely.
  - **Visible resize handle**: per explicit feedback, the bottom-edge resize hit
    area -- previously a fully invisible 6px strip with only a cursor change --
    now renders a visible grip bar, tinted via a CSS custom property to match a
    span block's own auto-contrast text colour so it stays legible against any
    chosen background. Display mode's read-only blocks have no resize handle
    element at all, so this only affects the interactive edit-mode grid.
  - **Per-submission-type scheduling durations**: a new submission is given the
    duration of its own `mod_confsubmissions` submission type (falling back to a
    fixed `api::DEFAULT_DURATION_MINUTES` for a submission with none) instead of
    a single fixed 30-minute default, both when dragged out of the unscheduled
    panel and when placed by the autoscheduler -- the block can still be resized
    afterwards via the handle above without affecting the type's own setting. The
    "Run autoscheduler" modal's "Default duration" input was removed entirely
    (and `run_autoscheduler()`'s `$defaultdurationminutes` parameter along with
    it) rather than left in place doing nothing, since a single uniform override
    became meaningless once every submission carries its own type-based duration.
  - 80/80 PHPUnit passing (one obsolete "rejects invalid duration" test removed
    along with the parameter it tested), phpcs/moodlecheck clean, AMD rebuilt from
    scratch and confirmed byte-stable. Verified live: the unscheduled panel
    correctly carried a real submission's configured type duration end to end into
    a newly-scheduled block's actual length; the autoscheduler modal no longer
    shows a duration field.

- Revision round 1, follow-up (user feedback, 2026-07-04): **renamed "GapSnap" to
  "SnapGap"** (the feature's actual intended name) throughout the plugin -- lang
  strings, code comments/docblocks, the `amd/src/gapsnap_utils.js` module (renamed
  to `amd/src/snapgap_utils.js`, along with its `GapSnapUtils` import alias in
  `scheduler_grid.js`, now `SnapGapUtils`), test names, and this project's own
  documentation. The underlying `gapminutes` column/setting name is unchanged
  (it never actually said "gapsnap"), so this is a display-text and identifier
  correction, not a schema rename.
  - **The SnapGap minimum gap setting moved out of the activity's settings form**,
    per explicit feedback ("the SnapGap ... setting should appear at the top of
    the schedule when edit mode is on, rather than in the module settings").
    `mod_form.php`'s "Scheduling settings" section (which held only this one
    field) is gone entirely. A new quick control in the grid toolbar
    (`templates/grid.mustache`, visible only to a `manageschedule` holder) reads
    and writes it live via a new `mod_confscheduler_set_gap_minutes` AJAX
    endpoint (`classes/external/set_gap_minutes.php` / `api::set_gap_minutes()`),
    following the same `scheduler_context_trait` IDOR-scoping and capability
    gating every other write endpoint here uses. This mirrors why room/track/
    submission-type management already live on their own screens rather than in
    the settings form: it is organiser-facing configuration that only makes
    sense once the instance already exists. Schema unchanged; version bumped
    (`2026070407`) purely to register the new external function, matching the
    established convention for a services-only change (see
    `mod_confsubmissions`'s own `db/upgrade.php` for the precedent).
  - 85/85 PHPUnit passing (was 80), phpcs/moodlecheck clean, AMD rebuilt from
    scratch and confirmed byte-stable. Verified live: the "Scheduling settings"
    section and its field are gone from the activity's settings page; the quick
    control appears in the grid toolbar in edit mode, initialises from the
    instance's real stored value, and a change persists immediately to the
    database via AJAX.

- Phase 3.5: read-only Display mode, "my timetable" toggle, day/page pagination
  (shared between Display and edit modes), and print support. All client-side
  over the existing `get_grid_data` payload -- no new AJAX endpoints, no
  schema changes.
  - `view.php`'s `mod/confscheduler:viewschedule`-only branch now renders
    `templates/display.mustache` + `amd/src/scheduler_display.js` instead of
    the old placeholder notification. Deliberately a **separate** module from
    the edit grid rather than a shared renderer with a `canEdit` flag: the
    edit grid's block rendering is tightly interleaved with `core/dragdrop`
    state (drag proxies, resize handles, mid-drag dataset reads), and
    threading a read-only flag through every one of those paths would have
    made the already-shipped, security-reviewed DnD grid harder to read for
    no benefit to either mode. See README's "Architecture notes" for the
    full rationale.
  - Blocks link through to the presentation's `mod_confprogram` page two
    ways at once: a real `<a href>` to that activity's own view page (built
    via the new `classes/local/display_link.php`, tested), which is the
    honest no-JS/fallback/new-tab destination since `mod_confprogram` has no
    URL-parameter convention to deep-link a specific submission's modal and
    must not be modified to add one; and, when JS is available, a click
    handler that calls `mod_confprogram`'s own
    `mod_confprogram_get_submission_detail` AJAX endpoint directly and shows
    the identical `core/modal` that plugin's own list uses
    (`amd/src/scheduler_display.js`'s `openProgramDetail()`) -- a browser-side
    call into another plugin's already-hardened, capability- and
    phase-embargo-checked public external function, the same
    direct-API-coupling pattern this plugin's PHP layer already uses for
    favourites, requiring zero changes to `mod_confprogram`.
  - "My timetable" toggle: pure client-side highlight/grey-out over the
    `favourited` field `get_grid_data` already returns; state persists in
    `sessionStorage` per confscheduler instance so it survives page
    navigations within a visit (no existing UI-state-persistence convention
    to match -- the edit grid's fullscreen toggle uses the live Fullscreen
    API, not persisted storage -- so this establishes the pattern).
  - Day/page pagination: a new shared, pure, framework-agnostic
    `amd/src/day_utils.js` module (day-boundary grouping, default-day
    selection preferring "today" else the earliest day) used by **both**
    the new Display mode and, as a shared improvement, the existing
    interactive edit-mode grid (`scheduler_grid.js` gained a day `<select>`
    in its toolbar). This was judged low-risk to add to the edit grid
    because day filtering only narrows which slots feed
    `computeTimeline()`/`renderBody()`'s rendering -- the DnD math itself
    (hit-testing, `yToTime()`/`timeToY()`) already operated relative to
    `state.timelineStart`, which was already being recomputed per render, so
    scoping it to one day's bounds instead of the whole instance's needed no
    changes to the drag/resize/drop handlers themselves. Verified live via
    adversarial drag testing after the change rather than assumed safe.
  - Print support: colour and black-and-white modes, A4/A3/A2 paper sizes,
    portrait/landscape orientation, entirely via CSS (`@media print` rules
    plus a dynamically-written `@page` rule -- `@page` cannot itself be
    scoped under a class selector, so `applyPageSize()` rewrites a dedicated
    `<style>` element's content instead). B&W mode strips room
    colour-theming down to plain borders/text. A live adversarial check
    caught a real bug here: the print toolbar's own `.d-flex` Bootstrap
    utility class carries `display: flex !important`, which has equal
    specificity to a single-class `!important` hide rule and was winning the
    cascade tiebreak by load order, so the toolbar was NOT actually hiding
    under `@media print` despite the rule being present. Fixed by using a
    two-class compound selector (`.mod_confscheduler-toolbar.mod_confscheduler-print-toolbar`),
    which has strictly higher specificity and wins regardless of load order.
  - No new database schema and no new AJAX endpoints: `get_grid_data`
    (already gated on the weaker `:viewschedule` capability specifically to
    also serve this mode) and the existing `toggle_favourite` endpoint are
    reused as-is.

- Initial scaffold: schema (`confscheduler`, `confscheduler_room`,
  `confscheduler_slot`, `confscheduler_slotroom`), capabilities
  (`:manageschedule`, `:viewschedule`, `:favourite`, `:addinstance`), a
  `null_provider` privacy provider (this plugin's own tables store no
  personal data), and a `classes/api.php` integration surface.
- Implemented `api::get_schedule_for_submission()` for real (not a stub) —
  this is the read contract `mod_confprogram`'s Display phase already
  depends on. Other `api.php` methods (`get_rooms`, `get_slots`,
  `add_room`, `add_slot`) remain schema-only stubs pending the
  drag-and-drop grid feature.
- DnD research spike: `core/dragdrop` chosen for 2D block placement in the
  grid, `core/sortable_list` for room/column header reordering. See
  README's "Architecture notes".
- `moodle-reviewer` security pass: approved as-is, no critical/high
  findings. Flagged one forward-looking requirement to carry into the
  grid build — `add_slot()` must validate a submission belongs to this
  scheduler's own linked `confprogram` instance before inserting, since
  submission ids are global, not per-course.
- Phase 3.3: the drag-and-drop schedule grid (edit mode). Room CRUD with
  hex-colour theming and drag-reorder (`core/sortable_list`), block
  scheduling/rescheduling/unscheduling via `core/dragdrop`, column-spanning
  blocks (Lunch/Plenary), a server-authoritative SnapGap + true-overlap
  check with correct inclusive-boundary math, an instant favourite-star
  toggle that calls `mod_confprogram\api::add_favourite()`/
  `remove_favourite()` directly, fullscreen toggle, and track pill badges.
  Implemented the chain-of-custody check flagged by the scaffold review:
  `add_slot()` now verifies a submission was actually accepted by *this*
  scheduler's own linked `confprogram` instance specifically (not merely
  accepted by some confprogram instance somewhere), compensating for
  `mod_confprogram\api::get_decision()` not itself being instance-scoped.
  Every external function instance-scopes every room/slot id it's given
  via a shared `scheduler_context_trait`, following the IDOR-prevention
  pattern established in the sibling plugins.
- `moodle-reviewer` re-pass on the grid feature: approved, no
  critical/high/medium findings. Two lows: a dead lang string (removed),
  and a same-user cross-instance favourite-display inconsistency whose
  root cause is `mod_confprogram\api::is_favourited()` not being
  confprogram-instance-scoped — tracked as a known open item in the
  coordination repo's `RELATIONS.md`/`SUMMARY.md`, not fixed here since
  it lives in the already-shipped sibling plugin.
- Phase 3.4: the autoscheduler. New `confscheduler_sessiontag` table
  implements a plugin-local "session" grouping label (no such concept
  exists in the shipped `mod_confsubmissions`/`mod_confprogram` schema)
  via `api::set_session_tag()`/`get_session_tags()`, exposed through an
  inline input in the unscheduled panel and a new
  `mod_confscheduler_set_session_tag` AJAX endpoint, chain-of-custody
  checked the same way `add_slot()` is. `api::run_autoscheduler()` places
  accepted-but-unscheduled submissions into an organiser-chosen time
  window in three priority tiers (same-session-tag consecutive-same-room,
  then same-track same-room preference with soft different-room-overlap
  avoidance, then unconstrained), with per-tier processing order
  (and per-placement room search order) shuffled via a self-contained
  seedable RNG so re-runs vary without mutating PHP's global RNG state.
  Every candidate placement is attempted through `add_slot()` itself
  (wrapped in try/catch) rather than re-implementing its SnapGap/overlap
  math, so the autoscheduler can never place something `add_slot()` would
  have refused. New `mod_confscheduler_run_autoscheduler` AJAX endpoint
  and "Run autoscheduler" modal (time window, default duration, optional
  "clear existing schedule in window first").
