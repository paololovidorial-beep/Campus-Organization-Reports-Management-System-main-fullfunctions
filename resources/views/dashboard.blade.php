<x-app-layout>
    <style>
        .orgtrack-dashboard {
            --ot-brand: #c6531b;
            --ot-brand-deep: #8f3d12;
            --ot-brand-soft: #fdf1e9;
            --ot-ink: #1f2937;
            --ot-muted: #64748b;
            --ot-line: #e2e8f0;
            --ot-panel: #ffffff;
            --ot-pending: #f59e0b;
            --ot-ongoing: #3b82f6;
            --ot-complete: #16a34a;
            --ot-archived: #64748b;
            --ot-late: #dc2626;
        }

        .orgtrack-dashboard .orgtrack-header-panel {
            border: 1px solid rgba(255, 255, 255, 0.18);
            background: linear-gradient(135deg, rgba(255,255,255,0.14) 0%, rgba(255,255,255,0.04) 100%), linear-gradient(135deg, var(--ot-brand) 0%, var(--ot-brand-deep) 100%);
            box-shadow: 0 16px 30px rgba(130, 61, 18, 0.18);
        }

        .orgtrack-dashboard .orgtrack-header-panel .stat-label {
            letter-spacing: 0.12em;
        }

        .orgtrack-dashboard .orgtrack-attention {
            border-color: rgba(234, 88, 12, 0.2);
            border-left-width: 5px;
            background: linear-gradient(90deg, rgba(255, 237, 213, 0.9), rgba(255, 255, 255, 0.95));
            box-shadow: 0 12px 22px rgba(120, 76, 38, 0.08);
        }

        .orgtrack-dashboard .orgtrack-stat-card {
            border-color: var(--ot-line);
            border-top-width: 3px;
            background: var(--ot-panel);
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.03);
            transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
        }

        .orgtrack-dashboard .orgtrack-stat-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px rgba(15, 23, 42, 0.06);
        }

        .orgtrack-dashboard .orgtrack-stat-card .stat-count {
            font-variant-numeric: tabular-nums;
        }

        .orgtrack-dashboard .orgtrack-progress {
            background: linear-gradient(180deg, #ffffff 0%, #fffdfb 100%);
            border-color: var(--ot-line);
            box-shadow: 0 10px 20px rgba(15, 23, 42, 0.03);
        }

        .orgtrack-dashboard .orgtrack-progress .progress-bar {
            background: linear-gradient(90deg, #22c55e 0%, #34d399 100%);
        }

        .orgtrack-dashboard .orgtrack-panel {
            background: var(--ot-panel);
            border: 1px solid var(--ot-line);
            box-shadow: 0 10px 18px rgba(15, 23, 42, 0.03);
        }

        .orgtrack-dashboard .orgtrack-activity-list thead {
            background: #f8fafc;
        }

        .orgtrack-dashboard .orgtrack-activity-list tbody tr {
            transition: background-color 140ms ease;
        }

        .orgtrack-dashboard .orgtrack-activity-list tbody tr:hover {
            background-color: #fafafb;
        }

        .orgtrack-dashboard .orgtrack-activity-list .search-shell {
            border-color: rgba(148, 163, 184, 0.35);
            background: #f8fafc;
        }

        @media (max-width: 767px) {
            .orgtrack-dashboard .orgtrack-header-panel .status-badge {
                display: inline-flex;
                width: auto;
            }

            .orgtrack-dashboard .orgtrack-activity-list .mobile-card {
                border-color: var(--ot-line);
            }
        }
    </style>

    @if(session('documentValidation'))
        <div class="mx-auto mt-4 max-w-7xl rounded-md border px-4 py-3 text-sm {{ session('documentValidation.status') === 'valid' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-900' }}" role="status">
            <p class="font-semibold">GPOA document validation: {{ str_replace('_', ' ', ucfirst(session('documentValidation.status'))) }}</p>
            @if(session('documentValidation.notes'))
                <ul class="mt-1 list-inside list-disc">
                    @foreach(session('documentValidation.notes') as $note)
                        <li>{{ $note }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="orgtrack-dashboard max-w-7xl mx-auto">

@php
    $user = auth()->user();
    $hasThemeColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $user->theme_color) === 1;
    $themeColor = $hasThemeColor ? $user->theme_color : '#e89600';
    $themeColorLight = $hasThemeColor
        ? "color-mix(in srgb, {$themeColor} 78%, white)"
        : '#f5a623';
    $orgName = $user->organization->name ?? $user->org_name ?? '—';
    $semester = str_replace('Term', 'Semester', $term);
    $academicYear = str_replace('-', '–', $schoolYear);

    $statusLabel = $gpoa ? $gpoa->statusLabel() : 'GPOA not submitted';
    $showActionRequired = ! $gpoa || $gpoa->isEditable();
    $activityCounts = $counts ?? ['Pending' => 0, 'Ongoing' => 0, 'Completed' => 0, 'Late' => 0];
    $totalCount = $gpoa ? ($totalCount ?? 0) : 0;
    $statusCards = [
        [
            'label' => 'Total', 'count' => $totalCount, 'accent' => 'border-t-slate-400', 'color' => 'text-slate-700', 'icon' => 'total', 'iconBg' => 'bg-slate-100',
            'subtitle' => 'activities', 'title' => 'All non-archived planned activities: Pending + Ongoing + Completed.',
            'link' => route('activity-monitor.index', ['tab' => 'submitted']),
        ],
        [
            'label' => 'Pending', 'count' => $gpoa ? ($activityCounts['Pending'] ?? 0) : 0, 'accent' => 'border-t-amber-500', 'color' => 'text-amber-600', 'icon' => 'pending', 'iconBg' => 'bg-amber-50',
            'subtitle' => ($gpoa ? ($activityCounts['Pending'] ?? 0) : 0) . ' of ' . $totalCount, 'title' => 'Planned activities with no communication letter uploaded.',
            'link' => route('activity-monitor.index', ['tab' => 'todo']),
        ],
        [
            'label' => 'Ongoing', 'count' => $gpoa ? ($activityCounts['Ongoing'] ?? 0) : 0, 'accent' => 'border-t-sky-500', 'color' => 'text-sky-600', 'icon' => 'ongoing', 'iconBg' => 'bg-sky-50',
            'subtitle' => ($gpoa ? ($activityCounts['Ongoing'] ?? 0) : 0) . ' of ' . $totalCount, 'title' => 'Activities with a letter uploaded that are not yet completed.',
            'link' => route('activity-monitor.index', ['tab' => 'submitted', 'status' => 'Ongoing']),
        ],
        [
            'label' => 'Completed', 'count' => $gpoa ? ($activityCounts['Completed'] ?? 0) : 0, 'accent' => 'border-t-emerald-500', 'color' => 'text-emerald-600', 'icon' => 'completed', 'iconBg' => 'bg-emerald-50',
            'subtitle' => ($gpoa ? ($activityCounts['Completed'] ?? 0) : 0) . ' of ' . $totalCount, 'title' => 'Activities whose narrative reports have been approved.',
            'link' => route('activity-monitor.index', ['tab' => 'submitted', 'status' => 'Completed']),
        ],
    ];
    $dashboardStatusChart = ['labels' => ['Pending', 'Ongoing', 'Completed', 'Archived'], 'values' => [$activityCounts['Pending'] ?? 0, $activityCounts['Ongoing'] ?? 0, $activityCounts['Completed'] ?? 0, $activityCounts['Archived'] ?? 0]];
@endphp

<div class="orgtrack-welcome orgtrack-header-panel mb-4 rounded-2xl py-3 px-4 text-white md:px-5" style="background: linear-gradient(135deg, {{ $themeColorLight }} 0%, {{ $themeColor }} 100%);">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <img src="{{ $user->avatar_url }}" alt="{{ $user->name }} profile photo" class="h-10 w-10 rounded-xl border border-white/40 object-cover shadow-sm md:h-10 md:w-10" />
            <div>
                <p class="text-xs font-medium text-white/80">Welcome,</p>
                <h1 class="text-lg font-bold tracking-tight md:text-xl">{{ $user->name }}</h1>
                @if($user->position)
                    <p class="text-xs text-white/75">{{ $user->position }}</p>
                @endif
            </div>
        </div>

        @if($unreadCount > 0)
            <a href="{{ route('notifications.index') }}" class="inline-flex items-center gap-2 self-start rounded-xl border border-white/20 bg-white/15 px-4 py-2 text-sm font-semibold backdrop-blur-sm transition hover:bg-white/25 lg:self-center">
                <span class="relative flex h-2.5 w-2.5">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-75"></span>
                    <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-red-500"></span>
                </span>
                {{ $unreadCount }} new notification{{ $unreadCount > 1 ? 's' : '' }}
            </a>
        @endif
    </div>

    <div class="mt-2 grid grid-cols-2 gap-x-6 gap-y-2 md:flex md:flex-wrap md:items-center md:gap-x-6 md:gap-y-2">
        <div class="min-w-0">
            <p class="stat-label text-[10px] font-semibold uppercase tracking-wider text-white/70">Organization</p>
            <p class="mt-0.5 text-sm font-semibold leading-tight">{{ $orgName }}</p>
        </div>
        <div class="min-w-0">
            <p class="stat-label text-[10px] font-semibold uppercase tracking-wider text-white/70">Current Semester</p>
            <p class="mt-0.5 text-sm font-semibold leading-tight">{{ $semester }}</p>
        </div>
        <div class="min-w-0">
            <p class="stat-label text-[10px] font-semibold uppercase tracking-wider text-white/70">Academic Year</p>
            <p class="mt-0.5 text-sm font-semibold leading-tight">{{ $academicYear }}</p>
        </div>
        <div class="min-w-0">
            <p class="stat-label text-[10px] font-semibold uppercase tracking-wider text-white/70">Current Status</p>
            <div class="status-badge mt-1 inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/15 px-2.5 py-1 text-xs font-semibold backdrop-blur-sm">
                <span class="h-2 w-2 rounded-full {{ $gpoa?->status === 'approved' ? 'bg-emerald-400' : ($gpoa ? 'bg-amber-300' : 'bg-slate-300') }} shrink-0"></span>
                <span>{{ $statusLabel }}</span>
            </div>
        </div>
    </div>
</div>

@if($showActionRequired)
    <div class="orgtrack-attention mb-6 rounded-2xl border border-l-4 border-l-amber-500 bg-gradient-to-r from-amber-50/80 to-white p-5 shadow-sm">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-100 text-amber-600 ring-1 ring-amber-200">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.93 19h12.14a2 2 0 001.73-3L13.73 4a2 2 0 00-3.46 0L4.2 16a2 2 0 001.73 3z"/></svg>
            </span>
            <div>
                <h2 class="text-lg font-bold text-gray-900">Action Required</h2>
                <p class="text-gray-800 font-medium">{{ $gpoa?->status === 'returned' ? 'Revise your GPOA using the reviewer feedback, then resubmit it.' : ($gpoa ? 'Complete your GPOA draft and submit it for review.' : 'Prepare and submit your GPOA to begin the review process.') }}</p>
            </div>
        </div>
    </div>
@endif

<section class="orgtrack-statistics mb-4" aria-label="Activity status summary">
    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
        @foreach($statusCards as $card)
            @if($gpoa)
                <a href="{{ $card['link'] }}" title="{{ $card['title'] }}" aria-label="{{ $card['label'] }}: {{ $card['count'] }}. {{ $card['title'] }}" class="orgtrack-stat-card group flex h-full min-h-24 flex-col rounded-xl border border-t-2 {{ $card['accent'] }} p-3 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-600 focus-visible:ring-offset-2 animate-fade-up">
            @else
                <article title="{{ $card['title'] }}" aria-label="{{ $card['label'] }}: {{ $card['count'] }}. {{ $card['title'] }}" class="orgtrack-stat-card flex h-full min-h-24 flex-col rounded-xl border border-t-2 {{ $card['accent'] }} p-3">
            @endif
                <div class="flex items-start justify-between gap-2">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ $card['label'] }}</p>
                    <span class="flex h-6 w-6 items-center justify-center rounded-md {{ $card['iconBg'] }} {{ $card['color'] }}" aria-hidden="true">
                        @if($card['icon'] === 'total')<svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M4 3a2 2 0 0 0-2 2v2h16V5a2 2 0 0 0-2-2H4ZM18 9H2v2h16V9ZM2 13v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2H2Z"/></svg>
                        @elseif($card['icon'] === 'pending')<svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-12a1 1 0 1 0-2 0v4a1 1 0 0 0 .293.707l2.5 2.5a1 1 0 0 0 1.414-1.414L11 9.586V6Z" clip-rule="evenodd"/></svg>
                        @elseif($card['icon'] === 'ongoing')<svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-12a.75.75 0 0 0-1.5 0v4.25c0 .414.336.75.75.75h3a.75.75 0 0 0 0-1.5h-2.25V6Z" clip-rule="evenodd"/></svg>
                        @elseif($card['icon'] === 'completed')<svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.78-10.72a.75.75 0 0 0-1.06-1.06L8.5 10.44 7.28 9.22a.75.75 0 1 0-1.06 1.06l1.75 1.75a.75.75 0 0 0 1.06 0l4.75-4.75Z" clip-rule="evenodd"/></svg>
                        @else<svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M4 3a2 2 0 0 0-2 2v2h16V5a2 2 0 0 0-2-2H4ZM2 9v6a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9H2Z"/></svg>@endif
                    </span>
                </div>
                <p class="stat-count mt-2 text-2xl font-bold {{ $card['color'] }}">{{ $card['count'] }}</p>
                <p class="mt-1 text-[11px] text-slate-500">{{ $card['subtitle'] }}</p>
                @if($gpoa)<span class="mt-auto self-end pt-2 text-sm text-slate-400 opacity-0 transition group-hover:translate-x-0.5 group-hover:opacity-100 group-focus-visible:opacity-100" aria-hidden="true">→</span>@endif
            @if($gpoa)
                </a>
            @else
                </article>
            @endif
        @endforeach
    </div>

    <div class="mt-2.5 flex flex-wrap items-center gap-2">
        @if($gpoa)
        <a href="{{ route('activity-monitor.index', ['tab' => 'submitted', 'status' => 'Late']) }}" title="Narrative report missing after the deadline." class="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700">
            <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-rose-100 text-[10px] font-bold">!</span>
            Late {{ $activityCounts['Late'] ?? 0 }}
        </a>
        @else
        <span title="Narrative report missing after the deadline." class="inline-flex items-center gap-1.5 rounded-full border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-medium text-rose-700">
            <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-rose-100 text-[10px] font-bold">!</span>
            Late {{ $activityCounts['Late'] ?? 0 }}
        </span>
        @endif
        @if($gpoa)
        <a href="{{ route('activity-monitor.index', ['tab' => 'submitted', 'status' => 'Archived']) }}" title="Completed activities archived from the active monitoring list; excluded from Total." class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">
            <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-slate-200 text-[10px] font-bold">•</span>
            Archived {{ $activityCounts['Archived'] ?? 0 }}
        </a>
        @else
        <span title="Completed activities archived from the active monitoring list; excluded from Total." class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">
            <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-slate-200 text-[10px] font-bold">•</span>
            Archived {{ $activityCounts['Archived'] ?? 0 }}
        </span>
        @endif
    </div>
</section>

<div class="orgtrack-progress orgtrack-panel mb-4 rounded-2xl border p-4">
    <div class="flex items-start justify-between gap-4">
        <div>
            <h2 class="text-lg font-bold text-gray-900">Monitoring Progress</h2>
            <p class="mt-0.5 text-sm text-slate-500">Derived from your GPOA activities.</p>
        </div>
        @if($gpoa)
            <span class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">Submitted</span>
        @else
            <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">{{ $statusLabel }}</span>
        @endif
    </div>

    <div class="mt-2">
        <div class="flex items-baseline gap-2">
            <span class="text-3xl font-bold text-slate-900">{{ $overallPercent }}%</span>
            <span class="text-xs font-medium uppercase tracking-wide text-slate-500">Overall completion</span>
        </div>

        <div class="mt-2 flex h-2.5 w-full overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-valuenow="{{ $overallPercent }}" aria-valuemin="0" aria-valuemax="100">
            <span class="progress-bar block min-w-0 h-full transition-all duration-500 w-[var(--overall-percent)]" @style(['--overall-percent' => $overallPercent . '%'])></span>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1">
        <div class="flex items-center gap-1.5">
            <span class="h-2 w-2 rounded-full bg-amber-500"></span>
            <span class="text-xs text-slate-500">Pending</span>
            <span class="text-sm font-semibold tabular-nums text-slate-800">{{ $activityCounts['Pending'] ?? 0 }}</span>
        </div>
        <div class="flex items-center gap-1.5">
            <span class="h-2 w-2 rounded-full bg-sky-500"></span>
            <span class="text-xs text-slate-500">Ongoing</span>
            <span class="text-sm font-semibold tabular-nums text-slate-800">{{ $activityCounts['Ongoing'] ?? 0 }}</span>
        </div>
        <div class="flex items-center gap-1.5">
            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
            <span class="text-xs text-slate-500">Completed</span>
            <span class="text-sm font-semibold tabular-nums text-slate-800">{{ $activityCounts['Completed'] ?? 0 }}</span>
        </div>
        <div class="flex items-center gap-1.5 text-slate-500">
            <span class="h-2 w-2 rounded-full bg-slate-300"></span>
            <span class="text-xs">Archived</span>
            <span class="text-sm font-semibold tabular-nums text-slate-800">{{ $activityCounts['Archived'] ?? 0 }}</span>
        </div>
    </div>
</div>

@if(!$canSubmitGpoa && $submissionBlockMessage)
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900" role="status">{{ $submissionBlockMessage }}</div>
@endif

<div class="orgtrack-gpoa-summary orgtrack-panel mb-4 rounded-2xl p-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <div class="flex items-center gap-2">
                <h3 class="text-base font-bold text-gray-900">GPOA</h3>
                @if($gpoa)
                    <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-700">{{ $gpoa->statusLabel() }}</span>
                @else
                    <span class="inline-flex items-center rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-700">Not submitted</span>
                @endif
            </div>
            <p class="mt-1 text-sm text-slate-500">General Plan of Action</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($gpoa)
                <a href="{{ route('gpoa.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:border-slate-300 hover:text-slate-900">View GPOA</a>
                @can('update', $gpoa)
                    <a href="{{ route('gpoa.edit', $gpoa) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-amber-500 px-3 py-2 text-xs font-semibold text-white transition hover:bg-amber-600">Continue Draft</a>
                @endcan
            @else
                @if($canSubmitGpoa)
                    <a href="{{ route('gpoa.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-sky-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-sky-700">Submit GPOA</a>
                @else
                    <span class="inline-flex min-h-11 cursor-not-allowed items-center justify-center rounded-xl bg-slate-200 px-3 py-2 text-xs font-semibold text-slate-500">Submit GPOA unavailable</span>
                    <p class="text-xs text-amber-800">{{ $submissionBlockMessage }}</p>
                @endif
            @endif

            <a href="{{ route('activity-monitor.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-sky-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-sky-700">Open Activity Monitor</a>
        </div>
    </div>
</div>

@php
    $dashboardActivities = $activities
        ->sortBy(fn ($activity) => $activity->date ? $activity->date->format('Y-m-d') : '9999-12-31')
        ->values();

    $upcomingDashboardActivities = $dashboardActivities->filter(function ($activity) {
        return $activity->date && ($activity->date->isToday() || $activity->date->isFuture());
    })->values();

    $dashboardActivities = $upcomingDashboardActivities->isNotEmpty()
        ? $upcomingDashboardActivities->take(8)
        : $dashboardActivities->take(8);
@endphp

@if($activities->isNotEmpty())
    <div class="orgtrack-activity-list orgtrack-panel mb-4 rounded-2xl p-4">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h3 class="text-lg font-bold text-gray-900">Current Activities</h3>
                <p class="text-xs text-gray-500">Latest status from your GPOA entries.</p>
            </div>

            <div class="search-shell flex flex-wrap items-center gap-2 rounded-xl border bg-slate-50 px-3 py-2">
                <label class="relative block">
                    <span class="sr-only">Search activity</span>
                    <svg class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 1 0 11 5.5 5.5 0 0 1 0-11Zm0 1.5a4 4 0 1 0 0 8 4 4 0 0 0 0-8ZM13.707 15.293l4 4 1.414-1.414-4-4-1.414 1.414Z" clip-rule="evenodd"/></svg>
                    <input id="dashboard-activity-search" type="search" placeholder="Search activity..." class="w-56 rounded-xl border border-slate-200 bg-white py-1.5 pl-8 pr-2 text-sm text-slate-700 placeholder:text-slate-400 focus:border-sky-300 focus:outline-none focus:ring-1 focus:ring-sky-200 md:w-72" />
                </label>

                <select id="dashboard-activity-filter" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-sm text-slate-700 focus:border-sky-300 focus:outline-none focus:ring-1 focus:ring-sky-200">
                    <option value="All">All</option>
                    <option value="Not Started">Not Started</option>
                    <option value="Ongoing">Ongoing</option>
                    <option value="Completed">Completed</option>
                    <option value="Late">Late</option>
                </select>

                <a href="{{ route('activity-monitor.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-sky-700 hover:text-sky-800">
                    View all activities <span aria-hidden="true">→</span>
                </a>
            </div>
        </div>

        <div class="hidden overflow-x-auto md:block">
            <table class="min-w-[760px] w-full text-sm">
                <thead class="bg-slate-50 text-left text-[11px] uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="w-[42%] min-w-[260px] px-3 py-2 align-middle" aria-sort="none">
                            <button type="button" class="sort-btn inline-flex items-center gap-1 font-medium text-slate-500" data-key="title" data-sort-dir="none">
                                Activity <span class="sort-arrow text-[10px]">↕</span>
                            </button>
                        </th>
                        <th class="px-3 py-2 align-middle" aria-sort="ascending">
                            <button type="button" class="sort-btn inline-flex items-center gap-1 font-medium text-slate-500" data-key="date" data-sort-dir="asc">
                                Date <span class="sort-arrow text-[10px]">↑</span>
                            </button>
                        </th>
                        <th class="max-w-[110px] px-3 py-2 align-middle">Venue</th>
                        <th class="px-3 py-2 align-middle">Letter</th>
                        <th class="px-3 py-2 align-middle">Report</th>
                        <th class="px-3 py-2 align-middle" title="Overall activity progress">Status</th>
                    </tr>
                </thead>
                <tbody id="dashboard-activity-body" class="divide-y divide-slate-100">
                    @foreach($dashboardActivities as $activity)
                        @php($monitoring = $activity->monitoringStatus())
                        @php($mainStatus = $monitoring['late'] ? 'Late' : (($monitoring['status'] ?? 'Not Started') === 'Pending' ? 'Not Started' : ($monitoring['status'] ?? 'Not Started')))
                        @php($letterStatus = $activity->letterStatusLabel())
                        @php($reportStatus = $activity->narrativeStatusLabel())
                        <tr data-title="{{ strtolower($activity->title) }}" data-date="{{ $activity->date ? $activity->date->format('Y-m-d') : '9999-12-31' }}" data-status="{{ $mainStatus }}" class="align-middle transition-colors hover:bg-slate-50">
                            <td class="px-3 py-2 align-middle text-slate-900">
                                <div class="max-w-[28rem]">
                                    <span class="block leading-snug text-sm font-medium text-slate-800 line-clamp-2" title="{{ $activity->title }}">{{ $activity->title }}</span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 align-middle text-xs text-slate-600">{{ $activity->date?->format('M d, Y') ?? '—' }}</td>
                            <td class="max-w-[110px] truncate px-3 py-2 align-middle text-xs text-slate-600" title="{{ $activity->venue ?: '—' }}">{{ $activity->venue ?: '—' }}</td>
                            <td class="px-3 py-2 align-middle">
                                @if(! empty($letterStatus))
                                    <x-status-pill :status="$letterStatus" />
                                @else
                                    <span class="text-slate-300">—</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-middle">
                                @if(! empty($reportStatus))
                                    <x-status-pill :status="$reportStatus" />
                                @else
                                    <span class="text-slate-300">—</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 align-middle">
                                <div class="flex flex-wrap items-center gap-1">
                                    @if(! empty($mainStatus))
                                        <x-status-pill :status="$mainStatus" />
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                    @if($monitoring['late'])
                                        <x-status-pill status="Late" />
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    <tr id="dashboard-activity-empty" class="hidden">
                        <td colspan="6" class="px-3 py-4 text-center text-sm text-slate-500">No matching activities</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div id="dashboard-activity-cards" class="mt-3 space-y-3 md:hidden">
            @foreach($dashboardActivities as $activity)
                @php($monitoring = $activity->monitoringStatus())
                @php($mainStatus = $monitoring['late'] ? 'Late' : (($monitoring['status'] ?? 'Not Started') === 'Pending' ? 'Not Started' : ($monitoring['status'] ?? 'Not Started')))
                @php($letterStatus = $activity->letterStatusLabel())
                @php($reportStatus = $activity->narrativeStatusLabel())
                <article data-title="{{ strtolower($activity->title) }}" data-date="{{ $activity->date ? $activity->date->format('Y-m-d') : '9999-12-31' }}" data-status="{{ $mainStatus }}" class="mobile-card rounded-xl border bg-white p-3">
                    <h4 class="break-words text-sm font-semibold text-slate-900">{{ $activity->title }}</h4>
                    <dl class="mt-2 grid grid-cols-2 gap-2 text-xs">
                        <div><dt class="text-slate-500">Date</dt><dd class="text-slate-700">{{ $activity->date?->format('M d, Y') ?? '—' }}</dd></div>
                        <div class="min-w-0"><dt class="text-slate-500">Venue</dt><dd class="break-words text-slate-700">{{ $activity->venue ?: '—' }}</dd></div>
                        <div><dt class="text-slate-500">Letter</dt><dd><x-status-pill :status="$letterStatus" /></dd></div>
                        <div><dt class="text-slate-500">Report</dt><dd><x-status-pill :status="$reportStatus" /></dd></div>
                        <div class="col-span-2"><dt class="text-slate-500">Status</dt><dd class="mt-1 flex flex-wrap gap-1"><x-status-pill :status="$mainStatus" />@if($monitoring['late'])<x-status-pill status="Late" />@endif</dd></div>
                    </dl>
                </article>
            @endforeach
            <p id="dashboard-activity-cards-empty" class="hidden py-4 text-center text-sm text-slate-500">No matching activities</p>
        </div>

        <div class="mt-3 flex items-center justify-between gap-2 text-xs text-slate-500">
            <p>Showing {{ $dashboardActivities->count() }} of {{ $activities->count() }} activities</p>
            <a href="{{ route('activity-monitor.index') }}" class="inline-flex items-center gap-1 font-medium text-sky-700 hover:text-sky-800">
                View all activities <span aria-hidden="true">→</span>
            </a>
        </div>
    </div>

    <script>
        (function () {
            const body = document.getElementById('dashboard-activity-body');
            const searchInput = document.getElementById('dashboard-activity-search');
            const filterSelect = document.getElementById('dashboard-activity-filter');
            const emptyRow = document.getElementById('dashboard-activity-empty');
            const cardsContainer = document.getElementById('dashboard-activity-cards');
            const emptyCards = document.getElementById('dashboard-activity-cards-empty');
            const sortButtons = Array.from(document.querySelectorAll('.sort-btn'));
            const rows = body ? Array.from(body.querySelectorAll('tr[data-title]')) : [];
            const cards = cardsContainer ? Array.from(cardsContainer.querySelectorAll('article[data-title]')) : [];
            let sortState = { key: 'date', direction: 'asc' };

            function updateSortIndicators() {
                sortButtons.forEach((button) => {
                    const header = button.closest('th');
                    const isActive = button.dataset.key === sortState.key;
                    const text = isActive ? (sortState.direction === 'asc' ? '↑' : '↓') : '↕';
                    const icon = button.querySelector('.sort-arrow');

                    if (icon) {
                        icon.textContent = text;
                    }

                    if (header) {
                        header.setAttribute('aria-sort', isActive ? (sortState.direction === 'asc' ? 'ascending' : 'descending') : 'none');
                    }
                });
            }

            function sortRows() {
                if (!body) return;

                const sortedRows = [...rows].sort((a, b) => {
                    let comparison = 0;

                    if (sortState.key === 'date') {
                        const aValue = a.dataset.date ? new Date(a.dataset.date + 'T00:00:00').getTime() : Number.MAX_SAFE_INTEGER;
                        const bValue = b.dataset.date ? new Date(b.dataset.date + 'T00:00:00').getTime() : Number.MAX_SAFE_INTEGER;
                        comparison = aValue - bValue;
                    } else {
                        comparison = (a.dataset.title || '').localeCompare(b.dataset.title || '');
                    }

                    return sortState.direction === 'asc' ? comparison : -comparison;
                });

                sortedRows.forEach((row) => body.appendChild(row));

                const sortedCards = [...cards].sort((a, b) => {
                    const aValue = sortState.key === 'date' ? a.dataset.date : (a.dataset.title || '');
                    const bValue = sortState.key === 'date' ? b.dataset.date : (b.dataset.title || '');
                    const comparison = sortState.key === 'date'
                        ? new Date(aValue + 'T00:00:00').getTime() - new Date(bValue + 'T00:00:00').getTime()
                        : aValue.localeCompare(bValue);
                    return sortState.direction === 'asc' ? comparison : -comparison;
                });
                sortedCards.forEach((card) => cardsContainer.appendChild(card));
                if (emptyCards) cardsContainer.appendChild(emptyCards);
            }

            function applyDashboardFilters() {
                const searchTerm = (searchInput?.value || '').trim().toLowerCase();
                const selectedStatus = filterSelect?.value || 'All';

                let visibleCount = 0;

                rows.forEach((row) => {
                    const title = (row.dataset.title || '').toLowerCase();
                    const status = row.dataset.status || 'Not Started';
                    const matchesSearch = !searchTerm || title.includes(searchTerm);
                    const matchesStatus = selectedStatus === 'All' || status === selectedStatus;
                    const shouldShow = matchesSearch && matchesStatus;

                    row.classList.toggle('hidden', !shouldShow);
                    if (shouldShow) visibleCount++;
                });

                let visibleCards = 0;
                cards.forEach((card) => {
                    const title = (card.dataset.title || '').toLowerCase();
                    const status = card.dataset.status || 'Not Started';
                    const shouldShow = (!searchTerm || title.includes(searchTerm)) && (selectedStatus === 'All' || status === selectedStatus);
                    card.classList.toggle('hidden', !shouldShow);
                    if (shouldShow) visibleCards++;
                });

                if (emptyRow) {
                    emptyRow.classList.toggle('hidden', visibleCount > 0);
                }
                if (emptyCards) emptyCards.classList.toggle('hidden', visibleCards > 0);

                sortRows();
            }

            sortButtons.forEach((button) => {
                button.addEventListener('click', () => {
                    const key = button.dataset.key;
                    if (sortState.key === key) {
                        sortState.direction = sortState.direction === 'asc' ? 'desc' : 'asc';
                    } else {
                        sortState.key = key;
                        sortState.direction = 'asc';
                    }

                    updateSortIndicators();
                    applyDashboardFilters();
                });
            });

            searchInput?.addEventListener('input', applyDashboardFilters);
            filterSelect?.addEventListener('change', applyDashboardFilters);

            updateSortIndicators();
            applyDashboardFilters();
        })();
    </script>
@endif

    </div>
</x-app-layout>
