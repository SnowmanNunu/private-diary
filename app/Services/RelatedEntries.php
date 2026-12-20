<?php

namespace App\Services;

use App\Models\Entry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 相似日记：用本地 FTS5 trigram 索引做词项交集排序。
 * 全部在本机 SQLite 完成，只查当前用户，绝不把正文发给任何外部服务。
 */
class RelatedEntries
{
    public function __construct(private KeywordExtractor $extractor)
    {
    }

    /** @return Collection<int, Entry> */
    public function for(Entry $entry, int $limit = 4): Collection
    {
        $userId = (int) ($entry->user_id ?: Auth::id());
        $tokens = array_slice(array_keys($this->extractor->terms($entry->title.' '.$entry->body)), 0, 24);

        if ($tokens === []) {
            return collect();
        }

        // 统计候选日记的命中次数：每个词走一次本地 FTS 查询
        $scores = [];

        foreach ($tokens as $token) {
            $phrase = '"'.str_replace('"', '""', $token).'"';

            try {
                $ids = collect(
                    DB::select(
                        'SELECT entry_id FROM entries_fts WHERE entries_fts MATCH ?',
                        [$phrase],
                    )
                )->pluck('entry_id')->filter()->all();
            } catch (\Throwable) {
                // 个别 token 可能与 FTS 语法冲突，跳过即可，不影响其他词
                continue;
            }

            foreach ($ids as $id) {
                if ((int) $id === (int) $entry->id) {
                    continue;
                }
                $scores[(int) $id] = ($scores[(int) $id] ?? 0) + 1;
            }
        }

        if ($scores === []) {
            return collect();
        }

        arsort($scores);
        $ids = array_slice(array_keys($scores), 0, $limit);

        // 二次校验用户归属，杜绝跨用户泄露
        $entries = Entry::where('user_id', $userId)
            ->whereIn('id', $ids)
            ->with('tags')
            ->get()
            ->sortByDesc(fn (Entry $item): int => $scores[(int) $item->id] ?? 0);

        return $entries->values();
    }
}
