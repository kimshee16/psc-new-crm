@if(app(\App\Support\PSC\CrmAccess::class)->allows(auth()->user(), 'applications', 'edit'))
    <details class="relative mt-3 w-fit">
        <summary class="cursor-pointer rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold">Actions</summary>
        <div class="absolute z-10 mt-1 w-56 rounded-md border border-slate-200 bg-white p-3 text-sm shadow-md">
            @include('crm.applications.agreement-builder.link')
        </div>
    </details>
@endif
