<div class="flex flex-wrap items-end gap-2">
    <label class="min-w-48 flex-1 space-y-1 text-sm font-semibold">Template
        <select name="template_id" class="{{ $input }}">
            @foreach($variants as $variant)
                <option value="{{ $variant->id }}" @selected($variant->id === $agreement->templateVersion->service_agreement_template_id)>{{ $variant->name }}</option>
            @endforeach
        </select>
    </label>
    <button class="{{ $secondary }}" type="submit" name="action" value="switch" formnovalidate data-replace-scope>Load template defaults</button>
</div>
@if($draft['scope'] !== $agreement->templateVersion->content['scope'] || $draft['exclusions'] !== ($agreement->templateVersion->content['exclusions'] ?? ''))
    <p class="text-sm font-semibold text-slate-600">Edited from template default</p>
@endif
<section class="space-y-2" data-draft-list>
    <h3 class="font-bold">Included services</h3>
    <div data-draft-rows class="space-y-2">
        @foreach((array) old('scope', $draft['scope']) as $row)
            @include('crm.applications.agreement-builder.row', ['kind' => 'scope', 'index' => $loop->index, 'row' => (array) $row])
        @endforeach
    </div>
    <template data-draft-template>@include('crm.applications.agreement-builder.row', ['kind' => 'scope', 'index' => '__INDEX__', 'row' => ['included' => true]])</template>
    <button class="{{ $secondary }}" type="button" data-draft-add>+ Add service line</button>
</section>
<label class="block space-y-1 text-sm font-semibold">Excluded services
    <textarea class="{{ $input }}" name="exclusions" rows="4" maxlength="10000">{{ old('exclusions', $draft['exclusions']) }}</textarea>
</label>
