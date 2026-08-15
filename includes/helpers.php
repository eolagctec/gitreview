<?php
declare(strict_types=1);

function jsonOut($data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

function logBox(PDO $pdo, string $evento, string $mensagem = '', string $status = ''): void
{
    try {
        $s = $pdo->prepare(
            'INSERT INTO logs_box(evento,mensagem,status) VALUES(?,?,?)'
        );
        $s->execute([$evento, $mensagem, $status]);
    } catch (Throwable $e) {
        /* Log não deve derrubar a operação principal. */
    }
}

function tokenNew(): string
{
    return bin2hex(random_bytes(32));
}

function tokenHash(string $token): string
{
    return hash('sha256', $token);
}

function cleanPhone(?string $p): string
{
    $p = preg_replace('/\D+/', '', $p ?? '');
    if ($p === null) {
        return '';
    }

    $p = ltrim($p, '0');

    if (strlen($p) <= 11) {
        $p = '55' . $p;
    }

    return $p;
}

function distanciaM(
    float $lat1,
    float $lon1,
    float $lat2,
    float $lon2
): float {
    $R = 6371000.0;

    $p1 = deg2rad($lat1);
    $p2 = deg2rad($lat2);
    $dp = deg2rad($lat2 - $lat1);
    $dl = deg2rad($lon2 - $lon1);

    $a =
        sin($dp / 2) ** 2 +
        cos($p1) * cos($p2) * sin($dl / 2) ** 2;

    return $R * 2 * atan2(
        sqrt($a),
        sqrt(max(0, 1 - $a))
    );
}

function mqttWriteString(string $s): string
{
    return pack('n', strlen($s)) . $s;
}

function mqttRemaining(int $n): string
{
    $o = '';

    do {
        $b = $n % 128;
        $n = intdiv($n, 128);

        if ($n > 0) {
            $b |= 128;
        }

        $o .= chr($b);
    } while ($n > 0);

    return $o;
}

function tableExists(PDO $pdo, string $table): bool
{
    $s = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name = ?"
    );

    $s->execute([$table]);

    return (int)$s->fetchColumn() > 0;
}

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $s = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name = ?"
    );

    $s->execute([$table, $column]);

    return (int)$s->fetchColumn() > 0;
}

function obterConfig(PDO $pdo, string $chave, ?string $padrao = null): ?string
{
    try {
        $s = $pdo->prepare(
            "SELECT valor
             FROM configuracoes_box
             WHERE chave = ?
             LIMIT 1"
        );

        $s->execute([$chave]);
        $r = $s->fetch();

        return $r ? $r['valor'] : $padrao;
    } catch (Throwable $e) {
        return $padrao;
    }
}

function salvarConfig(PDO $pdo, string $chave, string $valor): void
{
    $s = $pdo->prepare(
        "INSERT INTO configuracoes_box
            (chave, valor, atualizado_em)
         VALUES (?, ?, NOW())
         ON DUPLICATE KEY UPDATE
            valor = VALUES(valor),
            atualizado_em = NOW()"
    );

    $s->execute([$chave, $valor]);
}
