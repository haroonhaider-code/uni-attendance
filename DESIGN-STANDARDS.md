# Uni Attendance — Design Standards (Expert version)

> **AMENDMENT — Reconciled 2026-12-03 (Panel Round 1, P5):** The old
> slate-900-single-accent system described in §§1/4/6 below is RETIRED.
> The standard IS the v2/v3 system as built on the dashboard and now applied
> to every index/create/edit page: FAST NUCES seal logo
> (`public/images/fast-nuces-logo.png`, 40px nav / 80px login, hard
> width/height + inline style), slate text + **sky-700 primary**
> (`bg-sky-700`, `#0369A1`) + FAST blue `#16498C` / `#0093DD` gradient
> chips, emerald for In/Approved, amber for Out/Pending/Late, red ONLY for
> Rejected/Delete. Gradient icon chips, avatar/initials circles, sky-700
> filled buttons, and the "At a glance" strip are all part of the standard.
> Do NOT "fix" v3 back to the old slate-900 single-accent / "UA" monogram
> system. The layout rules in §3, §5, §7 and §8 still apply.
>
> **AMENDMENT — Panel Round 4 (2026-12-03): ONE primary button colour —
> `bg-sky-700` (hover `bg-sky-800`) everywhere for filled primary buttons
> (was `bg-sky-600`). Text links stay `text-sky-700` (WCAG AA 5.93:1);
> `text-sky-600` (4.10:1) must not be used for text. Chart/legend fills
> (dashboard bars/dots) are NOT buttons and keep `bg-sky-600`.


Applies to every authenticated page: Dashboard, Employees, Devices, Attendance
(Punches), Leaves, Reports, Audit Log. Locked palette: **slate text +
sky-700 primary + FAST blue gradient chips + emerald/amber status colours**
(see §6). No Tailwind config change, no Tailwind v3 → v4 migration, no
GharZay orange, no new colour token (there is no "navy" token — the dark in
this system is `slate-900`, used for text and KPI numbers only, never for
filled primary buttons).

## 1. Palette — allowed classes only

| Role | Class | Use |
|---|---|---|
| Page background | `bg-slate-100` | `layouts/app.blade.php`, `layouts/guest.blade.php` |
| Card / nav background | `bg-white` | Cards, nav bar, page header |
| Headings | `text-slate-900` | H2/H3 |
| Primary buttons | `bg-sky-700` / `hover:bg-sky-800` | The one filled primary per page (see §4) |
| Body text | `text-slate-600` | Table cells, descriptions |
| Muted text | `text-slate-500` (min), `text-slate-600` at `text-xs` | Subtitles, "—" placeholders, footnotes. `text-slate-400` on content text is FORBIDDEN (fails WCAG AA, ~2.9:1 on white) — use `text-slate-600` |
| Borders, dividers | `border-slate-200`, `divide-slate-100` | Card borders, table dividers |
| Table header row | `bg-slate-50` | `<thead>` |
| Row hover | `hover:bg-slate-50` | `<tr>` |
| **Primary accent** | `bg-sky-700`, `text-sky-700`, `bg-sky-50`, `ring-sky-500`, `border-sky-300` | Filled primary buttons (`bg-sky-700`), text links (`text-sky-700`, WCAG AA 5.93:1 on white — `text-sky-600` is 4.10:1 and FAILS AA for normal text), focus rings, icon tiles, accent badges, card hover border |
| **Status colours** | `emerald-*` (In / Approved / Present), `amber-*` (Out / Pending / Late), `red-*` (Rejected / Delete only) | Status badges only — see the badge map in §6 |
| **Gradient chips** | `from-sky-500 to-[#16498C]`, `from-[#0093DD] to-[#16498C]`, `from-emerald-500 to-[#048C34]` | KPI icon chips and avatar/initials circles (dashboard) |
| Focus ring (all interactive) | `focus-visible:ring-2 focus-visible:ring-sky-500` | Links, buttons, whole-card links, hamburger, user-menu trigger |

**Forbidden on any page:** `indigo-*`, `rose-*`, `violet-*`, `cyan-*`,
`orange-*`, `green-*` (except the emerald status use in §6),
`gray-*` (use `slate-*`). Gradient backgrounds are allowed ONLY for the
icon chips / avatar circles listed above.

## 2. Brand / browser tab

- Nav wordmark: FAST NUCES seal logo (`public/images/fast-nuces-logo.png`,
  40px nav / 80px login, hard width/height) + two-line lockup `FAST NUCES —
  CFD` / `Uni Attendance` (`layouts/navigation.blade.php`). Implemented in
  `components/application-logo.blade.php` (single source of truth).
  The Laravel SVG logo and the old `UA` monogram are gone from nav and login.
- Browser tab: `APP_NAME="Uni Attendance"` in `.env.example` (and in the live
  `.env` on the laptop — `.env` is git-ignored, so it is **not** in the repo).
  Both layouts already render `<title>{{ config('app.name', 'Laravel') }}</title>`,
  so no title hard-coding is needed. `VITE_APP_NAME="${APP_NAME}"` follows
  automatically.

## 3. Page shell (all 4 index pages + dashboard)

- Header slot: `h2` `text-xl font-semibold text-slate-900` + one muted subtitle
  line (`text-sm text-slate-500`) where it adds information. No welcome banner,
  no date line.
- Content wrapper: `<div class="py-6 sm:py-8"><div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">`.
- Card shell: `overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm`.
- Section header inside a card: `flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5`;
  title `text-base font-semibold text-slate-900`, subtitle `text-sm text-slate-500`,
  right side a sky text link (`text-sm font-semibold text-sky-700 hover:text-sky-800`).
- Flash messages: success `bg-green-50 border border-green-200 text-green-700`,
  errors `bg-red-50 border border-red-200 text-red-700` (see §6 exceptions).
- "Back to Dashboard": plain muted text link (`text-sm text-slate-500 underline`
  or `text-sky-700`), never a button.

## 4. Buttons — exactly one primary + one secondary per page

| Role | Classes | Example per page |
|---|---|---|
| **Primary** (one per page: the main create/save action) | `bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500` | Employees: `+ Add Employee`; Devices: `+ Add Device`; Punches: `Save Punch`; Leaves: `+ Apply Leave` |
| **Secondary** (one per page: search / filter submit) | `bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-sky-500` (or `<x-secondary-button>`) | `Search` / `Filter` submit button |
| Text link (not a button) | `text-sm text-slate-500 underline` | `Clear` (reset filter), `Back to Dashboard` |
| Row action — edit/view | `text-sky-700 hover:text-sky-800 underline` (or plain sky text link) | `Edit` |
| Row action — delete | `text-red-600 hover:text-red-700 underline` + `confirm()` | `Delete` — see §6 |

Rules: never two filled buttons side by side; the ONE filled primary per
page is sky-700 (never slate-900, never indigo); cancel/back actions are
text links, not secondary buttons.

## 5. Tables — one pattern for all pages

- Always wrap: `<div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-100 text-sm">`.
- `<thead class="bg-slate-50">`, `<th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">`.
- `<tbody class="divide-y divide-slate-100 bg-white">`, rows `<tr class="transition hover:bg-slate-50">`,
  cells `px-6 py-4` (`whitespace-nowrap` on ID/date/status columns only).
- Identity cell: name `font-semibold text-slate-900` + ID sub-line `text-xs text-slate-500`.
  Never an avatar/initials circle — the employee ID is the identifier.
- Missing value: `—` in `text-slate-600`. Never a blank cell, never `-` styled as data.
- Pagination (`{{ $x->links() }}`) sits below the table in `<div class="mt-4">`.
- Mobile: the `overflow-x-auto` wrapper scrolls the table; the page itself never
  scrolls horizontally.

### Empty state (designed, inside the table — never a bare one-line row)

```blade
@empty
<tr><td colspan="N" class="px-6 py-12 text-center">
    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
        {{-- Heroicon outline, h-6 w-6, matching the section --}}
    </span>
    <p class="mt-3 text-sm font-semibold text-slate-900">No &lt;items&gt; yet</p>
    <p class="mt-1 text-sm text-slate-500">&lt;One plain sentence: what to do next.&gt;</p>
    {{-- Primary action ONLY if a create route exists for this page --}}
    <a href="{{ route('<items>.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add &lt;Item&gt;</a>
</td></tr>
@endforelse
```

- Employees empty: title `No employees yet`, text `Add your first employee to start tracking attendance.`, action `Add Employee` → `employees.create`.
- Devices empty: title `No devices yet`, text `Add your first device (e.g. ZKTeco K40 Pro).`, action `Add Device` → `devices.create`.
- Punches empty: title `No punches yet`, text `Machine se punch aate hi yahan dikhega.`, action is a **secondary** link `Open Attendance` → `punches.index` (no create route; the manual test-punch form lives on that page).
- Leaves empty: title `No leaves yet`, text `Leave requests will appear here once submitted.`, action `Apply Leave` → `leaves.create`.
- Filtered empty (a search/filter returned nothing): same shell, title `No <items> found`, text `Try a different search or clear the filter.`, no create action — the `Clear` text link is already beside the filter.

## 6. Badge map — the word carries the meaning, never colour alone

Badges always carry text (`In` / `Out` / `Pending` / `Approved` /
`Rejected` / `Cancelled`), so status is never colour-only. The v3 badge system uses
**emerald for positive states, amber for attention states, red only for
Rejected/Delete**. Two sanctioned exceptions: (1) destructive `Delete`
stays red **text only** (`text-red-600`, never a filled red button);
(2) success/error flash messages and validation errors may use green/red
**tints + text only** (`bg-green-50 text-green-700`, `bg-red-50
text-red-700`, `text-red-600`).

| Value | Badge classes | Meaning cue |
|---|---|---|
| Punch `in` | `bg-emerald-50 text-emerald-700` + dot `bg-emerald-500` | `In` — emerald = in the building |
| Punch `out` | `bg-amber-50 text-amber-700` + dot `bg-amber-500` | `Out` — amber = left |
| Punch source `biometric` | `bg-sky-50 text-sky-700` | `Biometric` |
| Punch source `mobile` | `bg-slate-100 text-slate-700` | `Mobile` |
| Punch source `csv_import` | `bg-white text-slate-600 ring-1 ring-inset ring-slate-200` | `CSV Import` |
| Leave `pending` | `bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/30` + dot `bg-amber-500` | `Pending` — amber = awaiting action |
| Leave `approved` | `bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/30` + dot `bg-emerald-500` | `Approved` — emerald = final, positive |
| Leave `rejected` | `bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/30` + dot `bg-red-500` | `Rejected` — red = denied |
| Leave `cancelled` | `bg-slate-100 text-slate-600 ring-1 ring-inset ring-slate-300` + dot `bg-slate-400` | `Cancelled` — slate = withdrawn, not a decision |
| Leave type | plain text, `ucfirst($l->type)` (`Casual` / `Earned` / `Sick`) | No badge — it is a category, not a state |
| Department (in Employees table) | `bg-sky-50 text-sky-700` | Department name |
| Employee `is_active` true | `bg-emerald-50 text-emerald-700` | `Active` |
| Employee `is_active` false | `bg-slate-100 text-slate-600` | `Inactive` |
| Device `is_active` true / false | Same as employee active/inactive | `Active` / `Inactive` |
| Device `connection_type` | plain text (`adms_push`, `sdk_pull`, `isapi`, `biostar_api`, `csv_usb`) | No badge — it is a value, not a state |
| Employee `role` | plain text (`employee` / `admin` / `super_admin`) | No badge |

Badge base (all): `inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold`.
Unknown enum value (defensive): never force it into a badge — render the raw
value as plain `text-slate-600` (explicit `@else` branch). The `in`/`out`,
`pending`/`approved`/`rejected`/`cancelled` branches must be explicit `@if / @elseif`
pairs, never `@if in @else out`.

## 7. Per-page application notes

### Employees (`employees.index`)
Columns: Employee (name + `ID …`) · Designation · Department (badge, §6) ·
Shift · Campus · Role (plain text) · Active (badge, §6) · actions (`Edit` sky link,
`Delete` red text link + confirm). Toolbar: search input (name/ID) + secondary
`Search` + `Clear` text link (only when a search is active) on the left;
primary `+ Add Employee` on the right. Keep the existing `$search` variable
and route names; change classes only.

### Devices (`devices.index`)
Columns: Name · Brand · Model · Serial · IP Address · Port · Connection
(plain text) · Active (badge) · actions (`Edit` / `Delete` as above). Toolbar:
search (name/brand/serial) + secondary `Search` + `Clear`; primary
`+ Add Device`. Keep `$search`; classes only.

### Attendance / Punches (`punches.index`)
Keep the "Record Punch (HR correction)" card above the table (it is the only
way to create a punch before the machine is live): heading `Record Punch (HR
correction)`, with helper text that it writes directly to the record and is
audit-logged, plus a `Note` (correction reason) field. `Save Punch` = primary.
Punches are append-only — no edit/delete. Filter row: Employee ID + date
inputs + secondary `Filter` + `Clear` text link (only when a filter is active).
Table columns: Employee (name + `ID …`) · Department · Punch Time
(`d M Y, h:i A`) · Type (In/Out badge, §6) · Source (badge, §6) · Device
Serial · Note. The controller eager-loads `employee` (with department).
Filters: employee ID, single date, month picker, date range (from/to).
Keep `$employee_id`, `$date`, `$employees` (datalist).

### Leaves (`leaves.index`)
Columns: Employee (name + `ID …`) · Type (`ucfirst`) · From (`d M Y`) ·
To (`d M Y`) · Reason (plain text, `—` when null) · Status (badge, §6) ·
actions (`Edit` / `Cancel` / `Delete` as below). Toolbar: status `<select>` (All /
pending / approved / rejected / cancelled) + secondary `Filter` + `Clear`; primary
`+ Apply Leave`. Keep `$status`; classes only.

Status is NEVER changed from the Edit form (no Status dropdown — the old
one was a self-approval bypass): it changes only via Approve / Reject /
Cancel on the list. `Edit`: admin any status, owner only while pending.
`Cancel`: pending leave — owner or admin; approved leave — admin only with
a mandatory decision note (HR approval path). `Delete`: admin only, never
an approved leave. Entitlements are adjusted on the separate admin page
`leave-balances.index` (nav: Entitlements).

### Dashboard (`dashboard.blade.php`) — already rebuilt to this standard
KPI grid `grid grid-cols-2 gap-4 lg:grid-cols-3`; the 4 cards with an index
route (Employees, Devices, Punches, Leaves) are whole-card `<a>` links with
`hover:border-sky-300 hover:shadow-md focus-visible:ring-2 focus-visible:ring-sky-500`;
Departments and Shifts have index routes (`departments.index` /
`shifts.index`, since Round 2), so their cards link to their pages like
the other four — never a static card, never a fake link.
Main content is a 2-column grid (`grid grid-cols-1 gap-6 lg:grid-cols-2`):
Employees | Leaves on row 1, Recent Punches full-width (`lg:col-span-2`) on
row 2. Leaves is a proper 4-column table with status badges, not a list.
All three sections use the §5 empty state. No fake stats anywhere: the
dashboard now shows REAL today figures from the controller
(`$todayStats`: present / late / early out / on-leave / absent; `$todayPunches`;
`$myToday` / `$myMonth` for the logged-in user) and the shift timeline
renders from the `Shift` record (`$shifts`). Footer note: `Each section
shows up to 10 recent records.` (true — the lists use `take(10)`).

## 8. Do not

- Do not add a new colour for a new state — extend §6 with slate/sky only.
- Do not turn a KPI card into a link unless its index route exists.
- Do not add stats the controller does not pass — "today" counts now come
  from `DashboardController` (`$todayStats`, `$todayPunches`, `$myToday`,
  `$myMonth`); if a new figure is needed, add it in the controller first.
- Do not change routes, models, controllers, migrations or `tailwind.config.js`
  except through a reviewed change (this document is a design standard, not
  a code freeze).
- `welcome.blade.php` is now lightly FAST-restyle (logo, "Uni Attendance",
  Login link, no stock Laravel red) — keep it that way, no Laravel branding.
