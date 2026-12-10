<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">

    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name', 'Ibid') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600|source-serif-4:400,400i,600" rel="stylesheet" />

    @include('partials.theme-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body x-data="{ sidebar: false }" @keydown.escape.window="sidebar = false" class="{{ auth()->check() ? 'has-sidebar' : '' }}">
    <header class="bas-header">
        <div class="bas-header-inner flex items-center gap-5 h-14">
            @auth
                <button type="button" class="bas-sidebar-toggle" @click="sidebar = ! sidebar" aria-label="Threads and collections">☰</button>
            @endauth
            <a href="{{ auth()->check() ? route('home') : route('login') }}" class="bas-brand mr-auto"><span class="bas-brand-name">Ibid.</span></a>
            <nav class="flex items-center gap-5 text-sm">
                @auth
                <a href="{{ route('home') }}" class="bas-nav {{ request()->routeIs('home', 'discussions.*') ? 'is-active' : '' }}">Start a chat</a>
                <a href="{{ route('library') }}" class="bas-nav {{ request()->routeIs('library', 'courses.*', 'readings.*') ? 'is-active' : '' }}">Browse literature</a>
                @include('partials.usage-ring')
                @if (auth()->user()->isAdmin())
                    @php($waiting = \App\Models\User::pending()->count())
                    <a href="{{ route('signups.index') }}" class="bas-nav bas-wide-only {{ request()->routeIs('signups.*') ? 'is-active' : '' }}">Requests{{ $waiting ? " ({$waiting})" : '' }}</a>
                    <a href="{{ route('access.edit') }}" class="bas-nav bas-wide-only {{ request()->routeIs('access.*') ? 'is-active' : '' }}">Access</a>
                @endif
                <a href="{{ route('settings') }}" class="bas-nav bas-wide-only {{ request()->routeIs('settings*') ? 'is-active' : '' }}">Settings</a>
                <a href="{{ route('about') }}" class="bas-nav bas-wide-only {{ request()->routeIs('about') ? 'is-active' : '' }}">About</a>
                <form method="POST" action="{{ route('logout') }}" class="bas-wide-only">
                    @csrf
                    <button type="submit" class="bas-nav">Log out</button>
                </form>
                @else
                <a href="{{ route('about') }}" class="bas-nav is-active">About</a>
                <a href="{{ route('login') }}" class="bas-nav">Log in</a>
                @endauth
            </nav>
        </div>
    </header>

    @auth
        @include('partials.sidebar')
    @endauth

    <div class="bas-content">
    <main class="bas-wrap py-8">
        @if (session('error'))
            <div class="bas-alert mb-6">
                {{ session('error') }}
                @if (str_contains(session('error'), 'Settings') && ! request()->routeIs('settings'))
                    <a href="{{ route('settings') }}">Go to Settings</a>
                @endif
            </div>
        @endif

        {{ $slot }}
    </main>
    @include('partials.footer')
    </div>
</body>

</html>
