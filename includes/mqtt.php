<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';

function mqttPublishRaw(
    string $host,
    int $port,
    string $user,
    string $pass,
    string $topic,
    string $payload
): array {
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false
        ]
    ]);

    $fp = @stream_socket_client(
        "ssl://{$host}:{$port}",
        $errno,
        $errstr,
        8,
        STREAM_CLIENT_CONNECT,
        $ctx
    );

    if (!$fp) {
        return [false, "TLS: {$errstr} ({$errno})"];
    }

    stream_set_timeout($fp, 5);

    try {
        $cid = 'PHP-' . bin2hex(random_bytes(5));

        $flags = 0xC2;

        $var =
            pack('n', 4) . 'MQTT' .
            chr(4) .
            chr($flags) .
            pack('n', 15) .
            mqttWriteString($cid) .
            mqttWriteString($user) .
            mqttWriteString($pass);

        fwrite(
            $fp,
            chr(0x10) .
            mqttRemaining(strlen($var)) .
            $var
        );

        $h = fread($fp, 4);

        if (
            strlen($h) < 4 ||
            ord($h[0]) !== 0x20 ||
            ord($h[3]) !== 0
        ) {
            fclose($fp);
            return [false, 'CONNACK recusado'];
        }

        $body = mqttWriteString($topic) . $payload;

        fwrite(
            $fp,
            chr(0x30) .
            mqttRemaining(strlen($body)) .
            $body
        );

        fclose($fp);

        return [true, 'OK'];

    } catch (Throwable $e) {
        fclose($fp);
        return [false, $e->getMessage()];
    }
}

function publishBox(string $topic, string $payload): array
{
    global $mqttHost, $mqttPort, $mqttUser, $mqttPass;

    return mqttPublishRaw(
        $mqttHost,
        $mqttPort,
        $mqttUser,
        $mqttPass,
        $topic,
        $payload
    );
}
