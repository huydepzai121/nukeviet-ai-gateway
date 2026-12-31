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
 * Những gì model của OpenAI chấp nhận trong một yêu cầu chat, và đối tượng reasoning của OpenRouter
 */
final class ChatWords
{
    /**
     * Đối tượng reasoning của OpenRouter, null khi yêu cầu không nói gì
     */
    public static function router(Intent $asked): ?\stdClass
    {
        $i = $asked->settled();
        if ($i->isEmpty()) {
            return null;
        }
        $out = [];
        if ($i->isStrong()) {
            $out['enabled'] = !$i->isOff();
        }
        if (!$i->isOff()) {
            if ($i->budget !== null) {
                $out['max_tokens'] = $i->budget;
            } elseif ($i->effort !== '') {
                $out['effort'] = $i->effort;
            }
        }
        if ($i->show !== null) {
            $out['exclude'] = !$i->show;
        }

        return (object) $out;
    }

    /**
     * $name là một trong các model, hoặc bản có ngày của chúng như gpt-5.1-2025-11-13
     */
    private static function version(string $name, array $list): bool
    {
        foreach ($list as $base) {
            if ($name === $base or preg_match('/^' . preg_quote($base, '/') . '-\d{4}-\d\d-\d\d$/D', $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{newLimit: bool, developer: bool, temperature: bool, topP: bool} newLimit: giới hạn độ dài tên là max_completion_tokens; developer: tin nhắn system tên là developer
     */
    public static function can(string $model, string $effort): array
    {
        if (Intent::startsAny($model, ['o1', 'o3', 'o4'])) {
            return ['newLimit' => true, 'developer' => !Intent::startsAny($model, ['o1-mini', 'o1-preview']), 'temperature' => false, 'topP' => true];
        }
        $five = $model === 'gpt-5' || Intent::startsAny($model, ['gpt-5-', 'gpt-5.']);
        $light = self::version($model, ['gpt-6-sol', 'gpt-6-luna']);
        $terra = self::version($model, ['gpt-6.1-terra']);
        if (!$five and !$light and !$terra and !self::version($model, ['gpt-6-astra', 'gpt-6.1-sol', 'gpt-6.2-astra', 'gpt-6.2-sol', 'gpt-6.3-astra'])) {
            return ['newLimit' => false, 'developer' => false, 'temperature' => true, 'topP' => true];
        }
        $samples = match ($effort) {
            '' => $light || self::version($model, ['gpt-5.1', 'gpt-5.2', 'gpt-5.4']),
            'none' => $light || $terra || self::version($model, ['gpt-5.1', 'gpt-5.2', 'gpt-5.4']),
            default => false
        };

        return ['newLimit' => true, 'developer' => true, 'temperature' => $samples, 'topP' => $samples];
    }
}
