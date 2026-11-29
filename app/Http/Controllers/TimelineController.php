<?php

namespace App\Http\Controllers;

use App\Models\Entry;
use App\Services\DiaryStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TimelineController extends Controller
{
    /**
     * 时间轴漫游：把日记按「年 / 月」分组，供翻看。
     * year 留空表示全部年份；给定年份时只展示该年。
     */
    public function index(Request $request, DiaryStats $stats)
    {
        $raw = trim((string) $request->query('year', ''));
        $year = null;

        if ($raw !== '') {
            abort_unless(preg_match('/^\d{4}$/', $raw) === 1, 404);
            $year = (int) $raw;
            abort_if($year < 1900 || $year > 2100, 404);
        }

        $query = Entry::where('user_id', Auth::id())
            ->orderByDesc('entry_date');

        if ($year !== null) {
            $query->whereYear('entry_date', $year);
        }

        $entries = $query->get();

        $groups = [];

        foreach ($entries as $entry) {
            $key = $entry->entry_date->format('Y-m');

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'key' => $key,
                    'label' => $entry->entry_date->format('Y 年 n 月'),
                    'entries' => [],
                ];
            }

            $groups[$key]['entries'][] = $entry;
        }

        return view('diary.timeline', [
            'groups' => $groups,
            'year' => $year,
            'years' => $stats->years(),
            'total' => $entries->count(),
        ]);
    }

    /**
     * 随机回到那一天：从当前用户的日记里随机挑一篇跳到阅读页。
     * 没有日记时回到时间轴并提示，避免 404 或跳转死循环。
     */
    public function random()
    {
        $entry = Entry::where('user_id', Auth::id())
            ->inRandomOrder()
            ->first();

        if (! $entry) {
            return redirect()->route('diary.timeline')
                ->with('status', '还没有日记可以漫游，先写第一篇吧。');
        }

        return redirect()->route('diary.show', $entry->entry_date->toDateString());
    }
}
