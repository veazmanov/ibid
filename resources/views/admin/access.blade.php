<x-app-layout title="Access">
    <h1 class="bas-h1">Access</h1>
    <p class="bas-lede">Choose who can use each collection. You can always use all of them. A person needs an approved account to log in; ticking an address here only opens the collection to them.</p>

    @if (session('status'))
        <div class="rp-flash mb-4">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('access.update') }}">
        @csrf
        @method('PUT')

        <h2 class="bas-h2">Who can use each collection</h2>
        @foreach ($courses as $slug => $course)
            <div class="bas-course">
                <label for="mode-{{ $slug }}"><strong>{{ $course['title'] }}</strong> <span class="bas-meta">{{ $course['name'] }}</span></label>
                <select id="mode-{{ $slug }}" name="modes[{{ $slug }}]" class="rp-input mt-2">
                    @foreach (\App\Readings\CourseAccess::MODES as $value => $label)
                        <option value="{{ $value }}" @selected($modes[$slug] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach

        <h2 class="bas-h2 mt-8">People</h2>
        <p class="bas-meta mb-3">In a collection open to everyone, such as Public domain, everyone is ticked, including people who sign up later.</p>
        <div class="bas-access-table">
            <table>
                <thead>
                    <tr>
                        <th>Email</th>
                        @foreach ($courses as $slug => $course)<th>{{ $course['title'] }}</th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($people as $email)
                        @php($admin = \App\Models\User::isAdminEmail($email))
                        <tr>
                            <td>{{ $email }}@if ($admin) <span class="bas-meta">(admin)</span>@elseif (! isset($signedUp[$email])) <span class="bas-meta">(not signed up yet)</span>@endif</td>
                            @foreach ($courses as $slug => $course)
                                <td>
                                    @if ($admin || $modes[$slug] === \App\Readings\CourseAccess::EVERYONE)
                                        {{-- Admins have every collection; a collection open to everyone (Public domain) is everyone's, now and later. --}}
                                        <input type="checkbox" checked disabled aria-label="{{ $email }}: {{ $course['title'] }}" title="{{ $admin ? 'Admins can use every collection' : 'Open to everyone' }}">
                                        @if (! $admin && in_array($email, $readers[$slug] ?? [], true))<input type="hidden" name="readers[{{ $slug }}][]" value="{{ $email }}">@endif
                                    @else
                                        <input type="checkbox" name="readers[{{ $slug }}][]" value="{{ $email }}" @checked(in_array($email, $readers[$slug] ?? [], true)) aria-label="{{ $email }}: {{ $course['title'] }}">
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    <tr>
                        <td><input type="email" name="new_email" class="rp-input" placeholder="Add someone by email" aria-label="Add someone by email"></td>
                        @foreach ($courses as $slug => $course)
                            <td>@if ($modes[$slug] === \App\Readings\CourseAccess::EVERYONE)<input type="checkbox" checked disabled title="Open to everyone" aria-label="New person: {{ $course['title'] }}">@else<input type="checkbox" name="new_courses[]" value="{{ $slug }}" aria-label="New person: {{ $course['title'] }}">@endif</td>
                        @endforeach
                    </tr>
                </tbody>
            </table>
        </div>
        @error('new_email')<p class="bas-meta" style="color: var(--danger, #b42318);">{{ $message }}</p>@enderror

        <button type="submit" class="rp-btn rp-btn-solid mt-6">Save</button>
    </form>
</x-app-layout>
