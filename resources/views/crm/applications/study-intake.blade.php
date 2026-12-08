@php
    $intakes = \App\Models\StudyIntake::where('application_id', $application->id)
        ->where('client_id', $application->client_id)->whereNotNull('sent_at')->latest('sent_at')->get();
    $canEdit = $access->allows(auth()->user(), 'applications', 'edit');
@endphp
<div class="mt-4 space-y-4" id="send-study-form">
    @if ($errors->any())
        <p role="alert" class="text-sm text-red-700">{{ $errors->first() }}</p>
    @endif
    @if ($canEdit)
        @if ($application->client?->email)
            <x-study-form-send :application="$application" />
        @else
            <p class="text-sm text-slate-600">Add the client's email address before sending a study form.</p>
        @endif
    @endif
    @if ($intakes->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="border-b border-slate-200"><th class="p-2" scope="col">Form</th><th class="p-2" scope="col">Sent to</th><th class="p-2" scope="col">Date sent (Sydney)</th><th class="p-2" scope="col">Status</th><th class="p-2" scope="col">Actions</th></tr></thead>
                <tbody>
                    @foreach ($intakes as $intake)
                        <tr class="border-b border-slate-100 align-top">
                            <td class="p-2 font-semibold">{{ $intake->title() }} @if($intake->revision) &middot; v{{ $intake->revision }} @endif</td>
                            <td class="p-2">{{ $intake->sent_to ?? $application->client?->email }}</td>
                            <td class="p-2">{{ $intake->sent_at->timezone('Australia/Sydney')->format('d M Y, H:i') }}</td>
                            <td class="p-2">{{ $intake->status() }}</td>
                            <td class="p-2">
                                <a class="font-semibold text-[#1f7890] underline" href="{{ route('applications.study-forms.view', [$application, $intake]) }}">View</a>
                                @if ($canEdit && $application->client?->email)
                                    <details class="mt-1">
                                        <summary class="cursor-pointer">More</summary>
                                        <a class="block text-[#1f7890] underline" href="{{ route('applications.email', ['recordId' => $application->id, 'study_form' => $intake->id, 'purpose' => $intake->submitted_at ? 'more' : 'remind']) }}">{{ $intake->submitted_at ? 'Request more info' : 'Remind' }}</a>
                                        <a class="block text-[#1f7890] underline" href="{{ route('applications.email', ['recordId' => $application->id, 'study_form' => $intake->id, 'purpose' => 'send']) }}">Resend form</a>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-sm text-slate-600">No study forms have been sent.</p>
    @endif
</div>
