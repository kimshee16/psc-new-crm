@props(['application'])
@php($templates = \App\Models\StudyIntake::templatesFor($application))
@if($templates === [])
    <p class="text-sm text-slate-600">No Study form templates are enabled for this application.</p>
@else
<form method="post" action="{{ route('applications.study-forms.prepare', $application) }}" class="flex flex-wrap items-end gap-2">
    @csrf
    <label class="min-w-48 text-sm font-semibold">Form template
        <select name="template" required class="mt-1 block rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
            <option value="">Choose a form</option>
            @foreach($templates as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <button class="rounded-md bg-[#1f7890] px-4 py-2 text-sm font-semibold text-white">Send form</button>
</form>
@endif
