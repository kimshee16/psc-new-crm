@if(app(\App\Support\PSC\CrmAccess::class)->allows(auth()->user(), 'applications', 'edit'))
    <a href="{{ route('applications.agreement.builder.edit', $application) }}" class="block font-semibold text-[#1f7890] underline">Create Service Agreement</a>
@endif
