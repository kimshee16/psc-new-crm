@extends('layouts.payroll', ['title' => 'Account Security - PSC CRM'])

@section('content')
    <div class="mx-auto max-w-xl px-6 py-10">
        <h1 class="mb-5 text-2xl font-bold text-slate-900">Account Security</h1>
        <section class="space-y-5 rounded-lg border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="mfa-heading">
            <h2 id="mfa-heading" class="text-lg font-semibold text-slate-900">Two-step verification</h2>
            @if ($enabled)
                <p class="text-sm font-semibold text-emerald-700" role="status">{{ session('status', 'Two-step verification is enabled.') }}</p>
                <p class="text-sm text-slate-700">Use your authenticator app when signing in. Contact an administrator if you lose access to it.</p>
            @else
                <form method="POST" action="{{ route('account.security.enroll') }}" class="space-y-5">
                    @csrf
                    @include('auth.authenticator-setup')
                    <div>
                        <label for="password" class="mb-2 block text-sm font-semibold text-slate-700">Current password</label>
                        <input id="password" name="password" type="password" autocomplete="current-password" required class="block w-full rounded-md border border-slate-300 px-3 py-2.5">
                        @error('password')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="code" class="mb-2 block text-sm font-semibold text-slate-700">Six-digit authenticator code</label>
                        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required class="block w-full rounded-md border border-slate-300 px-3 py-2.5">
                        @error('code')
                            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="rounded-md bg-[#003b5c] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#005078]">Enable two-step verification</button>
                </form>
            @endif
        </section>
    </div>
@endsection
