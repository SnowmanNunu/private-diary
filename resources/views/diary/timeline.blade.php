@extends('layouts.app')

@section('title', '时间轴 · '.config('app.name'))

@section('content')
@php $weekdays = ['日', '一', '二', '三', '四', '五', '六']; @endphp
<div class="page-head">
    <div>
        <h1>时间轴</h1>
        <p class="muted">顺着日子往回翻，看看那时候写下了什么。</p>
    </div>
    <div class="report-actions">
        <a class="report-link" href="{{ route('diary.timeline.random') }}">随机回到那一天 →</a>
        @if ($years !== [])
            <form method="GET" action="{{ route('diary.timeline') }}" class="jump-form">
                <label for="timeline-year">年份</label>
                <select id="timeline-year" name="year" onchange="this.form.submit()">
                    <option value="" {{ $year === null ? 'selected' : '' }}>全部</option>
                    @foreach ($years as $option)
                        <option value="{{ $option }}" {{ $year === $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>
</div>

@if ($total === 0)
    <div class="empty">
        <p>这里还没有日记。</p>
        <a href="{{ route('diary.create') }}">写下第一篇</a>
    </div>
@else
    <p class="muted timeline-summary">共 {{ $total }} 篇日记，按月份倒序排列。</p>

    <div class="timeline">
        @foreach ($groups as $group)
            <section class="timeline-month">
                <div class="timeline-month-head">
                    <h2>{{ $group['label'] }}</h2>
                    <span class="muted">{{ count($group['entries']) }} 篇</span>
                </div>
                <ol class="timeline-list">
                    @foreach ($group['entries'] as $entry)
                        <li class="timeline-entry">
                            <span class="timeline-dot" aria-hidden="true"></span>
                            <a class="timeline-entry-link" href="{{ route('diary.show', $entry->entry_date->format('Y-m-d')) }}">
                                <span class="timeline-date">
                                    <strong>{{ $entry->entry_date->format('d') }}</strong>
                                    <span>周{{ $weekdays[$entry->entry_date->dayOfWeek] }}</span>
                                </span>
                                <span class="timeline-entry-main">
                                    <span class="timeline-title">{{ $entry->title ?: '无标题' }}</span>
                                    <span class="timeline-excerpt">{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($entry->body ?? ''))), 100) }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endforeach
    </div>
@endif
@endsection
