<?php

namespace App\Services;

use App\Models\Entry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * 智能回顾提醒：基于本机日记数据生成一条温和提示。
 * 只读聚合、按用户隔离；不做心理诊断，用词克制；可在配置里关闭。
 */
class ReviewNudge
{
    public function __construct(private DiaryStats $stats)
    {
    }

    /** @return array{kind: string, message: string}|null */
    public function for(?int $userId = null): ?array
    {
        if (! config('diary.smart.nudge_enabled', true)) {
            return null;
        }

        $userId ??= (int) Auth::id();

        $latest = Entry::where('user_id', $userId)
            ->whereNotNull('body')
            ->orderByDesc('entry_date')
            ->first(['entry_date', 'mood']);

        if ($latest === null) {
            return null;
        }

        $lastDate = Carbon::parse($latest->entry_date)->startOfDay();
        $daysSince = $lastDate->diffInDays(Carbon::today());

        // 久未动笔：至少隔 7 天才提醒一次，避免唠叨
        if ($daysSince >= 7) {
            return [
                'kind' => 'away',
                'message' => "已经 {$daysSince} 天没有写日记了。有空的时候，记一句也不错。",
            ];
        }

        // 最近 30 天的心情趋势：低落类占比过半且样本足够
        $since = Carbon::today()->subDays(30)->toDateString();
        $recent = Entry::where('user_id', $userId)
            ->whereDate('entry_date', '>=', $since)
            ->get(['mood']);

        $mooded = $recent->filter(fn (Entry $entry): bool => $entry->mood !== null && $entry->mood !== '');

        if ($mooded->count() >= 5) {
            $lowKeys = array_keys(array_filter(
                config('diary.smart.low_moods', []),
                fn ($value): bool => (bool) $value,
            ));
            $low = $mooded->filter(fn (Entry $entry): bool => in_array($entry->mood, $lowKeys, true))->count();

            if ($low / $mooded->count() >= 0.6) {
                return [
                    'kind' => 'mood',
                    'message' => '最近记录的心情偏低落。照顾好自己，也可以写写今天的小确幸。',
                ];
            }
        }

        // 连续写作达到一定天数，给一点正反馈
        if ($this->stats->streakFor($userId) >= 7) {
            return [
                'kind' => 'streak',
                'message' => '你已经连续记录了一段时间，这份坚持值得为自己记一笔。',
            ];
        }

        return null;
    }
}
