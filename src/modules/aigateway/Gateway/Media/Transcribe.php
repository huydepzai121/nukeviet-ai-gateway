<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway\Media;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Chép lời từ tệp âm thanh: /v1/audio/transcriptions.
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/sttCore.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Transcribe
{
    private const MIME = ['mp3' => 'audio/mpeg', 'mp4' => 'audio/mp4', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'flac' => 'audio/flac', 'webm' => 'audio/webm', 'aac' => 'audio/aac', 'opus' => 'audio/opus'];

    /**
     * @param array $file name, type, data
     * @param array $form Các trường khác khách gửi, giá trị là chuỗi hoặc mảng chuỗi
     * @return array body, type (content type), seconds (thời lượng nhà cung cấp báo), usage (dạng OpenAI)
     */
    public static function run(Call $c, array $file, array $form): array
    {
        return match ($c->cfg['format'] ?? 'openai') {
            'deepgram' => self::deepgram($c, $file, $form),
            'assemblyai' => self::assemblyai($c, $file),
            'huggingface-asr' => self::huggingface($c, $file),
            'gemini-stt' => self::gemini($c, $file, $form),
            'elevenlabs-stt' => self::elevenlabs($c, $file, $form),
            'xai-stt' => self::xai($c, $file, $form),
            default => self::openai($c, $file, $form)
        };
    }

    private static function auth(Call $c): array
    {
        if ($c->key === '') {
            return [];
        }

        return match ($c->cfg['auth'] ?? 'bearer') {
            'token' => ['Authorization' => 'Token ' . $c->key],
            'xi-api-key' => ['xi-api-key' => $c->key],
            // AssemblyAI nhận khóa trần trong Authorization
            'authorization' => ['Authorization' => $c->key],
            default => $c->bearer()
        };
    }

    private static function field(array $form, string $name): string
    {
        $v = $form[$name] ?? '';

        return is_string($v) ? trim($v) : '';
    }

    private static function mime(array $file): string
    {
        $type = strtolower($file['type']);

        return str_starts_with($type, 'audio/') ? $type : (self::MIME[strtolower(pathinfo($file['name'], PATHINFO_EXTENSION))] ?? 'application/octet-stream');
    }

    private static function openai(Call $c, array $file, array $form): array
    {
        $parts = [['file', $file['data'], $file['name'], self::mime($file)], ['model', $c->model]];
        foreach (['language', 'prompt', 'response_format', 'temperature'] as $k) {
            is_string($form[$k] ?? null) && $form[$k] !== '' && $parts[] = [$k, $form[$k]];
        }
        foreach ((array) ($form['timestamp_granularities'] ?? []) as $v) {
            is_string($v) && $parts[] = ['timestamp_granularities[]', $v];
        }
        $res = $c->check(self::upload($c, $parts));
        $json = json_decode($res['body'], true);

        return [
            'body' => $res['body'],
            'type' => $res['headers']['content-type'] ?? 'application/json',
            'seconds' => (float) ($json['duration'] ?? ($json['usage']['seconds'] ?? 0)),
            'usage' => $json['usage'] ?? []
        ];
    }

    private static function upload(Call $c, array $parts): array
    {
        [$body, $type] = Call::multipart($parts);

        return $c->request('POST', $c->url, self::auth($c) + ['Content-Type' => $type], $body);
    }

    private static function deepgram(Call $c, array $file, array $form): array
    {
        $query = ['model' => $c->model, 'smart_format' => 'true', 'punctuate' => 'true'];
        $lang = self::field($form, 'language');
        $query += $lang !== '' ? ['language' => $lang] : ['detect_language' => 'true'];
        $json = $c->decode($c->request('POST', $c->url . '?' . http_build_query($query), self::auth($c) + ['Content-Type' => self::mime($file)], $file['data']));

        return self::text((string) ($json['results']['channels'][0]['alternatives'][0]['transcript'] ?? ''), (float) ($json['metadata']['duration'] ?? 0));
    }

    private static function assemblyai(Call $c, array $file): array
    {
        $root = preg_replace('#/transcript$#', '', $c->url);
        $up = $c->decode($c->request('POST', $root . '/upload', self::auth($c) + ['Content-Type' => 'application/octet-stream'], $file['data']));
        $job = $c->decode($c->post($c->url, self::auth($c), ['audio_url' => $up['upload_url'] ?? '', 'speech_models' => [$c->model], 'language_detection' => true]));
        $id = (string) ($job['id'] ?? '');
        if ($id === '') {
            throw Call::bad('AssemblyAI returned no transcript id');
        }
        $done = $c->poll(function () use ($c, $id) {
            $res = $c->request('GET', $c->url . '/' . rawurlencode($id), self::auth($c));
            $json = json_decode($res['body'], true);
            if (($json['status'] ?? '') === 'error') {
                throw Call::bad((string) ($json['error'] ?? '') ?: 'AssemblyAI failed');
            }

            return ($json['status'] ?? '') === 'completed' ? $json : null;
        }, 'AssemblyAI timeout after 120s', 2000);

        return self::text((string) ($done['text'] ?? ''), (float) ($done['audio_duration'] ?? 0));
    }

    private static function huggingface(Call $c, array $file): array
    {
        $json = $c->decode($c->request('POST', $c->url . '/' . Images::path($c->model), self::auth($c) + ['Content-Type' => self::mime($file)], $file['data']));

        return self::text((string) ($json['text'] ?? ''));
    }

    private static function gemini(Call $c, array $file, array $form): array
    {
        $prompt = self::field($form, 'prompt') ?: 'Generate a transcript of the speech. Return only the transcribed text, no commentary.';
        $lang = self::field($form, 'language');
        $lang !== '' && $prompt .= ' Language: ' . $lang . '.';
        $json = $c->decode($c->post($c->url . '/' . Images::path($c->model) . ':generateContent', ['x-goog-api-key' => $c->key], [
            'contents' => [['parts' => [['text' => $prompt], ['inline_data' => ['mime_type' => self::mime($file), 'data' => base64_encode($file['data'])]]]]]
        ]));
        $text = implode('', array_map(fn ($p) => (string) ($p['text'] ?? ''), $json['candidates'][0]['content']['parts'] ?? []));
        $u = $json['usageMetadata'] ?? [];

        return ['usage' => empty($u) ? [] : ['input_tokens' => $u['promptTokenCount'] ?? 0, 'output_tokens' => (int) ($u['candidatesTokenCount'] ?? 0) + (int) ($u['thoughtsTokenCount'] ?? 0)]] + self::text($text);
    }

    private static function elevenlabs(Call $c, array $file, array $form): array
    {
        $parts = [['file', $file['data'], $file['name'], self::mime($file)], ['model_id', $c->model]];
        $lang = self::field($form, 'language');
        $lang !== '' && $parts[] = ['language_code', $lang];
        $granularity = self::field($form, 'timestamps_granularity');
        in_array($granularity, ['word', 'character', 'none'], true) && $parts[] = ['timestamps_granularity', $granularity];
        self::field($form, 'tag_audio_events') === 'true' && $parts[] = ['tag_audio_events', 'true'];
        // Hai trường này loại trừ nhau, ưu tiên diarize
        $speakers = self::field($form, 'num_speakers');
        if (self::field($form, 'diarize') === 'true') {
            $parts[] = ['diarize', 'true'];
        } elseif (ctype_digit($speakers) and (int) $speakers >= 1 and (int) $speakers <= 32) {
            $parts[] = ['num_speakers', (string) (int) $speakers];
        }
        $format = strtolower(self::field($form, 'response_format')) ?: 'json';
        $formats = $c->cfg['formats'] ?? [];
        $raw = ['srt' => $formats['subtitles'] ?? null, 'vtt' => $formats['captions'] ?? null][$format] ?? null;
        $extra = $raw ?? ($format === 'verbose_json' ? $formats['segments'] ?? null : null);
        $extra !== null && $parts[] = ['additional_formats', Call::encode([['format' => $extra]])];

        $json = $c->decode(self::upload($c, $parts));
        $text = is_string($json['text'] ?? null) ? $json['text'] : '';
        $segments = null;
        foreach ($extra === null ? [] : (array) ($json['additional_formats'] ?? []) as $f) {
            if (($f['format'] ?? '') === $extra and is_string($f['content'] ?? null)) {
                $segments = $extra === 'seg_json' ? json_decode($f['content'], true) : $f['content'];
                break;
            }
        }
        $words = is_array($json['words'] ?? null) ? $json['words'] : [];
        $last = end($words);
        $seconds = (float) ($json['audio_duration_secs'] ?? ($last['end'] ?? 0));
        if ($raw !== null) {
            return self::plain((string) ($segments ?? $text), $seconds);
        }
        if ($format === 'text') {
            return self::plain($text, $seconds);
        }
        if ($format !== 'verbose_json') {
            return self::text($text, $seconds);
        }
        $out = ['text' => $text, 'language' => $json['language_code'] ?? null];
        foreach (['language_probability', 'words', 'num_speakers'] as $k) {
            isset($json[$k]) && $out[$k] = $json[$k];
        }
        !empty($segments) && $out['segments'] = $segments;

        return ['body' => Call::encode($out), 'type' => 'application/json', 'seconds' => $seconds, 'usage' => []];
    }

    private static function xai(Call $c, array $file, array $form): array
    {
        $format = strtolower(self::field($form, 'response_format')) ?: 'json';
        if (!in_array($format, ['json', 'text', 'verbose_json'], true) or ($form['stream'] ?? '') === 'true') {
            throw Call::invalid('xAI file transcription supports json, text, and verbose_json without streaming');
        }
        foreach ((array) ($form['timestamp_granularities'] ?? []) as $v) {
            if ($v !== 'word') {
                throw Call::invalid('xAI file transcription supports word timestamps');
            }
        }
        $parts = [['model', $c->model]];
        foreach (['language', 'format', 'multichannel', 'channels', 'diarize', 'filler_words', 'vad_threshold', 'show_redacted_text', 'keyterm', 'redact'] as $k) {
            $values = array_values((array) ($form[$k] ?? []));
            foreach ($values as $v) {
                if (!is_string($v) or trim($v) === '' or (count($values) > 1 and !in_array($k, ['keyterm', 'redact'], true))) {
                    throw Call::invalid('Invalid xAI transcription parameter: ' . $k);
                }
                $parts[] = [$k, $v];
            }
        }
        // xAI yêu cầu trường file đứng cuối
        $parts[] = ['file', $file['data'], $file['name'], self::mime($file)];
        $json = $c->decode(self::upload($c, $parts));
        if (!is_string($json['text'] ?? null)) {
            throw Call::bad('xAI did not return a transcript');
        }
        $seconds = (float) ($json['duration'] ?? 0);
        if ($format === 'text') {
            return self::plain($json['text'], $seconds);
        }
        if ($format === 'verbose_json' and is_array($json['words'] ?? null)) {
            $json['words'] = array_map(fn ($w) => is_string($w['text'] ?? null) ? $w + ['word' => $w['text']] : $w, $json['words']);
        }

        return ['body' => Call::encode($json), 'type' => 'application/json', 'seconds' => $seconds, 'usage' => []];
    }

    private static function text(string $text, float $seconds = 0): array
    {
        return ['body' => Call::encode(['text' => $text]), 'type' => 'application/json', 'seconds' => $seconds, 'usage' => []];
    }

    private static function plain(string $text, float $seconds): array
    {
        return ['body' => $text, 'type' => 'text/plain; charset=utf-8', 'seconds' => $seconds, 'usage' => []];
    }

    /**
     * Thời lượng âm thanh tính bằng giây để tính tiền. Không đọc được thì ước theo 32 kbps
     */
    public static function seconds(string $d): float
    {
        $size = strlen($d);
        $u32 = fn (int $p) => $p + 4 <= $size ? unpack('V', $d, $p)[1] : 0;
        $be32 = fn (int $p) => $p + 4 <= $size ? unpack('N', $d, $p)[1] : 0;
        $seconds = 0.0;
        if (str_starts_with($d, 'RIFF') and substr($d, 8, 4) === 'WAVE') {
            $fmt = strpos($d, 'fmt ');
            $rate = $fmt === false ? 0 : $u32($fmt + 16);
            $seconds = $rate > 0 ? ($size - 44) / $rate : 0;
        } elseif (str_starts_with($d, 'fLaC') and $size > 30) {
            $rate = $be32(18) >> 12;
            $samples = ((ord($d[21]) & 0x0F) << 32) | $be32(22);
            $seconds = $rate > 0 ? $samples / $rate : 0;
        } elseif (str_starts_with($d, 'OggS')) {
            $last = strrpos($d, 'OggS');
            $granule = $last + 14 <= $size ? unpack('P', $d, $last + 6)[1] : 0;
            $vorbis = strpos(substr($d, 0, 200), "\x01vorbis");
            $rate = $vorbis === false ? 48000 : $u32($vorbis + 12);
            $seconds = $rate > 0 ? $granule / $rate : 0;
        } elseif (substr($d, 4, 4) === 'ftyp') {
            $p = strpos($d, 'mvhd');
            if ($p !== false and $p + 36 <= $size) {
                $v1 = ord($d[$p + 4]) === 1;
                $scale = $be32($p + ($v1 ? 24 : 16));
                $length = $v1 ? unpack('J', $d, $p + 28)[1] : $be32($p + 20);
                $seconds = $scale > 0 ? $length / $scale : 0;
            }
        } elseif (str_starts_with($d, "\x1A\x45\xDF\xA3")) {
            // WebM: mốc thời gian (ms) của cụm dữ liệu cuối cùng
            $p = strrpos($d, "\x1F\x43\xB6\x75");
            $t = $p === false ? false : strpos($d, "\xE7", $p + 4);
            if ($t !== false and $t - $p < 16) {
                $len = ord($d[$t + 1] ?? "\x80") & 0x7F;
                $ms = 0;
                foreach (str_split(substr($d, $t + 2, min($len, 8))) as $b) {
                    $ms = ($ms << 8) | ord($b ?: "\0");
                }
                $seconds = $ms / 1000 + 1;
            }
        } else {
            $seconds = self::mp3Seconds($d);
        }
        // Phần đầu tệp có thể sai, không để thấp hơn mức của âm thanh không nén 48 kHz stereo
        return max($seconds > 0 ? $seconds : $size / 4000, $size / 192000, 1.0);
    }

    private static function mp3Seconds(string $d): float
    {
        $p = 0;
        if (str_starts_with($d, 'ID3') and strlen($d) > 10) {
            $p = 10 + ((ord($d[6]) << 21) | (ord($d[7]) << 14) | (ord($d[8]) << 7) | ord($d[9]));
        }
        for ($end = min(strlen($d) - 4, $p + 65536); $p < $end; $p++) {
            if ($d[$p] !== "\xFF") {
                continue;
            }
            $b1 = ord($d[$p + 1]);
            $b2 = ord($d[$p + 2]);
            // Chỉ nhận MPEG layer III
            if (($b1 & 0xE6) !== 0xE2 or ($b2 >> 4) % 15 === 0 or (($b2 >> 2) & 3) === 3 or (($b1 >> 3) & 3) === 1) {
                continue;
            }
            $v1 = (($b1 >> 3) & 3) === 3;
            $rate = [44100, 48000, 32000][($b2 >> 2) & 3] / ($v1 ? 1 : ((($b1 >> 3) & 3) === 2 ? 2 : 4));
            $kbps = ($v1 ? [32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320] : [8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160])[($b2 >> 4) - 1];
            $head = substr($d, $p, 200);
            foreach (['Xing', 'Info'] as $tag) {
                $x = strpos($head, $tag);
                if ($x !== false and (ord($head[$x + 7]) & 1) === 1) {
                    return unpack('N', $head, $x + 8)[1] * ($v1 ? 1152 : 576) / $rate;
                }
            }

            return (strlen($d) - $p) * 8 / ($kbps * 1000);
        }

        return 0;
    }
}
