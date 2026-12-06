# Privacy notes

Exam monitoring touches personal data. This page describes what Exam Heartbeat stores. It is not legal advice, and your own legal basis, notices and retention policy apply.

## What is stored

| Data | Why | Table |
|---|---|---|
| Attempt presence, last seen, idle time, page, address, user agent | Live status and alerts | `local_examheartbeat_session` |
| Behaviour counters: tab switches, focus loss, copy and paste, reloads | Integrity alerts | session |
| Device details: Safe Exam Browser use, platform, battery, connection quality, camera state | Device alerts and report | session |
| Event log | Timeline and report | `local_examheartbeat_event` |
| Alerts and who handled them | Alerting | `local_examheartbeat_alert` |
| Messages, locks, blocks and receipts | Proof of delivery | `command`, `receipt` |
| Screenshots | Only if the learner shares their screen | `shot` and the Moodle file store |
| Incident notes and audit trail | Record keeping | `note`, `notelog` |
| Share links | Report sharing | `share` |

## What is not stored

- Camera images. The camera check only reads whether a camera is live.
- Keystrokes or typed answers.
- Anything from outside the quiz page.

## Learner transparency

A badge tells learners that monitoring is on. Screen sharing is requested with a plain explanation and can be refused. Refusal is recorded, and whether it matters is your policy: optional, required or enforced.

## Controls

- Retention settings delete old monitoring data and screenshots on a schedule.
- The privacy provider exports and erases a user's data, and deletes everything for a quiz when its context is erased.
- Report sharing hides learner names by default.
- Names can be blurred on the dashboard.

## Suggested notice

> During this exam your browser reports whether it is active, which page you are on, and device information such as battery and connection quality. Staff can see this live and in a report. Screen sharing, if requested, is your choice and only your screen is captured while the exam is open.
