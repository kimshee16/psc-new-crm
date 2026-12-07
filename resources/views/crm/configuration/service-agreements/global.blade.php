@php
    $values = $settings->values();
    $bank = $settings->bank_account ?? [];
    $storedCosts = array_map(function ($item) {
        if (isset($item['amount_cents'])) {
            $item['amount'] = number_format($item['amount_cents'] / 100, 2, '.', '');
        }
        return $item;
    }, $values['costs']);
    $costs = old('costs', old('subject') !== null ? [] : $storedCosts);
@endphp
<form method="post" action="{{ route('configuration.service-agreements.settings') }}" enctype="multipart/form-data"
    class="space-y-7 rounded-lg border border-slate-200 bg-white p-5 sm:p-6">
    @csrf
    @method('PATCH')
    <section class="space-y-2">
        <h2 class="font-bold">OMARA Consumer Guide</h2>
        <a class="block text-sm font-semibold text-[#1f7890] underline" href="{{ route('configuration.service-agreements.guide') }}">
            {{ $settings->guide_name ?? 'OMARA-Consumer-Guide.pdf' }}
        </a>
        <label class="block space-y-1 text-sm font-semibold">Replace PDF
            <input class="{{ $input }}" type="file" name="guide" accept="application/pdf,.pdf">
        </label>
    </section>
    <section class="space-y-3" data-agreement-list>
        <h2 class="font-bold">Estimated government charges and third-party costs (Appendix 2)</h2>
        <p class="text-sm text-slate-600">Pre-ticked costs are selected by default when an agreement is created.</p>
        <div data-rows class="space-y-2">
            @foreach((array) $costs as $row)
                @include('crm.configuration.service-agreements.cost-row', ['index' => $loop->index, 'row' => (array) $row])
            @endforeach
        </div>
        <template data-row-template>@include('crm.configuration.service-agreements.cost-row', ['index' => '__INDEX__', 'row' => ['type' => 'at_cost']])</template>
        <button class="{{ $secondary }}" type="button" data-add-row>+ Add item</button>
    </section>
    <fieldset class="space-y-3">
        <legend class="mb-2 font-bold">Default email</legend>
        <label class="block space-y-1 text-sm font-semibold">Subject
            <input required maxlength="250" name="subject" value="{{ old('subject', $values['subject']) }}" class="{{ $input }}">
        </label>
        <label class="block space-y-1 text-sm font-semibold">Message
            <textarea required maxlength="10000" rows="5" name="message" class="{{ $input }}">{{ old('message', $values['message']) }}</textarea>
        </label>
    </fieldset>
    <fieldset class="grid gap-3 sm:grid-cols-2">
        <legend class="mb-2 font-bold">DocuSign</legend>
        <label class="space-y-1 text-sm font-semibold">Envelope expiry (days)
            <input required type="number" min="2" max="365" name="expiry_days" class="{{ $input }}" value="{{ old('expiry_days', $values['expiry_days']) }}">
        </label>
        <label class="space-y-1 text-sm font-semibold">Reminder interval (days)
            <input required type="number" min="1" max="364" name="reminder_days" class="{{ $input }}" value="{{ old('reminder_days', $values['reminder_days']) }}">
        </label>
    </fieldset>
    <fieldset class="grid gap-3 sm:grid-cols-3">
        <legend class="mb-2 font-bold">Nominated bank account for tax invoices</legend>
        <label class="space-y-1 text-sm font-semibold">Account name
            <input name="bank_account[name]" maxlength="150" class="{{ $input }}" value="{{ $bank['name'] ?? '' }}">
        </label>
        <label class="space-y-1 text-sm font-semibold">BSB
            <input name="bank_account[bsb]" maxlength="7" inputmode="numeric" class="{{ $input }}" value="{{ $bank['bsb'] ?? '' }}">
        </label>
        <label class="space-y-1 text-sm font-semibold">Account number
            <input name="bank_account[number]" maxlength="12" inputmode="numeric" class="{{ $input }}" value="{{ $bank['number'] ?? '' }}">
        </label>
    </fieldset>
    <button type="submit" class="{{ $primary }}">Save settings</button>
</form>
