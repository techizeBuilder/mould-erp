{{-- Users & Roles (super admin only): sub-admin logins, designations and who can open which module. --}}
<div class="space-y-6">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @include('dashboard._stat', ['label' => 'Total Sub-Admins', 'value' => $stats['sub_admins'], 'icon' => 'users', 'tone' => 'from-brand-600 to-indigo-600',
            'hint' => $stats['added'].' added in this period', 'href' => route('admin.users.index')])
        @include('dashboard._stat', ['label' => 'Active', 'value' => $stats['active'], 'icon' => 'check', 'tone' => 'from-emerald-500 to-teal-600', 'hint' => $stats['inactive'].' inactive'])
        @include('dashboard._stat', ['label' => 'Logged in', 'value' => $stats['logged_in'], 'icon' => 'key', 'tone' => 'from-amber-500 to-orange-600', 'hint' => 'Last login falls in this period'])
        @include('dashboard._stat', ['label' => 'Designations', 'value' => $stats['designations'], 'icon' => 'tag', 'tone' => 'from-violet-600 to-fuchsia-600', 'href' => route('admin.designations.index')])
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card card-blue xl:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Recently added sub-admins</h2>
                <a href="{{ route('admin.users.index') }}" class="text-sm font-semibold text-brand-600 hover:underline">View all</a>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Name</th><th>Designation</th><th>Last login</th><th>Status</th><th class="text-right">Access</th></tr></thead>
                    <tbody>
                    @forelse ($recentUsers as $u)
                        <tr>
                            <td>
                                <div class="font-semibold text-slate-800">{{ $u->name }}</div>
                                <div class="text-xs text-slate-500">{{ $u->email }}</div>
                            </td>
                            <td>{{ $u->designation?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap text-sm">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                            <td><span class="badge {{ $u->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $u->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="text-right"><a href="{{ route('admin.users.permissions.edit', $u) }}" class="text-sm font-semibold text-brand-600 hover:underline">Rights</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-slate-500">No sub-admins yet. <a href="{{ route('admin.users.create') }}" class="font-semibold text-brand-600 hover:underline">Create the first one</a>.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card card-teal">
                <div class="card-header"><h2 class="card-title">Quick actions</h2></div>
                <div class="space-y-2 p-5">
                    <a href="{{ route('admin.users.create') }}" class="btn btn-primary w-full"><x-icon name="user-plus" class="h-4 w-4" /> Add Sub-Admin</a>
                    <a href="{{ route('admin.designations.index') }}" class="btn btn-secondary w-full"><x-icon name="tag" class="h-4 w-4" /> Manage Designations</a>
                    <a href="{{ route('admin.users.index') }}" class="btn btn-secondary w-full"><x-icon name="key" class="h-4 w-4" /> Assign Access Rights</a>
                </div>
            </div>

            <div class="card card-violet">
                <div class="card-header"><h2 class="card-title">Users by designation</h2></div>
                <ul class="divide-y divide-slate-100 text-sm">
                    @forelse ($designations as $d)
                        <li class="flex items-center justify-between px-5 py-2.5"><span class="text-slate-700">{{ $d->name }}</span><span class="font-semibold tabular-nums">{{ $d->users_count }}</span></li>
                    @empty
                        <li class="px-5 py-6 text-center text-slate-500">No designations yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    <div class="card card-indigo">
        <div class="card-header">
            <h2 class="card-title">Module access</h2>
            <span class="text-xs text-slate-500">Active sub-admins who can open each module</span>
        </div>
        @php $maxAccess = max(1, collect($moduleAccess)->max('users')); @endphp
        <div class="grid gap-x-8 gap-y-3 p-5 text-sm sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($moduleAccess as $row)
                <div>
                    <div class="flex justify-between"><span class="text-slate-700">{{ $row['label'] }}</span><span class="font-semibold tabular-nums">{{ $row['users'] }}</span></div>
                    <div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-brand-500" style="width: {{ round($row['users'] / $maxAccess * 100) }}%"></div></div>
                </div>
            @endforeach
        </div>
    </div>
</div>
