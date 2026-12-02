@props(['stored' => '', 'module', 'recordId', 'editable' => false, 'notice' => '', 'panelRecord'])
@php
    $notesAccess = app(\App\Support\PSC\CrmAccess::class);
@endphp
@if($notesAccess->notes(auth()->user(), $module))
@php
    $editable = $editable && $notesAccess->notes(auth()->user(), $module, write: true);
    $notesService = app(\App\Support\PSC\RecordNotes::class);
    $notes = $notesService->forDisplay($panelRecord, auth()->user());
@endphp
<section id="{{ $module.'-'.$recordId.'-notes' }}" class="record-notes mt-4 max-w-[800px] scroll-mt-24" tabindex="-1" data-record-notes data-version="{{ $notesService->version($stored) }}" data-url="{{ route('notes.store', ['module' => $module, 'recordId' => $recordId]) }}" data-token="{{ csrf_token() }}" aria-label="{{ ucfirst(rtrim($module, 's')).' notes' }}">
    <p data-note-status role="status" aria-live="polite" class="mb-3 text-sm">{{ $notice }}</p>
    @if ($editable)
        <details class="mb-4 rounded-md border border-slate-200 bg-white p-3" data-note-editor open>
            <summary class="cursor-pointer text-sm font-bold text-[#1f7890]">Add Note</summary>
            <label class="mt-3 block text-sm">New note
                <textarea data-note-body rows="4" maxlength="10000" class="mt-1 block w-full rounded-md border border-slate-300 p-3" placeholder="Write a note..."></textarea>
            </label>
            <div class="mt-3 flex flex-wrap items-center justify-end gap-3">
                @if ($module === 'clients')
                    <label class="mr-auto flex items-center gap-2 text-sm">
                        <input type="checkbox" data-note-new-pin> Pin to leads and applications
                    </label>
                @endif
                <button type="button" data-note-action="POST" class="rounded-md bg-[#1f7890] px-4 py-2 text-sm font-bold text-white">Save note</button>
            </div>
        </details>
    @endif
    <div class="grid grid-cols-1 gap-4">
        @forelse ($notes as $note)
            @php
                $source = $note['sourceRecord'] ?? null;
                $canEditNote = $editable && ($note['editable'] ?? true);
            @endphp
            <article class="record-note min-w-0 break-words rounded-md border border-slate-200 bg-white p-4"
                data-note-editor data-note-id="{{ $note['id'] }}" data-note-source="{{ $note['source'] ?? 'record' }}" data-note-version="{{ $note['version'] ?? '' }}">
                @if ($source instanceof \App\Models\Client)
                    <p class="mb-2 text-sm font-semibold">Client note @if (!empty($note['pinned'])) &middot; Pinned @endif</p>
                @elseif ($source instanceof \App\Models\Application)
                    <p class="mb-2 text-sm font-semibold">{{ $source->record_reference }} &middot; {{ $source->workflow?->name ?: ($source->course ?: ($source->visa_subclass ?: $source->type_label)) }}</p>
                    @if ($module === 'clients')
                        <a class="text-sm font-semibold text-[#1f7890] underline" href="{{ route('applications.show', ['application' => $source->id, 'tab' => 'notes']) }}#applications-{{ $source->id }}-notes">Open in application</a>
                    @endif
                @elseif ($source instanceof \App\Models\Lead)
                    <p class="mb-2 text-sm font-semibold">Lead ID {{ $source->lead_id }} @if ($source->prospective_service) &middot; {{ $source->prospective_service }} @endif</p>
                    @if ($module === 'clients')
                        <a class="text-sm font-semibold text-[#1f7890] underline" href="{{ route('leads.show', ['leadId' => $source->lead_id, 'tab' => 'notes']) }}#leads-{{ $source->lead_id }}-notes">Open in lead</a>
                    @endif
                @endif
                <p class="mt-1 text-sm font-semibold text-slate-800">{{ $notesService->displayDate($note['datetime']) }}</p>
                <p class="text-xs text-slate-600">Added by {{ $note['author'] }}</p>
                @if (!empty($note['edited_at']))
                    <p class="mt-1 text-xs text-slate-500">Edited by {{ $note['edited_by'] }} &middot; {{ $notesService->displayDate($note['edited_at']) }}</p>
                @endif
                <p class="mt-3 line-clamp-5 whitespace-pre-wrap break-words text-sm" data-note-preview>{{ $note['body'] }}</p>
                <button type="button" data-note-expand hidden class="mt-1 text-sm font-semibold text-[#1f7890]" aria-expanded="false">Show more</button>
                @if ($canEditNote && $module === 'clients' && ($note['source'] ?? 'record') === 'record')
                    <button type="button" data-note-action="PATCH" data-note-pin="{{ empty($note['pinned']) ? '1' : '0' }}" class="mt-2 block text-sm font-semibold text-[#1f7890]">{{ empty($note['pinned']) ? 'Pin to leads and applications' : 'Unpin from leads and applications' }}</button>
                @endif
                @if ($canEditNote)
                    <details class="mt-3">
                        <summary class="cursor-pointer text-sm font-semibold text-[#1f7890]">Edit note</summary>
                        <label class="mt-2 block text-sm">Note text
                            <textarea data-note-body rows="5" maxlength="{{ max(10000, mb_strlen($note['body'])) }}" class="mt-1 block w-full rounded-md border border-slate-300 bg-white p-2">{{ $note['body'] }}</textarea>
                        </label>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <button type="button" data-note-action="PATCH" class="rounded-md bg-[#1f7890] px-3 py-2 text-sm font-bold text-white">Save note</button>
                            @if (($note['source'] ?? 'record') === 'record')
                            <button type="button" data-note-action="DELETE" class="rounded-md border border-red-300 bg-white px-3 py-2 text-sm text-red-700">Remove</button>
                            @endif
                        </div>
                    </details>
                @endif
            </article>
        @empty
            <p class="text-sm text-slate-500">No notes yet.</p>
        @endforelse
    </div>
</section>
@once
<script>
if (!window.pscRecordNotesReady) {
    window.pscRecordNotesReady = true;
    window.addEventListener('beforeunload', event => {
        if ([...document.querySelectorAll('[data-note-body]')].some(input => input.value !== input.defaultValue)) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    const refreshPreviews = () => {
        document.querySelectorAll('[data-note-preview]').forEach(preview => {
            const toggle = preview.nextElementSibling;
            if (toggle.getAttribute('aria-expanded') === 'false') {
                toggle.hidden = preview.scrollHeight <= preview.clientHeight + 1;
            }
        });
    };
    window.addEventListener('load', refreshPreviews);
    window.addEventListener('resize', refreshPreviews);
    document.addEventListener('click', async event => {
        const toggle = event.target.closest('[data-note-expand]');
        if (toggle) {
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.previousElementSibling.classList.toggle('line-clamp-5', expanded);
            toggle.setAttribute('aria-expanded', String(!expanded));
            toggle.textContent = expanded ? 'Show more' : 'Show less';
            return;
        }
        const button = event.target.closest('[data-note-action]');
        if (!button) return;
        const section = button.closest('[data-record-notes]');
        if (section.dataset.saving) return;
        const editor = button.closest('[data-note-editor]');
        const status = section.querySelector('[data-note-status]');
        const method = button.dataset.noteAction;
        const pin = button.dataset.notePin;
        const newPin = method === 'POST' ? editor.querySelector('[data-note-new-pin]') : null;
        const input = pin === undefined ? editor.querySelector('[data-note-body]') : null;
        if (method === 'DELETE' && !confirm('Remove this note?')) return;
        if (method !== 'DELETE' && pin === undefined && !input.value.trim()) { status.textContent = 'Enter a note before saving.'; input.focus(); return; }
        section.dataset.saving = 'true';
        button.disabled = true;
        if (input) input.disabled = true;
        status.textContent = 'Saving...';
        try {
            const response = await fetch(section.dataset.url + (method === 'POST' ? '' : '/' + encodeURIComponent(editor.dataset.noteId)), {
                method, credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': section.dataset.token},
                body: JSON.stringify({
                    version: editor.dataset.noteVersion || section.dataset.version,
                    source: editor.dataset.noteSource,
                    ...(pin === undefined ? {body: input?.value} : {pinned: pin === '1'}),
                    ...(newPin ? {pinned: newPin.checked} : {})
                })
            });
            if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Your session may have expired. Copy your draft and sign in again before saving.');
            }
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || result.message || 'Unable to save this note.');
            const template = document.createElement('template');
            template.innerHTML = result.html;
            const replacement = template.content.querySelector('[data-record-notes]');
            // Keep drafts in other cards when this card is saved.
            section.querySelectorAll('[data-note-editor]').forEach(other => {
                const draft = other.querySelector('[data-note-body]');
                if ((other === editor && pin === undefined) || !draft || draft.value === draft.defaultValue) return;
                const next = [...replacement.querySelectorAll('[data-note-editor]')].find(card => card.dataset.noteId === other.dataset.noteId && card.dataset.noteSource === other.dataset.noteSource);
                if (!next) return;
                next.querySelector('[data-note-body]').value = draft.value;
                const draftPin = other.querySelector('[data-note-new-pin]');
                if (draftPin) next.querySelector('[data-note-new-pin]').checked = draftPin.checked;
                (next.matches('details') ? next : next.querySelector('details')).open = true;
            });
            section.replaceWith(replacement);
            refreshPreviews();
            const message = replacement.querySelector('[data-note-status]');
            message.tabIndex = -1;
            message.focus({preventScroll: true});
        } catch (error) {
            status.textContent = error.message || 'Unable to save. Your draft has been kept. Try again.';
        } finally {
            delete section.dataset.saving;
            button.disabled = false;
            if (input) input.disabled = false;
        }
    });
}
</script>
@endonce
@endif
