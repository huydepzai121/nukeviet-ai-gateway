<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Js;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Danh sách từ dài, tìm cả danh sách trong một văn bản cùng lúc
 */
class Keywords
{
    private const MOST_FOUND = 32;

    /** @var string[] */
    public array $words;
    /** Từ dài nhất, tính theo đơn vị của JavaScript */
    public int $longest = 0;

    public function __construct(string $text)
    {
        $words = [];
        foreach (explode("\n", $text) as $line) {
            $w = Text::trim($line);
            if ($w !== '') {
                $words[$w] = true;
                $this->longest = max($this->longest, Text::length($w));
            }
        }
        $this->words = array_map('strval', array_keys($words));
    }

    /**
     * Các từ có trong văn bản, theo thứ tự gặp
     *
     * @return string[]
     */
    public function find(string $text, bool $exact): array
    {
        if (!$exact) {
            $text = mb_strtolower($text, 'UTF-8');
        }
        $hits = [];
        foreach ($this->words as $i => $w) {
            $at = strpos($text, $exact ? $w : mb_strtolower($w, 'UTF-8'));
            if ($at !== false) {
                $hits[] = [$at, $i];
            }
        }
        sort($hits);

        return array_map(fn (array $h) => $this->words[$h[1]], array_slice($hits, 0, self::MOST_FOUND));
    }
}
