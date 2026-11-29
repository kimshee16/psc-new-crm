<p class="text-sm text-slate-700">Open Google Authenticator or another authenticator app, add an account, and scan this QR code.</p>
<img src="{{ $qrCode }}" alt="QR code for PSC CRM authenticator setup" width="200" height="200" class="mx-auto rounded-md border border-slate-200">
<details class="text-sm text-slate-700">
    <summary class="cursor-pointer font-medium">Enter a setup key manually</summary>
    <p class="my-2">Choose a time-based account named PSC CRM.</p>
    <code class="block break-all select-all rounded-md bg-slate-100 p-3">{{ $secret }}</code>
</details>
