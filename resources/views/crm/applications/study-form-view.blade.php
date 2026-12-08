@extends('layouts.payroll')

@section('content')
    @php
        $route = ['application' => $application, 'intake' => $intake];
        $selected = $version ? $route + ['version' => $version->version] : $route;
        $canEdit = ! $version && app(\App\Support\PSC\CrmAccess::class)->allows(auth()->user(), 'applications', 'edit');
    @endphp
    <a class="text-sm font-semibold text-[#1f7890] underline" href="{{ route('applications.show', ['application' => $application, 'tab' => 'forms']) }}">&larr; Forms</a>
    <h1 class="my-4 text-2xl font-bold">{{ $intake->title() }} @if($version || $intake->revision) &middot; v{{ $version?->version ?? $intake->revision }} @endif</h1>
    <div class="mb-4 flex flex-wrap gap-4 text-sm font-semibold text-[#1f7890]">
        <a class="underline" href="{{ route('applications.study-forms.view', $selected + ['export' => 'word']) }}">Download Word</a>
        <a class="underline" href="{{ route('applications.study-forms.view', $selected + ['export' => 'print']) }}" target="_blank" rel="noopener">Print / Save PDF</a>
    </div>
    @if ($versions->isNotEmpty())
        <details class="mb-4 rounded-md border border-slate-200 bg-white p-3">
            <summary class="cursor-pointer font-semibold">Version history</summary>
            <ul class="space-y-1 pt-2 text-sm">
                <li><a class="font-semibold text-[#1f7890] underline" href="{{ route('applications.study-forms.view', $route) }}">Current form</a></li>
                @foreach ($versions as $item)
                    <li><a class="text-[#1f7890] underline" href="{{ route('applications.study-forms.view', $route + ['version' => $item->version]) }}">Version {{ $item->version }} &middot; {{ $item->created_at->timezone('Australia/Sydney')->format('d M Y, H:i') }}</a></li>
                @endforeach
            </ul>
        </details>
    @endif
    @if ($errors->any())<p role="alert" class="mb-4 text-red-700">{{ $errors->first() }}</p>@endif
    <form method="post" action="{{ route('applications.study-intake.correct', $application) }}" class="space-y-4">
        @csrf
        @method('PATCH')
        <input type="hidden" name="intake" value="{{ $intake->id }}">
        <input type="hidden" name="revision" value="{{ $intake->revision }}">
        <fieldset @disabled(! $canEdit) class="space-y-4">
            @include('crm.applications.study-intake-fields')
        </fieldset>
        @if ($canEdit)<button class="rounded-md bg-[#1f7890] px-4 py-2 font-semibold text-white">Save changes</button>@endif
    </form>
@endsection
