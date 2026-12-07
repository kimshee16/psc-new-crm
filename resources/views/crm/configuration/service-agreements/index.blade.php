@extends('layouts.payroll')

@section('content')
    @php
        $base = route('configuration.service-agreements');
        $input = 'block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm';
        $primary = 'rounded-md bg-[#1f7890] px-4 py-2 text-sm font-semibold text-white hover:bg-[#16677b]';
        $secondary = 'rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50';
    @endphp
    <a href="{{ route('configuration') }}" class="text-sm font-semibold text-[#1f7890]">&larr; Configuration</a>
    <div class="mb-6 mt-2 flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold">Service Agreement Configuration</h1>
        <nav class="flex gap-2" aria-label="Service Agreement configuration">
            <a href="{{ $base }}" class="{{ $global ? $secondary : $primary }}" @if(!$global) aria-current="page" @endif>Templates</a>
            <a href="{{ $base }}?section=global" class="{{ $global ? $primary : $secondary }}" @if($global) aria-current="page" @endif>Global settings</a>
        </nav>
    </div>
    @if (session('success'))
        <p role="status" class="mb-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</p>
    @endif
    @if ($errors->any())
        <ul role="alert" class="mb-4 list-disc rounded-md bg-red-50 py-3 pl-8 text-sm text-red-900">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif
    @if ($global)
        @include('crm.configuration.service-agreements.global')
    @else
        <div class="grid items-start gap-5 lg:grid-cols-[16rem_minmax(0,1fr)]">
            <aside class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold">Templates</h2>
                    <a class="text-sm font-semibold text-[#1f7890] underline" href="{{ $base }}">New template</a>
                </div>
                <ul class="mt-3 space-y-4">
                    @foreach($types as $key => $label)
                        <li>
                            <span class="text-xs font-bold uppercase tracking-wide text-slate-600">{{ $label }}</span>
                            <ul class="mt-1 space-y-1">
                                @forelse($templates->where('category', $key) as $item)
                                    <li>
                                        <a href="{{ $base }}?template={{ $item->id }}" @if($template?->id === $item->id) aria-current="page" @endif
                                            class="block rounded-md px-2 py-1.5 text-sm hover:bg-slate-100 {{ $template?->id === $item->id ? 'bg-sky-50 font-semibold text-sky-900' : '' }}">
                                            {{ $item->name }}
                                            @if($item->is_default)<span class="ml-1 text-xs font-semibold text-[#1f7890]">Default</span>@endif
                                            @if($item->workflow)<span class="block text-xs text-slate-600">{{ $item->workflow->name }}</span>@endif
                                        </a>
                                    </li>
                                @empty
                                    <li class="px-2 text-sm text-slate-500">No template configured</li>
                                @endforelse
                            </ul>
                        </li>
                    @endforeach
                </ul>
            </aside>
            @include('crm.configuration.service-agreements.template')
        </div>
    @endif
    @include('crm.configuration.service-agreements.script')
@endsection
