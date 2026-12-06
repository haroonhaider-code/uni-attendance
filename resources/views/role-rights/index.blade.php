<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ __('Role Rights') }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Choose which options each role gets. Changes apply to <strong>everyone</strong> with that role — for one person only, use the checklist on their user edit page instead.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700" role="status">{{ session('success') }}</div>
            @endif

            {{-- Role selector — one section per role. --}}
            <div class="flex flex-wrap gap-2" role="tablist" aria-label="Role">
                @foreach ($roles as $roleKey => $roleLabel)
                    <a href="{{ route('role-rights.index', ['role' => $roleKey]) }}" @if($roleKey === $role) aria-current="page" @endif class="inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 {{ $roleKey === $role ? 'bg-sky-700 text-white' : 'bg-white text-slate-700 ring-1 ring-inset ring-slate-300 hover:bg-slate-50' }}">{{ $roleLabel }}</a>
                @endforeach
            </div>

            @if ($toggles === [])
                {{-- hr: empty by design — HR already holds every
                     grantable right, so there is nothing to add or
                     remove at role level for HR. --}}
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                    <h3 class="text-lg font-semibold text-slate-900">{{ $roles[$role] ?? $role }} — no role-level toggles</h3>
                    <p class="mt-1 text-sm text-slate-600">HR already holds every right that can be granted at role level (Employees list, Leave Balances, Reports, Audit Log) — there is nothing to add here. To give one HR user something extra, use the checklist on their user edit page (there is nothing extra to give there either, for the same reason).</p>
                </div>
            @else
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                    <h3 class="text-lg font-semibold text-slate-900">{{ $roles[$role] ?? $role }} rights</h3>
                    <p class="mt-1 text-sm text-slate-600">Ticked = this role has the right. Unticked = the menu item / button disappears for everyone with this role (and the page itself refuses). Admin and super_admin rights are never listed here — they cannot be turned off.</p>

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
                                                <p class="ml-7 mt-0.5 text-xs text-slate-500">Gate: <code>{{ $key }}</code></p>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach

                        <div class="flex items-center gap-4">
                            <x-primary-button>{{ __('Save role rights') }}</x-primary-button>
                        </div>
                    </form>
                </div>
            @endif

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
