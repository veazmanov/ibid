<x-app-layout title="Sign-up requests">
    <h1 class="bas-h1">Sign-up requests</h1>
    <p class="bas-lede">New readers wait here until you approve them; approving sends them a login link. {{ \App\Models\User::whereNotNull('approved_at')->count() }} of {{ config('bas.max_users') }} places are taken.</p>

    @if (session('status'))
        <div class="rp-flash mb-4">{{ session('status') }}</div>
    @endif

    <h2 class="bas-h2">Waiting</h2>
    @forelse ($pending as $user)
        <div class="bas-course flex flex-wrap items-center justify-between gap-3">
            <div>
                <strong>{{ $user->email }}</strong>
                <div class="bas-meta">asked {{ $user->created_at->diffForHumans() }}</div>
            </div>
            @include('admin.decide', ['user' => $user])
        </div>
    @empty
        <p class="bas-meta">No requests waiting.</p>
    @endforelse

    <h2 class="bas-h2 mt-8">Pre-approved</h2>
    <p class="bas-meta mb-2">These addresses skip the wait: they get a login link as soon as they sign up. Adding one sends no email.</p>
    @if ($preapproved->isNotEmpty())
        <ul class="bas-list">
            @foreach ($preapproved as $p)
                <li>
                    <span>{{ $p->email }}</span>
                    <form method="POST" action="{{ route('signups.unpreapprove', $p) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="bas-link" aria-label="Remove {{ $p->email }}">Remove</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
    <form method="POST" action="{{ route('signups.preapprove') }}" class="mt-3 flex flex-wrap items-center gap-3">
        @csrf
        <input type="email" name="email" required maxlength="255" value="{{ old('email') }}" class="rp-input" style="width: 280px; max-width: 100%;" placeholder="name@uu.nl" aria-label="Email address to pre-approve">
        <button type="submit" class="rp-btn">Pre-approve</button>
    </form>
    @error('email')<p class="rp-error mt-1">{{ $message }}</p>@enderror

    @if ($recent->isNotEmpty())
        <h2 class="bas-h2 mt-8">Decided</h2>
        <ul class="bas-list">
            @foreach ($recent as $user)
                <li>
                    <span>{{ $user->email }}</span>
                    <span class="bas-meta">
                        @if ($user->approved_at) approved {{ $user->approved_at->diffForHumans() }}
                        @else declined {{ $user->declined_at->diffForHumans() }} · <a href="{{ \App\Http\Controllers\SignupController::signed('signups.review', $user) }}">approve after all</a>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</x-app-layout>
