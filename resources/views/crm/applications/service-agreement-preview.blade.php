<details id="agreement-actions" class="relative mt-4 w-fit">
    <summary class="cursor-pointer rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold">Actions</summary>
    <div class="absolute z-10 mt-1 w-56 space-y-2 rounded-md border border-slate-200 bg-white px-3 py-2 text-left text-sm shadow-md">
        <button type="button" id="open-agreement-preview" class="block">Create Service Agreement</button>
        @if($application->client?->email)
            <a class="block font-semibold text-[#1f7890] underline" href="{{ route('applications.show', ['application' => $application, 'tab' => 'forms']) }}#send-study-form">Send form</a>
        @endif
    </div>
</details>

<dialog id="agreement-preview" aria-labelledby="agreement-preview-title" class="m-auto w-[min(36rem,94vw)] rounded-lg bg-white p-6 shadow-xl backdrop:bg-slate-900/50">
    <h2 id="agreement-preview-title" class="text-xl font-bold">Service Agreement preview</h2>
    <section class="mt-5 rounded-md border border-slate-200 p-4" aria-labelledby="agreement-section-title">
        <p class="text-sm text-slate-600">Section 1</p>
        <h3 id="agreement-section-title" class="mt-1 font-bold">Service Agreement</h3>
    </section>
    <form method="dialog" class="mt-5 flex justify-end">
        <button class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold" autofocus>Close</button>
    </form>
</dialog>

<script>
{
    const actions = document.getElementById('agreement-actions');
    const preview = document.getElementById('agreement-preview');
    document.getElementById('open-agreement-preview').addEventListener('click', () => {
        actions.open = false;
        preview.showModal();
    });
    preview.addEventListener('close', () => actions.querySelector('summary').focus());
}
</script>
