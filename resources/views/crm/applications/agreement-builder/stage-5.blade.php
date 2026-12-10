<article class="max-h-[70vh] space-y-5 overflow-auto rounded-md border border-slate-300 bg-white p-5 text-sm leading-relaxed shadow-sm sm:p-8">
    <header>
        <h3 class="text-xl font-bold">Costs and Service Agreement</h3>
        <p>{{ ($agreement->templateVersion->content['subheading'] ?? '') ?: $subtype }}</p>
    </header>
    <section>
        <h4 class="font-bold">Parties</h4>
        <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
            <dt class="font-semibold">Client</dt>
            <dd>{{ $record->client?->first_name }} {{ $record->client?->middle_name }} {{ $record->client?->surname }}
                &middot; {{ $record->client?->dob?->format('d M Y') }} &middot; {{ $record->client?->email }} &middot; {{ $address }}</dd>
            <dt class="font-semibold">Migration agent</dt>
            <dd>{{ $agent?->name }} &middot; {{ $agent?->registration_number }} &middot; {{ $agent?->email }}</dd>
            @foreach($draft['other_agents'] as $id)
                @if($otherAgent = $agents->get($id))
                    <dt class="font-semibold">Additional agent</dt>
                    <dd>{{ $otherAgent->name }} &middot; {{ $otherAgent->registration_number }} &middot; {{ $otherAgent->email }}</dd>
                @endif
            @endforeach
            @foreach($draft['dependants'] as $dependant)
                <dt class="font-semibold">Dependant</dt>
                <dd>{{ $dependant['name'] }} &middot; {{ \Illuminate\Support\Carbon::parse($dependant['dob'])->format('d M Y') }} &middot; {{ empty($dependant['minor']) ? 'Adult' : 'Minor' }}</dd>
            @endforeach
        </dl>
    </section>
    <div class="space-y-2 [&_a]:underline [&_a]:text-[#1f7890] [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">{!! \App\Support\PSC\AgreementClauseHtml::clean($agreement->templateVersion->content['clauses']) !!}</div>
    <section class="space-y-2">
        <h4 class="font-bold">Appendix 1. Scope of services</h4>
        <ul class="list-disc pl-5">
            @foreach($draft['scope'] as $line)
                @if($line['included'])<li>{{ $line['text'] }}</li>@endif
            @endforeach
        </ul>
        @if($draft['exclusions'])
            <p class="font-semibold">Excluded services</p>
            <p class="whitespace-pre-wrap">{{ $draft['exclusions'] }}</p>
        @endif
    </section>
    <section class="space-y-2">
        <h4 class="font-bold">Appendix 2. Fees and estimated costs</h4>
        @include('crm.applications.agreement-builder.fee-summary')
        <dl class="divide-y divide-slate-100">
            @foreach($fees['costs'] as $item)
                @continue(! $item['included'])
                <div class="flex justify-between gap-3 py-2">
                    <dt>{{ $item['name'] }}</dt>
                    <dd>{{ $item['missing'] ? 'Missing Services line' : ($item['cents'] !== null ? $money($item['cents']).' (estimate)' : \App\Models\ServiceAgreementSetting::COST_TYPES[$item['type']]) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>
    <section class="space-y-2">
        <h4 class="font-bold">Appendix 3. Payment schedule</h4>
        <table class="w-full text-left">
            <thead><tr><th scope="col">Milestone</th><th scope="col" class="text-right">Professional fees</th><th scope="col" class="text-right">Disbursements</th></tr></thead>
            <tbody>
                @foreach($draft['instalments'] as $item)
                    <tr class="border-t border-slate-100">
                        <td class="py-2">{{ match ($item['milestone']) {
                            'date' => 'On '.\Illuminate\Support\Carbon::parse($item['due_date'])->format('j F Y'),
                            'other' => $item['description'],
                            default => \App\Support\PSC\ServiceAgreementBuilder::MILESTONES[$item['milestone']],
                        } }}</td>
                        <td class="text-right">{{ $money($item['professional_cents']) }}</td>
                        <td class="text-right">{{ $money($item['disbursement_cents']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
    <section class="signature-block grid gap-4 border-t border-slate-200 pt-3 sm:grid-cols-2">
        <div>
            <h4 class="font-bold">Agent signature</h4>
            @if($signature)<img src="{{ $signature }}" alt="Stored signature for {{ $agent->name }}" class="my-2 max-h-20 max-w-40 object-contain">@endif
            <p>{{ $agent?->name }} &middot; {{ $agent?->registration_number }}</p>
            <p class="text-slate-500">{{ $signingDate ?? 'Signature date applied when sent.' }}</p>
        </div>
        <div>
            <h4 class="font-bold">{{ !empty($draft['guardian']) ? 'Guardian signature' : 'Client signature' }}</h4>
            @if(!empty($draft['guardian']))
                <p>{{ $draft['guardian']['name'] }} &middot; {{ $draft['guardian']['capacity'] }} &middot; {{ $draft['guardian']['email'] }}</p>
            @endif
            @if(isset($signingDate))
                <p class="signature-field">Sign here</p>
                <p class="signature-field">Date signed</p>
            @else
                <p class="text-slate-500">Signature and date pending.</p>
            @endif
            @if(collect($draft['dependants'])->contains(fn ($dependant) => !empty($dependant['minor'])))
                <p class="text-slate-500">Signer capacity required.</p>
            @endif
        </div>
    </section>
</article>
