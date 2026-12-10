@extends('layouts.payroll')

@section('content')
@php
    $routes = 'applications.agreement.builder.';
    $url = route($routes.'edit', $record);
    $recordUrl = route('applications.show', $record);
    $servicesUrl = route('applications.show', ['application' => $record, 'tab' => 'services']).'#application-tabs';
    $money = fn ($cents) => 'A$ '.number_format($cents / 100, 2);
    $input = 'block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm';
    $primary = 'rounded-md bg-[#1f7890] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50';
    $secondary = 'rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold';
@endphp
<a href="{{ $recordUrl }}" class="text-sm font-semibold text-[#1f7890]">&larr; {{ $record->record_reference }}</a>
<header class="mb-5 mt-2">
    <div class="flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">Costs and Service Agreement</h1>
        @if($agreement)
            <span class="rounded-md bg-sky-100 px-2 py-1 text-xs font-bold text-sky-900">Version {{ $agreement->version }}</span>
            <span class="rounded-md bg-amber-100 px-2 py-1 text-xs font-bold text-amber-900">{{ $agreement->status }}</span>
        @endif
    </div>
    <p class="mt-1 text-sm text-slate-600">{{ $record->type_label }} @if($subtype) &middot; {{ $subtype }} @endif</p>
</header>
@if(session('success'))<p role="status" class="mb-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</p>@endif
@if($errors->any())
    <ul role="alert" class="mb-4 list-disc rounded-md bg-red-50 p-3 pl-8 text-sm text-red-900">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
@endif
@if(! $agreement)
    <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
        @if($problem)
            <h2 class="font-bold">Complete the following before starting an agreement</h2>
            <ul class="list-disc space-y-1 pl-6 text-sm text-slate-700">
                @foreach($problem as $item)<li>{{ $item }}</li>@endforeach
            </ul>
            @if($record->client)
                <a class="text-sm font-semibold text-[#1f7890] underline" href="{{ route('clients.show', $record->client->client_id) }}">Open client profile</a>
            @endif
            <a class="ml-3 text-sm font-semibold text-[#1f7890] underline" href="{{ $servicesUrl }}">Open Services tab</a>
        @else
            <form method="post" action="{{ route($routes.'store', $record) }}">
                @csrf
                <button class="{{ $primary }}">Create draft</button>
            </form>
        @endif
    </section>
@elseif($agreement->status !== 'Draft')
    @include('crm.applications.agreement-builder.delivery')
@else
    <div class="grid items-start gap-4 lg:grid-cols-[14rem_minmax(0,1fr)]">
        <nav aria-label="Agreement stages" class="rounded-lg border border-slate-200 bg-white p-3">
            <ol class="space-y-1">
                @foreach(\App\Models\ServiceAgreement::STAGES as $number => $label)
                    <li>
                        @if($number <= $agreement->stage)
                            <a href="{{ $url }}?stage={{ $number }}" @if($number === $stage) aria-current="step" @endif
                                class="block rounded-md px-3 py-2 text-sm font-semibold {{ $number === $stage ? 'bg-sky-100 text-[#123348]' : 'hover:bg-slate-50' }}">{{ $number }}. {{ $label }}</a>
                        @else
                            <span class="block px-3 py-2 text-sm text-slate-500">{{ $number }}. {{ $label }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>
        <form method="post" action="{{ route($routes.'update', $record) }}" class="min-w-0 space-y-5 rounded-lg border border-slate-200 bg-white p-5" data-agreement-draft>
            @csrf
            @method('PATCH')
            <input type="hidden" name="stage" value="{{ $stage }}">
            <input type="hidden" name="revision" value="{{ old('revision', $agreement->revision) }}">
            <h2 class="text-lg font-bold">{{ \App\Models\ServiceAgreement::STAGES[$stage] }}</h2>
            @if($reviewChecks)
                <section class="rounded-md border border-slate-200 bg-slate-50 p-4" aria-labelledby="agreement-checks">
                    <h3 id="agreement-checks" class="font-bold">Agreement readiness</h3>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach($reviewChecks as $label => $ready)
                            <li><strong class="{{ $ready ? 'text-emerald-800' : 'text-red-700' }}">{{ $ready ? 'Ready' : 'Needs attention' }}</strong> &middot; {{ $label }}</li>
                        @endforeach
                        <li><strong>Pending</strong> &middot; Client signature</li>
                    </ul>
                    <p class="mt-2 text-sm text-slate-600">Review the approved clauses for the Consumer Guide statement, file handling, and refund terms.</p>
                </section>
            @endif
            @include('crm.applications.agreement-builder.stage-'.$stage)
            <div class="flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-4">
                @if($stage > 1)
                    <a class="{{ $secondary }}" href="{{ $url }}?stage={{ $stage - 1 }}">Back</a>
                @endif
                @if($stage === 6 && $signingAvailable)
                    <button class="{{ $primary }}" type="submit" name="action" value="send">{{ $agreement->version === 1 ? 'Send for signature' : 'Send Version '.$agreement->version.' for signature' }}</button>
                @endif
                <button class="{{ $stage === 6 ? $secondary : $primary }} ml-auto" type="submit" name="action" value="continue" data-continue>{{ $stage < 6 ? 'Save and continue' : 'Save email draft' }}</button>
            </div>
        </form>
    </div>
    @include('crm.applications.agreement-builder.script')
@endif
@endsection
