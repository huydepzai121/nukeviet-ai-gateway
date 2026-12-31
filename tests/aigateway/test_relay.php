<?php

/**
 * Kiểm tra phần chuyển đổi định dạng của lõi gọi API, cùng các trường hợp mà bản Blood dùng.
 * Chạy: php tests/aigateway/test_relay.php
 */

declare(strict_types=1);

use NukeViet\Module\aigateway\Relay\Ask;
use NukeViet\Module\aigateway\Relay\ChatWords;
use NukeViet\Module\aigateway\Relay\ClaudeWords;
use NukeViet\Module\aigateway\Relay\Embed;
use NukeViet\Module\aigateway\Relay\GeminiWords;
use NukeViet\Module\aigateway\Relay\Hear;
use NukeViet\Module\aigateway\Relay\Intent;
use NukeViet\Module\aigateway\Relay\Manner;
use NukeViet\Module\aigateway\Relay\Usage;
use NukeViet\Module\aigateway\Relay\Voice;

if (PHP_SAPI !== 'cli') {
    exit('Stop!!!');
}
define('NV_MAINFILE', true);
spl_autoload_register(function (string $class) {
    require dirname(__DIR__, 2) . '/src/modules/aigateway/' . str_replace(['NukeViet\\Module\\aigateway\\', '\\'], ['', '/'], $class) . '.php';
});

$bad = $count = 0;
function same(string $name, $got, $want): void
{
    global $bad, $count;
    ++$count;
    $got = is_string($got) || is_int($got) || is_bool($got) || $got === null ? $got : json_encode($got);
    if ($got !== $want) {
        ++$bad;
        echo "SAI  $name\n  nhận: " . var_export($got, true) . "\n  cần:  " . var_export($want, true) . "\n";
    }
}

$sample = '{"model":"m","temperature":1.5,"stop":"END","tools":[{"type":"function","function":{"name":"look","description":"d","parameters":{"type":"object"}}}],"tool_choice":"required","messages":[{"role":"system","content":"Be brief"},{"role":"user","content":[{"type":"text","text":"what?"},{"type":"image_url","image_url":{"url":"data:image/png;base64,QUJD"}}]},{"role":"assistant","content":null,"tool_calls":[{"id":"c1","type":"function","function":{"name":"look","arguments":"{\"q\":1}"}}]},{"role":"tool","tool_call_id":"c1","content":"found"}]}';

$a = Ask::read(Ask::OPENAI, $sample);
same('chat thành Claude', $a->write(Ask::CLAUDE, new Manner('c', true)), '{"model":"c","max_tokens":8192,"messages":[{"role":"user","content":[{"type":"text","text":"what?"},{"type":"image","source":{"type":"base64","media_type":"image/png","data":"QUJD"}}]},{"role":"assistant","content":[{"type":"tool_use","id":"c1","name":"look","input":{"q":1}}]},{"role":"user","content":[{"type":"tool_result","tool_use_id":"c1","content":"found"}]}],"system":"Be brief","temperature":1.0,"stop_sequences":["END"],"tools":[{"name":"look","description":"d","input_schema":{"type":"object"}}],"tool_choice":{"type":"any"},"stream":true}');

$plain = new Manner('m');
$plain->signCalls = false;
$plain->keepAnswerIds = true;
$straight = $a->write(Ask::OPENAI, $plain);
$back = Ask::read(Ask::CLAUDE, $a->write(Ask::CLAUDE, $plain));
$back->temperature = $a->temperature;
$back->maxTokens = 0;
same('qua Claude rồi về', $back->write(Ask::OPENAI, $plain), $straight);
$again = Ask::read(Ask::GEMINI, $a->write(Ask::GEMINI, $plain));
same('qua Gemini: số lượt', count($again->turns), 3);
same('qua Gemini: system', $again->system, 'Be brief');
same('qua Gemini: schema', $again->tools[0]['schema'], '{"type":"object"}');
same('qua Gemini: chọn công cụ', $again->choice, 'any');

$v = new Voice(Ask::OPENAI, true, 'm', 0, '', true);
$text = '';
foreach ([
    '{"type":"message_start","message":{"id":"x","usage":{"input_tokens":5,"cache_read_input_tokens":2,"output_tokens":1}}}',
    '{"type":"content_block_delta","index":0,"delta":{"type":"text_delta","text":"Hi"}}',
    '{"type":"content_block_start","index":1,"content_block":{"type":"tool_use","id":"t","name":"look","input":{}}}',
    '{"type":"content_block_delta","index":1,"delta":{"type":"input_json_delta","partial_json":"{}"}}',
    '{"type":"message_delta","delta":{"stop_reason":"tool_use"},"usage":{"output_tokens":9}}'
] as $e) {
    $text .= $v->say(Hear::pieces(Ask::CLAUDE, $e));
}
$text .= $v->finish();
foreach (['"delta":{"content":"Hi"}', '"name":"look"', '"finish_reason":"tool_calls"', '"prompt_tokens":7,"completion_tokens":9,"total_tokens":16'] as $part) {
    same('luồng Claude thành chat: ' . $part, str_contains($text, $part), true);
}
same('luồng kết thúc đúng', str_ends_with($text, "data: [DONE]\n\n"), true);

$reply = '{"id":"a","choices":[{"message":{"content":"Hi","reasoning_content":"hm"},"finish_reason":"length"}],"usage":{"prompt_tokens":3,"completion_tokens":4}}';
foreach ([Ask::CLAUDE, Ask::GEMINI] as $way) {
    $v = new Voice($way, false, 'm');
    $v->say(Hear::pieces(Ask::OPENAI, $reply));
    $o = new Voice(Ask::OPENAI, false, 'm');
    $o->say(Hear::pieces($way, $v->finish()));
    same('câu trả lời qua ' . $way, $o->finish(), '{"id":"a","object":"chat.completion","created":0,"model":"m","choices":[{"index":0,"message":{"role":"assistant","content":"Hi","reasoning_content":"hm"},"finish_reason":"length"}],"usage":{"prompt_tokens":3,"completion_tokens":4,"total_tokens":7,"prompt_tokens_details":{"cached_tokens":0}}}');
}

same('gpt-4o nhận temperature', ChatWords::can('gpt-4o', '')['temperature'], true);
same('gpt-5.1 có ngày', ChatWords::can('gpt-5.1-2025-11-13', '')['temperature'], true);
same('gpt-5.1 mức high', ChatWords::can('gpt-5.1', 'high')['temperature'], false);
same('gpt-5-mini top_p', ChatWords::can('gpt-5-mini', '')['topP'], false);
same('o3-mini giới hạn mới', ChatWords::can('o3-mini', '')['newLimit'], true);

$told = function (string $name): string {
    $s = Intent::splitName($name, true, true);

    return $s ? $s[0] . ' ' . $s[1]->asEffort() : '';
};
foreach (['gpt-5-high' => 'gpt-5 high', 'o3-low' => 'o3 low', 'openai/gpt-5.1-none' => 'openai/gpt-5.1 none', 'claude-opus-4-6-thinking' => 'claude-opus-4-6 high', 'gemini-2.5-pro-thinking-1024' => 'gemini-2.5-pro low', 'gemini-2.5-flash-nothinking' => 'gemini-2.5-flash none', 'gpt-5' => '', 'qwen-max' => '', 'claude-x-thinking-more' => ''] as $name => $want) {
    same('tên ' . $name, $told($name), $want);
}
foreach (['deepseek-v4-pro-none' => 'deepseek-v4-pro none', 'deepseek-flash-max' => 'deepseek-flash max', 'deepseek-chat-low' => ''] as $name => $want) {
    same('tên ' . $name, $told($name), $want);
}
$options = (new ReflectionClass(\NukeViet\Module\aigateway\Console\Options::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($options, 'rows'))->setValue($options, ['global.thinking_model_blacklist' => '["kimi-k2-thinking","re:^raw/.+$","re:["]', 'claude.thinking_adapter_enabled' => 'true', 'gemini.thinking_adapter_enabled' => 'true']);
$names = new \NukeViet\Module\aigateway\Relay\Names($options);
$told = function (string $name) use ($names): string {
    $s = $names->split($name);

    return $s ? $s[0] . ' ' . $s[1]->asEffort() : '';
};
foreach (['gpt-4o@effort:high' => 'gpt-4o high', 'gpt-5-low@effort:HIGH' => 'gpt-5 high', 'qwen-max@thinking:off' => 'qwen-max none', 'claude-opus-4-6@thinking:2048' => 'claude-opus-4-6 medium', 'glm-5@effort:low@thinking:on' => 'glm-5 low', 'gpt-4o@effort:none@thinking:on' => 'gpt-4o high', 'gpt-4o@effort:abc' => '', 'claude-x@20250101' => '', 'kimi-k2-thinking@effort:high' => 'kimi-k2-thinking high', 'raw/gpt-5-high' => '', 'gpt-5-high' => 'gpt-5 high'] as $name => $want) {
    same('tên ' . $name, $told($name), $want);
}
same('tắt bộ đọc tên Claude', Intent::splitName('claude-opus-4-6-thinking', false, true), null);

$claude = fn (string $m, Intent $i, int $most = 8192, bool $chosen = true) => ClaudeWords::thought($m, $i, $most, $chosen, 0.8);
$high = Intent::ofEffort('high');
same('opus 4.6', $claude('claude-opus-4-6', $high)['thinking'], '{"type":"adaptive"}');
same('opus 4.6 xhigh', $claude('claude-opus-4-6', Intent::ofEffort('xhigh'))['effort'], 'max');
same('sonnet 4.5', $claude('claude-sonnet-4-5', $high, 10000)['thinking'], '{"type":"enabled","budget_tokens":8000}');
$small = $claude('claude-sonnet-4-5', $high, 100);
same('giới hạn nhỏ', $small['most'], 1280);
same('giới hạn nhỏ, phần nghĩ', $small['thinking'], '{"type":"enabled","budget_tokens":1024}');
same('nới giới hạn', $claude('claude-sonnet-4-5', new Intent('', '', 20000), 8192, false)['most'], 20001);
same('opus 5 tắt', $claude('claude-opus-5', Intent::ofEffort('none'))['thinking'], '{"type":"disabled"}');
same('fable 5 tắt', $claude('claude-fable-5', Intent::ofEffort('none'))['effort'], 'low');
same('không nói gì', $claude('claude-sonnet-4-5', new Intent())['thinking'], null);

$gemini = fn (string $m, Intent $i, int $most = 0) => GeminiWords::thought($m, $i, $most, 0.6);
same('2.5 pro vừa', $gemini('gemini-2.5-pro', Intent::ofEffort('medium')), '{"thinkingBudget":8192}');
same('2.5 pro tắt', $gemini('gemini-2.5-pro', Intent::ofEffort('none')), '{"thinkingBudget":128}');
same('2.5 flash theo tên', $gemini('gemini-2.5-flash', new Intent('on', '', null, true, true), 1000), '{"thinkingBudget":600,"includeThoughts":true}');
same('3 pro', $gemini('gemini-3-pro', Intent::ofEffort('medium')), '{"thinkingLevel":"high"}');
same('3.5 flash tắt', $gemini('gemini-3.5-flash', Intent::ofEffort('none')), '{"thinkingLevel":"minimal"}');
same('model vẽ', $gemini('gemini-2.5-flash-image', $high), null);
same('làm theo 2.5 pro', GeminiWords::like('gemini-2.5-pro', new Intent())->asEffort(), 'high');

$why = '';
same('embeddings gửi Gemini', Embed::request('{"model":"m","input":["a","b"],"dimensions":8}', 'gemini-embedding-001', $why), '{"requests":[{"model":"models/gemini-embedding-001","content":{"parts":[{"text":"a"}]},"outputDimensionality":8},{"model":"models/gemini-embedding-001","content":{"parts":[{"text":"b"}]},"outputDimensionality":8}]}');
Embed::request('{"input":[{"type":"image"}]}', 'm', $why);
same('embeddings chỉ nhận chữ', $why, Embed::ONLY_TEXT);
same('embeddings về', Embed::reply('{"embeddings":[{"values":[0.5,1]}]}', 'm', 7, new Usage()), '{"object":"list","data":[{"object":"embedding","index":0,"embedding":[0.5,1]}],"model":"m","usage":{"prompt_tokens":7,"completion_tokens":0,"total_tokens":7}}');

echo $bad ? "$bad/$count mục sai\n" : "$count mục đều đúng\n";
exit($bad ? 1 : 0);
