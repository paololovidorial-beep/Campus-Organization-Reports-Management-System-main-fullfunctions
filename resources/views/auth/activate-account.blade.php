<x-guest-layout>
    <div class="mx-auto max-w-md rounded-xl bg-white p-6 shadow-sm">
        <h1 class="text-2xl font-bold text-slate-900">Activate Your Account</h1>
        <p class="mt-2 text-sm text-slate-600">Create a password for {{ $user->name }}.</p>

        <form method="POST" action="{{ route('account.invitation.store', ['token' => $token]) }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label for="password" class="mb-1 block text-sm font-semibold">New Password</label>
                <input id="password" name="password" type="password" required autocomplete="new-password" class="w-full rounded-lg border-slate-300">
                @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password_confirmation" class="mb-1 block text-sm font-semibold">Confirm Password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="w-full rounded-lg border-slate-300">
            </div>
            <button type="submit" class="min-h-11 w-full rounded-lg bg-orange-600 px-4 py-2.5 font-bold text-white">Activate Account</button>
        </form>
    </div>
</x-guest-layout>
