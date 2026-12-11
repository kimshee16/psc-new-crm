@extends('layouts.payroll')

@section('content')
@php
    $editing = request()->boolean('edit');
    $fees = $settings->fees ?? [];
    $input = 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm';
    $amount = fn ($cents) => $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    $display = fn ($cents) => $cents ? 'A$ '.number_format($cents / 100, 2) : '-';
@endphp
<a href="{{ route('configuration') }}" class="text-sm font-semibold text-[#1f7890]">&larr; Configuration</a>
<div class="mb-5 mt-2 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-2xl font-bold">Agent Fees</h1>
    @unless($editing)
        <a class="rounded-md bg-[#1f7890] px-4 py-2 text-sm font-semibold text-white" href="{{ route('configuration.agent-fees', ['edit' => 1]) }}">Edit</a>
    @endunless
</div>
@if (session('success'))<p role="status" class="mb-4 text-sm text-emerald-700">{{ session('success') }}</p>@endif
@if ($errors->any())
    <ul role="alert" class="mb-4 list-disc rounded-md bg-red-50 p-3 pl-8 text-sm text-red-900">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
@endif
<form method="post" action="{{ route('configuration.agent-fees.update') }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="version" value="{{ old('version', $settings->version) }}">
    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50">
                <tr><th scope="col" class="p-3">Application type / subtype</th><th scope="col" class="w-1/2 p-3">Fee (AUD)</th></tr>
            </thead>
            @foreach($types as $category => $label)
                @php
                    $default = $fees['types'][$category] ?? null;
                @endphp
                <tbody data-agent-fee-group>
                    <tr class="border-t border-slate-200 bg-slate-50">
                        <th scope="row" class="p-3">{{ $label }}</th>
                        <td class="p-3">
                            @if($editing)
                                <input type="number" class="{{ $input }}" name="types[{{ $category }}]" min="0" max="999999999.99" step="0.01"
                                    aria-label="{{ $label }} default fee" data-default-fee value="{{ old('types.'.$category, $amount($default)) }}">
                            @else
                                {{ $display($default) }}
                            @endif
                        </td>
                    </tr>
                    @foreach($workflows->get($category, collect()) as $workflow)
                        @php
                            $subtype = $fees['subtypes'][$workflow->id] ?? [];
                            $savedAmount = $subtype['amount'] ?? null;
                            $variations = $subtype['variations'] ?? [];
                            if (old('version') !== null) {
                                $variations = array_values((array) old('subtypes.'.$workflow->id.'.variations', []));
                            }
                            $key = 'subtypes['.$workflow->id.']';
                        @endphp
                        <tr data-agent-fee-subtype class="border-t border-slate-100 align-top">
                            <th scope="row" class="p-3 pl-7 font-medium">
                                {{ $workflow->name }}
                                @if($editing)<button type="button" data-add-fee-variation class="mt-2 block font-semibold text-[#1f7890] underline">+ Add Variation</button>@endif
                            </th>
                            <td class="p-3">
                                @if($editing)
                                    <input type="number" class="{{ $input }}" name="{{ $key }}[amount]" min="0" max="999999999.99" step="0.01"
                                        aria-label="{{ $workflow->name }} fee" data-subtype-fee data-inherited-fee
                                        value="{{ old('subtypes.'.$workflow->id.'.amount', $amount($savedAmount)) }}">
                                    <div class="space-y-2" data-fee-variations>
                                        @foreach($variations as $index => $variation)
                                            @include('crm.configuration.agent-fee-variation', ['rowKey' => $key.'[variations]['.$index.']',
                                                'variationName' => $variation['name'] ?? '',
                                                'variationAmount' => old('version') !== null ? ($variation['amount'] ?? '') : $amount($variation['amount'])])
                                        @endforeach
                                    </div>
                                    <template data-fee-variation-template>
                                        @include('crm.configuration.agent-fee-variation', ['rowKey' => $key.'[variations][__INDEX__]', 'variationName' => '', 'variationAmount' => ''])
                                    </template>
                                @elseif($variations)
                                    <ul class="space-y-1">
                                        @foreach($variations as $variation)
                                            <li class="flex justify-between gap-3"><span>{{ $variation['name'] }}</span>
                                                <span @class(['text-slate-500' => $variation['amount'] === null])>{{ $display($variation['amount'] ?? $default) }}</span></li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span @class(['text-slate-500' => $savedAmount === null])>{{ $display($savedAmount ?? $default) }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </div>
    @if($editing)
        <div class="mt-5 flex gap-3">
            <a href="{{ route('configuration.agent-fees') }}" class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold">Cancel</a>
            <button type="submit" class="rounded-md bg-[#1f7890] px-4 py-2 text-sm font-semibold text-white">Save changes</button>
        </div>
    @endif
</form>
@if($editing)
    <script>
        for (const group of document.querySelectorAll('[data-agent-fee-group]')) {
            const defaultFee = group.querySelector('[data-default-fee]');
            const refreshPlaceholders = () => {
                const display = defaultFee.value === '' ? '' : new Intl.NumberFormat('en-AU', {style: 'currency', currency: 'AUD'}).format(Number(defaultFee.value));
                for (const input of group.querySelectorAll('[data-inherited-fee]')) {
                    input.placeholder = display ? display + ' (Default)' : '';
                }
            };
            defaultFee.addEventListener('input', refreshPlaceholders);
            for (const row of group.querySelectorAll('[data-agent-fee-subtype]')) {
                const list = row.querySelector('[data-fee-variations]');
                const base = row.querySelector('[data-subtype-fee]');
                const template = row.querySelector('[data-fee-variation-template]');
                let nextIndex = Math.max(-1, ...[...list.children].map(child => Number(child.querySelector('[name]').name.match(/\[variations\]\[(\d+)\]/)[1]))) + 1;
                const append = amount => {
                    const fragment = template.content.cloneNode(true);
                    const fields = fragment.querySelectorAll('[name]');
                    for (const field of fields) field.name = field.name.replace('__INDEX__', nextIndex);
                    nextIndex++;
                    fields[1].value = amount;
                    list.append(fragment);
                    return fields[0];
                };
                const refresh = () => {
                    base.hidden = list.children.length > 0;
                    refreshPlaceholders();
                };
                row.querySelector('[data-add-fee-variation]').addEventListener('click', () => {
                    if (list.children.length >= 20) return;
                    const first = list.children.length === 0 ? append(base.value) : null;
                    const added = append('');
                    refresh();
                    (first ?? added).focus();
                });
                list.addEventListener('click', event => {
                    const button = event.target.closest('[data-remove-fee-variation]');
                    if (!button) return;
                    button.closest('[data-fee-variation]').remove();
                    refresh();
                });
                refresh();
            }
            refreshPlaceholders();
        }
    </script>
@endif
@endsection
