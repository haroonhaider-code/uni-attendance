# Biometric Policy — Uni Attendance (FAST-NUCES, CFD Campus)

Locked rules for fingerprint data. These are enforced by design, not by
accident: the moment ADMS ingestion is built, it must follow this document.
Any change to this policy needs a security review first.

## 1. What the server stores — and what it never stores

- Fingerprint **templates stay on the device** (ZKTeco K40 Pro). The device
  matches the fingerprint on-device and sends only the match result.
- The server stores, per punch, only: `employee_id`, `punch_time`,
  `punch_type` (`in`/`out`), `source` (`biometric`/`manual`/
  `correction`/`csv_import`/`auto`), `device_serial`,
  `verification_factors` / `verification_status` (only for device
  punches — the factors the device actually reported, never an
  invented second factor), and (for manual HR corrections only) a
  short `note`.
- **A `mobile` source no longer exists** (Master Report 8 P2):
  the old §1 list and §2 below said manual punches were saved as
  `mobile` — that was true before migration 2026_12_03_210100
  added the real `manual` (and `correction`) source values. A
  manual HR-correction punch is saved as `manual` with a note
  starting `HR correction: `; an approved punch-correction punch
  is saved as `correction`; an auto check-out is saved as `auto`.
  No punch is CREATED as `mobile` any more — the value survives
  only on rows written before migration 210100, which
  `AttendancePunch::sourceLabel()` re-reads from their note. There
  is no mobile app and no mobile punch path.
- **Raw fingerprint images and fingerprint templates are NEVER stored,
  logged, or transmitted** — not in the database, not in
  `storage/logs/laravel.log`, not in backups as plaintext, and not in any
  request payload the server keeps. The server accepts only the fields
  listed above from a device; any template/image payload field is
  rejected/ignored.
- **No `template` / `fingerprint_image` / `biometric_*` column may be
  added** to any table without a security review. (Today no such column
  exists anywhere in the schema — this rule keeps it that way.)

## 2. Enrolment and consent

- Enrolment happens on the device, by an admin login (employee ID + name),
  and is synced to the server as an employee record only — never as a
  template.
- Before enrolment, the staff member's consent is recorded (date + method).
  A non-biometric alternative (card / PIN) is a first-class option for
  anyone who does not consent to fingerprint enrolment.
- Manual punches are never labelled `biometric`: the manual HR-correction
  form saves `source='manual'` with a `note` starting `HR correction: `,
  and every manual punch is written to the audit log (`audit_logs`, action
  `punch.created`) with the user who entered it. (Master Report 8 P2:
  the old text here said the form saved `source='mobile'` because "the
  `source` enum has no `manual` value yet" — migration 2026_12_03_210100
  added `manual` (and `correction`) long ago, so that claim was stale.)

## 3. Retention

- **Proposal: 2 years, then anonymise/archive.** Punch records are kept
  for 2 years from the punch date (payroll / dispute window), then
  anonymised (employee link removed) or archived off the live database.
  The exact period is to be confirmed with FAST admin/HR; until confirmed,
  nothing is auto-deleted — retention is a manual, audited decision.
- No scheduled purge exists yet. Do not add one without the confirmed
  retention period and an audit-logged purge record.

## 4. Leaver workflow (when a staff member leaves)

1. Deactivate the employee (`is_active = false`) — never hard-delete a
   record that has punch/leave history.
2. Remove the enrolment from the device (delete the fingerprint template
   on the K40 Pro) and record that it was done.
3. Anonymise or delete personal data per the confirmed retention rule
   (name/email/designation), keeping only the anonymised attendance
   figures the university must retain.
4. The whole action is audit-logged (`audit_logs`).

Note the current schema split: deleting an employee cascade-deletes their
leaves but orphans their punches (punches carry a plain-string
`employee_id`, no foreign key). That is why step 1 is "deactivate, don't
delete" — a single hard-delete rule for linked punches/leaves is a
Phase 2 decision.

## 5. Sensitive fields already collected

- `Leave.reason` is free text and routinely contains health information
  (sick-leave reasons). Treat it as sensitive: it is shown only to
  logged-in staff on the Leaves pages, and access restriction (role-based
  scoping) is Phase 2. Consider encrypting it at rest (Laravel encrypted
  cast) in Phase 2.
- `Employee.email` is collected (nullable) for contact purposes only.
  If it is not needed, drop it rather than keeping personal data
  without a purpose.
- `audit_logs` records who changed what and when (user, action, old/new
  values, IP). It is append-only and has no delete route in the app.
