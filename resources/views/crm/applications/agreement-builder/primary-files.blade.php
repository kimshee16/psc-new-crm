@php
    $signedVersions = \App\Models\ServiceAgreement::where('application_id', $application->id)
        ->where('client_id', $application->client_id)->where('status', 'Signed')->latest('version')->get();
@endphp
<ul class="mt-3 space-y-2 text-sm">
    @forelse($signedVersions as $version)
        <li class="flex flex-wrap gap-3">
            <strong>Service Agreement Version {{ $version->version }}</strong>
            <a class="underline" href="{{ route('applications.agreement.builder.download', [$application, $version, 'signed-agreement']) }}">Signed PDF</a>
            <a class="underline" href="{{ route('applications.agreement.builder.download', [$application, $version, 'completion-certificate']) }}">Certificate</a>
        </li>
    @empty
        <li class="text-slate-600">No signed agreements filed.</li>
    @endforelse
</ul>
