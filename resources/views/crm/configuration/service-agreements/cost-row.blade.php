<div data-row class="grid items-end gap-2 rounded-md border border-slate-200 p-3 sm:grid-cols-[auto_2fr_1.5fr_1fr_auto]">
    <label class="flex items-center gap-2 pb-2 text-sm font-semibold">
        <input type="checkbox" name="costs[{{ $index }}][included]" value="1" @checked($row['included'] ?? false)> Pre-ticked
    </label>
    <label class="space-y-1 text-sm font-semibold">Item
        <input required maxlength="150" name="costs[{{ $index }}][name]" value="{{ $row['name'] ?? '' }}" class="{{ $input }}">
    </label>
    <label class="space-y-1 text-sm font-semibold">Amount type
        <select data-cost-type name="costs[{{ $index }}][type]" class="{{ $input }}">
            @foreach(\App\Models\ServiceAgreementSetting::COST_TYPES as $type => $label)
                <option value="{{ $type }}" @selected(($row['type'] ?? '') === $type)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <div>
        <label class="block space-y-1 text-sm font-semibold" data-cost-field="fixed">Estimate (AUD)
            <input type="number" min="0" max="9999999.99" step="0.01" name="costs[{{ $index }}][amount]" value="{{ $row['amount'] ?? '' }}" class="{{ $input }}">
        </label>
        <label class="block space-y-1 text-sm font-semibold" data-cost-field="linked">Services category
            <select name="costs[{{ $index }}][service_category]" class="{{ $input }}">
                <option value="government" @selected(($row['service_category'] ?? '') === 'government')>Government fees</option>
                <option value="third-party" @selected(($row['service_category'] ?? '') === 'third-party')>Third-party costs</option>
            </select>
        </label>
    </div>
    <button type="button" data-remove-row class="px-2 pb-2 text-sm font-semibold text-[#1f7890] underline" aria-label="Remove cost item">Remove</button>
</div>
