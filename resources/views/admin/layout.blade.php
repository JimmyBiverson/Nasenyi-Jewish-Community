@php($logo = \App\Support\SiteBranding::image('logo'))
@php($favicon = \App\Support\SiteBranding::image('favicon'))
@php($faviconType = \App\Support\ImageUpload::mime($favicon))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title') · Nasenyi Administration</title>
    <link rel="icon" href="{{ $favicon }}" type="{{ $faviconType }}">
    @include('admin.styles')
    @include('admin.phase-styles')
    @unless(app()->environment('testing'))
        @vite('resources/js/admin.js')
    @endunless
</head>
<body>
<a class="skip" href="#main-content">Skip to content</a>
<div class="shell" data-admin-shell>
    <aside class="sidebar" id="admin-navigation">
        <a class="brand" href="{{ route('admin.dashboard') }}">
            <img src="{{ $logo }}" alt="" width="36" height="36">
            <span>Nasenyi <small>Administration</small></span>
        </a>
        <nav aria-label="Administration">
            <a href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>Overview</a>
            <details @if(request()->routeIs('admin.content.*', 'admin.blog-display')) open @endif><summary>Content management</summary>
            <a href="{{ route('admin.content.index', ['type' => 'page']) }}" @if(request()->routeIs('admin.content.*') && (request()->query('type', $entry->type ?? 'page') === 'page')) aria-current="page" @endif>Pages</a>
            <a href="{{ route('admin.content.index', ['type' => 'post']) }}" @if(request()->routeIs('admin.content.*') && (request()->query('type', $entry->type ?? 'page') === 'post')) aria-current="page" @endif>Posts</a>
            <a href="{{ route('admin.collections.index', 'gallery') }}">Media library</a>
            @if(auth()->user()->role === 'admin')<a href="{{ route('admin.blog-display') }}" @if(request()->routeIs('admin.blog-display')) aria-current="page" @endif>Blog display</a>@endif
            </details>
            @foreach(['gallery' => 'Gallery', 'events' => 'Events', 'causes' => 'Donation causes'] as $section => $label)
                <a href="{{ route('admin.collections.index', $section) }}" @if(request()->route('collection') === $section) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            @if(auth()->user()->role === 'admin')
                <a href="{{ route('admin.analytics') }}" @if(request()->routeIs('admin.analytics*')) aria-current="page" @endif>Visitor analytics</a>
                <a href="{{ route('admin.notifications') }}" @if(request()->routeIs('admin.notifications*')) aria-current="page" @endif>Notifications</a>
                <a href="{{ route('admin.activity') }}" @if(request()->routeIs('admin.activity')) aria-current="page" @endif>Activity logs</a>
                <a href="{{ route('admin.donations.index') }}" @if(request()->routeIs('admin.donations.*')) aria-current="page" @endif>Donations</a>
                <a href="{{ route('admin.inbox.index') }}" @if(request()->routeIs('admin.inbox.*')) aria-current="page" @endif>Inbox</a>
                <a href="{{ route('admin.settings.edit') }}" @if(request()->routeIs('admin.settings.*')) aria-current="page" @endif>Settings</a>
                <a href="{{ route('admin.users.index') }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif>Accounts</a>
            @endif
        </nav>
    </aside>
    <div class="main">
        <header class="topbar">
            <button class="ghost" type="button" data-sidebar-toggle aria-label="Toggle navigation" aria-controls="admin-navigation" aria-expanded="true">☰</button>
            <form class="top-search" action="{{ route('admin.search') }}"><input name="q" type="search" placeholder="Search content and events" aria-label="Search administration" value="{{ request()->routeIs('admin.search') ? request()->query('q') : '' }}"><button class="ghost">Search</button></form>
            <div class="topbar-right">
                <details><summary>Dashboards</summary><div class="profile-menu"><a href="{{ route('admin.dashboard') }}">Website overview</a>@if(auth()->user()->role === 'admin')<a href="{{ route('admin.analytics') }}">Visitor analytics</a><small>Accommodation · Future phase</small>@endif</div></details>
                @if(auth()->user()->role === 'admin')
                    <a href="{{ route('admin.notifications') }}" data-pulse-url="{{ route('admin.notifications.pulse') }}">Notifications <span class="pill" data-unread>0</span></a>
                @endif
                <details><summary>{{ auth()->user()->name }}</summary><div class="profile-menu">
                    <a href="{{ url('/') }}">View website</a>
                    <form action="{{ route('admin.logout') }}" method="post">@csrf<button class="ghost" type="submit">Sign out</button></form>
                </div></details>
            </div>
        </header>
        <main id="main-content" class="wrap">
            @include('admin.flash')
            @yield('main')
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
