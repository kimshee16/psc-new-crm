@php
    $instalments = array_map(fn ($row) => $row + [
        'professional' => number_format($row['professional_cents'] / 100, 2, '.', ''),
        'disbursement' => number_format($row['disbursement_cents'] / 100, 2, '.', ''),
    ], $draft['instalments']);
@endphp
<section class="space-y-3" data-draft-list data-payment data-professional="{{ $fees['total'] }}" data-disbursement="{{ $fees['disbursements'] }}">
    <p class="text-sm text-slate-700">Allocate {{ $money($fees['total']) }} in professional fees and {{ $money($fees['disbursements']) }} in disbursements.</p>
    <div class="flex flex-wrap gap-2 text-sm font-semibold" aria-live="polite">
        <span class="rounded-md bg-slate-100 px-3 py-1" data-professional-balance></span>
        <span class="rounded-md bg-slate-100 px-3 py-1" data-disbursement-balance></span>
    </div>
    @if($fees['missing'])
        <p class="text-sm font-semibold text-red-700">Add the missing fee lines in <a class="underline" href="{{ $servicesUrl }}">Services</a> or change the selected cost items.</p>
    @endif
    <div data-draft-rows class="space-y-2">
        @foreach((array) old('instalments', $instalments ?: [[]]) as $row)
            @include('crm.applications.agreement-builder.row', ['kind' => 'instalments', 'index' => $loop->index, 'row' => (array) $row])
        @endforeach
    </div>
    <template data-draft-template>@include('crm.applications.agreement-builder.row', ['kind' => 'instalments', 'index' => '__INDEX__', 'row' => []])</template>
    <button class="{{ $secondary }}" type="button" data-draft-add>+ Add instalment</button>
</section>
