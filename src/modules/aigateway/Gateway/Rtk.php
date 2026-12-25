<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * RTK: rút gọn kết quả công cụ (git status, ls, find, log build...) trong request để tiết kiệm token đầu vào.
 * Chuyển từ 9Router v0.6.5 (open-sse/rtk), Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT.
 * Độ dài tính theo đơn vị UTF-16 như bản gốc để cho cùng kết quả
 */
class Rtk
{
    private const RAW_CAP = 10485760;
    private const MIN_COMPRESS_SIZE = 500;
    private const NORMALIZE_MIN_CHARS = 400;
    private const DETECT_WINDOW = 1024;
    private const PER_DIR_MAX = 10;
    private const TOTAL_DIR_MAX = 20;
    private const LS_EXT_TOP = 5;
    private const MANY_LINES = 250;
    private const LS_NOISE_DIRS = [
        'node_modules', '.git', 'target', '__pycache__', '.next', 'dist', 'build', '.cache', '.turbo', '.vercel',
        '.pytest_cache', '.mypy_cache', '.tox', '.venv', 'venv', 'env', 'coverage', '.nyc_output', '.DS_Store',
        'Thumbs.db', '.idea', '.vscode', '.vs', '*.egg-info', '.eggs'
    ];
    // Không đụng tới nội dung file mà model có thể trích lại khi sửa file
    private const READ_TOOLS = ['read', 'read_file', 'readfile', 'read_file_v2', 'view', 'view_file'];
    private const GO_ACTIONS = ['run', 'pause', 'cont', 'pass', 'bench', 'fail', 'output', 'skip', 'start', 'build-output', 'build-fail'];
    private const RE_NUMBERED = '/^\s*\d+\|/';
    private const RE_SEARCH_LIST = "/^Result of search in '[^']*' \\(total (\\d+) files?\\):/";
    private const RE_ANSI = '/\x1b\[[0-?]*[ -\/]*[@-~]/';
    private const WS = '[\x09-\x0D\x20\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';

    /**
     * Rút gọn kết quả công cụ ngay trong body (messages hoặc input), body là đối tượng json_decode
     *
     * @return int Số ký tự đã bớt
     */
    public static function compress(object $body): int
    {
        $items = is_array($body->messages ?? null) ? $body->messages : (is_array($body->input ?? null) ? $body->input : null);
        if ($items === null) {
            return 0;
        }
        $names = self::toolNames($items);
        $saved = 0;
        $parts = function ($list, string $type, string $name) use (&$saved) {
            foreach ($list as $part) {
                if (is_object($part) and ($part->type ?? '') === $type and is_string($part->text ?? null)) {
                    $part->text = self::text($part->text, $name, $saved);
                }
            }
        };
        foreach ($items as $msg) {
            if (!is_object($msg)) {
                continue;
            }
            $content = $msg->content ?? null;
            if (($msg->type ?? '') === 'function_call_output') {
                $name = $names[self::id($msg->call_id ?? null)] ?? '';
                if (is_string($msg->output ?? null)) {
                    $msg->output = self::text($msg->output, $name, $saved);
                } elseif (is_array($msg->output ?? null)) {
                    $parts($msg->output, 'input_text', $name);
                }
            } elseif (($msg->role ?? '') === 'tool') {
                $name = $names[self::id($msg->tool_call_id ?? null)] ?? '';
                if (is_string($content)) {
                    $msg->content = self::text($content, $name, $saved);
                } elseif (is_array($content)) {
                    $parts($content, 'text', $name);
                }
            } elseif (is_array($content)) {
                foreach ($content as $block) {
                    // Giữ nguyên kết quả báo lỗi
                    if (!is_object($block) or ($block->type ?? '') !== 'tool_result' or ($block->is_error ?? false) === true) {
                        continue;
                    }
                    $name = $names[self::id($block->tool_use_id ?? null)] ?? '';
                    if (is_string($block->content ?? null)) {
                        $block->content = self::text($block->content, $name, $saved);
                    } elseif (is_array($block->content ?? null)) {
                        $parts($block->content, 'text', $name);
                    }
                }
            }
        }

        return $saved;
    }

    private static function id($id): string
    {
        return is_scalar($id) ? 'c' . $id : '';
    }

    /**
     * Tên công cụ theo mã lượt gọi
     */
    private static function toolNames(array $items): array
    {
        $map = [];
        $add = function ($id, $name) use (&$map) {
            if (!empty($id) and is_scalar($id) and is_string($name) and $name !== '') {
                $map[self::id($id)] = $name;
            }
        };
        foreach ($items as $msg) {
            if (!is_object($msg)) {
                continue;
            }
            foreach (is_array($msg->content ?? null) ? $msg->content : [] as $b) {
                if (is_object($b) and ($b->type ?? '') === 'tool_use') {
                    $add($b->id ?? null, $b->name ?? null);
                }
            }
            foreach (is_array($msg->tool_calls ?? null) ? $msg->tool_calls : [] as $c) {
                if (is_object($c)) {
                    $add($c->id ?? null, $c->function->name ?? null);
                }
            }
            if (($msg->type ?? '') === 'function_call') {
                $add($msg->call_id ?? null, $msg->name ?? null);
            }
        }

        return $map;
    }

    private static function text(string $text, string $tool, int &$saved): string
    {
        $size = self::len($text);
        if ($size < self::MIN_COMPRESS_SIZE or $size > self::RAW_CAP or in_array(strtolower($tool), self::READ_TOOLS, true)) {
            return $text;
        }
        // Không biết tên công cụ thì không làm sạch, vì có thể là công cụ đọc file mang tên khác
        $base = $tool !== '' ? self::normalize($text) : $text;
        $filter = self::detect($base);
        $out = $filter === '' ? $base : self::$filter($base);
        if ($out === '' or self::len($out) >= $size) {
            $out = $base;
        }
        $outSize = self::len($out);
        if ($out === '' or $outSize >= $size) {
            return $text;
        }
        $saved += $size - $outSize;

        return $out;
    }

    private static function len(string $s): int
    {
        $chars = mb_strlen($s, 'UTF-8');

        // Ký tự ngoài BMP dài 2 đơn vị UTF-16
        return $chars === strlen($s) ? $chars : $chars + (int) preg_match_all('/[\xF0-\xF7]/', $s);
    }

    private static function trim(string $s, int $side = 0): string
    {
        $chars = " \t\n\r\v\f";
        $s = $side === 0 ? trim($s, $chars) : rtrim($s, $chars);
        if ($s === '' or (ord($s[0]) < 128 and ord($s[strlen($s) - 1]) < 128)) {
            return $s;
        }

        return (string) preg_replace(($side === 0 ? '/^' . self::WS . '+|' : '/') . self::WS . '+$/Du', '', $s);
    }

    /**
     * Bỏ những byte không bao giờ hiện ra màn hình: mã màu, dòng tiến trình vẽ lại bằng \r, khoảng trắng cuối dòng
     */
    public static function normalize(string $text): string
    {
        if (self::len($text) < self::NORMALIZE_MIN_CHARS) {
            return $text;
        }
        $out = $text;
        if (str_contains($out, "\x1b")) {
            $out = (string) preg_replace(['/\x1b\][\s\S]*?(?:\x07|\x1b\\\\)/', self::RE_ANSI], '', $out);
        }
        $lines = explode("\n", $out);
        foreach ($lines as &$l) {
            if (str_ends_with($l, "\r")) {
                $l = substr($l, 0, -1);
            }
            $cr = strrpos($l, "\r");
            if ($cr !== false) {
                $l = substr($l, $cr + 1);
            }
            $l = self::trim($l, 1);
        }
        unset($l);
        $out = implode("\n", $lines);

        return self::len($out) < self::len($text) ? $out : $text;
    }

    /**
     * Nhận dạng loại kết quả, trả về tên hàm rút gọn hoặc chuỗi rỗng nếu nên để nguyên.
     * git log, git diff, grep, file có đánh số dòng và khối văn bản dài được nhận ra để không đụng tới
     */
    public static function detect(string $text): string
    {
        $head = strlen($text) > self::DETECT_WINDOW ? self::head($text) : $text;
        if (preg_match('/^[*|\/\\\\ ]*commit [0-9a-f]{7,40}\r?$/m', $head) or preg_match('/^(diff --git |@@ )/m', $head)) {
            return '';
        }
        if (preg_match('/^On branch |^nothing to commit|^Changes (not |to be )|^Untracked files:/m', $head)) {
            return 'gitStatus';
        }
        if (str_contains($head, '=== test session starts')) {
            return 'pytest';
        }
        if (self::isGoTest($head)) {
            return 'goTest';
        }
        if (preg_match('/^(npm (warn|error|ERR!)|yarn (warn|error)|\s*Compiling\s+\S+|\s*Downloading\s+\S+|added \d+ package|\[ERROR\]|BUILD (SUCCESS|FAILED)|\s*Finished\s+|Successfully (installed|built)|ERROR:)/im', $head)) {
            return 'buildOutput';
        }
        $lines = explode("\n", $head);
        $filled = array_values(array_filter($lines, fn ($l) => self::trim($l) !== ''));
        $count = count($filled);
        if ($count >= 3 and count(preg_grep(self::RE_NUMBERED, $filled)) / $count < 0.6 and count(preg_grep('/^[ MADRCU?!][ MADRCU?!] \S/', $filled)) / $count >= 0.6) {
            return 'gitStatus';
        }
        if (preg_grep('/^[^:]*:\d+:/', array_slice($filled, 0, 5))) {
            return '';
        }
        if ($count >= 3) {
            $paths = array_filter($filled, function ($l) {
                $t = self::trim($l);

                return preg_match('/^[A-Za-z]:[\\\\\/]/', $t) or (!str_contains($t, ':') and ($t[0] === '.' or str_contains($t, '/')));
            });
            if (count($paths) === $count) {
                return 'find';
            }
        }
        if (preg_match('/(├|└)──|│  /', $head)) {
            return 'tree';
        }
        if (preg_match('/^total \d+\r?$/m', $head) or preg_match_all('/^[-dlbcps][rwx-]{9}/m', $head) >= 3) {
            return 'ls';
        }
        if (preg_match(self::RE_SEARCH_LIST, $head)) {
            return 'searchList';
        }
        if (count($lines) >= self::MANY_LINES) {
            $sample = array_filter(array_slice($lines, 0, 100), fn ($l) => $l !== '');
            if (count($sample) >= 5 and count(preg_grep(self::RE_NUMBERED, $sample)) / count($sample) >= 0.7) {
                return '';
            }
        }

        return $count >= 5 ? 'dedupLog' : '';
    }

    private static function head(string $text): string
    {
        $head = mb_substr($text, 0, self::DETECT_WINDOW, 'UTF-8');
        while (self::len($head) > self::DETECT_WINDOW) {
            $head = mb_substr($head, 0, -1, 'UTF-8');
        }

        return $head;
    }

    private static function gitStatus(string $input): string
    {
        $branch = '';
        $files = ['staged' => [], 'modified' => [], 'untracked' => [], 'conflicts' => []];
        $inUntracked = false;
        foreach (explode("\n", $input) as $raw) {
            if (self::trim($raw) === '') {
                $inUntracked = false;
                continue;
            }
            if (preg_match('/^On branch (\S+)/', $raw, $m)) {
                $branch = $m[1];
                continue;
            }
            if (str_starts_with($raw, '##')) {
                $branch = (string) preg_replace('/^##\s*/', '', $raw);
                continue;
            }
            if (str_starts_with($raw, 'Untracked files:')) {
                $inUntracked = true;
                continue;
            }
            if ($inUntracked) {
                $path = self::trim($raw);
                if (!str_starts_with($path, '(')) {
                    $files['untracked'][] = $path;
                }
                continue;
            }
            if (preg_match('/^[ MADRCU?!][ MADRCU?!] /', $raw)) {
                $file = substr($raw, 3);
                if (str_starts_with($raw, '??')) {
                    $files['untracked'][] = $file;
                    continue;
                }
                if (str_contains('MADRC', $raw[0])) {
                    $files['staged'][] = $file;
                } elseif ($raw[0] === 'U') {
                    $files['conflicts'][] = $file;
                }
                if ($raw[1] === 'M' or $raw[1] === 'D') {
                    $files['modified'][] = $file;
                }
                continue;
            }
            if (preg_match('/^\s*(modified|new file|deleted|renamed|both modified):\s+([^\r]+)$/D', $raw, $m)) {
                $kind = ['modified' => 'modified', 'deleted' => 'modified', 'both modified' => 'conflicts'][$m[1]] ?? 'staged';
                $files[$kind][] = self::trim($m[2]);
            }
        }
        $empty = array_filter($files) === [];
        if ($empty and $branch === '' and stripos($input, 'nothing to commit') === false) {
            return $input;
        }
        $out = $branch !== '' ? '* ' . $branch . "\n" : '';
        foreach (['staged' => '+ Staged', 'modified' => '~ Modified', 'untracked' => '? Untracked', 'conflicts' => 'conflicts'] as $kind => $label) {
            if (!empty($files[$kind])) {
                $out .= $label . ': ' . count($files[$kind]) . " files\n   " . implode("\n   ", $files[$kind]) . "\n";
            }
        }
        if ($empty) {
            $out .= "clean \u{2014} nothing to commit\n";
        }

        return rtrim($out, "\n");
    }

    private static function pytest(string $input): string
    {
        $text = str_contains($input, "\x1b") ? (string) preg_replace(self::RE_ANSI, '', $input) : $input;
        $lines = explode("\n", $text);
        foreach ($lines as $i => $line) {
            if (preg_match('/^=+ (FAILURES|ERRORS) =+$/D', self::trim($line))) {
                return rtrim(implode("\n", array_slice($lines, $i)), "\n");
            }
        }

        return $text;
    }

    private static function goEvent(string $line): ?array
    {
        $line = self::trim($line);
        $event = str_starts_with($line, '{') ? json_decode($line, true) : null;

        return (is_array($event) and is_string($event['Action'] ?? null)) ? $event : null;
    }

    private static function isGoTest(string $text): bool
    {
        foreach (explode("\n", $text) as $raw) {
            $line = self::trim($raw);
            if ($line === '' or str_starts_with($line, 'go: downloading ')) {
                continue;
            }
            $event = self::goEvent($line);
            if ($event === null or !in_array($event['Action'], self::GO_ACTIONS, true)) {
                return false;
            }
            if (!empty($event['Package']) or !empty($event['Test']) or array_key_exists('Output', $event) or array_key_exists('Elapsed', $event)) {
                return true;
            }
        }

        return false;
    }

    /**
     * go test -json: giữ tổng kết và nguyên văn đầu ra của các bài trượt
     */
    private static function goTest(string $input): string
    {
        $packages = [];
        $builds = [];
        $outputs = [];
        $residual = [];
        foreach (explode("\n", $input) as $raw) {
            $e = self::goEvent($raw);
            if ($e === null or !in_array($e['Action'], self::GO_ACTIONS, true)) {
                if (self::trim($raw) !== '') {
                    $residual[] = $raw;
                }
                continue;
            }
            $text = is_string($e['Output'] ?? null) ? $e['Output'] : null;
            if ($e['Action'] === 'build-output') {
                if (!empty($e['ImportPath']) and $text !== null) {
                    $builds[$e['ImportPath']][] = self::trim($text, 1);
                }
                continue;
            }
            if ($e['Action'] === 'build-fail') {
                continue;
            }
            $name = ($e['Package'] ?? '') ?: 'unknown';
            $test = $e['Test'] ?? '';
            $packages[$name] ??= ['pass' => 0, 'skip' => 0, 'failed' => [], 'output' => [], 'build' => null, 'broken' => false];
            $pkg = &$packages[$name];
            if ($e['Action'] === 'output') {
                if ($text !== null and $test !== '') {
                    $outputs[$name . "\0" . $test][] = self::trim($text, 1);
                } elseif ($text !== null and self::trim($text) !== '') {
                    $pkg['output'][] = self::trim($text, 1);
                }
            } elseif ($test !== '' and ($e['Action'] === 'pass' or $e['Action'] === 'skip')) {
                $pkg[$e['Action']]++;
            } elseif ($e['Action'] === 'fail') {
                if ($test !== '') {
                    $pkg['failed'][] = $test;
                } elseif (!empty($e['FailedBuild'])) {
                    $pkg['build'] = $e['FailedBuild'];
                } else {
                    $pkg['broken'] = true;
                }
            }
            unset($pkg);
        }

        $pass = array_sum(array_column($packages, 'pass'));
        $skip = array_sum(array_column($packages, 'skip'));
        $broken = array_filter($packages, fn ($p) => $p['broken'] and empty($p['failed']) and $p['build'] === null);
        $unbuilt = array_filter($packages, fn ($p) => $p['build'] !== null);
        $failed = array_filter($packages, fn ($p) => !empty($p['failed']));
        $fail = count($broken) + count($unbuilt) + array_sum(array_map(fn ($p) => count($p['failed']), $failed));
        if ($pass === 0 and $fail === 0) {
            return $input;
        }
        $short = function ($name) {
            $pos = strrpos((string) $name, '/');

            return $pos === false ? (string) $name : substr((string) $name, $pos + 1);
        };
        $out = ['Go test: ' . $pass . ' passed, ' . $fail . ' failed' . ($skip > 0 ? ', ' . $skip . ' skipped' : '') . ' in ' . count($packages) . ' packages'];
        foreach ($broken as $name => $p) {
            $out[] = "\n" . $short($name) . ' [FAIL]';
            foreach ($p['output'] as $line) {
                $out[] = '  ' . self::trim($line);
            }
        }
        foreach ($unbuilt as $name => $p) {
            $out[] = "\n" . $short($name) . ' [build failed]';
            foreach ($builds[$p['build']] ?? [] as $line) {
                $line = self::trim($line);
                if ($line !== '' and $line[0] !== '#') {
                    $out[] = '  ' . $line;
                }
            }
        }
        foreach ($failed as $name => $p) {
            $out[] = "\n" . $short($name) . ' (' . $p['pass'] . ' passed, ' . count($p['failed']) . ' failed)';
            foreach ($p['failed'] as $test) {
                $out[] = '  [FAIL] ' . $test;
                foreach ($outputs[$name . "\0" . $test] ?? [] as $line) {
                    $out[] = '     ' . self::trim($line);
                }
            }
        }
        $rest = rtrim(implode("\n", $residual), "\n");
        if (self::trim($rest) !== '') {
            $out[] = "\n" . $rest;
        }

        return rtrim(implode("\n", $out), "\n");
    }

    /**
     * Đầu ra của npm, cargo, pip...: gộp dòng tiến trình và cảnh báo lặp, giữ nguyên mọi dòng khác
     */
    private static function buildOutput(string $input): string
    {
        $kinds = [
            ['/^Compiling\s+\S+/i', 'Compiled %d packages'],
            ['/^(Downloading|Downloaded)\s+\S+|^Fetching\s+/i', 'Downloaded %d packages'],
            ['/^(Collecting\s+\S+|Using cached\s+\S+|Requirement already satisfied:)/i', 'Resolved %d pip requirement lines']
        ];
        $out = [];
        $run = [];
        $runKind = -1;
        $flush = function () use (&$out, &$run, &$runKind, $kinds) {
            if (!empty($run)) {
                $out[] = count($run) > 1 ? sprintf($kinds[$runKind][1], count($run)) : $run[0];
            }
            $run = [];
            $runKind = -1;
        };
        $warn = ['deprecated' => [0, 3, null, 'deprecated packages'], 'other' => [0, 5, null, 'warnings']];
        $blank = false;
        foreach (explode("\n", $input) as $line) {
            $t = self::trim($line);
            $kind = -1;
            foreach ($t === '' ? [] : $kinds as $k => [$re]) {
                if (preg_match($re, $t)) {
                    $kind = $k;
                    break;
                }
            }
            if ($kind !== -1) {
                if ($runKind !== $kind) {
                    $flush();
                }
                $runKind = $kind;
                $run[] = $line;
                $blank = false;
                continue;
            }
            $flush();
            if ($t === '') {
                if (!$blank) {
                    $out[] = $line;
                }
                $blank = true;
                continue;
            }
            $blank = false;
            $type = preg_match('/^npm warn deprecated/i', $t) ? 'deprecated' : (preg_match('/^(npm|yarn) warn/i', $t) ? 'other' : '');
            if ($type !== '' and ++$warn[$type][0] > $warn[$type][1]) {
                if ($warn[$type][2] === null) {
                    $warn[$type][2] = count($out);
                    $out[] = '';
                }
                continue;
            }
            $out[] = $line;
        }
        $flush();
        foreach ($warn as [$n, $keep, $slot, $label]) {
            if ($slot !== null) {
                $out[$slot] = '... +' . ($n - $keep) . ' more ' . $label;
            }
        }

        return rtrim(implode("\n", $out), "\n");
    }

    /**
     * Gom đường dẫn theo thư mục
     *
     * @return array [thư mục => tên file], đã sắp xếp
     */
    private static function byDir(array $paths, string $separators): array
    {
        $dirs = [];
        foreach ($paths as $path) {
            $pos = max(array_map(fn ($c) => strrpos($path, $c) === false ? -1 : strrpos($path, $c), str_split($separators)));
            $name = substr($path, $pos + 1);
            $dir = $pos === -1 ? '.' : substr($path, 0, $pos);
            $dirs[$dir === '' ? '/' : $dir][] = $name;
        }
        ksort($dirs, SORT_STRING);

        return $dirs;
    }

    private static function find(string $input): string
    {
        $paths = array_filter(explode("\n", $input), fn ($l) => self::trim($l) !== '');
        $dirs = self::byDir($paths, '/\\');
        $out = count($paths) . ' files in ' . count($dirs) . " dirs:\n\n";
        foreach (array_slice($dirs, 0, self::TOTAL_DIR_MAX, true) as $dir => $names) {
            $out .= str_replace('\\', '/', (string) $dir) . '/  (' . count($names) . ")\n  " . implode("\n  ", array_slice($names, 0, self::PER_DIR_MAX)) . "\n";
            if (count($names) > self::PER_DIR_MAX) {
                $out .= '  +' . (count($names) - self::PER_DIR_MAX) . "\n";
            }
        }
        if (count($dirs) > self::TOTAL_DIR_MAX) {
            $out .= "\n+" . (count($dirs) - self::TOTAL_DIR_MAX) . " more dirs\n";
        }

        return $out;
    }

    private static function searchList(string $input): string
    {
        $lines = explode("\n", $input);
        $header = array_shift($lines);
        $paths = [];
        foreach ($lines as $l) {
            $l = self::trim($l);
            if (str_starts_with($l, '- ')) {
                $paths[] = substr($l, 2);
            }
        }
        if (empty($paths)) {
            return $input;
        }
        $dirs = self::byDir($paths, '/');
        $out = $header . "\n" . count($paths) . ' files in ' . count($dirs) . " dirs:\n\n";
        foreach (array_slice($dirs, 0, self::TOTAL_DIR_MAX, true) as $dir => $names) {
            $out .= $dir . '/ (' . count($names) . "):\n  " . implode("\n  ", array_slice($names, 0, self::PER_DIR_MAX)) . "\n";
            if (count($names) > self::PER_DIR_MAX) {
                $out .= '  +' . (count($names) - self::PER_DIR_MAX) . "\n";
            }
            $out .= "\n";
        }
        if (count($dirs) > self::TOTAL_DIR_MAX) {
            $out .= '+' . (count($dirs) - self::TOTAL_DIR_MAX) . " more dirs\n";
        }

        return rtrim($out, "\n");
    }

    private static function tree(string $input): string
    {
        $out = [];
        foreach (explode("\n", $input) as $line) {
            if ((str_contains($line, 'director') and str_contains($line, 'file')) or (empty($out) and self::trim($line) === '')) {
                continue;
            }
            $out[] = $line;
        }
        while (!empty($out) and self::trim(end($out)) === '') {
            array_pop($out);
        }

        return implode("\n", $out);
    }

    private static function ls(string $input): string
    {
        $dirs = [];
        $files = [];
        $exts = [];
        foreach (explode("\n", $input) as $line) {
            if ($line === '' or str_starts_with($line, 'total ')
                or !preg_match('/\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s+\d{1,2}\s+(\d{4}|\d{2}:\d{2})\s+/', $line, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $name = substr($line, $m[0][1] + strlen($m[0][0]));
            $cols = preg_split('/\s+/', substr($line, 0, $m[0][1]), -1, PREG_SPLIT_NO_EMPTY);
            if (count($cols) < 4 or $name === '.' or $name === '..') {
                continue;
            }
            $size = 0;
            foreach (array_reverse($cols) as $c) {
                if (preg_match('/^(0|-?[1-9]\d*)$/D', $c)) {
                    $size = (int) $c;
                    break;
                }
            }
            if ($cols[0][0] === 'd' or in_array($name, self::LS_NOISE_DIRS, true)) {
                $dirs[] = $name;
            } elseif ($cols[0][0] === '-' or $cols[0][0] === 'l') {
                $ext = strrpos($name, '.') > 0 ? substr($name, strrpos($name, '.')) : 'no ext';
                $exts[$ext] = ($exts[$ext] ?? 0) + 1;
                $files[] = $name . '  ' . ($size >= 1048576 ? number_format($size / 1048576, 1, '.', '') . 'M' : ($size >= 1024 ? number_format($size / 1024, 1, '.', '') . 'K' : $size . 'B'));
            }
        }
        if (empty($dirs) and empty($files)) {
            return $input;
        }
        $out = '';
        foreach ($dirs as $d) {
            $out .= $d . "/\n";
        }
        foreach ($files as $f) {
            $out .= $f . "\n";
        }
        $out .= "\nSummary: " . count($files) . ' files, ' . count($dirs) . ' dirs';
        if (!empty($exts)) {
            arsort($exts);
            $top = [];
            foreach (array_slice($exts, 0, self::LS_EXT_TOP, true) as $ext => $n) {
                $top[] = $n . ' ' . $ext;
            }
            $out .= ' (' . implode(', ', $top) . (count($exts) > self::LS_EXT_TOP ? ', +' . (count($exts) - self::LS_EXT_TOP) . ' more' : '') . ')';
        }

        return $out;
    }

    /**
     * Gộp các dòng giống nhau liền kề và dòng trống liên tiếp
     */
    private static function dedupLog(string $input): string
    {
        $out = [];
        $prev = null;
        $run = 0;
        $blank = 0;
        $flush = function () use (&$out, &$run) {
            if ($run > 1) {
                $out[] = '  ... (' . ($run - 1) . ' duplicate lines)';
            }
        };
        foreach (explode("\n", $input) as $line) {
            if (self::trim($line) === '') {
                if ($blank++ < 1) {
                    $out[] = $line;
                }
                $flush();
                $prev = null;
                $run = 0;
                continue;
            }
            $blank = 0;
            if ($line === $prev) {
                $run++;
                continue;
            }
            $flush();
            $out[] = $line;
            $prev = $line;
            $run = 1;
        }
        $flush();

        return implode("\n", $out);
    }
}
