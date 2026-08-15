<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/helpers.php';

function enviarWhatsAppTemplate(
    string $nome,
    string $telefone,
    string $token
): array {
    global
        $WA_ENABLED,
        $WA_PHONE_NUMBER_ID,
        $WA_TOKEN,
        $WA_TEMPLATE,
        $WA_GRAPH_VERSION,
        $PUBLIC_BASE_URL;

    if (!$WA_ENABLED) {
        return [false, 'WhatsApp Meta desativado/configuração pendente'];
    }

    $to = cleanPhone($telefone);

    if (strlen($to) < 12) {
        return [false, 'Telefone inválido'];
    }

    $url =
        "https://graph.facebook.com/{$WA_GRAPH_VERSION}/" .
        "{$WA_PHONE_NUMBER_ID}/messages";

    $body = [
        'messaging_product' => 'whatsapp',
        'to' => $to,
        'type' => 'template',
        'template' => [
            'name' => $WA_TEMPLATE,
            'language' => ['code' => 'pt_BR'],
            'components' => [
                [
                    'type' => 'body',
                    'parameters' => [
                        [
                            'type' => 'text',
                            'text' => $nome
                        ]
                    ]
                ],
                [
                    'type' => 'button',
                    'sub_type' => 'url',
                    'index' => '0',
                    'parameters' => [
                        [
                            'type' => 'text',
                            'text' => $token
                        ]
                    ]
                ]
            ]
        ]
    ];

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $WA_TOKEN,
            'Content-Type: application/json'
        ],
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_TIMEOUT => 15
    ]);

    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($err) {
        return [false, $err];
    }

    if ($code < 200 || $code >= 300) {
        return [false, "HTTP {$code}: {$res}"];
    }

    return [true, $res ?: 'OK'];
}

function enviarAvisoRetiradaNode(
    string $telefone,
    string $entregaId
): array {
    global
        $WA_RETIRADA_NODE_ENABLED,
        $WA_RETIRADA_NODE_URL;

    if (!$WA_RETIRADA_NODE_ENABLED) {
        return [false, 'API Node de retirada desativada'];
    }

    $telefoneLimpo = cleanPhone($telefone);

    if (strlen($telefoneLimpo) < 12) {
        return [false, 'Telefone inválido'];
    }

    $dados = [
        'numero' => $telefoneLimpo,
        'gaveta' => 'Principal (Única)',
        'codigo' => 'Retirada Concluída',
        'entrega_id' => (string)$entregaId
    ];

    $ch = curl_init($WA_RETIRADA_NODE_URL);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($dados),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json'
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5
    ]);

    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($err) {
        return [false, $err];
    }

    if ($code < 200 || $code >= 300) {
        return [false, "HTTP {$code}: {$res}"];
    }

    return [true, $res ?: 'OK'];
}
