<div class="grid gap-4 sm:grid-cols-2">
    <section class="space-y-2 rounded-md bg-slate-50 p-4">
        <h3 class="font-bold">Client profile</h3>
        <p>{{ $record->client?->first_name }} {{ $record->client?->middle_name }} {{ $record->client?->surname }}</p>
        <p>{{ $record->client?->dob?->format('d M Y') }}</p>
        <p>{{ $record->client?->email }}</p>
        <p>{{ $address }}</p>
        @if($record->client)
            <a class="text-sm font-semibold text-[#1f7890] underline" href="{{ route('clients.show', $record->client->client_id) }}">Open client profile</a>
        @endif
    </section>
    <div class="space-y-3">
        <label class="block space-y-1 text-sm font-semibold">Registered migration agent
            <select required name="agent_id" class="{{ $input }}" data-agreement-agent>
                <option value="">Select an agent</option>
                @foreach($agents as $item)
                    <option value="{{ $item->id }}" data-email="{{ $item->email }}" data-marn="{{ $item->registration_number }}" @selected(old('agent_id', $draft['agent_id']) == $item->id)>{{ $item->name }}</option>
                @endforeach
            </select>
        </label>
        <p class="text-sm text-slate-600" data-agent-details></p>
        <label class="block space-y-1 text-sm font-semibold">Other agents expected to assist
            <select name="other_agents[]" class="{{ $input }}" multiple size="3">
                @foreach($agents as $item)
                    <option value="{{ $item->id }}" @selected(in_array($item->id, (array) old('other_agents', $draft['other_agents'])))>{{ $item->name }} ({{ $item->registration_number }})</option>
                @endforeach
            </select>
        </label>
    </div>
</div>
@if($requiresGuardian)
    <fieldset class="grid gap-3 rounded-md bg-slate-50 p-4 sm:grid-cols-3">
        <legend class="font-bold">Who signs for the principal client</legend>
        <label class="text-sm font-semibold">Guardian full name
            <input class="{{ $input }}" name="guardian[name]" required maxlength="150" value="{{ old('guardian.name', $draft['guardian']['name'] ?? '') }}">
        </label>
        <label class="text-sm font-semibold">Capacity
            <select class="{{ $input }}" name="guardian[capacity]" required>
                <option value="">Select capacity</option>
                @foreach(['Parent', 'Legal Guardian'] as $capacity)
                    <option @selected(old('guardian.capacity', $draft['guardian']['capacity'] ?? '') === $capacity)>{{ $capacity }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-semibold">Guardian email
            <input class="{{ $input }}" name="guardian[email]" type="email" required maxlength="254" value="{{ old('guardian.email', $draft['guardian']['email'] ?? '') }}">
        </label>
    </fieldset>
@endif
<section class="space-y-2" data-draft-list>
    <h3 class="font-bold">Dependants</h3>
    <div data-draft-rows class="space-y-2">
        @foreach((array) old('dependants', $draft['dependants']) as $row)
            @include('crm.applications.agreement-builder.row', ['kind' => 'dependants', 'index' => $loop->index, 'row' => (array) $row])
        @endforeach
    </div>
    <template data-draft-template>@include('crm.applications.agreement-builder.row', ['kind' => 'dependants', 'index' => '__INDEX__', 'row' => []])</template>
    <button type="button" data-draft-add class="{{ $secondary }}">+ Add dependant</button>
</section>
