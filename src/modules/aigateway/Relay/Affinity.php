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
 * Lượt sau của một cuộc trò chuyện đi tới kênh đã trả lời các lượt trước, để bộ nhớ đệm lời nhắc của nhà cung cấp còn tác dụng
 */
final class Affinity
{
    /** Băm của đường dẫn, nhóm và cuộc trò chuyện, rỗng khi không có gì ràng buộc */
    public string $hash = '';
    /** Kênh đã trả lời trước đây, 0 khi chưa có */
    private int $channel = 0;
    /** Không kênh nào khác được trả lời thay */
    private bool $strict = false;

    public function __construct(private Core $core, string $path, string $model, string $group, \stdClass $body)
    {
        $mode = $core->options->get('channel_affinity_setting.session_mode');
        if (!$core->options->on('channel_affinity_setting.enabled') or $mode === 'off') {
            return;
        }
        $who = self::conversation($path, $model, $body);
        if ($who === '') {
            return;
        }
        $this->hash = hash('sha256', $path . "\n" . $group . "\n" . $who);
        $this->channel = (int) $core->sql->val('SELECT channel_id FROM ' . $core->table . '_affinity WHERE hash=? AND expires_at > ?', [$this->hash, time()]);
        $this->strict = $mode === 'strict';
    }

    /**
     * Cuộc trò chuyện mà bên gọi nêu tên, theo quy tắc của model và đường dẫn
     */
    public static function conversation(string $path, string $model, \stdClass $body): string
    {
        $who = '';
        if ($path === '/v1/responses' and str_starts_with($model, 'gpt-')) {
            $who = $body->prompt_cache_key ?? '';
        } elseif ($path === '/v1/messages' and str_starts_with($model, 'claude-')) {
            $who = is_object($body->metadata ?? null) ? ($body->metadata->user_id ?? '') : '';
        }

        return is_string($who) ? trim($who) : '';
    }

    /**
     * Đưa kênh đã gắn lên đầu
     *
     * @param Channel[] $options
     * @return bool false khi không giữ được ràng buộc chặt
     */
    public function apply(array &$options): bool
    {
        if ($this->channel === 0) {
            return true;
        }
        foreach ($options as $c) {
            if ($c->id === $this->channel) {
                // Channels::choose chỉ xét các kênh cùng mức ưu tiên với kênh đầu
                $own = clone $c;
                $own->priority = PHP_INT_MAX;
                $options = [$own, ...($this->strict ? [] : array_values(array_filter($options, fn (Channel $o) => $o->id !== $c->id)))];

                return true;
            }
        }
        if (!$this->core->options->on('channel_affinity_setting.keep_on_channel_disabled')) {
            $this->core->sql->exec('DELETE FROM ' . $this->core->table . '_affinity WHERE hash=?', [$this->hash]);
        }

        return !$this->strict;
    }

    /**
     * Ghi nhớ kênh đã trả lời
     *
     * @param int $first Kênh được hỏi đầu tiên
     */
    public static function bind(Core $core, string $hash, int $first, int $answered): void
    {
        if ($hash === '') {
            return;
        }
        $o = $core->options;
        $table = $core->table . '_affinity';
        $life = $o->int('channel_affinity_setting.default_ttl_seconds');
        $core->sql->exec('DELETE FROM ' . $table . ' WHERE expires_at <= ?', [time()]);
        $core->sql->exec('INSERT INTO ' . $table . ' (hash, channel_id, expires_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE channel_id=VALUES(channel_id), expires_at=VALUES(expires_at)', [$hash, $o->on('channel_affinity_setting.switch_on_success') ? $answered : $first, time() + ($life > 0 ? $life : 3600)]);
        $most = $o->int('channel_affinity_setting.max_entries');
        $extra = (int) $core->sql->val('SELECT COUNT(*) FROM ' . $table) - ($most > 0 ? $most : 100000);
        if ($extra > 0) {
            $core->sql->exec('DELETE FROM ' . $table . ' ORDER BY expires_at LIMIT ' . $extra);
        }
    }
}
