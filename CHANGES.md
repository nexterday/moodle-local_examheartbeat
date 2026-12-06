# Changes

## 1.0.0 (beta)

First release, feature complete.

- Live exam dashboard: wall, table, timeline and devices views, KPI chips, heartbeat trace, event feed, command palette, keyboard shortcuts, five themes with accent colours (Appearance window), privacy blur.
- Operations center across all exams the user may watch.
- 26 alert types with severity, de-duplication, acknowledge, resolve and self clearing.
- Messages to one, many or all as toast, drawer or pop up, with confirmation and receipts.
- Lock screen, block from exam (with optional server side end of attempt), unlock.
- Time extension, quiz overrides, role grants, ending attempts and shortcuts to Moodle pages.
- Optional consent based screen sharing with screenshots, and camera liveness check.
- Safe Exam Browser and bring your own device telemetry: SEB detection, lab versus own device, platform, battery, connection, freezes, restarts.
- Incident log with categories, owner, escalation, show stopper flag, resolution and audit trail.
- Exam report with outage detection, unanswered questions, overshoots, exceptions, psychometrics and a verdict, as Markdown, HTML and text.
- Sharing by email and by expiring, revocable, anonymised links.
- Privacy API provider, retention settings, scheduled evaluation and cleanup tasks.
- Prebuilt AMD modules.
- Easy access: a staff link on the quiz page (live count during the exam, report afterwards), a course menu entry for the operations center, a quiz settings menu entry, an "exam ended, report ready" message to proctors, and the companion `quiz_examheartbeat` plugin for the Results menu.

### Fixed during first install

- Message providers used constants that no longer exist in Moodle 4.4 and later; they now use `MESSAGE_DEFAULT_ENABLED`.
- Required text columns no longer declare an empty string default, which XMLDB reports as a debugging message.

- The dashboard and the learner script read their settings from a data attribute instead of `js_call_amd` arguments, which Moodle limits to 1024 characters.
- The quiz report plugin declares the `examheartbeat` string that the quiz Results menu asks for.

### Packaging

Two plugins: `local_examheartbeat` (required) and `quiz_examheartbeat` (optional Results menu entry, depends on the first).

### Known gaps

- Not yet run against a real Moodle site, real PHPUnit, Behat or moodle-plugin-ci.
- Block is enforced in the browser unless "end the attempt now" is chosen.
- Source map files in `amd/build` are placeholders.
