<?php

namespace App\Services;

/**
 * 极简本地关键词提取：中文按 2-4 字滑窗，英文按单词。
 * 不引入分词扩展、不访问外部服务，结果仅用于本机建议与相似度排序。
 */
class KeywordExtractor
{
    /** 高频但无信息量的词，抑制为标签候选 */
    private const STOP_WORDS = [
        '今天', '昨天', '明天', '现在', '一个', '一些', '这个', '那个', '自己', '我们',
        '我的', '你的', '他的', '她的', '它的', '但是', '因为', '所以', '然后', '还有',
        '感觉', '觉得', '有点', '非常', '特别', '真的', '其实', '就是', '不是', '没有',
        '可以', '已经', '还是', '这样', '那样', '时候', '东西', '事情', '一下', '一直',
        'the', 'and', 'for', 'that', 'this', 'with', 'from', 'have', 'has', 'was', 'were',
        'the ', 'but', 'not', 'you', 'are', 'our', 'your', 'their', 'them', 'then', 'than',
    ];

    /** @return array<string, int> 词 => 出现次数，按次数降序 */
    public function terms(?string $text): array
    {
        $text = mb_strtolower((string) $text);
        $text = preg_replace('/[#>`*_\[\]()（）【】"\'“”‘’、，。！？；：\n\r\t\s]+/u', ' ', $text) ?? '';

        $counts = [];

        // 英文单词（含数字），长度 >= 3
        if (preg_match_all('/[a-z0-9]{3,}/', $text, $matches)) {
            foreach ($matches[0] as $word) {
                if (! in_array($word, self::STOP_WORDS, true)) {
                    $counts[$word] = ($counts[$word] ?? 0) + 1;
                }
            }
        }

        // 中文连续串，按 2-4 字滑窗切分
        if (preg_match_all('/[\x{4e00}-\x{9fff}]+/u', $text, $matches)) {
            foreach ($matches[0] as $run) {
                $length = mb_strlen($run);
                for ($size = 2; $size <= 4; $size++) {
                    for ($i = 0; $i + $size <= $length; $i++) {
                        $token = mb_substr($run, $i, $size);
                        if (in_array($token, self::STOP_WORDS, true)) {
                            continue;
                        }
                        $counts[$token] = ($counts[$token] ?? 0) + 1;
                    }
                }
            }
        }

        arsort($counts);

        return $counts;
    }

    /**
     * 从正文提取适合作为标签的候选：优先 2-3 字、出现 >=2 次的词。
     *
     * @return array<int, string>
     */
    public function tagCandidates(?string $text, int $limit = 12): array
    {
        $result = [];

        foreach ($this->terms($text) as $token => $count) {
            $length = mb_strlen($token);
            if ($length < 2 || $length > 4 || $count < 2) {
                continue;
            }

            // 过滤掉纯数字串
            if (preg_match('/^\d+$/', $token)) {
                continue;
            }

            $result[] = $token;
            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }
}
