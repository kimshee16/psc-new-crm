@extends('layouts.payroll')

@section('content')
    @php
        $activeConfigurationTab = $activeConfigurationTab ?? 'locations';
        $configurationTabs = [
            [
                'id' => 'migration-agents',
                'label' => 'Migration Agents',
                'description' => 'Agent registration, contact details and signatures.',
                'count' => $migrationAgents->count(),
            ],
            [
                'id' => 'nomination-subclasses',
                'label' => 'Nomination Subclasses',
                'description' => 'Visa subclasses available for nominations.',
                'count' => $nominationSubclasses->count(),
            ],
            [
                'id' => 'application-types',
                'label' => 'Application Types',
                'description' => 'Choose the tabs available for each application type.',
                'count' => count($applicationTypes),
            ],
            [
                'id' => 'visa-charges',
                'label' => 'Visa Application Charges',
                'description' => 'Manage visa fees, variations and effective dates.',
                'count' => count($visaChargeGroups),
            ],
            [
                'id' => 'service-costs',
                'label' => 'Service Costs',
                'description' => 'Manage Professional fees and third-party costs.',
                'count' => $serviceCostCount,
            ],
            ...(auth()->user()->account_type === 'Super Admin' ? [[
                'id' => 'agent-fees',
                'label' => 'Agent Fees',
                'description' => 'Set default fees for application types, subtypes and variations.',
                'url' => route('configuration.agent-fees'),
                'count' => null,
            ]] : []),
            [
                'id' => 'service-agreements',
                'label' => 'Service Agreements',
                'description' => 'Manage agreement templates and global settings.',
                'url' => route('configuration.service-agreements'),
                'count' => null,
            ],
            [
                'id' => 'actions',
                'label' => 'Actions',
                'description' => 'Actions available to application types and subtypes.',
                'count' => $applicationCatalogs->get('actions', collect())->count(),
            ],
            [
                'id' => 'modules',
                'label' => 'Modules',
                'description' => 'Modules available to application types and subtypes.',
                'count' => $applicationCatalogs->get('modules', collect())->count(),
            ],
            [
                'id' => 'documents',
                'label' => 'Documents',
                'description' => 'Documents available for application checklists.',
                'count' => $applicationCatalogs->get('required_documents', collect())->count(),
            ],
            [
                'id' => 'checkpoints',
                'label' => 'Checkpoints',
                'description' => 'Reusable checkpoints and their status options.',
                'count' => $checkpoints->count(),
            ],
            [
                'id' => 'workflow-checkpoints',
                'label' => 'Workflow Checkpoints',
                'description' => 'Choose the checkpoints and their order for each workflow.',
                'count' => count($applicationTypes) + $applicationWorkflows->count(),
            ],
            [
                'id' => 'event-marketing',
                'label' => 'Event Referral',
                'description' => 'Referral options used by event registration forms.',
                'count' => $eventReferrals->count(),
            ],
            [
                'id' => 'events',
                'label' => 'PSC Events',
                'description' => 'Event details and registration links. Requirements WIP.',
                'count' => $events->total(),
            ],
            [
                'id' => 'countries',
                'label' => 'Countries',
                'description' => 'Country options used by nationality fields and lead redirections.',
                'count' => $countryCount,
            ],
            [
                'id' => 'users',
                'label' => 'Users',
                'description' => 'User access, offices and round-robin participation.',
                'count' => $users->count(),
            ],
            [
                'id' => 'regions',
                'label' => 'Regions',
                'description' => 'Regional groupings, offices and regional managers.',
                'count' => $regions->count(),
            ],
            [
                'id' => 'offices',
                'label' => 'Offices',
                'description' => 'Default office, sender identity and work allocation.',
                'count' => $officeRecords->count(),
            ],
            [
                'id' => 'locations',
                'label' => 'Locations',
                'description' => 'Current Location options and their default office routing.',
                'count' => $locations->count(),
            ],
            [
                'id' => 'education-levels',
                'label' => 'Highest Education Level',
                'description' => 'Education dropdown options shown on lead forms.',
                'count' => $educationLevels->count(),
            ],
            [
                'id' => 'redirections',
                'label' => 'Redirections',
                'description' => 'Nationality and current-location rules for lead allocation.',
                'count' => $redirections->count(),
            ],
        ];
        $activeTabMeta = collect($configurationTabs)->firstWhere('id', $activeConfigurationTab) ?? $configurationTabs[0];
    @endphp

    <style>
        .configuration-layout { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 20px; align-items: start; }
        .configuration-navigation a { border-left: 3px solid transparent; }
        .configuration-navigation a[aria-current="page"] { border-left-color: #1f7890; background: #eaf7fc; color: #123348; }
        @media (max-width: 1100px) {
            .configuration-layout { grid-template-columns: 190px minmax(0, 1fr); gap: 16px; }
        }
        @media (max-width: 900px) {
            .configuration-layout { grid-template-columns: minmax(0, 1fr); }
            .configuration-navigation ul { grid-template-columns: repeat(auto-fit, minmax(min(100%, 160px), 1fr)); }
        }
        .configuration-content table { width: 100%; border-collapse: collapse; text-align: left; }
        .configuration-content thead { background: #f8fafc; color: #475569; }
        .configuration-content thead th {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .configuration-content table :is(th, td) { padding: 6px 12px; vertical-align: middle; }
        .configuration-content tbody tr { transition: background-color 120ms ease; }
        .configuration-content tbody tr:is(:hover, :focus-within),
        .configuration-content .config-order-item:is(:hover, :focus-within) { background-color: #eaf7fc; }
        .configuration-content .config-row-actions { display: flex; align-items: center; justify-content: flex-end; gap: 8px; }
        .configuration-content td .config-action { white-space: nowrap; min-width: 74px; }
        .configuration-navigation a:focus-visible { outline: 2px solid #1f7890; outline-offset: 2px; }

        .config-control {
            width: 100%;
            min-height: 36px;
            border: 1px solid #aeb7c4;
            border-radius: 4px;
            background: #fff;
            padding: 7px 10px;
            color: #334155;
            font-size: 13px;
            outline: none;
            transition: border-color 160ms ease, box-shadow 160ms ease;
        }

        .config-control:focus {
            border-color: #1f7890;
            box-shadow: 0 0 0 3px rgb(31 120 144 / 14%);
        }

        .config-control[readonly] {
            background: #f8fafc;
            color: #475569;
        }

        .config-control.is-invalid {
            border-color: #dc2626;
        }

        .config-action {
            display: inline-flex;
            min-height: 36px;
            align-items: center;
            justify-content: center;
            gap: 7px;
            border-radius: 6px;
            padding: 7px 12px;
            font-size: 13px;
            font-weight: 800;
            transition: background-color 160ms ease, border-color 160ms ease, color 160ms ease;
        }

        .config-primary {
            border: 1px solid #b9dce4;
            background: #eaf7fc;
            color: #1f5f74;
        }

        .config-primary:hover {
            border-color: #1f7890;
            background: #dff2f8;
        }

        .config-save {
            border: 1px solid #1e293b;
            background: #1e293b;
            color: #fff;
        }

        .config-save:hover {
            background: #334155;
        }

        .config-danger {
            border: 1px solid #fecaca;
            background: #fff;
            color: #b91c1c;
        }

        .config-danger:hover {
            border-color: #dc2626;
            background: #fef2f2;
        }
    </style>

    <header class="mb-7 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <div class="text-xs font-bold uppercase tracking-[0.12em] text-[#1f7890]">Configuration</div>
            <h1 class="mt-2 text-[26px] font-bold leading-tight text-[#101820]">Configurations</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">
                Manage dropdown options and routing defaults used by lead forms and CRM records.
            </p>
        </div>
        <div class="rounded-md border border-slate-200 bg-white px-4 py-3 text-right shadow-sm">
            <div class="text-xs text-slate-500">{{ $activeTabMeta['label'] }}</div>
            <div class="mt-1 text-xl font-bold text-[#101820]">{{ $activeTabMeta['count'] }}</div>
        </div>
    </header>

    @if (session('success'))
        <div class="mb-5 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-5 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-5 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            <div class="font-bold">The configuration was not saved. Complete the invalid fields.</div>
            <ul class="mt-2 list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="configuration-layout">
        <nav aria-label="Configuration sections" class="configuration-navigation rounded-lg border border-slate-200 bg-white p-2 shadow-sm">
            <div class="border-b border-slate-100 px-3 pb-3 pt-2 text-xs font-bold uppercase tracking-wider text-slate-500">Settings</div>
            <ul class="mt-1 grid gap-1">
                @foreach ($configurationTabs as $tab)
                    <li>
                        <a href="{{ $tab['url'] ?? route('configuration', ['tab' => $tab['id']]) }}"
                           title="{{ $tab['description'] }}"
                           @if ($activeConfigurationTab === $tab['id']) aria-current="page" @endif
                           class="flex min-h-9 items-center rounded-md px-2.5 py-1.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 hover:text-[#123348]">
                            {{ $tab['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="configuration-content min-w-0">
            @if ($activeConfigurationTab === 'application-types')
                @include('crm.configuration.application-types')
            @elseif ($activeConfigurationTab === 'visa-charges')
                @include('crm.configuration.visa-charges')
            @elseif ($activeConfigurationTab === 'service-costs')
                @include('crm.configuration.service-costs')
            @elseif (in_array($activeConfigurationTab, ['actions', 'modules', 'documents'], true))
                @include('crm.configuration.application-catalog')
            @elseif ($activeConfigurationTab === 'checkpoints')
                @include('crm.configuration.checkpoints')
            @elseif ($activeConfigurationTab === 'workflow-checkpoints')
                @include('crm.configuration.workflow-checkpoints')
            @elseif ($activeConfigurationTab === 'nomination-subclasses')
                @include('crm.configuration.nomination-subclasses')
            @elseif ($activeConfigurationTab === 'migration-agents')
                @include('crm.configuration.migration-agents')
            @elseif ($activeConfigurationTab === 'event-marketing')
                @include('crm.configuration.event-marketing')
            @elseif ($activeConfigurationTab === 'events')
                @include('crm.configuration.events')
            @elseif ($activeConfigurationTab === 'countries')
                @include('crm.configuration.countries')
            @elseif ($activeConfigurationTab === 'users')
                @include('crm.configuration.users')
            @elseif ($activeConfigurationTab === 'regions')
                @include('crm.configuration.regions')
            @elseif ($activeConfigurationTab === 'offices')
                @include('crm.configuration.offices')
            @elseif ($activeConfigurationTab === 'redirections')
                @include('crm.configuration.redirections')
            @elseif ($activeConfigurationTab === 'locations')
                <section class="mb-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-bold text-[#101820]">Add Location</h2>
                    <form method="POST" action="{{ route('configuration.locations.store') }}" class="mt-4 grid grid-cols-1 gap-3 lg:grid-cols-[1fr_240px_auto] lg:items-end">
                        @csrf
                        <label class="block">
                            <span class="text-xs font-bold text-slate-600">Location</span>
                            <input name="name" value="{{ old('name') }}" required maxlength="120" class="config-control mt-1 @error('name') is-invalid @enderror">
                        </label>
                        <label class="block">
                            <span class="text-xs font-bold text-slate-600">Default Office</span>
                            <select name="office_code" required class="config-control mt-1 @error('office_code') is-invalid @enderror">
                                <option value="">Select office</option>
                                @foreach ($offices as $code => $office)
                                    <option value="{{ $code }}" @selected(old('office_code') === $code)>{{ $code }} - {{ $office }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="config-action config-primary">
                            {!! payroll_icon('plus', 'h-4 w-4') !!}
                            <span>Add</span>
                        </button>
                    </form>
                </section>

                <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-2 border-b border-slate-200 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h2 class="text-base font-bold text-[#101820]">Location Routing</h2>
                            <p class="mt-1 text-xs text-slate-500">These locations populate Current Location dropdowns. All “Other” locations use the default office configured in Offices.</p>
                        </div>
                        <div class="text-xs font-bold text-slate-500">{{ $locations->count() }} total locations</div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="bg-slate-50 text-[11px] uppercase tracking-[0.08em] text-slate-500">
                                <tr>
                                    <th class="min-w-[320px] px-5 py-3 font-bold">Location</th>
                                    <th class="w-72 px-5 py-3 font-bold">Default Office</th>
                                    <th class="w-56 px-5 py-3 text-right font-bold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($locations as $location)
                                    @php
                                        $updateFormId = 'location-update-'.$location->id;
                                        $deleteFormId = 'location-delete-'.$location->id;
                                        $isRequiredLocation = $location->name === $requiredLocationName;
                                    @endphp
                                    <tr>
                                        <td class="px-5 py-4 align-top">
                                            <div class="flex flex-col gap-2">
                                                <input form="{{ $updateFormId }}" name="name" value="{{ $location->name }}" required maxlength="120" class="config-control" @readonly($isRequiredLocation)>
                                                @if ($isRequiredLocation)
                                                    <span class="text-xs font-semibold text-slate-500">Required catch-all option</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            @if (\App\Models\Location::isOtherLocation($location->name))
                                                <input form="{{ $updateFormId }}" type="hidden" name="office_code" value="{{ \App\Models\Office::defaultCode() }}">
                                                <span class="text-sm font-semibold">{{ \App\Models\Office::defaultCode() }} — Default Office</span>
                                            @else
                                            <select form="{{ $updateFormId }}" name="office_code" required class="config-control">
                                                @foreach ($offices as $code => $office)
                                                    <option value="{{ $code }}" @selected($location->office_code === $code)>{{ $code }} - {{ $office }}</option>
                                                @endforeach
                                            </select>
                                            @endif
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            <div class="config-row-actions">
                                                <button form="{{ $updateFormId }}" type="submit" class="config-action config-primary">
                                                    {!! payroll_icon('check', 'h-4 w-4') !!}
                                                    <span>Save</span>
                                                </button>
                                                @if (! $isRequiredLocation)
                                                    <button form="{{ $deleteFormId }}" type="submit" class="config-action config-danger" onclick="return confirm('Remove this location option?')">
                                                        {!! payroll_icon('trash', 'h-4 w-4') !!}
                                                        <span>Remove</span>
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-5 py-10 text-center text-sm text-slate-500">
                                            No location options have been configured.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @else
                <section class="mb-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-bold text-[#101820]">Add Education Level</h2>
                    <form method="POST" action="{{ route('configuration.education-levels.store') }}" class="mt-4 grid grid-cols-1 gap-3 lg:grid-cols-[1fr_120px_120px_auto] lg:items-end">
                        @csrf
                        <label class="block">
                            <span class="text-xs font-bold text-slate-600">Option name</span>
                            <input name="name" value="{{ old('name') }}" maxlength="160" class="config-control mt-1 @error('name') is-invalid @enderror">
                        </label>
                        <label class="block">
                            <span class="text-xs font-bold text-slate-600">Position</span>
                            <input name="sort_order" value="{{ old('sort_order', $educationLevels->count() + 1) }}" type="number" min="1" max="999" class="config-control mt-1 @error('sort_order') is-invalid @enderror">
                        </label>
                        <label class="flex min-h-9 items-center gap-2 pb-1 text-sm font-bold text-slate-700">
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" name="active" value="1" class="h-4 w-4 rounded border-slate-300 text-[#1f7890]" checked>
                            <span>Active</span>
                        </label>
                        <button type="submit" class="config-action config-primary">
                            {!! payroll_icon('plus', 'h-4 w-4') !!}
                            <span>Add</span>
                        </button>
                    </form>
                </section>

                <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-2 border-b border-slate-200 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h2 class="text-base font-bold text-[#101820]">Dropdown Options</h2>
                            <p class="mt-1 text-xs text-slate-500">Each position is unique. Changing a position shifts the other options automatically. Inactive options stay saved but are hidden from dropdowns.</p>
                        </div>
                        <div class="text-xs font-bold text-slate-500">{{ $educationLevels->count() }} total options</div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="bg-slate-50 text-[11px] uppercase tracking-[0.08em] text-slate-500">
                                <tr>
                                    <th class="w-28 px-5 py-3 font-bold">Order</th>
                                    <th class="min-w-[320px] px-5 py-3 font-bold">Option</th>
                                    <th class="w-28 px-5 py-3 font-bold">Active</th>
                                    <th class="w-56 px-5 py-3 text-right font-bold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($educationLevels as $educationLevel)
                                    @php
                                        $updateFormId = 'education-level-update-'.$educationLevel->id;
                                        $deleteFormId = 'education-level-delete-'.$educationLevel->id;
                                    @endphp
                                    <tr>
                                        <td class="px-5 py-4 align-top">
                                            <input form="{{ $updateFormId }}" name="sort_order" aria-label="Position for {{ $educationLevel->name }}" value="{{ $educationLevel->sort_order }}" type="number" min="1" max="{{ max(1, $educationLevels->count()) }}" required class="config-control">
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            <input form="{{ $updateFormId }}" name="name" value="{{ $educationLevel->name }}" maxlength="160" class="config-control">
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            <label class="inline-flex min-h-9 items-center gap-2 text-sm font-bold text-slate-700">
                                                <input form="{{ $updateFormId }}" type="hidden" name="active" value="0">
                                                <input form="{{ $updateFormId }}" type="checkbox" name="active" value="1" class="h-4 w-4 rounded border-slate-300 text-[#1f7890]" @checked($educationLevel->active)>
                                                <span>{{ $educationLevel->active ? 'Yes' : 'No' }}</span>
                                            </label>
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            <div class="config-row-actions">
                                                <button form="{{ $updateFormId }}" type="submit" class="config-action config-primary">
                                                    {!! payroll_icon('check', 'h-4 w-4') !!}
                                                    <span>Save</span>
                                                </button>
                                                <button form="{{ $deleteFormId }}" type="submit" class="config-action config-danger" onclick="return confirm('Remove this education level option?')">
                                                    {!! payroll_icon('trash', 'h-4 w-4') !!}
                                                    <span>Remove</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-5 py-10 text-center text-sm text-slate-500">
                                            No education level options have been configured.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>
    </div>

    @foreach ($locations as $location)
        <form id="location-update-{{ $location->id }}" method="POST" action="{{ route('configuration.locations.update', $location) }}">
            @csrf
            @method('PATCH')
        </form>
        <form id="location-delete-{{ $location->id }}" method="POST" action="{{ route('configuration.locations.destroy', $location) }}">
            @csrf
            @method('DELETE')
        </form>
    @endforeach

    @foreach ($educationLevels as $educationLevel)
        <form id="education-level-update-{{ $educationLevel->id }}" method="POST" action="{{ route('configuration.education-levels.update', $educationLevel) }}">
            @csrf
            @method('PATCH')
        </form>
        <form id="education-level-delete-{{ $educationLevel->id }}" method="POST" action="{{ route('configuration.education-levels.destroy', $educationLevel) }}">
            @csrf
            @method('DELETE')
        </form>
    @endforeach
@endsection
