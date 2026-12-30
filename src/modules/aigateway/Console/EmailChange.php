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

/**
 * Đổi địa chỉ email của tài khoản: mã gửi tới cả địa chỉ mới và địa chỉ đang dùng, nhập đúng cả hai mới đổi
 */
final class EmailChange
{
    private const SECONDS = 600;
    private const WAIT = 60;
    private const TRIES = 5;
    private const ENDED = 'This request has expired or is invalid. Please start again.';
    private const LOCKED = 'Too many incorrect codes. Please start again.';

    public function __construct(private App $app, private Member $me)
    {
    }

    /**
     * Site không cho đổi email, hoặc giao việc quản lý tài khoản cho nơi khác
     */
    private function check(): void
    {
        global $global_config;

        if (Auth::mustUseSite()) {
            throw new Stop(Reply::redirect((new Auth($this->app))->siteUrl('editinfo'), 'Redirecting'));
        }
        // Người chưa có email thật thì vẫn được thêm
        if (empty($global_config['allowmailchange']) and $this->me->email !== '') {
            Stop::refuse('Changing the email address has been disabled by administrator');
        }
    }

    private static function digest(string $code): string
    {
        return $code === '' ? '' : Text::digest($code);
    }

    private function current(): string
    {
        return mb_strtolower($this->me->email, 'UTF-8');
    }

    private function reply(string $token, array $d, int $ends): Reply
    {
        return Reply::data([
            'flow_token' => $token,
            'email' => $d['email'],
            'current_email' => str_contains($d['current'], '@') ? '***@' . explode('@', $d['current'])[1] : '***masked***',
            'old_email_required' => $d['old'] !== '',
            'expires_at' => $ends,
            'resend_at' => $d['resend_at']
        ]);
    }

    /**
     * Gửi mã mới tới địa chỉ mới, và mã khác tới địa chỉ đang dùng nếu có
     */
    private function sendCodes(array $d): array
    {
        $lang = Mail::lang($this->app->req);
        $system = $this->app->options->get('SystemName');
        $code = Text::digits();
        Mail::binding($lang, $d['email'], $system, $code, true);
        [$d['new'], $d['old']] = [self::digest($code), ''];
        if ($d['current'] !== '') {
            do {
                $other = Text::digits();
            } while ($other === $code);
            Mail::binding($lang, $d['current'], $system, $other, false);
            $d['old'] = self::digest($other);
        }
        $d['resend_at'] = time() + self::WAIT;

        return $d;
    }

    /**
     * Vì sao không dùng được địa chỉ này, trống là dùng được
     */
    private function problem(string $address): string
    {
        $why = (new Register($this->app))->addressProblem($address);
        if ($why !== '') {
            return $why;
        }
        if ($address === $this->current()) {
            return 'Email address is already in use';
        }
        $kept = $address;

        return $this->app->members->first('u.email=?', [$address]) !== null ? 'Email address is already in use' : Guard::plain(nv_check_email_reg($kept));
    }

    public function start(): Reply
    {
        $this->check();
        $address = mb_strtolower(trim($this->app->req->str('email')), 'UTF-8');
        $register = new Register($this->app);
        $why = $register->addressProblem($address);
        if ($why !== '') {
            return Reply::refuse($why);
        }
        (new Proofs($this->app))->need('account.binding.bind', ['provider' => 'email', 'email' => $address]);
        $register->slowDown($address);
        $why = $this->problem($address);
        if ($why !== '') {
            return Reply::refuse($why);
        }
        $d = $this->sendCodes(['email' => $address, 'current' => $this->current()]);
        $this->app->flows->clear('email', $this->me->id);
        $token = $this->app->flows->open('email', $this->me->id, $d, self::SECONDS, $this->app->sessions->sid());

        return $this->reply($token, $d, time() + self::SECONDS);
    }

    private function flow(string $token): array
    {
        $flow = $this->app->flows->find('email', $token);
        if ($flow === null or $flow['userid'] !== $this->me->id or $flow['sid'] !== $this->app->sessions->sid()) {
            Stop::problem('AUTH_FLOW_INVALID', self::ENDED);
        }

        return $flow;
    }

    public function resend(): Reply
    {
        $this->check();
        $token = $this->app->req->str('flow_token');
        $flow = $this->flow($token);
        if ($flow['data']['resend_at'] > time()) {
            return Reply::refuse('Please wait before requesting another verification code.');
        }
        if ($flow['tries'] >= self::TRIES) {
            return Reply::problem('EMAIL_BINDING_LOCKED', self::LOCKED);
        }
        $d = $this->sendCodes($flow['data']);
        $this->app->flows->change('email', $token, $d);

        return $this->reply($token, $d, (int) $flow['expires_at']);
    }

    public function finish(): Reply
    {
        global $nv_Cache;

        $this->check();
        $req = $this->app->req;
        $token = $req->str('flow_token');
        $flow = $this->flow($token);
        $d = $flow['data'];
        if ($d['current'] !== $this->current()) {
            return Reply::problem('ACCOUNT_SECURITY_STATE_CHANGED', self::ENDED);
        }
        if ($flow['tries'] >= self::TRIES) {
            return Reply::problem('EMAIL_BINDING_LOCKED', self::LOCKED);
        }
        // Tính lượt trước rồi mới so, để nhiều yêu cầu cùng lúc không thử được quá số lần
        $this->app->flows->miss('email', $token);
        if (!hash_equals($d['new'], self::digest(trim($req->str('new_code')))) or !hash_equals($d['old'], $d['old'] === '' ? '' : self::digest(trim($req->str('old_code'))))) {
            return $flow['tries'] + 1 >= self::TRIES ? Reply::problem('EMAIL_BINDING_LOCKED', self::LOCKED) : Reply::refuse('Verification code is incorrect or has expired');
        }
        $why = $this->problem($d['email']);
        if ($why !== '') {
            return Reply::refuse($why);
        }
        if (!$this->app->flows->close('email', $token)) {
            return Reply::problem('AUTH_FLOW_INVALID', self::ENDED);
        }
        nv_insert_logs(NV_LANG_DATA, 'users', 'Change email', NV_CLIENT_IP . ' | ' . $d['email'] . ' | ' . $this->me->id, $this->me->id);
        $this->app->sql->exec('UPDATE ' . $this->app->users . ' SET email=?, email_creation_time=?, email_reset_request=0, email_verification_time=?, last_update=? WHERE userid=?', [$d['email'], NV_CURRENTTIME, NV_CURRENTTIME, NV_CURRENTTIME, $this->me->id]);
        $nv_Cache->delMod('users');
        $lang = Mail::lang($req);
        $system = $this->app->options->get('SystemName');
        Mail::news($lang, $d['current'], $system, 'email_changed');
        Mail::news($lang, $d['email'], $system, 'email_confirmed');

        return Reply::data(['notification_warning' => false]);
    }
}
