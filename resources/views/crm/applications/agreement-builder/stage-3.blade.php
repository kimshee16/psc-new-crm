<a class="text-sm font-semibold text-[#1f7890] underline" href="{{ $servicesUrl }}">Open Services tab</a>
@include('crm.applications.agreement-builder.fee-summary')
<section class="space-y-2">
    <h3 class="font-bold">Estimated government charges and third-party costs</h3>
    @forelse($fees['costs'] as $index => $cost)
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm">
            @php($checked = in_array($index, (array) old('included', array_keys(array_filter($draft['costs'], fn ($item) => $item['included'])))))
            <label class="flex items-center gap-2">
                <input type="checkbox" name="included[]" value="{{ $index }}" @checked($checked)> {{ $cost['name'] }}
            </label>
            <span>{{ $cost['missing'] ? 'Missing Services line' : ($cost['cents'] !== null ? $money($cost['cents']).' (estimate)' : \App\Models\ServiceAgreementSetting::COST_TYPES[$cost['type']]) }}</span>
        </div>
    @empty
        <p class="text-sm text-slate-600">No cost items are configured.</p>
    @endforelse
    <p class="text-sm text-slate-600">Bank details appear on the tax invoice.</p>
</section>
