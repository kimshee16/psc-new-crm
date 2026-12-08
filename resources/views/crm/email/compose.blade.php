@extends('layouts.payroll')

@section('content')
    <a href="{{ $recordUrl }}" class="text-sm font-semibold text-[#15638e] underline">Back to record {{ $reference }}</a>
    <h1 class="my-4 text-2xl font-bold">Email {{ $name ?: $reference }}</h1>
    @if (session('success'))
        <p role="status" class="mb-4 rounded-md bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</p>
    @endif
    @if ($errors->any())
        <ul role="alert" class="mb-4 list-inside list-disc rounded-md bg-red-50 p-3 text-sm text-red-900">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @if ($canSend)
        <form id="record-email" method="post" action="{{ $composerUrl }}" enctype="multipart/form-data"
              class="max-w-4xl space-y-4 rounded-lg border border-slate-200 bg-white p-6">
            @csrf
            <input type="hidden" name="submission_id" value="{{ $submissionId }}">
            <p class="text-sm"><strong>From</strong> {{ $sender['name'] }} &lt;{{ $sender['address'] }}&gt;</p>
            @unless($studyForm)
            <label class="block text-sm font-semibold">
                Template
                <select id="email-template" class="mt-1 block w-full rounded-md border border-slate-300 p-2">
                    <option value="">Select a template</option>
                    @foreach ($templates as $name => $template)
                        <option value="{{ $name }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            @endunless
            @foreach (['to' => 'To', 'cc' => 'CC', 'bcc' => 'BCC'] as $key => $label)
                @continue($studyForm && $key !== 'to')
                <label class="block text-sm font-semibold">
                    {{ $label }}
                    <input name="{{ $key }}" value="{{ $studyForm ? $studyForm['recipient'] : old($key, $key === 'to' ? $recipient : '') }}" maxlength="4000" @readonly($studyForm)
                           class="mt-1 block w-full rounded-md border border-slate-300 p-2 font-normal">
                </label>
            @endforeach
            <p class="text-sm text-slate-600">Separate email addresses with commas.</p>
            <label class="block text-sm font-semibold">
                Subject
                <input name="subject" value="{{ old('subject', $studyForm['subject'] ?? '') }}" required maxlength="255"
                       class="mt-1 block w-full rounded-md border border-slate-300 p-2 font-normal">
            </label>
            <label class="block text-sm font-semibold">
                Message
                <textarea name="body" required maxlength="50000" rows="10"
                          class="mt-1 block w-full rounded-md border border-slate-300 p-2 font-normal">{{ old('body', $studyForm['body'] ?? '') }}</textarea>
            </label>
            <p class="text-sm text-slate-600">Merge fields {{ implode(', ', array_keys($fields)) }}</p>
            <label class="block text-sm font-semibold">
                Attachments
                <input name="attachments[]" type="file" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.jpg,.jpeg,.png"
                       class="mt-1 block font-normal">
            </label>
            <p class="text-sm text-slate-600">Up to five files, 4 MB per file and 8 MB combined.</p>
            @if ($deliveryAvailable)
                <p class="text-sm text-slate-600">Test emails go to {{ auth()->user()->email }}.</p>
            @else
                <p class="text-sm text-slate-600">Sending requires an outbound mail transport.</p>
            @endif
            <div class="flex flex-wrap gap-3">
                @if ($deliveryAvailable)
                    <button type="submit" name="intent" value="send" class="order-3 rounded-md bg-[#15638e] px-4 py-2 text-sm font-semibold text-white">Send email</button>
                    @unless($studyForm)<button type="submit" name="intent" value="test" class="order-2 rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold">Send test</button>@endunless
                @endif
                <button type="submit" name="intent" value="preview" class="order-1 rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold">Preview</button>
            </div>
            <p id="email-action-status" role="status" class="text-sm"></p>
            <section id="email-preview" hidden aria-live="polite" class="rounded-md border border-slate-300 p-4">
                <h2 class="font-bold">Preview</h2>
                <p id="email-preview-subject" class="mt-2 break-words font-semibold"></p>
                <p id="email-preview-body" class="mt-2 whitespace-pre-wrap break-words"></p>
                <p id="email-preview-attachments" class="mt-2 break-words text-sm"></p>
            </section>
        </form>
        <script>
            (() => {
                const form = document.getElementById('record-email');
                const templates = {{ Illuminate\Support\Js::from($templates) }};
                const preview = document.getElementById('email-preview');
                const actionStatus = document.getElementById('email-action-status');
                const subject = document.getElementById('email-preview-subject');
                const body = document.getElementById('email-preview-body');
                const files = document.getElementById('email-preview-attachments');
                document.getElementById('email-template')?.addEventListener('change', event => {
                    const template = templates[event.target.value];
                    if (!template) return;
                    form.elements.subject.value = template.subject;
                    form.elements.body.value = template.body;
                    preview.hidden = true;
                });
                form.addEventListener('input', () => { preview.hidden = true; });
                form.addEventListener('submit', async event => {
                    const intent = event.submitter?.value;
                    if (!['preview', 'test'].includes(intent)) return;
                    event.preventDefault();
                    const data = new FormData(form);
                    data.set('intent', intent);
                    const buttons = [...form.querySelectorAll('button[type="submit"]')];
                    buttons.forEach(control => { control.disabled = true; });
                    actionStatus.textContent = intent === 'preview' ? 'Loading preview…' : 'Sending test…';
                    try {
                        const response = await fetch(form.action, {method: 'POST', headers: {Accept: 'application/json'}, body: data});
                        const result = await response.json();
                        if (!response.ok) throw new Error(Object.values(result.errors ?? {}).flat().join(' ') || result.message);
                        actionStatus.textContent = result.message ?? '';
                        if (intent === 'preview') {
                            subject.textContent = result.subject;
                            body.textContent = result.body;
                            files.textContent = result.attachments.join(', ');
                            preview.hidden = false;
                        }
                    } catch (error) {
                        actionStatus.textContent = error.message || 'Request failed.';
                    } finally {
                        buttons.forEach(control => { control.disabled = false; });
                    }
                });
            })();
        </script>
    @endif
    <section class="mt-6 max-w-4xl rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="mb-4 text-lg font-bold">Sent email history</h2>
        <ul class="divide-y divide-slate-200">
            @forelse ($history as $entry)
                <li class="py-3 text-sm">
                    <p class="break-words font-semibold">{{ $entry->subject }}</p>
                    <p class="break-words">To {{ $entry->recipients }}</p>
                    <p class="text-slate-600">{{ $entry->sender_address }} · {{ $entry->sent_at }} · {{ $entry->attachment_count }} attachment(s)</p>
                </li>
            @empty
                <li class="text-sm text-slate-600">No emails sent from this record yet.</li>
            @endforelse
        </ul>
        {{ $history->links() }}
    </section>
@endsection
