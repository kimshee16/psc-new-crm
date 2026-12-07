<p role="status" class="rounded-md bg-amber-50 p-3 text-sm text-amber-900">DocuSign delivery is unavailable on this installation. Save the email as a draft.</p>
<div class="grid gap-3 sm:grid-cols-2">
    <label class="space-y-1 text-sm font-semibold">To
        <input readonly class="{{ $input }}" value="{{ $record->client?->email }}">
    </label>
    <label class="space-y-1 text-sm font-semibold">Copy to (comma-separated)
        <input name="cc" maxlength="2000" class="{{ $input }}" value="{{ old('cc', isset($draft['email']) ? implode(', ', $draft['email']['cc']) : $agent?->email) }}">
    </label>
</div>
<label class="block space-y-1 text-sm font-semibold">Subject
    <input name="subject" required maxlength="250" class="{{ $input }}" value="{{ old('subject', $draft['email']['subject'] ?? $subject) }}">
</label>
<label class="block space-y-1 text-sm font-semibold">Message
    <textarea name="message" required maxlength="10000" rows="6" class="{{ $input }}">{{ old('message', $draft['email']['message'] ?? $message) }}</textarea>
</label>
<p class="text-sm text-slate-600">Consumer Guide attachment: {{ $guideName }}</p>
<section class="space-y-2">
    <h3 class="font-bold">Version history</h3>
    <table class="w-full text-left text-sm">
        <thead><tr><th scope="col">Version</th><th scope="col">Status</th><th scope="col">Updated (Sydney)</th></tr></thead>
        <tbody>
            @foreach($history as $version)
                <tr class="border-t border-slate-200">
                    <td class="py-2">{{ $version->version }}</td><td>{{ $version->status }}</td>
                    <td>{{ $version->updated_at?->timezone('Australia/Sydney')->format('d M Y H:i T') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
