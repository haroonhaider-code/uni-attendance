# Uni Attendance — Design Standards (Expert version)

> **AMENDMENT — Dashboard v2 (2026-12-03, Haroon approved):** The visual system in this document (§1, §2, §4, §6) is SUPERSEDED by Dashboard v2 as built: FAST NUCES seal logo (`public/images/fast-nuces-logo.png`, 40px nav / 80px login, hard width/height + inline style), slate text + sky primary `#0284C7` + FAST blue `#16498C` / `#0093DD`, FAST amber `#F59E0B` sparingly, green `#048C34` for In/Approved, red ONLY for the Rejected status pill. Gradient icon chips, avatar/initials circles, sky-600 filled buttons, and the "At a glance" strip are all part of v2. Do NOT "fix" v2 back to the old slate-900 single-accent / "UA" monogram system. The layout rules in §3, §5, §7 and §8 still apply.


Applies to every authenticated page: Dashboard, Employees, Devices, Attendance
(Punches), Leaves. Locked palette: **slate-900 + one sky accent only**.
No Tailwind config change, no Tailwind v3 → v4 migration, no GharZay orange,
no per-card/per-section colours, no new colour token (there is no "navy" token —
the dark in this system is `slate-900`).

## 1. Palette — allowed classes only

| Role | Class | Use |
|---|---|---|
| Page background | `bg-slate-100` | `layouts/app.blade.php`, `layouts/guest.blade.php` |
| Card / nav background | `bg-white` | Cards, nav bar, page header |
| Headings, primary buttons, wordmark | `bg-slate-900` / `text-slate-900` | H2/H3, primary buttons, UA mark |
| Body text | `text-slate-600` | Table cells, descriptions |
| Muted text | `text-slate-500`, `text-slate-400` | Subtitles, "—" placeholders, footnotes |
| Borders, dividers | `border-slate-200`, `divide-slate-100` | Card borders, table dividers |
| Table header row | `bg-slate-50` | `<thead>` |
| Row hover | `hover:bg-slate-50` | `<tr>` |
| **Single accent** | `text-sky-600`, `bg-sky-50`, `text-sky-700`, `ring-sky-500`, `border-sky-300` | Links, focus rings, icon tiles, accent badges, card hover border |
| Focus ring (all interactive) | `focus-visible:ring-2 focus-visible:ring-sky-500` | Links, buttons, whole-card links |

**Forbidden on any page:** `indigo-*`, `emerald-*`, `rose-*`, `violet-*`, `cyan-*`,
`amber-*`, `orange-*`, `green-*` (except the two feedback exceptions in §6),
`gray-*` (use `slate-*`), per-card icon colours, gradient backgrounds.

## 2. Brand / browser tab

- Nav wordmark: `slate-900` rounded square (`h-9 w-9`, `rounded-lg`) with white
  bold `UA`, followed by `Uni Attendance` in `text-slate-900 font-semibold`.
  Implemented in `components/application-logo.blade.php` (single source of
  truth) + `layouts/navigation.blade.php`. The same component renders the
  login-page monogram at `h-20 w-20 text-2xl` in `layouts/guest.blade.php`.
  The Laravel SVG logo is gone from nav and login.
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
  right side a sky text link (`text-sm font-semibold text-sky-600 hover:text-sky-700`).
- Flash messages: success `bg-green-50 border border-green-200 text-green-700`,
  errors `bg-red-50 border border-red-200 text-red-700` (see §6 exceptions).
- "Back to Dashboard": plain muted text link (`text-sm text-slate-500 underline`
  or `text-sky-600`), never a button.

## 4. Buttons — exactly one primary + one secondary per page

| Role | Classes | Example per page |
|---|---|---|
| **Primary** (one per page: the main create/save action) | `bg-slate-900 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-800 focus-visible:ring-2 focus-visible:ring-sky-500` (or `<x-primary-button>`, same tokens) | Employees: `+ Add Employee`; Devices: `+ Add Device`; Punches: `Save Punch`; Leaves: `+ Apply Leave` |
| **Secondary** (one per page: search / filter submit) | `bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-sky-500` (or `<x-secondary-button>`) | `Search` / `Filter` submit button |
| Text link (not a button) | `text-sm text-slate-500 underline` | `Clear` (reset filter), `Back to Dashboard` |
| Row action — edit/view | `text-sky-600 hover:text-sky-700 underline` (or plain sky text link) | `Edit` |
| Row action — delete | `text-red-600 hover:text-red-700 underline` + `confirm()` | `Delete` — see §6 |

Rules: never two filled buttons side by side; never an indigo/sky filled button
(the accent is for text, tiles, rings and tints — filled buttons are slate-900);
cancel/back actions are text links, not secondary buttons.

## 5. Tables — one pattern for all pages

- Always wrap: `<div class="overflow-x-auto"><table class="min-w-full divide-y divide-slate-100 text-sm">`.
- `<thead class="bg-slate-50">`, `<th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">`.
- `<tbody class="divide-y divide-slate-100 bg-white">`, rows `<tr class="transition hover:bg-slate-50">`,
  cells `px-6 py-4` (`whitespace-nowrap` on ID/date/status columns only).
- Identity cell: name `font-semibold text-slate-900` + ID sub-line `text-xs text-slate-500`.
  Never an avatar/initials circle — the employee ID is the identifier.
- Missing value: `—` in `text-slate-400`. Never a blank cell, never `-` styled as data.
- Pagination (`{{ $x->links() }}`) sits below the table in `<div class="mt-4">`.
- Mobile: the `overflow-x-auto` wrapper scrolls the table; the page itself never
  scrolls horizontally.

### Empty state (designed, inside the table — never a bare one-line row)

```blade
@empty
<tr><td colspan="N" class="px-6 py-12 text-center">
    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
        {{-- Heroicon outline, h-6 w-6, matching the section --}}
    </span>
    <p class="mt-3 text-sm font-semibold text-slate-900">No &lt;items&gt; yet</p>
    <p class="mt-1 text-sm text-slate-500">&lt;One plain sentence: what to do next.&gt;</p>
    {{-- Primary action ONLY if a create route exists for this page --}}
    <a href="{{ route('<items>.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-slate-800 focus-visible:ring-2 focus-visible:ring-sky-500">Add &lt;Item&gt;</a>
</td></tr>
@endforelse
```

- Employees empty: title `No employees yet`, text `Add your first employee to start tracking attendance.`, action `Add Employee` → `employees.create`.
- Devices empty: title `No devices yet`, text `Add your first device (e.g. ZKTeco K40 Pro).`, action `Add Device` → `devices.create`.
- Punches empty: title `No punches yet`, text `Machine se punch aate hi yahan dikhega.`, action is a **secondary** link `Open Attendance` → `punches.index` (no create route; the manual test-punch form lives on that page).
- Leaves empty: title `No leaves yet`, text `Leave requests will appear here once submitted.`, action `Apply Leave` → `leaves.create`.
- Filtered empty (a search/filter returned nothing): same shell, title `No <items> found`, text `Try a different search or clear the filter.`, no create action — the `Clear` text link is already beside the filter.

## 6. Badge map — the word carries the meaning, never colour alone

Single-accent rule means badges use **slate + sky only**. Approved vs Rejected
must therefore differ by fill/weight as well as text — never by green vs red.
Two narrow, sanctioned exceptions to the palette exist and are the only ones:
(1) destructive `Delete` stays red **text only** (`text-red-600`, never a filled
red button) so a destructive action stays recognisable; (2) success/error flash
messages and validation errors may use green/red **tints + text only**
(`bg-green-50 text-green-700`, `bg-red-50 text-red-700`, `text-red-600`).
No other green/red/amber anywhere.

| Value | Badge classes | Meaning cue |
|---|---|---|
| Punch `in` | `bg-sky-50 text-sky-700` + dot `bg-sky-500` | `In` — sky = active/attention |
| Punch `out` | `bg-slate-100 text-slate-700` + dot `bg-slate-400` | `Out` — neutral |
| Punch source `biometric` | `bg-sky-50 text-sky-700` | `Biometric` |
| Punch source `mobile` | `bg-slate-100 text-slate-700` | `Mobile` |
| Punch source `csv_import` | `bg-white text-slate-600 ring-1 ring-inset ring-slate-200` | `CSV Import` |
| Leave `pending` | `bg-white text-sky-700 ring-1 ring-inset ring-sky-600/30` + dot `bg-sky-500` | `Pending` — outlined accent = awaiting action |
| Leave `approved` | `bg-slate-900 text-white` | `Approved` — solid dark = final |
| Leave `rejected` | `bg-slate-100 text-slate-500` | `Rejected` — muted = dismissed |
| Leave type | plain text, `ucfirst($l->type)` (`Casual` / `Earned` / `Sick`) | No badge — it is a category, not a state |
| Department (in Employees table) | `bg-sky-50 text-sky-700` | Department name |
| Employee `is_active` true | `bg-sky-50 text-sky-700` | `Active` |
| Employee `is_active` false | `bg-slate-100 text-slate-500` | `Inactive` |
| Device `is_active` true / false | Same as employee active/inactive | `Active` / `Inactive` |
| Device `connection_type` | plain text (`adms_push`, `sdk_pull`, `isapi`, `biostar_api`, `csv_usb`) | No badge — it is a value, not a state |
| Employee `role` | plain text (`employee` / `admin` / `super_admin`) | No badge |

Badge base (all): `inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold`.
Unknown enum value (defensive): never force it into a badge — render the raw
value as plain `text-slate-600` (explicit `@else` branch). The `in`/`out`,
`pending`/`approved`/`rejected` branches must be explicit `@if / @elseif`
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
Keep the Manual Test Punch card above the table (it is the only way to create
a punch before the machine is live): heading `Manual Test Punch`, the existing
explanatory sentence, `Save Punch` = primary. Filter row: Employee ID + date
inputs + secondary `Filter` + `Clear` text link (only when a filter is active).
Table columns: Employee ID · Punch Time (`d M Y, h:i A`) · Type (In/Out badge,
§6) · Source (badge, §6) · Device Serial. Keep `$employee_id`, `$date`,
`$employees` (datalist); classes only. Do **not** add a per-row name lookup —
the dashboard controller does not eager-load the employee relation.

### Leaves (`leaves.index`)
Columns: Employee (name + `ID …`) · Type (`ucfirst`) · From (`d M Y`) ·
To (`d M Y`) · Reason (plain text, `—` when null) · Status (badge, §6) ·
actions (`Edit` / `Delete` as above). Toolbar: status `<select>` (All /
pending / approved / rejected) + secondary `Filter` + `Clear`; primary
`+ Apply Leave`. Keep `$status`; classes only.

### Dashboard (`dashboard.blade.php`) — already rebuilt to this standard
KPI grid `grid grid-cols-2 gap-4 lg:grid-cols-3`; the 4 cards with an index
route (Employees, Devices, Punches, Leaves) are whole-card `<a>` links with
`hover:border-sky-300 hover:shadow-md focus-visible:ring-2 focus-visible:ring-sky-500`;
Departments and Shifts have **no** index route, so they are static cards with
the same shell and a muted `No separate page` line — never a fake link.
Main content is a 2-column grid (`grid grid-cols-1 gap-6 lg:grid-cols-2`):
Employees | Leaves on row 1, Recent Punches full-width (`lg:col-span-2`) on
row 2. Leaves is a proper 4-column table with status badges, not a list.
All three sections use the §5 empty state. No fake stats anywhere: no
"Present today", no "Late %", no invented counts — only the 9 variables the
controller already passes (`$employeeCount`, `$departmentCount`, `$shiftCount`,
`$deviceCount`, `$punchCount`, `$leaveCount`, `$employees`, `$punches`, `$leaves`).
Footer note: `Each section shows up to 10 recent records.` (true — the
controller uses `take(10)`).

## 8. Do not

- Do not add a new colour for a new state — extend §6 with slate/sky only.
- Do not turn a KPI card into a link unless its index route exists.
- Do not add stats the controller does not pass (no "today" counts without a
  controller change — and that change is out of scope for this redesign).
- Do not change routes, models, controllers, migrations or `tailwind.config.js`.
- Do not restyle `welcome.blade.php` (public landing page, still Laravel
  branded) or the framework pagination views in this pass — both are noted
  follow-ups, not part of this redesign.
