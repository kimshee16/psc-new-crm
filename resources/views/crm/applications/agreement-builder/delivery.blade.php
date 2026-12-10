<section class="space-y-5 rounded-lg border border-slate-200 bg-white p-5">
    <h2 class="text-lg font-bold">Signature delivery</h2>
    @if($agreement->status === 'Sent')
        <p>Sent to {{ $agreement->delivery['signer']['email'] }}. {{ isset($agreement->delivery['viewed_at']) ? 'Viewed by the signer.' : 'Awaiting signature.' }}</p>
        <form method="post" action="{{ route($routes.'delivery', $record) }}" class="flex flex-wrap gap-2">
            @csrf
            <button class="{{ $secondary }}" name="action" value="sync">Refresh signature status</button>
            <button class="{{ $secondary }}" name="action" value="remind">Resend reminder</button>
        </form>
        <details class="space-y-3">
            <summary class="cursor-pointer font-semibold">Void and edit</summary>
            <form method="post" action="{{ route($routes.'delivery', $record) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <label class="text-sm font-semibold">Reason
                    <select name="reason" class="{{ $input }}" required>
                        <option value="">Select reason</option>
                        @foreach(['Fee or scope changed', 'Client details corrected', 'Payment schedule changed', 'Sent in error'] as $reason)
                            <option>{{ $reason }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="{{ $secondary }}" name="action" value="void">Void envelope and create next draft</button>
            </form>
        </details>
    @elseif($agreement->status === 'Signed')
        <p>The signed agreement and completion certificate are available below.</p>
    @else
        <p>This envelope is {{ strtolower($agreement->status) }}.</p>
        <form method="post" action="{{ route($routes.'delivery', $record) }}">
            @csrf
            <button class="{{ $primary }}" name="action" value="copy">Create next draft</button>
        </form>
    @endif
    @include('crm.applications.agreement-builder.version-history')
</section>
