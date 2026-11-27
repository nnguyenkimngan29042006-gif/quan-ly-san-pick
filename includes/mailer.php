<?php
declare(strict_types=1);

/** Sends through configured SMTP (recommended) or PHP mail() fallback. */
function picklehub_send_mail(string $to, string $subject, string $body): bool
{
    $localConfigFile = __DIR__ . '/../config/mail.local.php';
    $localConfig = is_file($localConfigFile) ? require $localConfigFile : [];
    if (!is_array($localConfig)) {
        $localConfig = [];
    }
    $setting = static function (string $key, string $environmentKey, string $default = '') use ($localConfig): string {
        $value = getenv($environmentKey);
        if ($value !== false && $value !== '') {
            return (string) $value;
        }
        return isset($localConfig[$key]) ? (string) $localConfig[$key] : $default;
    };

    $host = $setting('host', 'PICKLEHUB_SMTP_HOST');
    if ($host === '') {
        $from = $setting('from', 'PICKLEHUB_MAIL_FROM', 'no-reply@localhost');
        return @mail($to, $subject, $body, "From: PickleHub <{$from}>\r\nContent-Type: text/plain; charset=UTF-8");
    }
    $port = (int) $setting('port', 'PICKLEHUB_SMTP_PORT', '587');
    $user = $setting('username', 'PICKLEHUB_SMTP_USER');
    $pass = $setting('password', 'PICKLEHUB_SMTP_PASS');
    $from = $setting('from', 'PICKLEHUB_MAIL_FROM', $user);
    $timeout = 12;
    $socket = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://').$host.':'.$port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
    if (!$socket) { error_log("SMTP connect failed: {$errstr} ({$errno})"); return false; }
    stream_set_timeout($socket, $timeout);
    $read = static function () use ($socket): string {
        $response = '';
        do { $line = fgets($socket, 515); if ($line === false) break; $response .= $line; }
        while (isset($line[3]) && $line[3] === '-');
        return $response;
    };
    $command = static function (string $cmd, array $codes) use ($socket, $read): bool {
        fwrite($socket, $cmd."\r\n"); $reply = $read();
        return preg_match('/^('.implode('|', $codes).') /', $reply) === 1;
    };
    $ok = false;
    try {
        if (!str_starts_with($read(), '220')) throw new RuntimeException('SMTP greeting failed');
        if (!$command('EHLO localhost', [250])) throw new RuntimeException('SMTP EHLO failed');
        if ($port !== 465) {
            if (!$command('STARTTLS', [220])) throw new RuntimeException('SMTP STARTTLS failed');
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP TLS failed');
            if (!$command('EHLO localhost', [250])) throw new RuntimeException('SMTP EHLO after TLS failed');
        }
        if ($user !== '') {
            if (!$command('AUTH LOGIN', [334])) throw new RuntimeException('SMTP AUTH failed');
            if (!$command(base64_encode($user), [334]) || !$command(base64_encode($pass), [235])) throw new RuntimeException('SMTP credentials rejected');
        }
        if (!$command("MAIL FROM:<{$from}>", [250]) || !$command("RCPT TO:<{$to}>", [250,251]) || !$command('DATA', [354])) throw new RuntimeException('SMTP recipient/data rejected');
        $encodedSubject = '=?UTF-8?B?'.base64_encode($subject).'?=';
        $headers = "From: PickleHub <{$from}>\r\nTo: <{$to}>\r\nSubject: {$encodedSubject}\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
        $message = $headers."\r\n\r\n".preg_replace('/(?m)^\./', '..', $body)."\r\n.";
        fwrite($socket, $message."\r\n");
        if (!str_starts_with($read(), '250')) throw new RuntimeException('SMTP message rejected');
        $command('QUIT', [221]); $ok = true;
    } catch (Throwable $e) { error_log('SMTP send failed: '.$e->getMessage()); }
    fclose($socket);
    return $ok;
}
