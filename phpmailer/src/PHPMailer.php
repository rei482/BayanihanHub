<?php
namespace PHPMailer\PHPMailer;

class PHPMailer {
    public const ENCRYPTION_STARTTLS = 'tls';
    public const ENCRYPTION_SMTPS = 'ssl';

    public function __construct(bool $exceptions = false) {
        // PHPMailer-compatible constructor signature.
    }

    public string $CharSet = 'UTF-8';
    public string $Host = '';
    public bool $SMTPAuth = false;
    public string $Username = '';
    public string $Password = '';
    public string $SMTPSecure = '';
    public int $Port = 25;
    public string $From = '';
    public string $FromName = '';
    public string $Subject = '';
    public string $Body = '';
    public bool $AllowEmpty = false;
    public bool $isHTML = false;
    public array $to = [];
    public string $ErrorInfo = '';
    protected bool $useSMTP = false;
    protected $smtp_conn;
    protected string $localhost = 'localhost';
    protected int $timeout = 30;

    public function isSMTP(): void {
        $this->useSMTP = true;
    }

    public function setFrom(string $address, string $name = ''): void {
        $this->From = $address;
        $this->FromName = $name;
    }

    public function addAddress(string $address, string $name = ''): void {
        $this->to[] = $address;
    }

    public function isHTML(bool $isHtml): void {
        $this->isHTML = $isHtml;
    }

    public function send(): bool {
        if (!$this->From || empty($this->to) || !$this->Subject || (!$this->Body && !$this->AllowEmpty)) {
            $this->ErrorInfo = 'Missing required mail fields.';
            throw new Exception($this->ErrorInfo);
        }

        if ($this->useSMTP) {
            return $this->smtpSend();
        }

        $to = implode(', ', $this->to);
        $subject = $this->Subject;
        $message = $this->Body;
        $headers = [];
        $from = $this->FromName ? sprintf('"%s" <%s>', $this->FromName, $this->From) : $this->From;
        $headers[] = 'From: ' . $from;
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $headers[] = 'Content-Type: ' . ($this->isHTML ? 'text/html' : 'text/plain') . '; charset=' . $this->CharSet;
        $headers[] = 'Reply-To: ' . $from;

        $result = mail($to, $subject, $message, implode("\r\n", $headers));
        if (!$result) {
            $this->ErrorInfo = 'PHP mail() failed.';
            throw new Exception($this->ErrorInfo);
        }

        return true;
    }

    protected function smtpSend(): bool {
        $this->smtpConnect();

        $from = $this->From;
        $this->smtpCommand("MAIL FROM:<{$from}>", 250);
        foreach ($this->to as $recipient) {
            $this->smtpCommand("RCPT TO:<{$recipient}>", [250, 251]);
        }

        $this->smtpCommand('DATA', 354);

        $fromHeader = $this->FromName ? sprintf('"%s" <%s>', $this->FromName, $this->From) : $this->From;
        $headers = [
            'From: ' . $fromHeader,
            'To: ' . implode(', ', $this->to),
            'Subject: ' . $this->Subject,
            'MIME-Version: 1.0',
            'Content-Transfer-Encoding: 8bit',
            'Content-Type: ' . ($this->isHTML ? 'text/html' : 'text/plain') . '; charset=' . $this->CharSet,
            'Reply-To: ' . $fromHeader,
        ];

        $body = implode("\r\n", $headers) . "\r\n\r\n" . $this->Body;
        $body = preg_replace('/^\./m', '..', $body);

        fwrite($this->smtp_conn, $body . "\r\n.\r\n");
        $this->smtpGetLines();
        $this->smtpCommand('QUIT', 221);
        fclose($this->smtp_conn);

        return true;
    }

    protected function smtpConnect(): void {
        $transport = $this->SMTPSecure === self::ENCRYPTION_SMTPS ? 'ssl://' : '';
        $remote = $transport . $this->Host . ':' . $this->Port;
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $this->smtp_conn = stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$this->smtp_conn) {
            throw new Exception("SMTP connection failed: $errstr ($errno)");
        }
        stream_set_timeout($this->smtp_conn, $this->timeout);

        $this->smtpGetLines();
        $this->smtpCommand('EHLO ' . $this->localhost, 250);

        if ($this->SMTPSecure === self::ENCRYPTION_STARTTLS) {
            $this->smtpCommand('STARTTLS', 220);
            if (!stream_socket_enable_crypto($this->smtp_conn, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new Exception('Failed to start TLS encryption.');
            }
            $this->smtpCommand('EHLO ' . $this->localhost, 250);
        }

        if ($this->SMTPAuth) {
            $this->smtpCommand('AUTH LOGIN', 334);
            $this->smtpCommand(base64_encode($this->Username), 334);
            $this->smtpCommand(base64_encode($this->Password), 235);
        }
    }

    protected function smtpGetLines(): string {
        $data = '';
        while (($line = fgets($this->smtp_conn, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        if ($data === '') {
            throw new Exception('SMTP server did not respond.');
        }
        return rtrim($data, "\r\n");
    }

    protected function smtpCommand(string $command, $expectedCode): string {
        fputs($this->smtp_conn, $command . "\r\n");
        $response = $this->smtpGetLines();
        $code = (int)substr($response, 0, 3);
        if (is_array($expectedCode) ? !in_array($code, $expectedCode, true) : $code !== $expectedCode) {
            throw new Exception("SMTP error ({$code}): {$response}");
        }
        return $response;
    }
}
