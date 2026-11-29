@extends('layouts.app')

@section('title', '年度回顾 · '.config('app.name'))

@section('content')
<div class="page-head">
    <div>
        <h1>年度回顾</h1>
        <p class="muted">{{ $report['year'] }} 年，你一共留下了这些日子。</p>
    </div>
    <div class="report-actions">
        <a class="report-link" href="{{ route('diary.timeline') }}">时间轴漫游 →</a>
        <form method="GET" action="{{ route('diary.report') }}" class="jump-form">
            <label for="report-year">年份</label>
            <select id="report-year" name="year" onchange="this.form.submit()">
                @foreach (array_unique(array_merge([now()->year], $report['years'])) as $year)
                    <option value="{{ $year }}" {{ $year === $report['year'] ? 'selected' : '' }}>{{ $year }}</option>
                @endforeach
            </select>
        </form>
    </div>
</div>

<section class="report-hero export-card">
    @if ($report['total'] > 0)
        <p class="report-hero-kicker">{{ $report['year'] }} 年度回顾</p>
        <p class="report-hero-line">
            这一年，你写下 <strong>{{ $report['total'] }}</strong> 篇日记、<strong>{{ number_format($report['words']) }}</strong> 个字，
            在 <strong>{{ $report['days'] }}</strong> 个日子里记录了生活。
            @if ($report['longestStreak'] > 1)
                最长的一段连续写作，坚持了 <strong>{{ $report['longestStreak'] }}</strong> 天。
            @endif
        </p>
    @else
        <p class="report-hero-line">这一年还没有日记。随时可以 <a href="{{ route('diary.create') }}">写下第一篇</a>。</p>
    @endif
</section>

<div class="stat-grid">
    <section class="export-card stat-card">
        <div class="stat-value">{{ $report['total'] }}</div>
        <div class="stat-label">篇日记</div>
    </section>
    <section class="export-card stat-card">
        <div class="stat-value">{{ number_format($report['words']) }}</div>
        <div class="stat-label">个字</div>
    </section>
    <section class="export-card stat-card">
        <div class="stat-value">{{ $report['days'] }}</div>
        <div class="stat-label">个写作日</div>
    </section>
    <section class="export-card stat-card">
        <div class="stat-value">{{ $report['longestStreak'] }}</div>
        <div class="stat-label">天最长连续</div>
    </section>
</div>

<section class="export-card stats-section">
    <h2>{{ $report['year'] }} 年的足迹</h2>
    <p class="muted">颜色越深，那天写得越多。</p>
    <div class="heatmap">
        @foreach ($report['heatmap'] as $week)
            <div class="heatmap-week">
                @foreach ($week as $day)
                    <span class="heatmap-day level-{{ $day['level'] }} {{ $day['outside'] ? 'outside' : '' }} {{ $day['future'] ? 'future' : '' }}"
                          title="{{ $day['date'] }} · {{ $day['count'] }} 篇"></span>
                @endforeach
            </div>
        @endforeach
    </div>
    <div class="heatmap-legend">
        <span>少</span>
        @for ($level = 0; $level <= 4; $level++)
            <span class="heatmap-day level-{{ $level }}"></span>
        @endfor
        <span>多</span>
    </div>
</section>

<section class="export-card stats-section">
    <h2>每月篇数</h2>
    <div class="month-bars">
        @foreach ($report['monthly'] as $month => $count)
            <div class="month-bar">
                <span class="month-bar-value">{{ $count }}</span>
                <div class="month-bar-track">
                    <div class="month-bar-fill" style="height: {{ $report['total'] > 0 ? max(4, (int) round($count / max($report['monthly']) * 100)) : 0 }}%"></div>
                </div>
                <span class="month-bar-label">{{ $month }}</span>
            </div>
        @endforeach
    </div>
</section>

<div class="export-grid stats-lower">
    <section class="export-card">
        <h2>这一年的心情</h2>
        @foreach ($moods as $key => $label)
            @php $count = $report['moods'][$key] ?? 0; @endphp
            @if ($count > 0)
                <div class="report-distribution">
                    <span class="report-dist-label">{!! $icons->mood($key) !!} {{ $label }}</span>
                    <span class="report-dist-track"><span class="report-dist-fill" style="width: {{ (int) round($count / max(1, $report['days']) * 100) }}%"></span></span>
                    <span class="muted">{{ $count }} 天</span>
                </div>
            @endif
        @endforeach
        @if ($report['total'] > 0 && array_sum($report['moods']) === 0)
            <p class="muted">这一年还没有心情记录。</p>
        @endif
    </section>

    <section class="export-card">
        <h2>这一年的天气</h2>
        @foreach ($weathers as $key => $label)
            @php $count = $report['weathers'][$key] ?? 0; @endphp
            @if ($count > 0)
                <div class="report-distribution">
                    <span class="report-dist-label">{!! $icons->weather($key) !!} {{ $label }}</span>
                    <span class="report-dist-track"><span class="report-dist-fill" style="width: {{ (int) round($count / max(1, $report['days']) * 100) }}%"></span></span>
                    <span class="muted">{{ $count }} 天</span>
                </div>
            @endif
        @endforeach
        @if ($report['total'] > 0 && array_sum($report['weathers']) === 0)
            <p class="muted">这一年还没有天气记录。</p>
        @endif
    </section>
</div>

<section class="export-card stats-section">
    <h2>常写的标签</h2>
    @forelse ($report['topTags'] as $name => $count)
        <div class="tag-rank">
            <span>{{ $name }}</span>
            <span class="muted">{{ $count }} 篇</span>
        </div>
    @empty
        <p class="muted">这一年还没有使用标签。</p>
    @endforelse
</section>
@endsection
