<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#6366f1">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="私密日记">
    <title>@yield('title', config('app.name'))</title>
    <script>
        (function () {
            try {
                var m = localStorage.getItem('private-diary:theme') || 'auto';
                var dark = m === 'dark' || (m === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.dataset.theme = dark ? 'dark' : 'light';
            } catch (e) { /* 隐私模式 */ }
        })();
    </script>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" href="{{ asset('icons/icon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=11">
</head>
<body>
<div class="app-shell">
    @if (auth()->check())
        @php
            $navIcons = [
                'book' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5z"/><path d="M4 5.5v16"/>',
                'calendar' => '<rect x="3.5" y="5" width="17" height="16" rx="2"/><path d="M8 3v4M16 3v4M3.5 10h17"/>',
                'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
                'sparkle' => '<path d="M12 3l1.7 4.8L18.5 9.5 13.7 11.2 12 16l-1.7-4.8L5.5 9.5l4.8-1.7z"/><path d="M19 16l.7 2 2 .7-2 .7-.7 2-.7-2-2-.7 2-.7z"/>',
                'route' => '<circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="M8.5 6H14a4 4 0 0 1 0 8h-4a4 4 0 0 0 0 8h5.5"/>',
                'download' => '<path d="M12 3v12M7.5 10.5 12 15l4.5-4.5"/><path d="M4 18v2.5h16V18"/>',
                'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.5v2.2M12 19.3v2.2M4.4 4.4l1.6 1.6M18 18l1.6 1.6M2.5 12h2.2M19.3 12h2.2M4.4 19.6 6 18M18 6l1.6-1.6"/>',
                'shield' => '<path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5-4.5-1.2-8-4.5-8-9.5V6z"/><path d="m9 12 2 2 4-4"/>',
                'offline' => '<path d="M4 9a8 8 0 0 1 15.3-2"/><path d="M20 9a5 5 0 0 1 .8 9.5"/><path d="M6 13a5 5 0 0 1 8.5-2"/><path d="M12 18h.01"/>',
                'pen' => '<path d="m4 20 4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10z"/><path d="m14.5 6.5 3 3"/>',
                'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
            ];
            $navGroups = [
                ['label' => '记录', 'items' => [
                    ['route' => 'diary.index', 'match' => ['diary.index', 'diary.show'], 'label' => '日记', 'icon' => 'book'],
                    ['route' => 'diary.calendar', 'match' => ['diary.calendar'], 'label' => '日历', 'icon' => 'calendar'],
                    ['route' => 'diary.stats', 'match' => ['diary.stats'], 'label' => '统计', 'icon' => 'chart'],
                    ['route' => 'diary.report', 'match' => ['diary.report'], 'label' => '回顾', 'icon' => 'sparkle'],
                    ['route' => 'diary.timeline', 'match' => ['diary.timeline*'], 'label' => '时间轴', 'icon' => 'route'],
                ]],
                ['label' => '数据', 'items' => [
                    ['route' => 'diary.export', 'match' => ['diary.export', 'diary.import*'], 'label' => '导出', 'icon' => 'download'],
                    ['route' => 'pwa.offline', 'match' => ['pwa.offline'], 'label' => '离线写作', 'icon' => 'offline'],
                ]],
                ['label' => '系统', 'items' => [
                    ['route' => 'settings.index', 'match' => ['settings.*'], 'label' => '设置', 'icon' => 'settings'],
                    ['route' => 'security.index', 'match' => ['security.*', 'two-factor.*'], 'label' => '安全', 'icon' => 'shield'],
                ]],
            ];
        @endphp
        <aside class="sidebar">
            <div class="sidebar-head">
                <a class="brand" href="{{ route('diary.index') }}">
                    <span class="brand-mark">日</span>
                    <span class="brand-text">{{ config('app.name') }}</span>
                </a>
                <a class="write-button {{ request()->routeIs('diary.create', 'diary.store') ? 'active' : '' }}" href="{{ route('diary.create') }}">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $navIcons['pen'] !!}</svg>
                    写今天
                </a>
            </div>

            <nav class="side-nav" aria-label="主导航">
                @foreach ($navGroups as $group)
                    <div class="nav-section">
                        <p class="nav-section-title">{{ $group['label'] }}</p>
                        @foreach ($group['items'] as $item)
                            <a class="side-link {{ request()->routeIs($item['match']) ? 'active' : '' }}" href="{{ route($item['route']) }}">
                                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $navIcons[$item['icon']] !!}</svg>
                                <span class="nav-label">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>

            <div class="sidebar-foot topbar-actions">
                <span class="pwa-status" id="pwa-status" hidden></span>
                <button type="button" class="side-tool" id="theme-toggle" aria-label="切换主题">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $navIcons['sun'] !!}</svg>
                    <span class="nav-label">自动主题</span>
                </button>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="side-tool">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4H5v16h5"/><path d="M14 8l4 4-4 4M18 12H9"/></svg>
                        <span class="nav-label">退出</span>
                    </button>
                </form>
                <div class="side-version">版本 <span class="version-badge">{{ $appVersion }}</span></div>
            </div>
        </aside>
    @endif

    <div class="app-main">
        @if (session('status'))
            <div class="flash">{{ session('status') }}</div>
        @endif

        <main>
            @yield('content')
        </main>

        @if (auth()->check())
            <footer class="shell-footer">
                <span>私密日记 · 数据只保存在你自己的空间</span>
                <span class="footer-version">版本 <span class="version-badge">{{ $appVersion }}</span></span>
            </footer>
        @endif
    </div>
</div>
<script src="{{ asset('js/offline-drafts.js') }}"></script>
<script src="{{ asset('js/theme.js') }}"></script>
@if (auth()->check())
<script>
(function () {
    var drafts = window.OfflineDrafts;
    drafts.setMeta({ csrf: @json(csrf_token()) });
    drafts.register();
    drafts.initStatus();

    var syncing = false;
    async function syncPending() {
        if (syncing) return;
        syncing = true;
        try {
            var result = await drafts.syncAll();
            var state = document.getElementById('save-state');
            if (result.ok > 0 && state) state.textContent = '已同步 ' + result.ok + ' 篇本机草稿。';
        } finally {
            syncing = false;
        }
    }

    window.addEventListener('online', syncPending);
    drafts.onSync(syncPending);
    syncPending();
})();
</script>
@endif
@stack('scripts')
</body>
</html>
