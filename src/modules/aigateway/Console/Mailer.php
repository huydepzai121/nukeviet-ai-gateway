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
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Gửi thư của console. Trang Email của System Settings có khai máy chủ thư hoặc Resend thì dùng nó, để trống thì dùng cấu hình thư của NukeViet
 */
final class Mailer
{
    /** Địa chỉ của Resend, site thử đổi được bằng tùy chọn kept.mail_stand_in */
    private const RESEND = 'https://api.resend.com';
    private const SECONDS = 20;

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private static array $waiting = [];

    public function __construct(private Options $options, private string $siteAddress)
    {
    }

    /**
     * Gửi sau khi đã trả lời xong, nên thời gian trả lời không lộ địa chỉ nào có tài khoản
     *
     * @return bool false khi chưa khai cách gửi riêng, bên gọi dùng cách của NukeViet
     */
    public function later(string $to, string $subject, string $html): bool
    {
        if ($this->way() === '') {
            return false;
        }
        if (!self::$waiting) {
            register_shutdown_function(function () {
                Reply::letGo();
                foreach (self::$waiting as $mail) {
                    $why = $this->send(...$mail);
                    // Địa chỉ người nhận không ghi vào nhật ký
                    $why === '' || trigger_error('AI Gateway: a mail was not sent: ' . $why, E_USER_WARNING);
                }
                self::$waiting = [];
            });
        }
        self::$waiting[] = [$to, $subject, $html];

        return true;
    }

    private function get(string $name): string
    {
        return trim($this->options->get($name));
    }

    /**
     * Cách gửi đang dùng: smtp, resend, hoặc rỗng khi chưa khai
     */
    private function way(): string
    {
        if ($this->get('EmailProvider') === 'resend') {
            return $this->get('ResendApiKey') !== '' && $this->get('ResendFrom') !== '' ? 'resend' : '';
        }

        return $this->get('SMTPServer') === '' ? '' : 'smtp';
    }

    /**
     * Người gửi có thể viết dạng Tên <địa chỉ>
     *
     * @return array{0: string, 1: string} Địa chỉ và tên
     */
    private static function sender(string $from, string $name): array
    {
        if (preg_match('/^(.*)<([^<>]+)>\s*$/s', $from, $m)) {
            return [trim($m[2]), trim(str_replace('"', '', $m[1])) ?: $name];
        }

        return [$from, $name];
    }

    private function send(string $to, string $subject, string $html): string
    {
        return $this->way() === 'resend' ? $this->byResend($to, $subject, $html) : $this->bySmtp($to, $subject, $html);
    }

    private function byResend(string $to, string $subject, string $html): string
    {
        $key = $this->get('ResendApiKey');
        if (!Call::clean($key)) {
            return 'the Resend key is not valid';
        }
        [$from, $name] = self::sender($this->get('ResendFrom'), $this->get('ResendSenderName') ?: $this->options->get('SystemName'));
        $name = str_replace(['"', '\\', "\r", "\n"], '', $name);
        $call = new Call(($this->get('kept.mail_stand_in') ?: self::RESEND) . '/emails', Reply::encode(['from' => '"' . $name . '" <' . $from . '>', 'to' => [$to], 'subject' => $subject, 'html' => $html]));
        [$status] = $call->with('Authorization', 'Bearer ' . $key)->send(self::SECONDS, 65536);

        return $status >= 200 && $status < 300 ? '' : ($status === 0 ? 'Resend could not be reached' : 'Resend answered with status ' . $status);
    }

    private function bySmtp(string $to, string $subject, string $html): string
    {
        $user = $this->get('SMTPAccount');
        [$from, $name] = self::sender($this->get('SMTPFrom') ?: ($user ?: $this->siteAddress), $this->options->get('SystemName'));
        $port = min(max($this->options->int('SMTPPort'), 1), 65535);
        $secure = $this->get('SMTPSecurity');
        $m = new PHPMailer(true);
        try {
            $m->isSMTP();
            $m->CharSet = PHPMailer::CHARSET_UTF8;
            $m->Timeout = self::SECONDS;
            [$m->Host, $m->Port] = [$this->get('SMTPServer'), $port];
            $m->SMTPSecure = match (true) {
                $secure === 'starttls' => PHPMailer::ENCRYPTION_STARTTLS,
                $secure === 'ssl_tls', $port === 465 => PHPMailer::ENCRYPTION_SMTPS,
                default => ''
            };
            $m->SMTPAutoTLS = false;
            if ($this->options->on('SMTPInsecureSkipVerify')) {
                $m->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
            }
            $m->SMTPAuth = $user !== '';
            [$m->Username, $m->Password] = [$user, $this->options->get('SMTPToken')];
            $this->options->on('SMTPForceAuthLogin') && $m->AuthType = 'LOGIN';
            $m->setFrom($from, $name);
            $m->addAddress($to);
            $m->isHTML(true);
            [$m->Subject, $m->Body] = [$subject, $html];
            $m->send();
        } catch (Exception $e) {
            return str_replace($to, '...', trim(strip_tags($e->getMessage())));
        }

        return '';
    }
}
