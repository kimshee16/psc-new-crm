<section class="space-y-2">
    <h3 class="font-bold">Professional fees</h3>
    <dl class="divide-y divide-slate-100 text-sm">
        @foreach($fees['lines'] as $service)
            <div class="flex justify-between gap-3 py-2"><dt>{{ $service->serviceName() }} @if($service->gstCents()) <small>(GST applies)</small> @endif</dt><dd>{{ $money($service->total_cents) }}</dd></div>
        @endforeach
        <div class="flex justify-between gap-3 py-2"><dt>Professional fees before GST</dt><dd>{{ $money($fees['net']) }}</dd></div>
        <div class="flex justify-between gap-3 py-2"><dt>GST</dt><dd>{{ $money($fees['gst']) }}</dd></div>
        <div class="flex justify-between gap-3 py-2 font-bold"><dt>Professional fees including GST</dt><dd>{{ $money($fees['total']) }}</dd></div>
    </dl>
</section>
