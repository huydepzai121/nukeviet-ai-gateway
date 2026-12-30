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

use CBOR\Decoder;
use CBOR\MapObject;
use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\ECDSA\ES256K;
use Cose\Algorithm\Signature\EdDSA\Ed25519;
use Cose\Algorithm\Signature\RSA\RS256;
use Cose\Key\Key;
use NukeViet\Module\users\Shared\Emails;
use Webauthn\AuthenticatorData;
use Webauthn\AuthenticatorDataLoader;
use Webauthn\StringStream;
use Webauthn\Util\CoseSignatureFixer;

/**
 * Passkey (WebAuthn): đăng ký, đăng nhập và dùng để xác nhận thao tác. Khóa nằm trong bảng passkey của module users nên
 * tạo ở đâu cũng dùng được ở cả hai nơi. Bảng _passkeys của cổng chỉ giữ tên miền và vài điều mà module users không ghi.
 *
 * Chỉ tin những gì trình duyệt đã ký: thử thách, trang đang mở, và người dùng đã được thiết bị kiểm tra.
 */
final class Passkeys
{
    public const OFF = 'Passkey authentication is disabled.';
    private const SECONDS = 120;
    private const NOT_HERE = 'This Passkey domain is not available on this website. Use its original website or another verification method.';
    private const NONE = 'No Passkey is registered.';
    private const BAD = 'Invalid Passkey verification request';

    private string $table;
    private string $notes;

    public function __construct(private App $app)
    {
        $this->table = $app->users . '_passkey';
        $this->notes = $app->table . '_passkeys';
    }

    public function on(): bool
    {
        global $global_config;

        return $this->app->options->on('passkey.enabled') && !empty($global_config['allowuserlogin']) && !Auth::mustUseSite();
    }

    /**
     * Các passkey đăng nhập được của một người, dùng gần nhất trước
     *
     * @return array[] id, userid, keyid, publickey, userhandle, counter, last_used_at, nickname, rp_id, transports, can_copy
     */
    private function of(int $userid): array
    {
        return $this->app->sql->all('SELECT k.id, k.userid, k.keyid, k.publickey, k.userhandle, k.counter, k.created_at, k.last_used_at, k.nickname, n.rp_id, n.transports, n.can_copy
            FROM ' . $this->table . ' k LEFT JOIN ' . $this->notes . ' n ON n.passkey_id=k.id AND n.userid=k.userid WHERE k.userid=? AND k.enable_login=1 ORDER BY k.last_used_at DESC, k.id DESC', [$userid]);
    }

    public function has(int $userid): bool
    {
        return $this->app->sql->val('SELECT 1 FROM ' . $this->table . ' WHERE userid=? AND enable_login=1 LIMIT 1', [$userid]) !== null;
    }

    /**
     * Người này có passkey và đang dùng được để đăng nhập
     */
    public function helps(int $userid): bool
    {
        return $this->on() && $this->has($userid);
    }

    private function needOn(): void
    {
        if (!$this->on()) {
            Stop::refuse(self::OFF);
        }
    }

    private static function failed(): Reply
    {
        return Reply::problem('SECURITY_VERIFICATION_FAILED', 'Verification failed. Please try again.');
    }

    private static function over(): Reply
    {
        return Reply::problem('AUTH_FLOW_INVALID', 'Verification flow expired');
    }

    private static function handle(int $userid): string
    {
        // Cùng cách đặt với module users
        return md5('U:' . $userid);
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * Trống khi không phải base64url
     */
    private static function bytes($text): string
    {
        return is_string($text) && preg_match('/^[A-Za-z0-9_-]+=*$/', $text) ? (string) base64_decode(strtr(rtrim($text, '='), '-_', '+/'), true) : '';
    }

    /**
     * Yêu cầu này được làm gì với passkey: từ trang nào, với tên miền nào
     *
     * @return array{0: string[], 1: string[]} Các trang được phép và các tên miền hợp với trang đang mở
     */
    private function place(): array
    {
        $o = $this->app->options;
        $d = Domains::of($o);
        $origins = [];
        foreach ($d->websites() as $site) {
            $clean = Domains::originOf($site);
            // Trình duyệt chỉ cho dùng passkey qua https, trừ máy của chính mình
            if (str_starts_with($clean, 'http://') and !$o->on('passkey.allow_insecure_origin') and !in_array(Domains::host($clean), ['localhost', '127.0.0.1'], true)) {
                Stop::problem('AUTH_INTERNAL_ERROR', 'Please try again later.');
            }
            $clean !== '' && $origins[] = $clean;
        }
        $came = Domains::originOf($this->app->req->header('Origin'));
        $here = array_filter($origins, fn ($o) => $came === '' || $came === $o);
        $domains = array_values(array_filter($d->all(), fn ($id) => array_filter($here, fn ($o) => Domains::covers($id, $o)) !== []));
        if (!$domains) {
            Stop::problem('PASSKEY_RP_ID_UNAVAILABLE', self::NOT_HERE);
        }

        return [$origins, $domains];
    }

    /**
     * Phần của /api/status
     */
    public function status(): array
    {
        $o = $this->app->options;
        $d = Domains::of($o);

        return [
            'passkey_login' => $this->on(),
            'passkey_display_name' => $this->siteName(),
            'passkey_rp_id' => $d->chosen(),
            'passkey_rp_ids' => $d->all(),
            'passkey_origins' => implode(',', $d->websites()),
            'passkey_allow_insecure' => $o->on('passkey.allow_insecure_origin'),
            'passkey_user_verification' => $o->get('passkey.user_verification'),
            'passkey_attachment' => $o->get('passkey.attachment_preference')
        ];
    }

    private function siteName(): string
    {
        return trim($this->app->options->get('passkey.rp_display_name')) ?: $this->app->options->get('SystemName');
    }

    public function show(Member $me): Reply
    {
        $all = $this->of($me->id);
        if (!$all) {
            return Reply::data(['enabled' => false]);
        }
        // Module users ghi giờ tạo vào giờ dùng, nên hai giờ bằng nhau nghĩa là chưa dùng lần nào
        $used = max(array_map(fn ($k) => (int) $k['last_used_at'] === (int) $k['created_at'] ? 0 : (int) $k['last_used_at'], $all));

        return Reply::data(['enabled' => true, 'last_used_at' => $used ? gmdate('Y-m-d\TH:i:s\Z', $used) : null]);
    }

    /**
     * Nhớ một thử thách trong 2 phút
     */
    private function remember(array $data, int $userid, string $sid): string
    {
        return $this->app->flows->open('passkey', $userid, $data, self::SECONDS, $sid);
    }

    /**
     * Lấy thử thách ra dùng, mỗi thử thách chỉ nhận một câu trả lời
     */
    private function take(string $purpose, string $token, int $userid, string $sid): array
    {
        $flow = $this->app->flows->find('passkey', $token);
        if ($flow === null or $flow['data']['purpose'] !== $purpose or $flow['userid'] !== $userid or $flow['sid'] !== $sid or !$this->app->flows->close('passkey', $token)) {
            throw new Stop(self::over());
        }

        return $flow['data'];
    }

    public function register(Member $me): Reply
    {
        $this->needOn();
        (new Proofs($this->app))->need('passkey.register');
        $domain = $this->place()[1][0];
        // Passkey mới luôn thuộc tên miền chính, không thuộc tên cũ
        if ($domain !== Domains::of($this->app->options)->chosen()) {
            return Reply::problem('PASSKEY_RP_ID_UNAVAILABLE', self::NOT_HERE);
        }
        $challenge = self::b64(random_bytes(32));
        $token = $this->remember(['purpose' => 'register', 'challenge' => $challenge, 'rp_id' => $domain], $me->id, $this->app->sessions->sid());
        $device = $this->app->options->get('passkey.attachment_preference');
        $options = [
            'rp' => ['name' => $this->siteName(), 'id' => $domain],
            'user' => ['name' => $me->username, 'displayName' => $me->displayName, 'id' => self::b64(self::handle($me->id))],
            'challenge' => $challenge,
            'pubKeyCredParams' => array_map(fn ($alg) => ['type' => 'public-key', 'alg' => $alg], [-7, -8, -257]),
            'timeout' => self::SECONDS * 1000,
            'excludeCredentials' => array_map(self::descriptor(...), $this->of($me->id)),
            'authenticatorSelection' => ($device === '' ? [] : ['authenticatorAttachment' => $device]) + ['requireResidentKey' => true, 'residentKey' => 'required', 'userVerification' => 'required']
        ];

        return Reply::data(['options' => ['publicKey' => $options], 'flow_token' => $token, 'expires_at' => time() + self::SECONDS]);
    }

    private static function descriptor(array $key): array
    {
        $ways = array_values(array_filter(explode(',', (string) $key['transports'])));

        return ['type' => 'public-key', 'id' => self::b64((string) base64_decode($key['keyid']))] + ($ways ? ['transports' => $ways] : []);
    }

    /**
     * Câu trả lời của trình duyệt trong thân yêu cầu
     */
    private function answer(string $why = self::BAD): array
    {
        $c = $this->app->req->body()['credential'] ?? null;
        if (!is_array($c) or !is_array($c['response'] ?? null)) {
            Stop::refuse($why);
        }

        return $c;
    }

    /**
     * Trình duyệt có ký đúng thử thách này, trên một trang được phép không
     */
    private static function fits(array $c, string $kind, array $begun, array $origins): bool
    {
        $said = json_decode(self::bytes($c['response']['clientDataJSON'] ?? ''), true);
        if (!is_array($said) or ($c['type'] ?? '') !== 'public-key' or ($said['type'] ?? '') !== $kind or !empty($said['crossOrigin'])) {
            return false;
        }
        if (!is_string($said['challenge'] ?? null) or !hash_equals($begun['challenge'], $said['challenge'])) {
            return false;
        }
        $from = is_string($said['origin'] ?? null) ? Domains::originOf($said['origin']) : '';

        return in_array($from, $origins, true) && Domains::covers($begun['rp_id'], $from);
    }

    /**
     * Thiết bị trả lời cho đúng tên miền, có người ở đó và đã kiểm tra vân tay, khuôn mặt hoặc mã PIN
     */
    private static function good(AuthenticatorData $seen, string $domain): bool
    {
        return hash_equals(hash('sha256', $domain, true), $seen->rpIdHash) && $seen->isUserPresent() && $seen->isUserVerified() && ($seen->isBackupEligible() || !$seen->isBackedUp());
    }

    public function registerEnd(Member $me): Reply
    {
        $this->needOn();
        $c = $this->answer();
        $begun = $this->take('register', $this->app->req->str('flow_token'), $me->id, $this->app->sessions->sid());
        [$origins, $domains] = $this->place();
        if (!in_array($begun['rp_id'], $domains, true)) {
            return Reply::problem('PASSKEY_RP_ID_UNAVAILABLE', self::NOT_HERE);
        }
        if (!self::fits($c, 'webauthn.create', $begun, $origins)) {
            return self::failed();
        }
        try {
            $stream = new StringStream(self::bytes($c['response']['attestationObject'] ?? ''));
            $object = Decoder::create()->decode($stream);
            $seen = $object instanceof MapObject && $stream->isEOF() ? AuthenticatorDataLoader::create()->load($object->normalize()['authData']) : null;
            $new = $seen?->attestedCredentialData;
            $good = $new !== null && self::good($seen, $begun['rp_id']) && hash_equals($new->credentialId, self::bytes($c['rawId'] ?? ''))
                && in_array(self::key((string) $new->credentialPublicKey)->alg(), [-7, -8, -257], true);
        } catch (\Throwable) {
            $good = false;
        }
        $keyid = $good ? base64_encode($new->credentialId) : '';
        // Cột của module users chứa được 180 ký tự
        if (!$good or strlen($keyid) > 180 or $this->app->sql->val('SELECT 1 FROM ' . $this->table . ' WHERE BINARY keyid=?', [$keyid]) !== null) {
            return self::failed();
        }
        $ways = array_filter(is_array($c['response']['transports'] ?? null) ? $c['response']['transports'] : [], fn ($w) => is_string($w) && preg_match('/^[a-z-]{1,20}$/', $w));
        $now = time();
        $name = 'Passkey ' . (count($this->of($me->id)) + 1);
        $this->app->sql->atomic(function () use ($me, $keyid, $new, $seen, $now, $name, $begun, $ways) {
            $id = $this->app->sql->insert($this->table, [
                'userid' => $me->id, 'keyid' => $keyid, 'publickey' => base64_encode($new->credentialPublicKey), 'userhandle' => self::handle($me->id), 'counter' => $seen->signCount,
                'aaguid' => $new->aaguid->toRfc4122(), 'type' => 'public-key', 'created_at' => $now, 'last_used_at' => $now, 'clid' => $this->app->clid, 'enable_login' => 1, 'nickname' => $name
            ]);
            $this->note(['passkey_id' => $id, 'userid' => $me->id, 'rp_id' => $begun['rp_id'], 'transports' => implode(',', array_slice($ways, 0, 8)), 'can_copy' => (int) $seen->isBackupEligible()]);
            $this->count($me->id);
        });
        $this->endOthers($me->id, $this->app->sessions->sid());
        nv_insert_logs(NV_LANG_DATA, 'users', 'log_add_passkey', $name, $me->id);
        $this->tell($me, Emails::PASSKEY_ADD, $name);

        return Reply::data(null, 'Passkey registered successfully');
    }

    private function note(array $row): void
    {
        $this->app->sql->exec('DELETE FROM ' . $this->notes . ' WHERE passkey_id=?', [$row['passkey_id']]);
        $this->app->sql->insert($this->notes, $row);
    }

    /**
     * Module users đọc cột sec_keys để biết có hỏi khóa ở bước 2 hay không
     */
    private function count(int $userid): void
    {
        $this->app->sql->exec('UPDATE ' . $this->app->users . ' SET sec_keys=?, last_update=? WHERE userid=?', [(int) $this->app->sql->val('SELECT COUNT(*) FROM ' . $this->table . ' WHERE userid=?', [$userid]), time(), $userid]);
    }

    private function endOthers(int $userid, string $sid): void
    {
        $this->app->sessions->endOthers($userid, $sid);
        $this->app->flows->clear('login', $userid);
    }

    /**
     * Email báo có passkey mới hoặc bị xóa, cùng mẫu với module users
     */
    private function tell(Member $member, int $template, string $name): void
    {
        if ($member->email === '') {
            return;
        }
        $row = $member->row;
        $site = NV_MY_DOMAIN . NV_BASE_SITEURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&amp;' . NV_NAME_VARIABLE . '=';
        nv_sendmail_template_async(['users', $template], [[
            'to' => $member->email,
            'data' => [
                'first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'username' => $row['username'], 'email' => $row['email'], 'gender' => $row['gender'], 'lang' => NV_LANG_INTERFACE,
                'ip' => NV_CLIENT_IP, 'user_agent' => nv_autoLinkDisable(NV_USER_AGENT), 'action_time' => NV_CURRENTTIME, 'passkey' => $name,
                'tstep_link' => $site . NV_2STEP_VERIFICATION_MODULE, 'code_link' => $site . NV_2STEP_VERIFICATION_MODULE . '&amp;type=code',
                'pass_link' => $site . 'users&amp;' . NV_OP_VARIABLE . '=editinfo/password', 'passkey_link' => $site . 'users&amp;' . NV_OP_VARIABLE . '=editinfo/passkey'
            ]
        ]]);
    }

    /**
     * Xóa mọi passkey đăng nhập của một người, khóa bảo mật của xác thực 2 bước thì giữ lại
     *
     * @param string $sid Phiên được giữ
     * @return bool false khi không có passkey nào
     */
    public function forget(Member $member, string $sid): bool
    {
        $gone = $this->app->sql->atomic(function () use ($member) {
            $gone = $this->app->sql->exec('DELETE FROM ' . $this->table . ' WHERE userid=? AND enable_login=1', [$member->id]);
            $this->app->sql->exec('DELETE FROM ' . $this->notes . ' WHERE userid=?', [$member->id]);
            $this->count($member->id);

            return $gone;
        });
        if ($gone === 0) {
            return false;
        }
        $this->endOthers($member->id, $sid);
        nv_insert_logs(NV_LANG_DATA, 'users', 'log_del_passkey', $gone . ' passkey', $member->id);
        $this->tell($member, Emails::PASSKEY_DEL, 'Passkey');

        return true;
    }

    public function delete(Member $me): Reply
    {
        (new Proofs($this->app))->need('passkey.delete');

        return $this->forget($me, $this->app->sessions->sid()) ? Reply::data(null, 'Passkey removed successfully') : Reply::problem('PASSKEY_NOT_FOUND', self::NONE);
    }

    public static function none(): Reply
    {
        return Reply::refuse(self::NONE);
    }

    /**
     * Xin chữ ký: của passkey nào của người này, hoặc của bất kỳ passkey nào trên máy khi $userid là 0
     */
    private function ask(string $purpose, int $userid, string $sid, array $more = []): Reply
    {
        $domains = $this->place()[1];
        $mine = $userid > 0 ? $this->of($userid) : [];
        // Passkey tạo ở trang của module users không ghi tên miền nên hợp với tên nào cũng được
        $open = $userid > 0 ? array_values(array_filter($domains, fn ($d) => array_filter($mine, fn ($k) => in_array((string) $k['rp_id'], ['', $d], true)) !== [])) : $domains;
        $wish = $this->app->req->str('rp_id');
        $domain = $wish !== '' && ($userid === 0 || in_array($wish, $open, true)) ? $wish : ($open[0] ?? '');
        if (!in_array($domain, $open, true)) {
            return Reply::problem('PASSKEY_RP_ID_UNAVAILABLE', self::NOT_HERE);
        }
        $challenge = self::b64(random_bytes(32));
        $token = $this->remember(['purpose' => $purpose, 'challenge' => $challenge, 'rp_id' => $domain] + $more, $userid, $sid);
        $allowed = array_values(array_map(self::descriptor(...), array_filter($mine, fn ($k) => in_array((string) $k['rp_id'], ['', $domain], true))));

        return Reply::data([
            'options' => ['publicKey' => ['challenge' => $challenge, 'timeout' => self::SECONDS * 1000, 'rpId' => $domain] + ($allowed ? ['allowCredentials' => $allowed] : []) + ['userVerification' => 'required']],
            'rp_ids' => $open,
            'flow_token' => $token,
            'expires_at' => time() + self::SECONDS
        ]);
    }

    /**
     * Kiểm tra chữ ký với khóa đã lưu và ghi nhận lần dùng
     */
    private function signed(array $keys, array $c, array $begun): ?array
    {
        [$origins, $domains] = $this->place();
        $id = self::bytes($c['rawId'] ?? '');
        $key = current(array_filter($keys, fn ($k) => $id !== '' && hash_equals((string) base64_decode($k['keyid']), $id))) ?: null;
        $rp = (string) ($key['rp_id'] ?? '');
        if ($key === null or !in_array($begun['rp_id'], $domains, true) or ($rp !== '' and $rp !== $begun['rp_id']) or !self::fits($c, 'webauthn.get', $begun, $origins)) {
            return null;
        }
        $whose = $c['response']['userHandle'] ?? '';
        if ($whose !== '' and !hash_equals($key['userhandle'], self::bytes($whose))) {
            return null;
        }
        $data = self::bytes($c['response']['authenticatorData'] ?? '');
        try {
            $seen = AuthenticatorDataLoader::create()->load($data);
            if (!self::good($seen, $begun['rp_id']) or ($key['can_copy'] !== null and $seen->isBackupEligible() !== (bool) $key['can_copy'])) {
                return null;
            }
            $cose = self::key((string) base64_decode($key['publickey']));
            $way = Manager::create()->add(ES256::create(), ES256K::create(), Ed25519::create(), RS256::create())->get($cose->alg());
            $message = $data . hash('sha256', self::bytes($c['response']['clientDataJSON']), true);
            if (!$way->verify($message, $cose, CoseSignatureFixer::fix(self::bytes($c['response']['signature'] ?? ''), $way))) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }
        // Bộ đếm không tăng gợi ý là thiết bị bị sao chép. Bản gốc chỉ ghi nhận chứ không từ chối
        $this->app->sql->exec('UPDATE ' . $this->table . ' SET counter=GREATEST(counter, ?), last_used_at=? WHERE id=?', [$seen->signCount, max(time(), (int) $key['created_at'] + 1), $key['id']]);
        if ($rp === '') {
            $this->note(['passkey_id' => (int) $key['id'], 'userid' => (int) $key['userid'], 'rp_id' => $begun['rp_id'], 'transports' => '', 'can_copy' => (int) $seen->isBackupEligible()]);
        }

        return $key;
    }

    private static function key(string $cose): Key
    {
        $stream = new StringStream($cose);
        $map = Decoder::create()->decode($stream);
        if (!$map instanceof MapObject or !$stream->isEOF()) {
            throw new \UnexpectedValueException('Bad key');
        }

        return Key::create($map->normalize());
    }

    /**
     * Đăng nhập chỉ bằng passkey
     */
    public function enter(): Reply
    {
        $this->needOn();

        return $this->ask('login', 0, '');
    }

    public function enterEnd(): Reply
    {
        $this->needOn();
        $c = $this->answer();
        $begun = $this->take('login', $this->app->req->str('flow_token'), 0, '');
        // Không gõ tên thì thiết bị phải nói passkey này của ai
        $whose = self::bytes($c['response']['userHandle'] ?? '');
        $userid = $whose === '' ? 0 : (int) $this->app->sql->val('SELECT userid FROM ' . $this->table . ' WHERE userhandle=? AND BINARY keyid=? AND enable_login=1', [$whose, base64_encode(self::bytes($c['rawId'] ?? ''))]);
        $key = $userid > 0 ? $this->signed($this->of($userid), $c, $begun) : null;
        $row = $key === null ? null : $this->row($userid);
        if ($row === null) {
            return self::failed();
        }
        if (empty($row['active'])) {
            return Reply::refuse('This user account is disabled.');
        }

        return (new Auth($this->app))->open($row, 'passkey', $key['nickname'] ?: 'Passkey');
    }

    private function row(int $userid): ?array
    {
        return $this->app->sql->row('SELECT * FROM ' . $this->app->users . ' WHERE userid=?', [$userid]);
    }

    private static function sidOf(string $token): string
    {
        return substr(Text::digest($token), 0, 32);
    }

    /**
     * Passkey là bước 2 sau mật khẩu hoặc sau dịch vụ khác
     */
    public function step(): Reply
    {
        $token = $this->app->req->str('flow_token');
        $waiting = $this->waiting($token);
        if (!$this->has($waiting['userid'])) {
            return Proofs::wrongMethod();
        }

        return $this->ask('step', $waiting['userid'], self::sidOf($token));
    }

    private function waiting(string $token): array
    {
        $waiting = $this->app->flows->find('login', $token) ?? throw new Stop(self::over());
        if (!$this->on()) {
            Stop::problem('SECURITY_METHOD_UNAVAILABLE', 'This verification method is currently unavailable.');
        }

        return $waiting;
    }

    public function stepEnd(): Reply
    {
        $c = $this->answer('Invalid parameters');
        $token = $this->app->req->str('flow_token');
        $waiting = $this->waiting($token);
        $begun = $this->take('step', $this->app->req->str('passkey_flow_token'), $waiting['userid'], self::sidOf($token));
        $row = $this->row($waiting['userid']);
        if ($row === null) {
            return self::over();
        }
        if (empty($row['active'])) {
            return Reply::refuse('User has been banned');
        }
        if ($this->signed($this->of($waiting['userid']), $c, $begun) === null) {
            return self::failed();
        }

        return (new Auth($this->app))->finish($row, $waiting, $token);
    }

    /**
     * Passkey thay cho mật khẩu trước một thao tác quan trọng
     */
    public function prove(Member $me): Reply
    {
        $this->needOn();
        $scope = $this->app->req->str('scope');
        if (!Proofs::isScope($scope)) {
            return Proofs::wrongScope();
        }
        if (!$this->has($me->id)) {
            return self::none();
        }
        $context = $this->app->req->body()['context'] ?? [];

        return $this->ask('proof', $me->id, $this->app->sessions->sid(), ['scope' => $scope, 'context' => Proofs::context(is_array($context) ? $context : [])]);
    }

    public function proveEnd(Member $me): Reply
    {
        $this->needOn();
        $c = $this->answer();
        if (!$this->has($me->id)) {
            return self::none();
        }
        $begun = $this->take('proof', $this->app->req->str('flow_token'), $me->id, $this->app->sessions->sid());
        if ($this->signed($this->of($me->id), $c, $begun) === null) {
            return self::failed();
        }

        return (new Proofs($this->app))->give($me, 'passkey', $begun['scope'], $begun['context']);
    }

    // Đổi tên miền

    /**
     * @param array<string, string> $over Cài đặt sắp lưu
     */
    private function plan(array $over): ?array
    {
        $o = $this->app->options;
        $from = ' FROM ' . $this->table . ' k LEFT JOIN ' . $this->notes . ' n ON n.passkey_id=k.id AND n.userid=k.userid WHERE k.enable_login=1 AND ';

        return Domains::plan(Domains::of($o), Domains::of($o, $over), fn ($gone) => [
            (int) $this->app->sql->val('SELECT COUNT(*)' . $from . 'n.rp_id IN (' . implode(', ', array_fill(0, count($gone), '?')) . ')', $gone),
            (int) $this->app->sql->val('SELECT COUNT(*)' . $from . "COALESCE(n.rp_id, '')=''")
        ]);
    }

    /**
     * PUT /api/option/passkey/domains
     */
    public function saveDomains(): Reply
    {
        $req = $this->app->req;
        $c = $this->plan(['passkey.rp_id' => $req->str('rp_id'), 'passkey.legacy_rp_ids' => $req->str('legacy_rp_ids'), 'passkey.origins' => $req->str('origins')]);
        if ($c === null) {
            return Reply::problem('PASSKEY_RP_ID_INVALID', Domains::BAD);
        }
        if ($req->bool('preview')) {
            return Reply::data($c);
        }
        $yes = $req->str('removal_confirmation');
        if (($c['confirmation_required'] or $yes !== '') and !hash_equals($c['removal_confirmation'], $yes)) {
            return Reply::json(200, ['code' => 'PASSKEY_DOMAIN_REMOVAL_CONFIRMATION_REQUIRED', 'data' => $c, 'message' => 'Review the affected Passkeys and confirm the domain removal.', 'success' => false]);
        }
        $this->app->options->save(self::settings($c));

        return Reply::data($c);
    }

    private static function settings(array $c): array
    {
        return ['passkey.rp_id' => $c['rp_id'], 'passkey.legacy_rp_ids' => $c['legacy_rp_ids'], 'passkey.origins' => $c['origins']];
    }

    /**
     * Cài đặt sắp lưu làm đổi tên miền thì giữ tên đang dùng trong danh sách tên cũ. Thay đổi làm mất passkey của ai đó thì
     * dừng ở đây, vì chỉ trang cài đặt passkey mới hỏi lại trước khi làm
     *
     * @param array<string, string> $list
     * @return array<string, string> $list kèm cài đặt tên miền đã sắp xếp lại
     */
    public function keepDomains(array $list): array
    {
        $o = $this->app->options;
        $ours = array_intersect_key($list, array_flip(['passkey.rp_id', 'passkey.legacy_rp_ids', 'passkey.origins']));
        $moves = $ours || (isset($list['ServerAddress']) && $list['ServerAddress'] !== $o->get('ServerAddress'));
        if (!$moves or (!$o->on('passkey.enabled') and $this->app->sql->val('SELECT 1 FROM ' . $this->table . ' WHERE enable_login=1 LIMIT 1') === null)) {
            return $list;
        }
        $next = Domains::of($o, $list);
        if (!isset($list['passkey.origins']) and trim($next->origins) === '') {
            // Trang đang dùng vẫn được phép bên cạnh trang mới
            $ours['passkey.origins'] = implode(',', array_unique([...Domains::of($o)->websites(), ...$next->websites()]));
        }
        $c = $this->plan($ours + $list) ?? throw new Stop(Reply::refuse(Domains::BAD));
        if ($c['confirmation_required']) {
            Stop::refuse('Review the affected Passkeys and confirm the domain removal.');
        }

        return self::settings($c) + $list;
    }
}
