@php
    $version = $template?->currentVersion;
    $content = $version?->content ?? [];
    $defaultScope = array_map(fn ($text) => ['text' => $text, 'included' => true], \App\Models\ServiceAgreementTemplate::DEFAULT_SCOPE);
    $scope = old('scope', $content['scope'] ?? $defaultScope);
    $clauses = old('clauses', $content['clauses'] ?? '');
@endphp
<form method="post" action="{{ $template ? route('configuration.service-agreements.update', $template) : route('configuration.service-agreements.store') }}"
    class="min-w-0 space-y-6 rounded-lg border border-slate-200 bg-white p-5 sm:p-6" data-agreement-template>
    @csrf
    @if($template)
        @method('PATCH')
        <input type="hidden" name="current_version" value="{{ old('current_version', $template->version) }}">
    @endif
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold">{{ $template?->name ?? 'New template' }}</h2>
            @if($template)<p class="text-sm text-slate-600">Version {{ $template->version }}</p>@endif
        </div>
        @if($template)<a href="{{ $base }}?template={{ $template->id }}" class="{{ $secondary }}">Discard changes</a>@endif
    </div>
    <nav class="flex flex-wrap gap-4 border-b border-slate-200 pb-3 text-sm font-semibold text-[#1f7890]" aria-label="Template sections">
        <a href="#agreement-details">Details</a>
        <a href="#agreement-clauses">Clauses</a>
        <a href="#agreement-scope">Scope (Appendix 1)</a>
    </nav>
    <fieldset id="agreement-details" class="grid scroll-mt-16 gap-4 sm:grid-cols-2">
        <legend class="mb-3 font-bold">Details</legend>
        <label class="space-y-1 text-sm font-semibold">Template name
            <input required maxlength="150" class="{{ $input }}" name="name" value="{{ old('name', $template?->name) }}">
        </label>
        <label class="space-y-1 text-sm font-semibold">Application type
            <select required class="{{ $input }}" name="category">
                <option value="">Select a type</option>
                @foreach($types as $key => $label)
                    <option value="{{ $key }}" @selected(old('category', $template?->category) === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="space-y-1 text-sm font-semibold">Sub-type
            <select name="application_workflow_id" class="{{ $input }}">
                <option value="">Type-wide</option>
                @foreach($workflows as $workflow)
                    <option data-category="{{ $workflow->category }}" value="{{ $workflow->id }}" @selected(old('application_workflow_id', $template?->application_workflow_id) == $workflow->id)>{{ $workflow->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="space-y-1 text-sm font-semibold">Printed subheading
            <input maxlength="250" class="{{ $input }}" name="subheading" value="{{ old('subheading', $content['subheading'] ?? '') }}">
        </label>
        <label class="flex items-center gap-2 text-sm font-medium sm:col-span-2">
            <input type="checkbox" name="is_default" value="1" @checked(old('is_default', $template?->is_default))> Set as sub-type default
        </label>
    </fieldset>
    <section id="agreement-clauses" class="scroll-mt-16 space-y-2">
        <h3 class="font-bold">Clauses</h3>
        <div class="overflow-hidden rounded-md border border-slate-300">
            <div class="flex flex-wrap gap-1 border-b border-slate-200 bg-slate-50 p-2" role="group" aria-label="Clause formatting">
                @foreach(['bold' => 'Bold', 'italic' => 'Italic', 'underline' => 'Underline', 'createLink' => 'Link'] as $command => $label)
                    <button type="button" data-clause-command="{{ $command }}" class="rounded border border-slate-300 bg-white px-3 py-1 text-sm font-semibold">{{ $label }}</button>
                @endforeach
            </div>
            <div data-clauses-editor contenteditable="true" role="textbox" aria-multiline="true" aria-label="Agreement clauses"
                class="min-h-52 max-h-[28rem] overflow-auto p-3 text-sm leading-relaxed [&_a]:text-[#1f7890] [&_a]:underline [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">{!! is_string($clauses) ? \App\Support\PSC\AgreementClauseHtml::clean($clauses) : '' !!}</div>
            <textarea name="clauses" hidden>{{ is_string($clauses) ? $clauses : '' }}</textarea>
        </div>
    </section>
    <section id="agreement-scope" class="scroll-mt-16 space-y-3" data-agreement-list>
        <h3 class="font-bold">Scope (Appendix 1)</h3>
        <p class="text-sm text-slate-600">Tick the services that should be selected when an agreement is created.</p>
        <div data-rows class="space-y-2">
            @foreach((array) $scope as $row)
                @include('crm.configuration.service-agreements.scope-row', ['index' => $loop->index, 'row' => (array) $row])
            @endforeach
        </div>
        <template data-row-template>@include('crm.configuration.service-agreements.scope-row', ['index' => '__INDEX__', 'row' => ['included' => true]])</template>
        <button class="{{ $secondary }}" type="button" data-add-row>+ Add service line</button>
        <label class="block space-y-1 text-sm font-semibold">Excluded services
            <textarea name="exclusions" class="{{ $input }}" rows="4" maxlength="10000">{{ old('exclusions', $content['exclusions'] ?? '') }}</textarea>
        </label>
    </section>
    <button class="{{ $primary }}" type="submit">{{ $template ? 'Save as version '.($template->version + 1) : 'Save template' }}</button>
</form>
