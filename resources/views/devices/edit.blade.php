<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Edit Device
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('devices.update', $device) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $device->name) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="brand" class="block text-sm font-medium text-slate-700">Brand *</label>
                        <input id="brand" type="text" name="brand" value="{{ old('brand', $device->brand) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="model" class="block text-sm font-medium text-slate-700">Model</label>
                        <input id="model" type="text" name="model" value="{{ old('model', $device->model) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="serial" class="block text-sm font-medium text-slate-700">Serial</label>
                        <input id="serial" type="text" name="serial" value="{{ old('serial', $device->serial) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="ip_address" class="block text-sm font-medium text-slate-700">IP Address</label>
                        <input id="ip_address" type="text" name="ip_address" value="{{ old('ip_address', $device->ip_address) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="port" class="block text-sm font-medium text-slate-700">Port</label>
                        <input id="port" type="number" name="port" value="{{ old('port', $device->port) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="connection_type" class="block text-sm font-medium text-slate-700">Connection Type *</label>
                        <select id="connection_type" name="connection_type" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            @foreach (['adms_push', 'sdk_pull', 'isapi', 'biostar_api', 'csv_usb'] as $type)
                                <option value="{{ $type }}" {{ old('connection_type', $device->connection_type) == $type ? 'selected' : '' }}>{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $device->is_active) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-600 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Active</span>
                        </label>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Device</button>
                        <a href="{{ route('devices.index') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
