@php
    $intake = \App\Models\StudyIntake::where('application_id', $application->id)
        ->where('client_id', $application->client_id)->first();
    $canEdit = $access->allows(auth()->user(), 'applications', 'edit');
@endphp
<div class="mt-4 space-y-4">
    <h3 class="font-semibold">Study Application Intake Form</h3>
    @if ($errors->any())
        <p role="alert" class="text-sm text-red-700">{{ $errors->first() }}</p>
    @endif
    @if ($intake?->submitted_at)
        <p class="text-sm text-slate-600">Submitted {{ $intake->submitted_at->format('d M Y') }}</p>
        <form method="post" action="{{ route('applications.study-intake.correct', $application) }}" class="space-y-4">
            @csrf
            @method('PATCH')
            <fieldset @disabled(! $canEdit) class="space-y-4">
                @include('crm.applications.study-intake-fields', [
                    'sections' => app(\App\Support\PSC\StudyIntakeForm::class)->sections(),
                    'values' => $intake->answers,
                ])
            </fieldset>
            @if ($canEdit)
                <button class="rounded-md bg-[#1f7890] px-4 py-2 font-semibold text-white">Save corrections</button>
            @endif
        </form>
    @elseif ($canEdit && $application->client?->email)
        <form method="post" action="{{ route('applications.study-intake.send', $application) }}" class="space-y-3">
            @csrf
            <p class="text-sm text-slate-600">Client email {{ $application->client->email }}</p>
            <button class="rounded-md bg-[#1f7890] px-4 py-2 font-semibold text-white">{{ $intake ? 'Email intake link again' : 'Email intake link' }}</button>
        </form>
    @elseif ($canEdit)
        <p class="text-sm text-slate-600">Add the client's email address before sending the intake form.</p>
    @else
        <p class="text-sm text-slate-600">Awaiting client submission.</p>
    @endif
</div>
