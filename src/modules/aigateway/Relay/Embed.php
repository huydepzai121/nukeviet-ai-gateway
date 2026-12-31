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
 * Embeddings từ kênh Gemini cho người gọi hỏi theo định dạng của OpenAI
 */
final class Embed
{
    public const ONLY_TEXT = 'gemini embedding models accept only plain text input; images, videos and other content parts are not supported';

    /**
     * Thân yêu cầu cho batchEmbedContents
     *
     * @param string $problem Lý do yêu cầu không dùng được
     */
    public static function request(string $body, string $model, string &$problem): string
    {
        $c = Field::object($body);
        $input = Field::get($c, 'input');
        if ($input === null) {
            $problem = 'input is required';

            return '';
        }
        $texts = is_array($input) ? $input : [$input];
        if ($texts !== array_filter($texts, 'is_string')) {
            $problem = self::ONLY_TEXT;

            return '';
        }
        if (!$texts) {
            $problem = 'input is empty';

            return '';
        }
        $size = Field::int($c, 'dimensions');
        $sized = $size > 0 && in_array($model, ['text-embedding-004', 'gemini-embedding-exp-03-07', 'gemini-embedding-001'], true);

        return Field::encode(['requests' => array_map(fn ($t) => ['model' => 'models/' . $model, 'content' => ['parts' => [['text' => $t]]]] + ($sized ? ['outputDimensionality' => $size] : []), $texts)]);
    }

    /**
     * Câu trả lời của Gemini theo cách nói của OpenAI. Gemini không báo số token thì dùng $guess
     */
    public static function reply(string $json, string $model, int $guess, Usage $usage): string
    {
        $c = Field::object($json);
        $list = [];
        foreach (Field::items($c, 'embeddings') as $i => $one) {
            $list[] = ['object' => 'embedding', 'index' => $i, 'embedding' => Field::items($one, 'values')];
        }
        $usage->prompt = Field::count(Field::get($c, 'usageMetadata'), 'promptTokenCount', $guess);

        return Field::encode(['object' => 'list', 'data' => $list, 'model' => $model, 'usage' => ['prompt_tokens' => $usage->prompt, 'completion_tokens' => 0, 'total_tokens' => $usage->prompt]]);
    }
}
