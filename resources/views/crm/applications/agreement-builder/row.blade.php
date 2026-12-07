<div data-draft-row class="flex flex-wrap items-end gap-2 rounded-md border border-slate-200 p-3">
    @if($kind === 'scope')
        <input type="checkbox" name="scope[{{ $index }}][included]" value="1" aria-label="Include this service" @checked($row['included'] ?? false)>
        <input class="{{ $input }} min-w-36 flex-1" required maxlength="500" name="scope[{{ $index }}][text]" aria-label="Service line" value="{{ $row['text'] ?? '' }}">
    @elseif($kind === 'dependants')
        <label class="min-w-36 flex-1 space-y-1 text-sm font-semibold">Name
            <input class="{{ $input }}" name="dependants[{{ $index }}][name]" maxlength="150" value="{{ $row['name'] ?? '' }}">
        </label>
        <label class="space-y-1 text-sm font-semibold">Date of birth
            <input class="{{ $input }}" type="date" name="dependants[{{ $index }}][dob]" max="{{ today('Australia/Sydney')->toDateString() }}" value="{{ $row['dob'] ?? '' }}">
        </label>
        <label class="flex items-center gap-2 pb-2 text-sm font-semibold">
            <input type="checkbox" name="dependants[{{ $index }}][minor]" value="1" @checked($row['minor'] ?? false)> Minor
        </label>
    @else
        <label class="min-w-36 flex-1 space-y-1 text-sm font-semibold">Milestone
            <select class="{{ $input }}" name="instalments[{{ $index }}][milestone]" data-milestone required>
                <option value="">Select a milestone</option>
                @foreach(\App\Support\PSC\ServiceAgreementBuilder::MILESTONES as $key => $label)
                    <option value="{{ $key }}" @selected(($row['milestone'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="space-y-1 text-sm font-semibold" data-milestone-field="date" hidden>Due date
            <input class="{{ $input }}" name="instalments[{{ $index }}][due_date]" type="date" value="{{ $row['due_date'] ?? '' }}">
        </label>
        <label class="space-y-1 text-sm font-semibold" data-milestone-field="other" hidden>Milestone description
            <input class="{{ $input }}" name="instalments[{{ $index }}][description]" maxlength="250" value="{{ $row['description'] ?? '' }}">
        </label>
        @foreach(['professional' => 'Professional fee (AUD)', 'disbursement' => 'Disbursements (AUD)'] as $key => $label)
            <label class="space-y-1 text-sm font-semibold" data-payment-amount>{{ $label }}
                <input class="{{ $input }}" required type="number" min="0" max="999999999.99" step="0.01" data-payment-field="{{ $key }}" name="instalments[{{ $index }}][{{ $key }}]" value="{{ $row[$key] ?? '' }}">
            </label>
        @endforeach
    @endif
    <button type="button" data-draft-remove class="px-1 pb-2 text-sm font-semibold text-[#1f7890] underline">Remove</button>
</div>
