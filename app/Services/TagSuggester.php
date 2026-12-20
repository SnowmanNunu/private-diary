<?php

namespace App\Services;

use App\Models\Tag;
use Illuminate\Support\Facades\Auth;

/**
 * 自动标签建议：基于当前正文/标题的本地词频，给出候选标签。
 * 只返回建议，绝不写库——由用户在编辑器里确认后才会保存。
 */
class TagSuggester
{
    public function __construct(private KeywordExtractor $extractor)
    {
    }

    /** @return array<int, string> */
    public function suggest(?string $title, ?string $body, ?int $userId = null, int $limit = 6): array
    {
        $userId ??= (int) Auth::id();
        $text = trim((string) $title.' '.(string) $body);

        if ($text === '') {
            return [];
        }

        // 用户已用过的标签优先（自己的历史，按用户隔离）
        $known = Tag::where('user_id', $userId)
            ->withCount('entries')
            ->orderByDesc('entries_count')
            ->limit(200)
            ->pluck('name')
            ->all();

        $lowerKnown = array_map('mb_strtolower', $known);
        $suggestions = [];

        // 1) 正文里直接出现的历史标签，最可信
        foreach ($known as $name) {
            if (mb_stripos($text, $name) !== false) {
                $suggestions[] = $name;
                if (count($suggestions) >= $limit) {
                    return $suggestions;
                }
            }
        }

        // 2) 正文高频词里，挑出用户没用过的作为新候选
        foreach ($this->extractor->tagCandidates($text, 20) as $token) {
            if (in_array(mb_strtolower($token), $lowerKnown, true)) {
                continue;
            }
            if (in_array($token, $suggestions, true)) {
                continue;
            }

            $suggestions[] = $token;
            if (count($suggestions) >= $limit) {
                break;
            }
        }

        return $suggestions;
    }
}
