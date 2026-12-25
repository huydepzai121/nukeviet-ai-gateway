<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/GPL version 2 or any later version
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Gateway;

use NukeViet\Module\aigateway\Shared\ProviderCatalog;
use NukeViet\Module\aigateway\Shared\ThinkingCaps;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Sửa thân request theo yêu cầu riêng của từng nhà cung cấp trong danh mục.
 * Chuyển từ 9Router v0.6.5 (open-sse/translator/concerns/paramSupport.js, translator/formats/claude.js, utils/reasoningContentInjector.js)
 * Copyright (c) 2024-2026 decolua and contributors, giấy phép MIT
 */
class ProviderRules
{
    /**
     * Trường suy nghĩ của các lượt trước mà nhà cung cấp chặt chẽ từ chối
     */
    private const REASONING_FIELDS = ['reasoning_content', 'reasoning', 'reasoning_details'];

    /**
     * @param string $wire openai|anthropic|responses, định dạng của thân request
     * @param string $clientModel Tên model client gọi
     */
    public static function apply(string $raw, string $wire, array $up, string $clientModel, ?array $intent, bool $stream): string
    {
        $id = (string) ($up['catalog'] ?? '');
        $entry = ProviderCatalog::get($id);
        $body = json_decode($raw);
        if (!is_object($body)) {
            return $raw;
        }
        $model = (string) $up['upstream_model'];
        if ($id === 'vertex') {
            // Vertex AI nhận mức suy nghĩ giống Gemini trên đường OpenAI
            Thinking::apply($body, $wire, 'gemini', null, $model, $intent);
        } else {
            Thinking::apply($body, $wire, $entry === null ? (string) $up['provider'] : $id, $entry, $model, $intent);
        }
        if ($entry !== null) {
            if ($wire === 'openai') {
                self::openai($body, $id, $entry, $model, $clientModel, $stream);
            } elseif ($wire === 'anthropic') {
                self::anthropic($body, $id, $entry, $model);
            } else {
                self::responses($body, $id);
            }
            self::echoReasoning($body, $entry, $model);
        }

        return Json::encode($body);
    }

    /**
     * Gemini 3 trở lên từ chối lượt gọi công cụ thiếu chữ ký suy nghĩ. Client không giữ chữ ký
     * thì ghi giá trị bỏ qua kiểm tra mà Google công bố vào lượt gọi đầu tiên của mỗi tin nhắn.
     */
    public static function gemini(string $raw, string $model, bool $prefix): string
    {
        $body = json_decode($raw);
        if (!is_object($body)) {
            return $raw;
        }
        if ($prefix and !str_contains($model, '/')) {
            $body->model = 'google/' . $model;
        }
        if (preg_match('/(?:^|\/)gemini-(?:3|4|helium)(?:$|[-.(])/i', $model) and is_array($body->messages ?? null)) {
            foreach ($body->messages as $msg) {
                $call = is_array($msg->tool_calls ?? null) ? ($msg->tool_calls[0] ?? null) : null;
                if (!is_object($call) or !empty($call->extra_content->google->thought_signature)) {
                    continue;
                }
                is_object($call->extra_content ?? null) || $call->extra_content = new \stdClass();
                is_object($call->extra_content->google ?? null) || $call->extra_content->google = new \stdClass();
                $call->extra_content->google->thought_signature = 'skip_thought_signature_validator';
            }
        }

        return Json::encode($body);
    }

    private static function openai(object $body, string $id, array $entry, string $model, string $clientModel, bool $stream): void
    {
        if (!$stream) {
            unset($body->stream_options);
        }
        $quirks = $entry['quirks'] ?? [];
        if (!empty($quirks['dropClientMetadata'])) {
            unset($body->client_metadata);
        }
        if (in_array($model, $quirks['forceNonEmptyContentModels'] ?? [], true)) {
            $kwargs = is_object($body->chat_template_kwargs ?? null) ? $body->chat_template_kwargs : new \stdClass();
            $kwargs->force_nonempty_content = true;
            $body->chat_template_kwargs = $kwargs;
        }
        if ($id === 'deepseek' and $model === 'deepseek-v4-pro') {
            if ($clientModel === 'deepseek-v4-pro-max') {
                $body->thinking = (object) ['type' => 'enabled'];
                $body->reasoning_effort = 'max';
            } elseif ($clientModel === 'deepseek-v4-pro-none') {
                $body->thinking = (object) ['type' => 'disabled'];
                unset($body->reasoning_effort);
            }
        }
        if (stripos($model, 'claude') !== false) {
            unset($body->temperature);
        }
        $messages = is_array($body->messages ?? null) ? $body->messages : [];
        switch ($id) {
            case 'cloudflare-ai':
                foreach ($messages as $msg) {
                    if (is_array($msg->content ?? null)) {
                        $msg->content = implode('', array_map(fn ($b) => ($b->type ?? '') === 'text' && is_string($b->text ?? null) ? $b->text : '', $msg->content));
                    }
                }
                break;
            case 'volcengine-ark':
                $kimi = stripos($model, 'kimi') !== false;
                if ($kimi or stripos($model, 'glm-5') !== false) {
                    $top = ThinkingCaps::of($id, $model)['max'];
                    $top = $kimi ? min($top, 32768) : $top;
                    foreach (['max_tokens', 'max_completion_tokens', 'max_output_tokens'] as $field) {
                        if (isset($body->{$field}) and (is_int($body->{$field}) or is_float($body->{$field})) and $body->{$field} > $top) {
                            $body->{$field} = $top;
                        }
                    }
                }
                break;
            case 'groq':
            case 'mistral':
            case 'cerebras':
                foreach ($messages as $msg) {
                    if (($msg->role ?? '') === 'assistant') {
                        foreach (self::REASONING_FIELDS as $field) {
                            unset($msg->{$field});
                        }
                    }
                }
                break;
            case 'nvidia':
                self::nvidia($body, $messages, $model);
                break;
            case 'opencode-go':
                if (stripos($model, 'deepseek') === 0) {
                    unset($body->response_format);
                }
                if (preg_match('/^muse-ember-1\.1-free$/i', $model)) {
                    unset($body->stop);
                }
                break;
        }
    }

    /**
     * OpenCode chuyển request qua nhiều tài khoản nên không đọc được phần suy nghĩ mã hóa của lượt trước
     */
    private static function responses(object $body, string $id): void
    {
        if (!in_array($id, ['opencode-go', 'opencode-zen'], true)) {
            return;
        }
        $body->store = false;
        if (is_array($body->input ?? null)) {
            $body->input = array_values(array_filter($body->input, fn ($item) => ($item->type ?? '') !== 'reasoning'));
        }
    }

    private static function nvidia(object $body, array $messages, string $model): void
    {
        foreach (['client_metadata', 'prompt_cache_key', 'service_tier', 'anthropic_beta', 'thinking_budget', 'user_id', 'custom_field'] as $field) {
            unset($body->{$field});
        }
        foreach ($messages as $msg) {
            if (($msg->role ?? '') !== 'assistant' or !property_exists($msg, 'reasoning')) {
                continue;
            }
            $current = $msg->reasoning_content ?? null;
            if ($current === null or (is_string($current) and trim($current) === '')) {
                $msg->reasoning_content = $msg->reasoning;
            }
            unset($msg->reasoning);
        }
        if (is_array($body->tools ?? null)) {
            self::numericSchema($body->tools);
        }
        if (stripos($model, 'minimax') !== false) {
            unset($body->thinking);
        }
    }

    /**
     * NVIDIA trả câu rỗng khi ràng buộc số trong schema của công cụ là chuỗi: đổi lại thành số
     *
     * @param array|object $node
     */
    private static function numericSchema($node): void
    {
        foreach ($node as $key => $value) {
            if (is_object($node) and is_string($value) and trim($value) !== '' and is_numeric(trim($value)) and preg_match('/^(min|max)(imum|Length|Items|Properties)$|^multipleOf$/', (string) $key)) {
                $node->{$key} = trim($value) + 0;
            } elseif (is_array($value) or is_object($value)) {
                self::numericSchema($value);
            }
        }
    }

    private static function anthropic(object $body, string $id, array $entry, string $model): void
    {
        $quirks = $entry['quirks'] ?? [];
        $caps = ThinkingCaps::of($id, $model);
        if (!empty($quirks['dropOutputConfig']) and !$caps['effort']) {
            unset($body->output_config);
        }
        unset($body->context_management, $body->stream_options);
        if ($caps['off_type'] !== null and ($body->thinking->type ?? '') === 'disabled') {
            $body->thinking = (object) ['type' => $caps['off_type']];
            if (in_array($body->output_config->effort ?? '', ['xhigh', 'max'], true)) {
                $body->output_config->effort = 'high';
            }
        }
        if ($caps['forced'] === false and in_array($body->tool_choice->type ?? '', ['any', 'tool'], true)) {
            $choice = (object) ['type' => 'auto'];
            if (isset($body->tool_choice->disable_parallel_tool_use)) {
                $choice->disable_parallel_tool_use = $body->tool_choice->disable_parallel_tool_use;
            }
            $body->tool_choice = $choice;
        }
        if (!empty($body->max_tokens)) {
            $body->max_tokens = min($body->max_tokens, $caps['max']);
            $budget = ($body->thinking->type ?? '') === 'enabled' ? (int) ($body->thinking->budget_tokens ?? 0) : 0;
            if ($budget > 0 and $budget >= $body->max_tokens) {
                $body->max_tokens = min($budget + 1024, $caps['max']);
                if ($budget >= $body->max_tokens) {
                    $body->thinking->budget_tokens = max(1024, $body->max_tokens - 1024);
                }
            }
        }
        if (stripos($model, 'claude') !== false) {
            unset($body->temperature);
        }
        if (is_array($body->tools ?? null)) {
            self::anthropicTools($body, $quirks);
        }
        self::hoistImages($body);
    }

    /**
     * Bỏ công cụ dựng sẵn của Anthropic mà nhà cung cấp khác không có
     */
    private static function anthropicTools(object $body, array $quirks): void
    {
        $allowed = $quirks['claudeSupportedToolTypes'] ?? null;
        $tools = [];
        foreach ($body->tools as $tool) {
            $type = $tool->type ?? '';
            // "custom" là công cụ do client khai báo, chỉ khác cách ghi
            if ($type !== '' and $type !== 'function' and $type !== 'custom' and !in_array($type, $allowed ?? [], true)) {
                continue;
            }
            if (isset($tool->function)) {
                $tool = (object) [
                    'name' => $tool->function->name ?? '',
                    'description' => $tool->function->description ?? '',
                    'input_schema' => $tool->function->parameters ?? (object) ['type' => 'object', 'properties' => new \stdClass()]
                ];
            } elseif (!in_array($type, $allowed ?? [], true)) {
                unset($tool->type);
            }
            if (!empty($quirks['requireClaudeToolType']) and empty($tool->type)) {
                $tool->type = 'custom';
            }
            $tools[] = $tool;
        }
        $body->tools = $tools;
        if (empty($tools)) {
            unset($body->tools, $body->tool_choice);
        }
    }

    /**
     * Nhà cung cấp khác bỏ qua ảnh nằm trong kết quả công cụ: chuyển ảnh ra ngoài, cùng lượt của người dùng
     */
    private static function hoistImages(object $body): void
    {
        foreach (is_array($body->messages ?? null) ? $body->messages : [] as $msg) {
            if (($msg->role ?? '') !== 'user' or !is_array($msg->content ?? null)) {
                continue;
            }
            $moved = [];
            foreach ($msg->content as $block) {
                if (($block->type ?? '') !== 'tool_result' or !is_array($block->content ?? null)) {
                    continue;
                }
                $images = array_values(array_filter($block->content, fn ($c) => ($c->type ?? '') === 'image'));
                if (empty($images)) {
                    continue;
                }
                $rest = array_values(array_filter($block->content, fn ($c) => ($c->type ?? '') !== 'image'));
                array_push($moved, (object) ['type' => 'text', 'text' => '[Image from tool result ' . ($block->tool_use_id ?? '') . ']'], ...$images);
                $block->content = $rest ?: [(object) ['type' => 'text', 'text' => '(image attached below)']];
            }
            $msg->content = array_merge($msg->content, $moved);
        }
    }

    /**
     * Một số model bắt buộc gửi lại phần suy nghĩ của lượt trước, client thường không giữ nên điền một dấu cách
     */
    private static function echoReasoning(object $body, array $entry, string $model): void
    {
        $scope = $entry['inject'] ?? (preg_match('/^kimi-/i', $model) ? 'toolCalls' : (stripos($model, 'deepseek') !== false ? 'all' : ''));
        if ($scope === '' or !is_array($body->messages ?? null)) {
            return;
        }
        foreach ($body->messages as $msg) {
            if (($msg->role ?? '') !== 'assistant' or (is_string($msg->reasoning_content ?? null) and $msg->reasoning_content !== '')) {
                continue;
            }
            if ($scope === 'all' or !empty($msg->tool_calls)) {
                $msg->reasoning_content = ' ';
            }
        }
    }
}
