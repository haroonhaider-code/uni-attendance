@props(['disabled' => false])

{{-- v11 (2026-12-05): readonly inputs (profile name/email are HR-record
     data, readonly for everyone) now LOOK read-only - soft slate
     background, muted text - instead of looking exactly like an
     editable field and inviting a click that goes nowhere. Same
     treatment for disabled inputs. --}}
<input @disabled($disabled) {{ $attributes->merge(['class' => 'rounded-md border-slate-300 shadow-sm focus:border-sky-500 focus:ring-sky-500 read-only:bg-slate-50 read-only:text-slate-600 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500']) }}>
