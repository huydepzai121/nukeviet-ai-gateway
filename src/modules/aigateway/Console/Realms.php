<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

use NukeViet\Module\aigateway\Relay\Call;

/**
 * Nhà cung cấp đăng nhập mà quản trị tối cao tự thêm: OAuth 2.0 hoặc OpenID Connect bất kỳ
 */
final class Realms
{
    /** Tên đã dành cho dịch vụ có sẵn và đường dẫn riêng dưới /api/oauth/ */
    private const TAKEN = [...Oauth::BUILT_IN, 'wechat', 'email', 'state'];
    private const TEXTS = [
        'name', 'client_id', 'client_secret', 'authorization_endpoint', 'token_endpoint', 'user_info_endpoint',
        'scopes', 'user_id_field', 'username_field', 'display_name_field', 'email_field'
    ];
    private const USUAL = [
        'name' => '', 'slug' => '', 'icon' => '', 'enabled' => 0, 'client_id' => '', 'client_secret' => '', 'authorization_endpoint' => '', 'token_endpoint' => '', 'user_info_endpoint' => '',
        'scopes' => 'openid profile email', 'user_id_field' => 'sub', 'username_field' => 'preferred_username', 'display_name_field' => 'name', 'email_field' => 'email',
        'well_known' => '', 'auth_style' => 0, 'access_policy' => '', 'access_denied_message' => ''
    ];
    /** Cột ngắn hơn thế này thì không lưu được */
    private const LONGEST = [
        'name' => 190, 'slug' => 64, 'icon' => 255, 'client_id' => 255, 'authorization_endpoint' => 500, 'token_endpoint' => 500, 'user_info_endpoint' => 500, 'scopes' => 255,
        'user_id_field' => 190, 'username_field' => 190, 'display_name_field' => 190, 'email_field' => 190, 'well_known' => 500, 'access_policy' => 20000, 'access_denied_message' => 5000, 'client_secret' => 5000
    ];

    private string $table;

    public function __construct(private App $app)
    {
        $this->table = $app->table . '_realms';
    }

    /**
     * @return array[] Các nhà cung cấp, mật khẩu ứng dụng còn ở dạng mã hóa
     */
    public function all(bool $onlyOn): array
    {
        return array_map(self::typed(...), $this->app->sql->all('SELECT * FROM ' . $this->table . ($onlyOn ? ' WHERE enabled=1' : '') . ' ORDER BY id'));
    }

    public function find(int $id): ?array
    {
        $row = $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE id=?', [$id]);

        return $row === null ? null : self::typed($row);
    }

    public function named(string $slug): ?array
    {
        $row = $this->app->sql->row('SELECT * FROM ' . $this->table . ' WHERE slug=?', [$slug]);

        return $row === null ? null : self::typed($row);
    }

    private static function typed(array $row): array
    {
        foreach (['id', 'auth_style', 'created_at', 'updated_at'] as $name) {
            $row[$name] = (int) $row[$name];
        }
        $row['enabled'] = (bool) $row['enabled'];

        return $row;
    }

    public function secret(array $realm): string
    {
        return $realm['client_secret'] === '' ? '' : (string) $this->app->core->crypt->decrypt($realm['client_secret']);
    }

    /**
     * Như quản trị tối cao thấy, không bao giờ có mật khẩu ứng dụng
     */
    private static function json(array $r): array
    {
        unset($r['client_secret'], $r['created_at'], $r['updated_at']);

        return $r;
    }

    /**
     * Phần mà trang đăng nhập cần
     */
    public function status(): array
    {
        $names = array_flip(['id', 'name', 'slug', 'icon', 'client_id', 'authorization_endpoint', 'scopes']);

        return array_map(fn ($r) => array_intersect_key($r, $names), $this->all(true));
    }

    /**
     * Mọi thứ dưới /api/custom-oauth-provider
     */
    public function serve(string $route): Reply
    {
        if ($route === 'GET /api/custom-oauth-provider') {
            return Reply::data(array_map(self::json(...), $this->all(false)));
        }
        if ($route === 'POST /api/custom-oauth-provider') {
            return $this->save(null);
        }
        if ($route === 'POST /api/custom-oauth-provider/discovery') {
            return $this->discover();
        }
        if (!preg_match('#^(\w+) /api/custom-oauth-provider/(\d{1,9})(/delete)?$#', $route, $m)) {
            return Reply::refuse('Invalid ID');
        }
        $realm = $this->find((int) $m[2]);
        if ($realm === null) {
            return Reply::refuse('OAuth provider not found');
        }

        return match ($m[1] . ($m[3] ?? '')) {
            'GET' => Reply::data(self::json($realm)),
            'PUT' => $this->save($realm),
            'DELETE', 'POST/delete' => $this->delete($realm),
            default => Reply::refuse('Not found', 404)
        };
    }

    private static function done(string $what, $data): Reply
    {
        return Reply::json(200, ['data' => $data, 'message' => $what, 'message_key' => $what, 'success' => true]);
    }

    private function delete(array $realm): Reply
    {
        if ((new Bindings($this->app))->uses($realm['id'])) {
            return Reply::refuse('This OAuth provider still has linked users and cannot be deleted. Unbind all users first.');
        }
        $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE id=?', [$realm['id']]);

        return self::done('Provider deleted successfully', null);
    }

    /**
     * @param array|null $old Nhà cung cấp đang sửa, ô nào không gửi thì giữ nguyên. null là thêm mới
     */
    private function save(?array $old): Reply
    {
        $req = $this->app->req;
        $given = $req->body();
        if ($old === null) {
            foreach (['name', 'slug', 'client_id', 'client_secret', 'authorization_endpoint', 'token_endpoint', 'user_info_endpoint'] as $name) {
                if ($req->str($name) === '') {
                    return Reply::refuse('Invalid request parameters: ' . $name . ' is required');
                }
            }
        }
        $r = $old ?? self::USUAL;
        $id = (int) ($old['id'] ?? 0);
        $slug = strtolower($req->str('slug') ?: $r['slug']);
        if ($slug === 'telegram') {
            return Reply::refuse('the telegram slug is reserved for built-in Telegram OAuth; rename this custom provider');
        }
        if (in_array($slug, self::TAKEN, true)) {
            return Reply::refuse('This slug conflicts with a built-in OAuth provider');
        }
        if (!preg_match('/^[a-z0-9-]+$/', $slug)) {
            return Reply::refuse('provider slug must contain only lowercase letters, numbers, and hyphens');
        }
        $same = $this->named($slug);
        if ($same !== null and $same['id'] !== $id) {
            return Reply::refuse('This slug is already in use');
        }
        $r['slug'] = $slug;
        foreach (self::TEXTS as $name) {
            $value = $req->str($name);
            if ($value !== '') {
                $r[$name] = $name === 'client_secret' ? $this->app->core->crypt->encrypt($value) : $value;
            }
        }
        foreach (['icon', 'well_known', 'access_policy', 'access_denied_message'] as $name) {
            $r[$name] = isset($given[$name]) ? $req->str($name) : $r[$name];
        }
        $r['enabled'] = (int) (isset($given['enabled']) ? $req->bool('enabled') : $r['enabled']);
        $r['auth_style'] = isset($given['auth_style']) ? max(0, min(2, $req->int('auth_style'))) : $r['auth_style'];
        foreach (self::LONGEST as $name => $most) {
            if (mb_strlen($r[$name]) > $most) {
                return Reply::refuse('Invalid request parameters: ' . $name . ' is too long');
            }
        }
        // Trình duyệt được đưa thẳng tới địa chỉ đầu tiên nên chỉ nhận địa chỉ web
        foreach (['authorization_endpoint', 'token_endpoint', 'user_info_endpoint'] as $name) {
            if (!self::isWeb($r[$name])) {
                return Reply::refuse('Invalid request parameters: only http and https addresses are supported');
            }
        }
        if (trim($r['access_policy']) !== '') {
            $rules = json_decode($r['access_policy']);
            if (!$rules instanceof \stdClass) {
                return Reply::refuse('access_policy must be valid JSON');
            }
            $why = Policy::problem($rules);
            if ($why !== '') {
                return Reply::refuse('access_policy is invalid: ' . $why);
            }
        }
        $row = array_intersect_key($r, self::USUAL) + ['updated_at' => time()];
        try {
            if ($old === null) {
                $id = $this->app->sql->insert($this->table, $row + ['created_at' => time()]);
            } else {
                $this->app->sql->exec('UPDATE ' . $this->table . ' SET `' . implode('`=?, `', array_keys($row)) . '`=? WHERE id=?', [...array_values($row), $id]);
            }
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                return Reply::refuse('This slug is already in use');
            }
            throw $e;
        }

        return self::done($old === null ? 'Provider created successfully' : 'Provider updated successfully', self::json($this->find($id)));
    }

    public static function isWeb(string $url): bool
    {
        return preg_match('#^https?://[^\s"\'<>]+$#i', trim($url)) === 1;
    }

    /**
     * Hỏi nhà cung cấp các địa chỉ mà họ công bố
     */
    private function discover(): Reply
    {
        $url = trim($this->app->req->str('well_known_url'));
        if ($url === '') {
            $issuer = rtrim(trim($this->app->req->str('issuer_url')), '/');
            if ($issuer === '') {
                return Reply::refuse('Enter the Discovery URL or Issuer URL first');
            }
            $url = $issuer . '/.well-known/openid-configuration';
        }
        if (!self::isWeb($url)) {
            return Reply::refuse('Invalid Discovery URL. Only http and https are supported');
        }
        [$status, $body] = Call::get($url)->with('Accept', 'application/json')->send(20, 1048576);
        if ($status === 0 or $status === 502 or $status === 504) {
            return Reply::refuse('Unable to connect to OIDC server, please try again later');
        }
        if ($status !== 200) {
            return Reply::refuse('Failed to fetch the Discovery configuration: ' . $status);
        }
        $found = json_decode($body);
        if (!$found instanceof \stdClass) {
            return Reply::refuse('Failed to parse the Discovery configuration: invalid JSON');
        }

        return Reply::data(['well_known_url' => $url, 'discovery' => $found]);
    }

    /**
     * Người đứng sau câu trả lời của nhà cung cấp, hoặc lời từ chối
     *
     * @return array|string id, login, name, email
     */
    public static function person(array $r, string $reply): array|string
    {
        $v = json_decode($reply);
        if ($v === null) {
            return 'Failed to get user information';
        }
        $who = [
            'id' => Policy::text($v, $r['user_id_field']),
            'login' => Policy::text($v, $r['username_field']),
            'name' => Policy::text($v, $r['display_name_field']),
            'email' => Policy::text($v, $r['email_field'])
        ];
        if ($who['id'] === '' or mb_strlen($who['id']) > 256) {
            return $r['name'] . ' returned empty user info, please check settings';
        }
        if (trim($r['access_policy']) !== '') {
            $rules = json_decode($r['access_policy']);
            if (Policy::problem($rules) !== '') {
                return 'Failed to get user information';
            }
            $miss = Policy::miss($v, $rules);
            if ($miss !== null) {
                return Policy::denial($r['access_denied_message'], $r['name'], $v, $miss);
            }
        }

        return $who;
    }
}
