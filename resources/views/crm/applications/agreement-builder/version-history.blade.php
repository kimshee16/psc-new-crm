<section class="space-y-2">
    <h3 class="font-bold">Version history</h3>
    <table class="w-full text-left text-sm">
        <thead><tr><th scope="col">Version</th><th scope="col">Status</th><th scope="col">Updated (Sydney)</th><th scope="col">Files</th></tr></thead>
        <tbody>
            @foreach($history as $version)
                <tr class="border-t border-slate-200">
                    <td class="py-2">{{ $version->version }}</td><td>{{ $version->status }}</td>
                    <td>{{ $version->updated_at?->timezone('Australia/Sydney')->format('d M Y H:i T') }}</td>
                    <td>
                        @if($version->status === 'Signed')
                            <a class="underline" href="{{ route($routes.'download', [$record, $version, 'signed-agreement']) }}">Signed PDF</a>
                            <a class="ml-2 underline" href="{{ route($routes.'download', [$record, $version, 'completion-certificate']) }}">Certificate</a>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
