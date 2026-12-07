<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ $template ? 'Edit template: '.$template->name : 'New role template' }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">A one-click preset for a role's rights. Applying it to a user sets their role, writes the role-level rights below (which apply to <strong>everyone</strong> with that role), and replaces that user's extra rights with the grants below.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($template)
            {{-- Template khulne par role fixed hai - tabs sirf dikhawa hain, doosre role par click karne se kuch nahi badalta. Naya template banate waqt role chuna ja sakta hai (neeche @else). --}}
            <div class="flex flex-wrap gap-2" role="tablist" aria-label="Role">
                <span aria-disabled="true" title="This template is for {{ $roles[$role] ?? $role }} - the role cannot be changed here" class="inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold bg-sky-700 text-white">{{ $roles[$role] ?? $role }}</span>
                <span class="self-center text-xs text-slate-600">Role is fixed for this template - the other role tabs change nothing here.</span>
            </div>
            @else
            <div class="flex flex-wrap gap-2" role="tablist" aria-label="Role">
                @foreach ($roles as $roleKey => $roleLabel)
                    <a href="{{ route('role-templates.create', ['role' => $roleKey]) }}" @if($roleKey === $role) aria-current="page" @endif class="inline-flex items-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 {{ $roleKey === $role ? 'bg-sky-700 text-white' : 'bg-white text-slate-700 ring-1 ring-inset ring-slate-300 hover:bg-slate-50' }}">{{ $roleLabel }}</a>
                @endforeach
            </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <form method="POST" action="{{ $template ? route('role-templates.update', $template) : route('role-templates.create', ['role' => $role]) }}" class="space-y-8">
                    @csrf
                    @if($template) @method('PUT') @endif
                    <p class="text-xs text-slate-600">* Required</p>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="name" class="block text-sm font-medium text-slate-700">Template name *</label>
                            <input type="text" id="name" name="name" required maxlength="255" value="{{ old('name', $template?->name) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        </div>
                        <div>
                            <label for="description" class="block text-sm font-medium text-slate-700">Description (optional)</label>
                            <input type="text" id="description" name="description" maxlength="1000" value="{{ old('description', $template?->description) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        </div>
                    </div>

                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Role-level rights ({{ $roles[$role] ?? $role }})</h3>
                        <p class="mt-1 text-sm text-slate-600">Ticked = everyone with this role has the right. These are the same toggles as on the Role Rights page.</p>
                        @if($toggles === [])
                            <p class="mt-3 text-sm text-slate-600">This role has no role-level toggles - it already holds every grantable right.</p>
                        @else
                            <div class="mt-3 space-y-4">
                                @foreach ($toggles as $key => $meta)
                                    <div class="rounded-lg bg-slate-50 px-3.5 py-3 ring-1 ring-inset ring-slate-200">
                                        <label class="inline-flex items-start">
                                            <input type="hidden" name="role_rights[{{ $key }}]" value="0">
                                            <input type="checkbox" name="role_rights[{{ $key }}]" value="1" {{ old('role_rights.'.$key, $template ? ($template->roleRights()[$key] ?? false) : ($meta['default'] ?? false)) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                                            <span class="ml-2 text-sm font-semibold text-slate-900">{{ $meta['label'] }}</span>
                                        </label>
                                        <p class="ml-7 mt-1 text-sm text-slate-600">{{ $meta['description'] }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Extra rights for the user (per-user grants)</h3>
                        <p class="mt-1 text-sm text-slate-600">Ticked = the user the template is applied to gets this extra right. Other users with the same role are not affected.</p>
                        @if($checklist === [])
                            <p class="mt-3 text-sm text-slate-600">There is nothing extra to give this role.</p>
                        @else
                            <div class="mt-3 space-y-4">
                                @foreach ($checklist as $permission => $meta)
                                    <div class="rounded-lg bg-slate-50 px-3.5 py-3 ring-1 ring-inset ring-slate-200">
                                        <label class="inline-flex items-start">
                                            <input type="hidden" name="user_grants[{{ $permission }}]" value="0">
                                            <input type="checkbox" name="user_grants[{{ $permission }}]" value="1" {{ old('user_grants.'.$permission, $template ? in_array($permission, $template->userGrants(), true) : false) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                                            <span class="ml-2 text-sm font-semibold text-slate-900">{{ $meta['label'] }}</span>
                                        </label>
                                        <p class="ml-7 mt-1 text-sm text-slate-600">{{ $meta['description'] }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="flex items-center gap-4">
                        <p class="text-sm font-semibold text-amber-700">Saving applies the role-level rights above to everyone with this role - not just one person.</p>
                        <x-primary-button>{{ $template ? __('Update template') : __('Create template') }}</x-primary-button>
                        <a href="{{ route('role-rights.index') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Cancel</a>
                    </div>
                </form>
            </div>

        </div>
    </div>
</x-app-layout>
