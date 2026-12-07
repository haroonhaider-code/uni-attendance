<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ __('Role Rights') }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Choose which options each role gets. Changes apply to <strong>everyone</strong> with that role. For one person only, use the checklist on their <a href="{{ route('users.index') }}" class="text-sky-700 underline">user edit page (Users)</a> instead.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700" role="status">{{ session('success') }}</div>
            @endif

            {{-- Role selector. One section per role. --}}
            <div class="flex flex-wrap gap-2" role="tablist" aria-label="Role">
                @foreach ($roles as $roleKey => $roleLabel)
                    @if($roleKey === 'hr')
                    <span title="Nothing to change. HR already holds every grantable right" aria-disabled="true" class="inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold bg-slate-100 text-slate-400 ring-1 ring-inset ring-slate-200 cursor-not-allowed">{{ $roleLabel }} <span class="ml-1 text-xs font-normal">(nothing to change)</span></span>
                    @else
                    <a href="{{ route('role-rights.index', ['role' => $roleKey]) }}" @if($roleKey === $role) aria-current="page" @endif class="inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 {{ $roleKey === $role ? 'bg-sky-700 text-white' : 'bg-white text-slate-700 ring-1 ring-inset ring-slate-300 hover:bg-slate-50' }}">{{ $roleLabel }}</a>
                    @endif
                @endforeach
            </div>

            @if ($toggles === [])
                {{-- hr: empty by design. HR already holds every
                     grantable right, so there is nothing to add or
                     remove at role level for HR. --}}
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                    <h3 class="text-lg font-semibold text-slate-900">{{ $roles[$role] ?? $role }}. No role-level toggles</h3>
                    <p class="mt-1 text-sm text-slate-600">HR already holds every right that can be granted at role level (Employees list, Leave Balances, Reports, Audit Log). There is nothing to add here. To give one HR user something extra, use the checklist on their user edit page (there is nothing extra to give there either, for the same reason).</p>
                </div>
            @else
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                    <h3 class="text-lg font-semibold text-slate-900">{{ $roles[$role] ?? $role }} rights</h3>
                    <p class="mt-1 text-sm text-slate-600">Ticked = this role has the right. Unticked = the menu item / button disappears for everyone with this role (and the page itself refuses). Admin and super_admin rights are never listed here. They cannot be turned off.</p>

                    <form method="post" action="{{ route('role-rights.update', ['role' => $role]) }}" class="mt-6 space-y-8">
                        @csrf
                        @method('PUT')

                        @foreach (['Main menu', 'More menu', 'Actions'] as $group)
                            @php $groupToggles = array_filter($toggles, fn ($meta) => ($meta['group'] ?? '') === $group); @endphp
                            @if ($groupToggles !== [])
                                <div>
                                    <h4 class="text-base font-semibold text-slate-900">{{ $group }}</h4>
                                    <div class="mt-3 space-y-4">
                                        @foreach ($groupToggles as $key => $meta)
                                            <div class="rounded-lg bg-slate-50 px-3.5 py-3 ring-1 ring-inset ring-slate-200">
                                                <label class="inline-flex items-start">
                                                    <input type="hidden" name="permissions[{{ $key }}]" value="0">
                                                    <input type="checkbox" name="permissions[{{ $key }}]" value="1" {{ old('permissions.'.$key, $values[$key] ?? ($meta['default'] ?? false)) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                                                    <span class="ml-2 text-sm font-semibold text-slate-900">{{ $meta['label'] }}</span>
                                                </label>
                                                <p class="ml-7 mt-1 text-sm text-slate-600">{{ $meta['description'] }}</p>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach

                        <div class="flex items-center gap-4">
                            <p class="text-sm font-semibold text-amber-700">Saving applies to everyone with this role. Not just one person.</p>
                            <x-primary-button>{{ __('Save role rights') }}</x-primary-button>
                        </div>
                    </form>
                </div>
            @endif

            {{-- Active delegations (Haroon, 2026-12-06, Phase 3):
                 who is acting as Head for which department, and
                 until when. Granting happens on the user edit page;
                 revoking happens here or there. Expired delegations
                 drop off this list on their own (they stop working
                 at the gate, no cleanup job needed). --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <h3 class="text-lg font-semibold text-slate-900">Active delegations (Acting Heads)</h3>
                <p class="mt-1 text-sm text-slate-600">A delegation gives one person a Department Head's rights for one department until the expiry date. Leave approve, own-department view, correction / shift-change decisions, and the guard roster when the department is Security. Rights stop working the day after the expiry date.</p>
                @if($delegations->isEmpty())
                    <p class="mt-4 text-sm text-slate-600">No active delegations. Grant one on the person's user edit page.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach($delegations as $delegation)
                            <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-50 px-3.5 py-3 ring-1 ring-inset ring-slate-200">
                                <div class="text-sm">
                                    <span class="font-semibold text-slate-900">{{ $delegation->user?->name ?? 'Not available' }}</span>
                                    <span class="text-slate-600"> ({{ $delegation->user?->email ?? 'Not available' }}) acts as Head of <strong>{{ $delegation->department?->name ?? 'Not available' }}</strong> until <strong>{{ $delegation->expires_at?->toDateString() }}</strong>@if($delegation->expires_at) (in {{ \Carbon\Carbon::today()->diffInDays($delegation->expires_at) }} days)@endif</span>
                                    <span class="block text-xs text-slate-500">Granted by {{ $delegation->grantedBy?->email ?? 'Not available' }} on {{ $delegation->created_at?->toDateString() }}</span>
                                </div>
                                <form method="POST" action="{{ route('delegations.revoke', $delegation) }}" class="shrink-0">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-200 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500" onclick="return confirm('Revoke this delegation now?')">Revoke</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Role templates (Haroon, 2026-12-06, Phase 3): one-click
                 presets for a role's rights. Applying one to a user
                 (from their edit page) sets their role, writes the
                 role-level toggles for that role (so they apply to
                 EVERYONE with the role), and replaces that user's
                 extra rights with the template's grants. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <h3 class="text-lg font-semibold text-slate-900">Role Templates</h3>
                <p class="mt-1 text-sm text-slate-600">One-click presets. Apply a template to a user from their edit page. It sets their role and grants in one click.</p>
                @if($templates->isEmpty())
                    <p class="mt-4 text-sm text-slate-600">No templates yet.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach($templates as $template)
                            <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-50 px-3.5 py-3 ring-1 ring-inset ring-slate-200">
                                <div class="text-sm">
                                    <span class="font-semibold text-slate-900">{{ $template->name }}</span>
                                    <span class="text-slate-600">: {{ $roles[$template->role] ?? $template->role }}</span>
                                    @if($template->description)<span class="block text-slate-600">{{ $template->description }}</span>@endif
                                    <span class="block text-xs text-slate-500">{{ collect($template->roleRights())->filter()->count() }} role rights ON &middot; {{ count($template->userGrants()) }} extra grants</span>
                                    @php $enabledRights = collect(\App\Models\RolePermission::toggleDefinitions($template->role))->filter(fn ($meta, $key) => ! empty($template->roleRights()[$key]))->map(fn ($meta) => $meta['label']); @endphp
                                    @if($enabledRights->isNotEmpty())
                                    <span class="block text-xs text-slate-600">Rights on: {{ $enabledRights->implode(', ') }}</span>
                                    @endif
                                </div>
                                <div class="flex shrink-0 gap-2">
                                    <a href="{{ route('role-templates.edit', $template) }}" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Edit</a>
                                    <form method="POST" action="{{ route('role-templates.destroy', $template) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-200 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500" onclick="return confirm('Delete the template {{ $template->name }}? Users who already took it keep their rights.')">Delete</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="mt-4">
                    <a href="{{ route('role-templates.create') }}" class="inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">New template</a>
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
