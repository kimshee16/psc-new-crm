<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $intake->title() }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-slate-50 text-slate-900">
    <main class="mx-auto max-w-4xl px-4 py-8 sm:px-8">
        <h1 class="mb-6 text-2xl font-bold">{{ $intake->title() }}</h1>
        @if ($submitted)
            <p role="status">Your responses have been submitted.</p>
        @else
            @if ($errors->any())
                <p role="alert" class="mb-4 text-red-700">{{ $errors->first() }}</p>
            @endif
            @if(session('success'))<p role="status" class="mb-4 text-emerald-800">{{ session('success') }}</p>@endif
            <form method="post" action="{{ request()->fullUrl() }}" class="space-y-5">
                @csrf
                <input type="hidden" name="revision" value="{{ $intake->revision }}">
                @include('crm.applications.study-intake-fields')
                <button name="intent" value="draft" class="rounded-md border border-slate-300 bg-white px-4 py-2 font-semibold">Save draft</button>
                <button name="intent" value="submit" class="rounded-md bg-[#1f7890] px-4 py-2 font-semibold text-white">Submit form</button>
            </form>
        @endif
    </main>
</body>
</html>
