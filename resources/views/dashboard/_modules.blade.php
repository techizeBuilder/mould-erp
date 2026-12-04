{{-- Every module this login can open, in the sidebar's business sections. --}}
@if (count($sections))
    @php $tones = ['from-brand-500 to-indigo-600', 'from-teal-500 to-emerald-600', 'from-amber-500 to-orange-600', 'from-violet-500 to-purple-600', 'from-rose-500 to-pink-600', 'from-sky-500 to-cyan-600']; $i = 0; @endphp
    <div class="space-y-6">
        @foreach ($sections as $sectionLabel => $items)
            <div>
                <h2 class="mb-3 text-[13px] font-bold tracking-wider text-navy-700 uppercase">{{ $sectionLabel }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($items as $item)
                        @foreach ($item['type'] === 'group' ? $item['modules'] : [$item['key'] => $item['module']] as $key => $mod)
                            <a href="{{ \App\Support\Modules::url($key) }}" class="card card-plain group flex items-start gap-4 p-5 transition hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-lg">
                                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br {{ $tones[$i++ % count($tones)] }} text-white shadow-md"><x-icon :name="$mod['icon']" /></div>
                                <div>
                                    <div class="font-display font-bold text-navy-900 group-hover:text-brand-600">{{ $mod['label'] }}</div>
                                    @if ($item['type'] === 'group')<div class="text-[11px] font-semibold tracking-wide text-slate-400 uppercase">{{ $item['group']['label'] }}</div>@endif
                                    <div class="mt-0.5 text-sm text-slate-500">{{ $mod['description'] }}</div>
                                </div>
                            </a>
                        @endforeach
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@else
    @include('dashboard._empty', ['message' => 'No modules assigned yet'])
@endif
