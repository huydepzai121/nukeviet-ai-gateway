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
 * Tìm kênh cho một model, và tắt kênh khi tài khoản ở nhà cung cấp hỏng
 */
final class Channels
{
    /** @var Channel[]|null Các kênh đang bật, ưu tiên cao trước */
    private ?array $live = null;

    public function __construct(private Core $core)
    {
    }

    public function find(int $id): ?Channel
    {
        $row = $this->core->sql->row('SELECT * FROM ' . $this->core->table . '_channels WHERE id=?', [$id]);

        return $row === null ? null : Channel::fromRow($row, $this->core->crypt);
    }

    /**
     * @return Channel[]
     */
    public function select(string $rest = 'ORDER BY id', array $args = []): array
    {
        return array_map(fn ($row) => Channel::fromRow($row, $this->core->crypt), $this->core->sql->all('SELECT * FROM ' . $this->core->table . '_channels ' . $rest, $args));
    }

    /**
     * @return Channel[]
     */
    public function live(): array
    {
        return $this->live ??= $this->select('WHERE status=1 ORDER BY priority DESC, id');
    }

    public function forget(): void
    {
        $this->live = null;
    }

    /**
     * Các kênh đang bật có model này trong nhóm, hoặc có phần còn lại của tên kiểu gpt-5-high sau khi bỏ đuôi
     *
     * @return Channel[]
     */
    public function serving(string $model, string $group): array
    {
        $pick = fn (string $name) => array_values(array_filter($this->live(), fn (Channel $c) => $c->serves($name) && $c->inGroup($group)));
        $found = $pick($model);
        $base = $this->core->names->base($model);

        return !$found && $base !== $model ? $pick($base) : $found;
    }

    /**
     * Tên các model của kênh. Mục có dấu * ở cuối được thay bằng các tên có giá riêng bắt đầu như vậy
     *
     * @return string[]
     */
    public function namesOf(Channel $c): array
    {
        $out = [];
        foreach (Channel::csv($c->models) as $m) {
            if (!str_ends_with($m, '*')) {
                $out[$m] = true;
                continue;
            }
            foreach ($this->core->prices->own() as $name => $_) {
                if (str_starts_with((string) $name, substr($m, 0, -1))) {
                    $out[$name] = true;
                }
            }
        }

        return array_map('strval', array_keys($out));
    }

    /**
     * Mọi model mà các kênh đang bật cho nhóm này, theo thứ tự chữ cái
     *
     * @return string[]
     */
    public function modelsFor(string $group): array
    {
        $out = [];
        foreach ($this->live() as $c) {
            $c->inGroup($group) && $out += array_fill_keys($this->namesOf($c), true);
        }
        $names = array_map('strval', array_keys($out));
        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * Chọn trong các kênh cùng mức ưu tiên cao nhất, theo tỷ lệ trọng số + 1
     *
     * @param Channel[] $list
     */
    public static function choose(array $list): int
    {
        $sum = 0;
        foreach ($list as $c) {
            $sum += $c->priority === $list[0]->priority ? max($c->weight, 0) + 1 : 0;
        }
        $left = random_int(0, $sum - 1);
        foreach ($list as $i => $c) {
            $left -= max($c->weight, 0) + 1;
            if ($left < 0) {
                return $i;
            }
        }

        return 0;
    }

    /**
     * Tắt kênh khi câu trả lời cho thấy tài khoản của nó không còn dùng được
     */
    public function ban(int $id, int $status, string $reply): void
    {
        $o = $this->core->options;
        if ($status === 200 or $id === 0 or !$o->on('AutomaticDisableChannelEnabled')) {
            return;
        }
        $bad = Core::codeIn($o->get('AutomaticDisableStatusCodes'), $status);
        $low = strtolower($reply);
        foreach (explode("\n", $o->get('AutomaticDisableKeywords')) as $word) {
            $word = strtolower(trim($word));
            $bad = $bad || ($word !== '' && str_contains($low, $word));
        }
        if ($bad and $this->core->sql->exec('UPDATE ' . $this->core->table . '_channels SET status=3 WHERE id=? AND auto_ban=1 AND status=1', [$id])) {
            $this->live = null;
            $why = Voice::failure($reply) ?: 'The upstream answered with an error';
            $this->core->tell('channel_off', ['id' => $id, 'why' => 'status_code=' . $status . ', ' . $why]);
        }
    }
}
