<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Relay;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}


/**
 * Tên model và điều nó nói về mức suy nghĩ, theo cài đặt của site
 */
final class Names
{
    public function __construct(private \NukeViet\Module\aigateway\Console\Options $options)
    {
    }

    /**
     * @return array{0: string, 1: Intent}|null Model và mức suy nghĩ, null khi tên không nói gì hoặc cài đặt giữ nguyên tên
     */
    public function split(string $name): ?array
    {
        if (in_array($name, $this->options->json('global.thinking_model_blacklist'), true)) {
            return null;
        }

        return Intent::splitName($name, $this->options->on('claude.thinking_adapter_enabled'), $this->options->on('gemini.thinking_adapter_enabled'));
    }

    /**
     * Tên bỏ phần nói về suy nghĩ
     */
    public function base(string $name): string
    {
        return $this->split($name)[0] ?? $name;
    }
}
