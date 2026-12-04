<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ \App\Support\Settings::faviconUrl() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $authUser = auth()->user();
    $navLink = fn (bool $active) => $active
        ? 'nav-link nav-link-active'
        : 'nav-link';
    $userMgmtOpen = request()->routeIs('admin.users.*', 'admin.designations.*');
@endphp
<body class="min-h-screen bg-page font-sans text-slate-800 antialiased">
<div class="flex min-h-screen">

    {{-- Sidebar --}}
    <aside id="sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-gradient-to-b from-navy-900 via-navy-900 to-navy-950 shadow-xl shadow-navy-950/20 transition-transform duration-200 lg:translate-x-0">
        <div class="flex h-16 items-center gap-3 border-b border-white/10 px-5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-white p-1 shadow-md ring-2 ring-gold-400/40">
                <img src="{{ \App\Support\Settings::logoUrl() }}" alt="{{ config('app.name') }} logo" class="h-full w-full object-contain">
            </div>
            <div class="leading-tight">
                <div class="font-display text-[15px] font-extrabold tracking-wide text-white">{{ config('app.name') }}</div>
                <div class="text-[10.5px] font-semibold tracking-[0.16em] text-gold-400 uppercase">Admin Panel</div>
            </div>
        </div>

        <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
            <div class="space-y-1">
                <a href="{{ route('dashboard') }}" class="{{ $navLink(request()->routeIs('dashboard')) }}">
                    <x-icon name="home" /> Dashboard
                </a>
                @if ($myEmployee = $authUser->employee)
                    @php $toCollect = \App\Models\CollectionOtp::where('employee_id', $myEmployee->id)->open()->count(); @endphp
                    <a href="{{ route('my-collections.index') }}" class="{{ $navLink(request()->routeIs('my-collections.*')) }}">
                        <x-icon name="banknotes" /> My Collections
                        @if ($toCollect)<span class="ml-auto rounded-full bg-amber-400 px-2 text-xs font-bold text-navy-950">{{ $toCollect }}</span>@endif
                    </a>
                @endif
            </div>

            @php $navSections = \App\Support\Modules::sections($authUser->visibleModules()); @endphp

            {{-- Business sections: Sales, Factory, Finance, People, Setup (see App\Support\Modules::NAV). --}}
            @foreach ($navSections as $sectionLabel => $items)
                <div>
                    <p class="nav-section">{{ $sectionLabel }}</p>
                    <div class="space-y-1">
                        @foreach ($items as $item)
                            @if ($item['type'] === 'group')
                                @php $groupOpen = collect($item['modules'])->keys()->contains(fn ($k) => \App\Support\Modules::isActive($k)); @endphp
                                <div>
                                    <button type="button" data-toggle="group-{{ $item['key'] }}"
                                            class="nav-link w-full {{ $groupOpen ? 'bg-white/[0.06] text-white' : '' }}">
                                        <x-icon :name="$item['group']['icon']" /> <span class="flex-1 text-left">{{ $item['group']['label'] }}</span>
                                        <x-icon name="chevron-down" class="h-4 w-4 transition-transform {{ $groupOpen ? 'rotate-180' : '' }}" data-chevron />
                                    </button>
                                    <div id="group-{{ $item['key'] }}" class="{{ $groupOpen ? '' : 'hidden' }} mt-1 ml-[1.35rem] space-y-0.5 border-l border-white/10 pl-3">
                                        @foreach ($item['modules'] as $key => $mod)
                                            <a href="{{ \App\Support\Modules::url($key) }}" class="{{ $navLink(\App\Support\Modules::isActive($key)) }}">
                                                <x-icon :name="$mod['icon']" class="h-4 w-4" /> {{ $mod['label'] }}
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <a href="{{ \App\Support\Modules::url($item['key']) }}" class="{{ $navLink(\App\Support\Modules::isActive($item['key'])) }}">
                                    <x-icon :name="$item['module']['icon']" /> {{ $item['module']['label'] }}
                                    @if ($badge = \App\Support\Modules::badge($item['key']))
                                        <span class="ml-auto rounded-full bg-emerald-500 px-2 text-xs font-bold text-white">{{ $badge }}</span>
                                    @endif
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach

            @superadmin
                <div>
                    <p class="nav-section">Administration</p>
                    <div class="space-y-1">
                        <button type="button" data-toggle="user-mgmt"
                                class="nav-link w-full {{ $userMgmtOpen ? 'bg-white/[0.06] text-white' : '' }}">
                            <x-icon name="users" /> <span class="flex-1 text-left">User Management</span>
                            <x-icon name="chevron-down" class="h-4 w-4 transition-transform {{ $userMgmtOpen ? 'rotate-180' : '' }}" data-chevron />
                        </button>
                        <div id="user-mgmt" class="{{ $userMgmtOpen ? '' : 'hidden' }} mt-1 ml-[1.35rem] space-y-0.5 border-l border-white/10 pl-3">
                            <a href="{{ route('admin.users.index') }}" class="{{ $navLink(request()->routeIs('admin.users.index', 'admin.users.edit', 'admin.users.permissions.*')) }}">
                                <x-icon name="users" class="h-4 w-4" /> Sub-Admins
                            </a>
                            <a href="{{ route('admin.users.create') }}" class="{{ $navLink(request()->routeIs('admin.users.create')) }}">
                                <x-icon name="user-plus" class="h-4 w-4" /> Add Sub-Admin
                            </a>
                            <a href="{{ route('admin.designations.index') }}" class="{{ $navLink(request()->routeIs('admin.designations.*')) }}">
                                <x-icon name="tag" class="h-4 w-4" /> Designations
                            </a>
                        </div>
                        <a href="{{ route('admin.settings.index') }}" class="{{ $navLink(request()->routeIs('admin.settings.*')) }}">
                            <x-icon name="cog" /> Settings
                        </a>
                    </div>
                </div>
            @endsuperadmin

            <div>
                <p class="nav-section">Account</p>
                <a href="{{ route('profile.edit') }}" class="{{ $navLink(request()->routeIs('profile.*')) }}">
                    <x-icon name="user" /> My Profile
                </a>
            </div>
        </nav>

        <div class="border-t border-white/10 px-5 py-3 text-[11px] text-navy-300">
            &copy; {{ date('Y') }} {{ config('app.name') }}
        </div>
    </aside>
    <div id="sidebar-backdrop" class="fixed inset-0 z-30 hidden bg-navy-950/50 lg:hidden"></div>

    {{-- Main --}}
    <div class="flex min-w-0 flex-1 flex-col lg:pl-64">
        <header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b border-slate-200 bg-white/90 px-4 shadow-[0_1px_3px_rgb(15_23_42/0.06)] backdrop-blur sm:px-6">
            <div class="pointer-events-none absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-brand-600 via-indigo-500 to-teal-500"></div>
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" id="sidebar-open" class="rounded-lg p-1.5 text-slate-600 hover:bg-slate-100 lg:hidden" aria-label="Open menu">
                    <x-icon name="menu" class="h-6 w-6" />
                </button>
                <div class="min-w-0">
                    <h1 class="truncate text-[19px] font-bold text-navy-900">@yield('title', 'Dashboard')</h1>
                    @hasSection('breadcrumb')
                        <div class="truncate text-xs font-medium text-slate-500">@yield('breadcrumb')</div>
                    @endif
                </div>
            </div>

            <details class="relative" id="user-menu">
                <summary class="flex cursor-pointer list-none items-center gap-3 rounded-xl border border-transparent px-2 py-1.5 transition hover:border-slate-200 hover:bg-slate-50">
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-indigo-600 text-sm font-bold text-white shadow-sm ring-2 ring-brand-100">{{ $authUser->initials() }}</span>
                    <span class="hidden text-left leading-tight sm:block">
                        <span class="block text-sm font-semibold text-slate-800">{{ $authUser->name }}</span>
                        <span class="block text-xs text-slate-500">{{ $authUser->roleLabel() }}</span>
                    </span>
                    <x-icon name="chevron-down" class="hidden h-4 w-4 text-slate-500 sm:block" />
                </summary>
                <div class="absolute right-0 mt-2 w-60 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-xl shadow-slate-900/10">
                    <div class="border-b border-slate-100 bg-gradient-to-r from-brand-50 to-white px-4 py-3">
                        <div class="truncate text-sm font-semibold">{{ $authUser->name }}</div>
                        <div class="truncate text-xs text-slate-500">{{ $authUser->email }}</div>
                    </div>
                    <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                        <x-icon name="user" class="h-4 w-4" /> My Profile
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="flex w-full items-center gap-2 px-4 py-2 text-sm text-red-600 hover:bg-red-50">
                            <x-icon name="logout" class="h-4 w-4" /> Sign out
                        </button>
                    </form>
                </div>
            </details>
        </header>

        <main class="flex-1 p-4 sm:p-6 lg:p-7">
            @if (session('success'))
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-emerald-200 border-l-4 border-l-emerald-500 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 shadow-sm" data-flash>
                    <x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0" /> <span>{{ session('success') }}</span>
                </div>
            @endif
            @if (session('error'))
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-red-200 border-l-4 border-l-red-500 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 shadow-sm">
                    <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" /> <span>{{ session('error') }}</span>
                </div>
            @endif
            @if (session('warning'))
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-amber-200 border-l-4 border-l-amber-500 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 shadow-sm">
                    <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" /> <span>{{ session('warning') }}</span>
                </div>
            @endif
            {{-- Low stock: everyone who looks after inventory or purchase sees it on every page until it's handled. --}}
            @php
                $lowStock = ($authUser->canModule('inventory', 'show') || $authUser->canModule('purchase', 'show')) && ! request()->routeIs('inventory.*', 'purchase.*')
                    ? \App\Models\StockItem::low()->count() : 0;
            @endphp
            @if ($lowStock)
                <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-orange-200 border-l-4 border-l-orange-500 bg-orange-50 px-4 py-3 text-sm font-medium text-orange-900 shadow-sm print:hidden">
                    <span class="flex items-start gap-3"><x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" /> {{ $lowStock }} {{ str('item')->plural($lowStock) }} at or below the reorder level.</span>
                    @if ($authUser->canModule('inventory', 'show'))
                        <a href="{{ route('inventory.items.index', ['low' => 1]) }}" class="font-semibold underline">See low stock</a>
                    @endif
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<script>
    (function () {
        const sidebar = document.getElementById('sidebar');
        const backdrop = document.getElementById('sidebar-backdrop');
        const setOpen = (open) => {
            sidebar.classList.toggle('-translate-x-full', !open);
            backdrop.classList.toggle('hidden', !open);
        };
        document.getElementById('sidebar-open')?.addEventListener('click', () => setOpen(true));
        backdrop.addEventListener('click', () => setOpen(false));

        document.querySelectorAll('[data-toggle]').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById(btn.dataset.toggle).classList.toggle('hidden');
                btn.querySelector('[data-chevron]')?.classList.toggle('rotate-180');
            });
        });

        // Close the user dropdown when clicking elsewhere.
        const menu = document.getElementById('user-menu');
        document.addEventListener('click', (e) => { if (!menu.contains(e.target)) menu.removeAttribute('open'); });

        // Confirm destructive actions: <form data-confirm="Are you sure?">
        document.querySelectorAll('form[data-confirm]').forEach((form) => {
            form.addEventListener('submit', (e) => { if (!confirm(form.dataset.confirm)) e.preventDefault(); });
        });
    })();
</script>
@stack('scripts')
</body>
</html>
