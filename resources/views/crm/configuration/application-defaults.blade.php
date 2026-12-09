<div class="grid gap-4 sm:grid-cols-2">
    <div @class(['rounded-md border border-yellow-500 p-2' => $overrides['service_agreement_id'] ?? false])>
    <label class="grid gap-1 text-sm font-semibold">
        Service Agreement ID
        <input type="number" name="service_agreement_id" min="1" class="rounded-md border border-slate-300 px-3 py-2"
            value="{{ $useOld ? old('service_agreement_id') : ($defaults['service_agreement_id'] ?? '') }}">
    </label>
    @if ($overrides['service_agreement_id'] ?? false)
        <button type="submit" form="{{ $resetFormId }}" name="section" value="service_agreement_id" class="mt-1 text-sm underline">Reset service agreement to type default</button>
    @endif
    </div>
    <div @class(['rounded-md border border-yellow-500 p-2' => $overrides['migration_agent_id'] ?? false])>
    <label class="grid gap-1 text-sm font-semibold">
        Migration agent
        <select name="migration_agent_id" class="rounded-md border border-slate-300 px-3 py-2">
            <option value="">No default agent</option>
            @foreach ($migrationAgents->whereNotNull('user_id') as $agent)
                <option value="{{ $agent->user_id }}" @selected((string) $agent->user_id === (string) ($useOld ? old('migration_agent_id') : ($defaults['migration_agent_id'] ?? '')))>{{ $agent->name }}</option>
            @endforeach
        </select>
    </label>
    @if ($overrides['migration_agent_id'] ?? false)
        <button type="submit" form="{{ $resetFormId }}" name="section" value="migration_agent_id" class="mt-1 text-sm underline">Reset migration agent to type default</button>
    @endif
    </div>
    <input type="hidden" name="catalogs_present" value="1">
    @if($category === 'Study')
        @php
            $templateKey = \App\Models\StudyIntake::TEMPLATE_SETTING;
            $templates = \App\Models\StudyIntake::TEMPLATES;
            $enabledTemplates = $useOld ? (array) old($templateKey, []) : ($defaults[$templateKey] ?? $setting?->defaults[$templateKey] ?? array_keys($templates));
        @endphp
        <fieldset @class(['rounded-md border border-yellow-500 p-2' => $overrides[$templateKey] ?? false])>
            <legend class="text-sm font-semibold">Study form templates</legend>
            <input type="hidden" name="study_form_templates_present" value="1">
            <div class="mt-2 grid gap-2">
                @foreach($templates as $key => $label)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="{{ $templateKey }}[]" value="{{ $key }}" @checked(in_array($key, $enabledTemplates, true))>
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            @if($overrides[$templateKey] ?? false)
                <button type="submit" form="{{ $resetFormId }}" name="section" value="{{ $templateKey }}" class="mt-1 text-sm underline">Reset Study form templates to type default</button>
            @endif
        </fieldset>
    @endif
    @foreach (\App\Models\ApplicationTypeSetting::LIST_FIELDS as $key => $fieldLabel)
        <div @class(['rounded-md border border-yellow-500 p-2' => $overrides[$key] ?? false])>
        @if (isset(\App\Models\ApplicationCatalogEntry::LABELS[$key]))
            <fieldset>
                <legend class="text-sm font-semibold">{{ $fieldLabel }}</legend>
                @php
                    $savedSelections = $defaults[$key] ?? [];
                    $selections = $useOld ? (array) old($key, []) : $savedSelections;
                    $choices = $applicationCatalogs->get($key, collect())->mapWithKeys(fn ($entry) => [
                        $entry->selectionValue() => $entry->type ? $entry->type.' — '.$entry->name : $entry->name,
                    ]);
                @endphp
                <div class="mt-2 grid gap-2">
                    @forelse ($choices->union(array_combine($savedSelections, $savedSelections)) as $value => $label)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="{{ $key }}[]" value="{{ $value }}" @checked(in_array((string) $value, $selections, true))>
                            {{ $label }}
                        </label>
                    @empty
                        <p class="text-sm text-slate-600">No {{ str($fieldLabel)->lower() }} configured.</p>
                    @endforelse
                </div>
            </fieldset>
        @else
        <label class="grid gap-1 text-sm font-semibold">
            {{ $fieldLabel }}
            <textarea name="{{ $key }}" rows="3" maxlength="10000" placeholder="One entry per line"
                class="rounded-md border border-slate-300 px-3 py-2">{{ $useOld ? old($key) : implode("\n", $defaults[$key] ?? []) }}</textarea>
        </label>
        @endif
        @if ($overrides[$key] ?? false)
            <button type="submit" form="{{ $resetFormId }}" name="section" value="{{ $key }}" class="mt-1 text-sm underline">Reset {{ str($fieldLabel)->lower() }} to type default</button>
        @endif
        </div>
    @endforeach
</div>
<fieldset @class(['rounded-md border border-yellow-500 p-2' => $overrides['checkpoint_ids'] ?? false])>
    <legend class="text-sm font-semibold">Checkpoints</legend>
    @php
        $selectedCheckpoints = array_map('strval', array_filter((array) ($useOld ? old('checkpoint_ids', []) : $checkpointIds), 'is_scalar'));
        $orderedCheckpoints = $checkpoints->sortBy(function ($checkpoint) use ($selectedCheckpoints) {
            $position = array_search((string) $checkpoint->id, $selectedCheckpoints, true);
            return $position === false ? PHP_INT_MAX : $position;
        });
    @endphp
    <div class="mt-2 flex flex-wrap gap-x-6 gap-y-3">
        @forelse ($orderedCheckpoints as $checkpoint)
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="checkpoint_ids[]" value="{{ $checkpoint->id }}"
                    @checked(in_array((string) $checkpoint->id, $selectedCheckpoints, true))>
                {{ $checkpoint->name }}
            </label>
        @empty
            <p class="text-sm text-slate-600">No checkpoints are configured.</p>
        @endforelse
    </div>
    @if ($overrides['checkpoint_ids'] ?? false)
        <button type="submit" form="{{ $resetFormId }}" name="section" value="checkpoint_ids" class="mt-1 text-sm underline">Reset checkpoints to type default</button>
    @endif
</fieldset>
