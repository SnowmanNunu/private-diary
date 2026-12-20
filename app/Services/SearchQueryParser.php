<?php

namespace App\Services;

/**
 * 解析搜索框里的前缀语法：tag: / mood: / from:。
 * 全部在本机字符串处理，不访问任何外部服务。
 * 解析出的条件与筛选栏互通，筛选栏里显式选择的值优先。
 */
class SearchQueryParser
{
    /** @return array{keyword: string, tag: string|null, mood: string|null, from: string|null} */
    public function parse(string $raw): array
    {
        $raw = trim($raw);
        $tag = null;
        $mood = null;
        $from = null;

        $remainder = preg_replace_callback(
            '/(?:^|\s)(tag|mood|from):("[^"]+"|\S+)/iu',
            function (array $m) use (&$tag, &$mood, &$from): string {
                $value = trim($m[2], '"');
                $key = strtolower($m[1]);

                if ($key === 'tag' && $value !== '') {
                    $tag = $value;
                    return ' ';
                }

                if ($key === 'mood') {
                    $normalized = $this->normalizeMood($value);
                    if ($normalized !== null) {
                        $mood = $normalized;

                        return ' ';
                    }

                    return $m[0];
                }

                if ($key === 'from' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    $from = $value;

                    return ' ';
                }

                return $m[0];
            },
            $raw,
        );

        return [
            'keyword' => trim(preg_replace('/\s+/u', ' ', $remainder ?? '') ?? ''),
            'tag' => $tag,
            'mood' => $mood,
            'from' => $from,
        ];
    }

    private function normalizeMood(string $value): ?string
    {
        foreach (config('diary.moods', []) as $key => $label) {
            if ($value === $key || $value === $label) {
                return (string) $key;
            }
        }

        return null;
    }
}
