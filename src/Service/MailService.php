<?php

declare(strict_types=1);

namespace BikeBazaar\Service;

use RuntimeException;
use Throwable;

/**
 * Small dependency-free mailer with SMTP, PHP mail(), and local log drivers.
 */
final class MailService
{
    /** @var array<string, mixed> */
    private array $config;
    private string $lastError = '';

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function lastError(): string
    {
        return $this->lastError;
    }

    public function deliveryDriver(): string
    {
        return $this->resolveDriver();
    }

    public function send(string $to, string $subject, string $html): bool
    {
        $this->lastError = '';
        $to = trim($to);
        $subject = trim(str_replace(["\r", "\n"], ' ', $subject));

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->lastError = 'The recipient email address is invalid.';

            return false;
        }

        if ($subject === '') {
            $subject = 'Notification from Bike Bazaar';
        }

        $driver = $this->resolveDriver();

        try {
            if ($driver === 'smtp') {
                $this->sendSmtp($to, $subject, $html);
            } elseif ($driver === 'mail') {
                $this->sendPhpMail($to, $subject, $html);
            } else {
                $this->sendToLog($to, $subject, $html);
            }

            return true;
        } catch (Throwable $exception) {
            $this->lastError = $exception->getMessage();
            error_log('Bike Bazaar mail failed (' . $driver . '): ' . $this->lastError);

            return false;
        }
    }

    private function resolveDriver(): string
    {
        $driver = strtolower(trim((string) ($this->config['driver'] ?? 'auto')));
        if ($driver === 'auto' || $driver === '') {
            $host = trim((string) ($this->config['host'] ?? ''));
            $username = trim((string) ($this->config['username'] ?? ''));
            $password = (string) ($this->config['password'] ?? '');

            return $host !== '' && $username !== '' && $password !== '' ? 'smtp' : 'log';
        }

        if (!in_array($driver, ['smtp', 'mail', 'log'], true)) {
            throw new RuntimeException('Unsupported mail driver: ' . $driver);
        }

        return $driver;
    }

    private function fromAddress(): string
    {
        $from = trim((string) ($this->config['from_email'] ?? ''));
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $from = 'no-reply@bikebazaar.pk';
        }

        return $from;
    }

    private function fromName(): string
    {
        $name = trim(str_replace(["\r", "\n"], ' ', (string) ($this->config['from_name'] ?? 'Bike Bazaar')));

        return $name !== '' ? $name : 'Bike Bazaar';
    }

    private function encodeHeader(string $value): string
    {
        if (function_exists('mb_encode_mimeheader')) {
            return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n");
        }

        return $value;
    }

    /**
     * @return array{headers: string, body: string, message: string}
     */
    private function buildMessage(string $to, string $subject, string $html): array
    {
        $fromEmail = $this->fromAddress();
        $fromName = $this->encodeHeader($this->fromName());
        $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1) ?: 'localhost';

        $headers = [
            'Date: ' . date('r'),
            'From: ' . $fromName . ' <' . $fromEmail . '>',
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'X-Mailer: Bike Bazaar',
        ];

        $body = rtrim(chunk_split(base64_encode($html), 76, "\r\n"));
        $headerText = implode("\r\n", $headers);

        return [
            'headers' => $headerText,
            'body'    => $body,
            'message' => $headerText . "\r\n\r\n" . $body,
        ];
    }

    private function sendPhpMail(string $to, string $subject, string $html): void
    {
        $message = $this->buildMessage($to, $subject, $html);

        if (!@mail($to, $subject, $message['body'], $message['headers'])) {
            throw new RuntimeException('PHP mail() returned false. Check the server mail configuration.');
        }
    }

    private function sendToLog(string $to, string $subject, string $html): void
    {
        $logFile = (string) ($this->config['log_file'] ?? BASE_PATH . '/storage/mail.log');
        $directory = dirname($logFile);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the mail log directory.');
        }

        $entry = '[' . date('Y-m-d H:i:s') . "]\n"
            . 'To: ' . $to . "\n"
            . 'Subject: ' . $subject . "\n"
            . $html . "\n"
            . str_repeat('-', 72) . "\n\n";

        $written = @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
        if ($written === false) {
            throw new RuntimeException('Could not write to the mail log file.');
        }
    }

    private function sendSmtp(string $to, string $subject, string $html): void
    {
        $host = trim((string) ($this->config['host'] ?? ''));
        $port = (int) ($this->config['port'] ?? 587);
        $encryption = strtolower(trim((string) ($this->config['encryption'] ?? 'tls')));
        $username = trim((string) ($this->config['username'] ?? ''));
        $password = (string) ($this->config['password'] ?? '');
        $timeout = max(3, (int) ($this->config['timeout'] ?? 15));

        if ($host === '') {
            throw new RuntimeException('SMTP host is not configured.');
        }

        if (!function_exists('stream_socket_client')) {
            throw new RuntimeException('The PHP streams extension is required for SMTP.');
        }

        if (!in_array($encryption, ['tls', 'ssl', 'none', ''], true)) {
            throw new RuntimeException('Unsupported SMTP encryption mode: ' . $encryption);
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
                'peer_name'        => $host,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            throw new RuntimeException('Could not connect to the SMTP server: ' . ($errstr !== '' ? $errstr : 'connection failed'));
        }

        stream_set_timeout($socket, $timeout);

        try {
            $this->expect($socket, [220], 'greeting');
            $hostname = gethostname() ?: 'localhost';
            $this->command($socket, 'EHLO ' . $hostname, [250], 'EHLO');

            if ($encryption === 'tls') {
                $this->command($socket, 'STARTTLS', [220], 'STARTTLS');
                $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (!@stream_socket_enable_crypto($socket, true, $crypto)) {
                    throw new RuntimeException('Could not start TLS encryption with the SMTP server.');
                }
                $this->command($socket, 'EHLO ' . $hostname, [250], 'EHLO after STARTTLS');
            }

            if ($username !== '') {
                $this->command($socket, 'AUTH LOGIN', [334], 'AUTH LOGIN');
                $this->command($socket, base64_encode($username), [334], 'SMTP username');
                $this->command($socket, base64_encode($password), [235], 'SMTP password');
            }

            $fromEmail = $this->fromAddress();
            $message = $this->buildMessage($to, $subject, $html);

            $this->command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250], 'MAIL FROM');
            $this->command($socket, 'RCPT TO:<' . $to . '>', [250, 251], 'RCPT TO');
            $this->command($socket, 'DATA', [354], 'DATA');

            $data = preg_replace('/^\./m', '..', $message['message']) ?? $message['message'];
            $data = str_replace(["\r\n", "\r", "\n"], ["\n", "\n", "\n"], $data);
            $data = str_replace("\n", "\r\n", $data);

            $this->write($socket, $data . "\r\n.\r\n");
            $this->expect($socket, [250], 'message body');

            try {
                $this->command($socket, 'QUIT', [221], 'QUIT');
            } catch (Throwable $ignored) {
                // The message was already accepted; a failed QUIT is harmless.
            }
        } finally {
            fclose($socket);
        }
    }

    /**
     * @param resource $socket
     */
    private function command($socket, string $command, array $expectedCodes, string $context): string
    {
        $this->write($socket, $command . "\r\n");

        return $this->expect($socket, $expectedCodes, $context);
    }

    /**
     * @param resource $socket
     */
    private function write($socket, string $data): void
    {
        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $result = @fwrite($socket, substr($data, $written));
            if ($result === false || $result === 0) {
                throw new RuntimeException('Could not write to the SMTP server.');
            }
            $written += $result;
        }
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function expect($socket, array $expectedCodes, string $context): string
    {
        $response = '';

        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }

        $code = (int) substr($response, 0, 3);
        if ($response === '' || !in_array($code, $expectedCodes, true)) {
            $summary = trim($response) !== '' ? trim($response) : 'no response';
            throw new RuntimeException('SMTP ' . $context . ' failed: ' . $summary);
        }

        return $response;
    }
}
