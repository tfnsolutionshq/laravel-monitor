<?php

namespace TfnSolutions\Monitor\Checks;

class SslCertificateCheck extends Check
{
    public function name(): string
    {
        return 'ssl';
    }

    public function run(): Result
    {
        $url = (string) $this->option('url', config('app.url'));
        $host = parse_url($url, PHP_URL_HOST);

        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! $host) {
            return Result::ok('Skipped: app URL is not https');
        }

        $port = parse_url($url, PHP_URL_PORT) ?: 443;
        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'SNI_enabled' => true,
            'peer_name' => $host,
        ]]);

        $client = @stream_socket_client("ssl://{$host}:{$port}", $errno, $error, 10, STREAM_CLIENT_CONNECT, $context);

        if (! $client) {
            return Result::failed("TLS connection to {$host} failed: ".($error ?: 'unknown error'));
        }

        $certificate = stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? null;
        fclose($client);
        $info = $certificate ? openssl_x509_parse($certificate) : false;

        if (! $info || ! isset($info['validTo_time_t'])) {
            return Result::warning("Could not read the certificate for {$host}");
        }

        $daysLeft = (int) floor(($info['validTo_time_t'] - now()->getTimestamp()) / 86400);
        $meta = ['host' => $host, 'expires_at' => date(DATE_ATOM, $info['validTo_time_t']), 'days_left' => $daysLeft];
        $message = "Certificate for {$host} expires in {$daysLeft} days";

        return match (true) {
            $daysLeft <= (int) $this->option('fail_days', 3) => Result::failed($message, $meta),
            $daysLeft <= (int) $this->option('warn_days', 14) => Result::warning($message, $meta),
            default => Result::ok($message, $meta),
        };
    }
}
