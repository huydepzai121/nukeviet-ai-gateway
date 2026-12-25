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
 * Đọc văn bản thành giọng nói: /v1/audio/speech.
 * Chuyển từ 9Router v0.6.5 (open-sse/handlers/ttsCore.js, ttsProviders)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class Speech
{
    public const MIME = ['mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'pcm' => 'audio/pcm', 'opus' => 'audio/opus', 'ogg' => 'audio/ogg', 'aac' => 'audio/aac', 'flac' => 'audio/flac', 'mulaw' => 'audio/basic', 'ulaw' => 'audio/basic', 'alaw' => 'audio/alaw'];

    /** Trường riêng của ElevenLabs mà khách được gửi kèm */
    private const ELEVENLABS_FIELDS = ['voice_settings', 'seed', 'apply_text_normalization', 'previous_text', 'next_text', 'pronunciation_dictionary_locators'];
    private const ELEVENLABS_FORMATS = ['mp3' => 'mp3_44100_128', 'opus' => 'opus_48000_128', 'wav' => 'wav_24000', 'pcm' => 'pcm_24000'];

    /**
     * Giọng có sẵn của Gemini, nhà cung cấp không có API liệt kê
     */
    private const GEMINI_VOICES = [
        'Female' => ['Zephyr', 'Kore', 'Leda', 'Aoede', 'Callirrhoe', 'Autonoe', 'Despina', 'Erinome', 'Laomedeia', 'Achernar', 'Gacrux', 'Pulcherrima', 'Vindemiatrix', 'Sulafat'],
        'Male' => ['Puck', 'Charon', 'Fenrir', 'Orus', 'Enceladus', 'Iapetus', 'Umbriel', 'Algieba', 'Algenib', 'Rasalgethi', 'Alnilam', 'Schedar', 'Achird', 'Zubenelgenubi', 'Sadachbia', 'Sadaltager']
    ];

    /**
     * @param string $voice Giọng đọc, rỗng thì dùng giọng mặc định của nhà cung cấp
     * @param string $format mp3|wav|opus|... hoặc json
     * @return array audio (nhị phân), format; hoặc raw là JSON trả nguyên cho khách
     */
    public static function run(Call $c, array $req, string $voice, string $format): array
    {
        $text = trim((string) $req['input']);

        return match ($c->cfg['format'] ?? 'openai') {
            'elevenlabs' => self::elevenlabs($c, $req, $text, $voice, $format),
            'gemini-tts' => self::gemini($c, $req, $text, $voice),
            'xai' => self::xai($c, $req, $text, $voice, $format),
            'xiaomi-mimo-tts' => self::mimo($c, $req, $text, $voice),
            'minimax-tts' => self::minimax($c, $text, $voice),
            'nvidia-tts' => self::audio($c->post($c->url, $c->bearer(), ['input' => ['text' => $text], 'voice' => $voice ?: 'default', 'model' => $c->model]), $c, 'wav'),
            'inworld' => self::inworld($c, $text, $voice),
            'fish-audio' => self::audio($c->post($c->url, $c->bearer() + ['model' => $c->model], ['text' => $text, 'format' => 'mp3'] + ($voice === '' ? [] : ['reference_id' => $voice])), $c, 'mp3'),
            default => $c->id === 'ollama-local' ? self::ollama($c, $text, $voice, $format) : self::openai($c, $req, $text, $voice, $format)
        };
    }

    /**
     * OpenAI, OpenRouter, máy chủ tự dựng (Kokoro...) và upstream tương thích OpenAI
     */
    private static function openai(Call $c, array $req, string $text, string $voice, string $format): array
    {
        $format = $format === 'json' ? 'mp3' : $format;
        // Qua OpenRouter mỗi hãng có bộ giọng riêng, Fish Audio không có giọng mặc định
        $voice = $voice ?: match (true) {
            $c->id === 'selfhosted-tts' => 'af_heart',
            $c->id === 'openrouter' && str_starts_with($c->model, 'elevenlabs/') => 'george',
            $c->id === 'openrouter' && str_starts_with($c->model, 'fish-audio/') => '',
            default => 'alloy'
        };
        $body = ['model' => $c->model, 'input' => $text] + ($voice === '' ? [] : ['voice' => $voice]) + ['response_format' => $format];
        foreach (['speed', 'instructions'] as $k) {
            isset($req[$k]) && $body[$k] = $req[$k];
        }

        return self::audio($c->post($c->url, ($c->cfg['headers'] ?? []) + $c->bearer(), $body), $c, $format);
    }

    private static function elevenlabs(Call $c, array $req, string $text, string $voice, string $format): array
    {
        if ($voice === '') {
            throw Call::invalid('ElevenLabs requires a voice id. Send it as "voice" or as "model/voice"');
        }
        $format = isset(self::ELEVENLABS_FORMATS[$format]) ? $format : 'mp3';
        $body = ['text' => $text, 'model_id' => $c->model];
        !empty($req['language']) && $body['language_code'] = $req['language'];
        foreach (self::ELEVENLABS_FIELDS as $k) {
            isset($req[$k]) && $body[$k] = $req[$k];
        }
        $res = $c->post($c->url . '/' . rawurlencode($voice) . '?output_format=' . self::ELEVENLABS_FORMATS[$format], ['xi-api-key' => $c->key], $body);
        if ($res['status'] < 200 or $res['status'] >= 300) {
            // Sai giọng, model hoặc nội dung là lỗi của request, không phải của khóa
            $detail = json_decode($res['body'], true)['detail']['message'] ?? '';
            $status = in_array($res['status'], [400, 404, 422], true) ? 400 : (int) $res['status'];
            throw is_string($detail) && $detail !== '' ? new \NukeViet\Module\aigateway\Gateway\ApiError($status, 'api_error', $c->hide($detail)) : $c->error($res, $status);
        }

        return ['audio' => self::enough($res['body'], 1024), 'format' => $format];
    }

    /**
     * Gemini trả PCM 16 bit 24 kHz, bọc thành WAV
     */
    private static function gemini(Call $c, array $req, string $text, string $voice): array
    {
        if (!preg_match('/:\s/', $text)) {
            $text = !empty($req['language']) ? 'Say in ' . $req['language'] . ': ' . $text : 'Say: ' . $text;
        }
        $voice = $voice ?: 'Kore';
        $json = $c->decode($c->post($c->url . '/' . Images::path($c->model) . ':generateContent', ['x-goog-api-key' => $c->key], [
            'contents' => [['parts' => [['text' => $text]]]],
            'generationConfig' => [
                'responseModalities' => ['AUDIO'],
                'speechConfig' => ['voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => $voice]]]
            ]
        ]));
        foreach ($json['candidates'][0]['content']['parts'] ?? [] as $p) {
            if (!empty($p['inlineData']['data'])) {
                return ['audio' => self::wav((string) base64_decode($p['inlineData']['data'])), 'format' => 'wav'];
            }
        }
        $reason = $json['candidates'][0]['finishReason'] ?? ($json['promptFeedback']['blockReason'] ?? 'unknown');

        throw Call::bad('Gemini TTS returned no audio (finishReason: ' . $reason . ', voice: ' . $voice . ', model: ' . $c->model . ')');
    }

    private static function wav(string $pcm): string
    {
        return 'RIFF' . pack('V', 36 + strlen($pcm)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16) . 'data' . pack('V', strlen($pcm)) . $pcm;
    }

    private static function xai(Call $c, array $req, string $text, string $voice, string $format): array
    {
        $output = is_array($req['output_format'] ?? null) ? $req['output_format'] : [];
        $codec = $output['codec'] ?? ($format === 'json' ? 'mp3' : $format);
        if (!is_string($codec) or !in_array($codec, ['mp3', 'wav', 'pcm', 'mulaw', 'ulaw', 'alaw'], true)) {
            throw Call::invalid('Unsupported Grok speech output format');
        }
        $body = [
            'text' => $text,
            'voice_id' => $req['voice_id'] ?? ($voice ?: 'eve'),
            'language' => ($req['language'] ?? '') ?: 'auto',
            'output_format' => ['codec' => $codec] + $output
        ];
        foreach (['speed', 'optimize_streaming_latency', 'text_normalization', 'with_timestamps', 'replace'] as $k) {
            isset($req[$k]) && $body[$k] = $req[$k];
        }
        $res = $c->check($c->post($c->url, $c->bearer(), $body));

        return ($req['with_timestamps'] ?? null) === true ? ['raw' => $res['body']] : ['audio' => $res['body'], 'format' => $codec];
    }

    /**
     * MiMo đọc nội dung của tin nhắn assistant, tin nhắn user chỉ là hướng dẫn giọng điệu
     */
    private static function mimo(Call $c, array $req, string $text, string $voice): array
    {
        $hints = [];
        !empty($req['language']) && $hints[] = 'Speak in ' . $req['language'] . '.';
        !empty($req['style']) && $hints[] = (string) $req['style'];
        $messages = [['role' => 'assistant', 'content' => $text]];
        $hints && array_unshift($messages, ['role' => 'user', 'content' => implode(' ', $hints)]);
        $json = $c->decode($c->post($c->url, $c->bearer(), [
            'model' => $c->model,
            'stream' => false,
            'messages' => $messages,
            'audio' => ['format' => 'wav', 'voice' => $voice ?: 'mimo_default']
        ]));
        $audio = $json['choices'][0]['message']['audio'] ?? [];
        if (empty($audio['data'])) {
            throw Call::bad('MiMo TTS returned no audio');
        }

        return ['audio' => (string) base64_decode($audio['data']), 'format' => ($audio['format'] ?? '') ?: 'wav'];
    }

    private static function minimax(Call $c, string $text, string $voice): array
    {
        $json = $c->decode($c->post($c->url, $c->bearer(), [
            'model' => $c->model,
            'text' => $text,
            'stream' => false,
            'language_boost' => 'auto',
            'output_format' => 'hex',
            'voice_setting' => ['voice_id' => $voice ?: 'English_expressive_narrator', 'speed' => 1, 'vol' => 1, 'pitch' => 0],
            'audio_setting' => ['sample_rate' => 32000, 'bitrate' => 128000, 'format' => 'mp3', 'channel' => 1]
        ]));
        $base = $json['base_resp'] ?? ($json['baseResp'] ?? []);
        if ((int) ($base['status_code'] ?? ($base['statusCode'] ?? 0)) !== 0) {
            throw Call::bad($c->hide((string) ($base['status_msg'] ?? ($base['statusMsg'] ?? '')) ?: 'MiniMax TTS upstream error'));
        }
        $hex = trim((string) ($json['data']['audio'] ?? ''));
        if ($hex === '') {
            throw Call::bad('MiniMax TTS returned no audio');
        }
        if (strlen($hex) % 2 !== 0 or !ctype_xdigit($hex)) {
            throw Call::bad('MiniMax TTS returned invalid audio');
        }

        return ['audio' => (string) hex2bin($hex), 'format' => ($json['extra_info']['audio_format'] ?? ($json['extraInfo']['audioFormat'] ?? '')) ?: 'mp3'];
    }

    private static function inworld(Call $c, string $text, string $voice): array
    {
        $json = $c->decode($c->post($c->url, ['Authorization' => 'Basic ' . $c->key], [
            'text' => $text,
            'voiceId' => $voice ?: 'Alex',
            'modelId' => $c->model,
            'audioConfig' => ['audioEncoding' => 'MP3']
        ]));
        if (empty($json['audioContent'])) {
            throw Call::bad('Inworld TTS returned no audio');
        }

        return ['audio' => (string) base64_decode($json['audioContent']), 'format' => 'mp3'];
    }

    /**
     * Ollama chỉ xuất WAV hoặc PCM. Thiếu model phonon thì dùng bản phonon khác đã cài, sai giọng thì dùng giọng mặc định
     */
    private static function ollama(Call $c, string $text, string $voice, string $format): array
    {
        $format = $format === 'pcm' ? 'pcm' : 'wav';
        $body = ['model' => $c->model, 'input' => $text, 'voice' => $voice ?: 'default', 'response_format' => $format];
        $res = $c->post($c->url, $c->bearer(), $body);
        if ($res['status'] === 404 and str_starts_with($c->model, 'phonon')) {
            $other = '';
            $tags = $c->request('GET', preg_replace('#/v1/audio/speech$#', '', $c->url) . '/api/tags', $c->bearer(), null, 10);
            foreach (json_decode($tags['body'], true)['models'] ?? [] as $m) {
                $name = (string) (($m['name'] ?? '') ?: ($m['model'] ?? ''));
                if ($name !== $c->model and str_starts_with($name, 'phonon')) {
                    $other = $name;
                    break;
                }
            }
            $other = $other ?: (['phonon' => 'phonon:multilingual', 'phonon:multilingual' => 'phonon:latest'][$c->model] ?? '');
            if ($other !== '') {
                $body['model'] = $other;
                $res = $c->post($c->url, $c->bearer(), $body);
            }
        }
        if ($res['status'] === 400 and $body['voice'] !== 'default' and str_contains($res['body'], 'voice') and str_contains($res['body'], 'not found')) {
            $body['voice'] = 'default';
            $res = $c->post($c->url, $c->bearer(), $body);
        }

        return self::audio($res, $c, $format);
    }

    private static function audio(array $res, Call $c, string $format): array
    {
        $body = self::enough($c->check($res)['body'], 100);
        $type = strtolower($res['headers']['content-type'] ?? '');
        foreach (['wav' => 'wav', 'mpeg' => 'mp3', 'mp3' => 'mp3', 'ogg' => 'ogg', 'pcm' => 'pcm'] as $needle => $name) {
            if (str_contains($type, $needle)) {
                return ['audio' => $body, 'format' => $name];
            }
        }

        return ['audio' => $body, 'format' => $format];
    }

    private static function enough(string $body, int $min): string
    {
        if (strlen($body) < $min) {
            throw Call::bad('Upstream returned empty audio');
        }

        return $body;
    }

    /**
     * Danh sách giọng của một nhà cung cấp cho GET /v1/audio/voices
     *
     * @return array [[id, name, lang, gender], ...]
     */
    public static function voices(Call $c, string $lang): array
    {
        $out = [];
        $add = function (string $code, array $v) use (&$out, $lang) {
            if ($v['id'] !== '' and ($lang === '' or $lang === $code)) {
                $out[$code . '|' . $v['id']] = $v + ['lang' => $code];
            }
        };
        if ($c->id === 'gemini') {
            foreach (self::GEMINI_VOICES as $gender => $names) {
                foreach ($names as $name) {
                    $add('en', ['id' => $name, 'name' => $name, 'gender' => $gender]);
                }
            }
        } elseif ($c->id === 'elevenlabs') {
            $json = $c->decode($c->request('GET', preg_replace('#/text-to-speech$#', '/voices', $c->url), ['xi-api-key' => $c->key], null, 30));
            foreach ($json['voices'] ?? [] as $v) {
                $voice = ['id' => (string) ($v['voice_id'] ?? ''), 'name' => (string) ($v['name'] ?? ''), 'gender' => (string) ($v['labels']['gender'] ?? '')];
                $add((string) (($v['labels']['language'] ?? '') ?: 'en'), $voice);
                foreach ($v['verified_languages'] ?? [] as $l) {
                    !empty($l['language']) && $add((string) $l['language'], $voice);
                }
            }
        } elseif ($c->id === 'inworld') {
            $json = $c->decode($c->request('GET', preg_replace('#/voice$#', '/voices', $c->url), ['Authorization' => 'Basic ' . $c->key], null, 30));
            foreach ($json['voices'] ?? [] as $v) {
                $id = (string) ($v['voiceId'] ?? '');
                foreach (($v['languages'] ?? []) ?: ['en'] as $code) {
                    $add((string) $code, ['id' => $id, 'name' => (string) (($v['displayName'] ?? '') ?: $id), 'gender' => (string) ($v['gender'] ?? '')]);
                }
            }
        }
        ksort($out);

        return array_values($out);
    }
}
