<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/mqtt.php';
require_once __DIR__ . '/whatsapp/WhatsApp.php';

/* ------------------------------------------------------------
   Tabelas e migrações automáticas
------------------------------------------------------------ */

try {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS logs_box(
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            evento VARCHAR(100) NOT NULL,
            mensagem TEXT NULL,
            status VARCHAR(40) NULL,
            criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            INDEX idx_log(criado_em)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS abertura_tokens(
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            token_hash CHAR(64) NOT NULL,
            entrega_id INT UNSIGNED NOT NULL,
            condominio_id INT UNSIGNED NOT NULL,
            latitude DOUBLE NOT NULL,
            longitude DOUBLE NOT NULL,
            expira_em DATETIME NOT NULL,
            usos INT UNSIGNED NOT NULL DEFAULT 0,
            abertura_em DATETIME NULL,
            abertura_latitude DOUBLE NULL,
            abertura_longitude DOUBLE NULL,
            distancia_metros DOUBLE NULL,
            retirada_em DATETIME NULL,
            PRIMARY KEY(id),
            UNIQUE KEY uq_token(token_hash),
            KEY idx_entrega(entrega_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS configuracoes_box(
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            chave VARCHAR(100) NOT NULL,
            valor TEXT NULL,
            atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(id),
            UNIQUE KEY uq_config_chave(chave)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    if (tableExists($pdo, 'entregas_box')) {
        $alteracoes = [
            'whatsapp_retirada_enviado' =>
                "ALTER TABLE entregas_box
                 ADD COLUMN whatsapp_retirada_enviado TINYINT(1) NOT NULL DEFAULT 0",

            'whatsapp_retirada_em' =>
                "ALTER TABLE entregas_box
                 ADD COLUMN whatsapp_retirada_em DATETIME NULL",

            'whatsapp_retirada_status' =>
                "ALTER TABLE entregas_box
                 ADD COLUMN whatsapp_retirada_status VARCHAR(40) NULL",

            'whatsapp_retirada_resposta' =>
                "ALTER TABLE entregas_box
                 ADD COLUMN whatsapp_retirada_resposta TEXT NULL"
        ];

        foreach ($alteracoes as $coluna => $sql) {
            if (!columnExists($pdo, 'entregas_box', $coluna)) {
                $pdo->exec($sql);
            }
        }
    }

    if (obterConfig($pdo, 'VALIDAR_GEOLOCALIZACAO', null) === null) {
        salvarConfig($pdo, 'VALIDAR_GEOLOCALIZACAO', '0');
    }

    if (obterConfig($pdo, 'RAIO_METROS', null) === null) {
        global $RAIO_METROS_PADRAO;
        salvarConfig($pdo, 'RAIO_METROS', (string)$RAIO_METROS_PADRAO);
    }

    if (obterConfig($pdo, 'ACCURACY_MAX_METROS', null) === null) {
        global $ACCURACY_MAX_METROS_PADRAO;
        salvarConfig(
            $pdo,
            'ACCURACY_MAX_METROS',
            (string)$ACCURACY_MAX_METROS_PADRAO
        );
    }

} catch (Throwable $e) {
    logBox(
        $pdo,
        'ERRO_INICIALIZACAO',
        $e->getMessage(),
        'ERRO'
    );
}

$acao = $_GET['acao'] ?? '';

/* ------------------------------------------------------------
   Condomínios
------------------------------------------------------------ */

if ($acao === 'buscar_condominios') {
    try {
        $s = $pdo->query(
            'SELECT id,nome FROM condominios ORDER BY nome'
        );

        jsonOut($s->fetchAll());

    } catch (Throwable $e) {
        jsonOut([
            'ok' => false,
            'erro' => $e->getMessage()
        ], 500);
    }
}

if ($acao === 'buscar_blocos') {
    $id = (int)($_GET['condominio_id'] ?? 0);

    $s = $pdo->prepare(
        "SELECT DISTINCT bloco
         FROM moradores
         WHERE condominio_id=?
           AND bloco IS NOT NULL
           AND bloco<>''
         ORDER BY bloco"
    );

    $s->execute([$id]);

    jsonOut(
        array_column($s->fetchAll(), 'bloco')
    );
}

if ($acao === 'buscar_apartamentos') {
    $id = (int)($_GET['condominio_id'] ?? 0);
    $b = trim($_GET['bloco'] ?? '');

    if ($b !== '') {
        $s = $pdo->prepare(
            "SELECT DISTINCT apartamento
             FROM moradores
             WHERE condominio_id=? AND bloco=?
             ORDER BY apartamento"
        );

        $s->execute([$id, $b]);

    } else {
        $s = $pdo->prepare(
            "SELECT DISTINCT apartamento
             FROM moradores
             WHERE condominio_id=?
             ORDER BY apartamento"
        );

        $s->execute([$id]);
    }

    jsonOut(
        array_column($s->fetchAll(), 'apartamento')
    );
}

if ($acao === 'buscar_responsavel') {
    $id = (int)($_GET['condominio_id'] ?? 0);
    $b = trim($_GET['bloco'] ?? '');
    $a = trim($_GET['apartamento'] ?? '');

    $s = $pdo->prepare(
        "SELECT id,nome_responsavel,telefone_whatsapp,
                latitude_condominio,longitude_condominio
         FROM moradores
         WHERE condominio_id=?
           AND apartamento=?
           AND (
                bloco=?
                OR (
                    ?=''
                    AND (bloco IS NULL OR bloco='')
                )
           )
         ORDER BY id
         LIMIT 1"
    );

    $s->execute([$id, $a, $b, $b]);
    $r = $s->fetch();

    if (!$r) {
        jsonOut([
            'ok' => false,
            'nome' => 'Não cadastrado'
        ]);
    }

    jsonOut([
        'ok' => true,
        'nome' => $r['nome_responsavel'],
        'telefone' => $r['telefone_whatsapp'],
        'latitude' => $r['latitude_condominio'],
        'longitude' => $r['longitude_condominio']
    ]);
}

/* ------------------------------------------------------------
   Registrar entrega
   ------------------------------------------------------------ */

if ($acao === 'registrar_entrega') {
    $cid = (int)($_POST['condominio_id'] ?? 0);
    $b = trim($_POST['bloco'] ?? '');
    $a = trim($_POST['apartamento'] ?? '');
    $empresa = trim($_POST['empresa'] ?? '');

    if (!$cid || !$a || !$empresa) {
        jsonOut([
            'ok' => false,
            'erro' => 'Dados incompletos.'
        ], 400);
    }

    try {
        $s = $pdo->prepare(
            "SELECT nome_responsavel,telefone_whatsapp,
                    latitude_condominio,longitude_condominio
             FROM moradores
             WHERE condominio_id=?
               AND apartamento=?
               AND (
                    bloco=?
                    OR (
                        ?=''
                        AND (bloco IS NULL OR bloco='')
                    )
               )
             ORDER BY id
             LIMIT 1"
        );

        $s->execute([$cid, $a, $b, $b]);
        $m = $s->fetch();

        if (!$m) {
            jsonOut([
                'ok' => false,
                'erro' => 'Morador não encontrado.'
            ], 404);
        }

        $s = $pdo->prepare(
            "INSERT INTO entregas_box
             (condominio_id,bloco,apartamento,empresa,status,criado_em)
             VALUES(?,?,?,?, 'PROCESSANDO',NOW())"
        );

        $s->execute([
            $cid,
            $b,
            $a,
            $empresa
        ]);

        $eid = (int)$pdo->lastInsertId();

        $token = tokenNew();
        $hash = tokenHash($token);

        $exp = date(
            'Y-m-d H:i:s',
            time() + ((int)$TOKEN_MINUTOS * 60)
        );

        $s = $pdo->prepare(
            "INSERT INTO abertura_tokens
             (token_hash,entrega_id,condominio_id,
              latitude,longitude,expira_em)
             VALUES(?,?,?,?,?,?)"
        );

        $s->execute([
            $hash,
            $eid,
            $cid,
            (float)$m['latitude_condominio'],
            (float)$m['longitude_condominio'],
            $exp
        ]);

        $link =
            rtrim($PUBLIC_BASE_URL, '/') .
            '/index.php?abrir=' .
            $token;

        /*
         * IMPORTANTE:
         * Nenhum WhatsApp é enviado aqui.
         * O envio fica vinculado à confirmação final do ESP32.
         */

        logBox(
            $pdo,
            'ENTREGA_REGISTRADA',
            "#{$eid} {$empresa} {$b} {$a}",
            'PROCESSANDO'
        );

        logBox(
            $pdo,
            'LINK_ABERTURA',
            "Entrega #{$eid} expira {$exp} - {$link}",
            'AGUARDANDO_ESP32'
        );

        jsonOut([
            'ok' => true,
            'id' => $eid,
            'nome' => $m['nome_responsavel'],
            'link' => $link,
            'whatsapp' => false,
            'whatsapp_msg' =>
                'WhatsApp será tratado após a confirmação do ESP32.'
        ]);

    } catch (Throwable $e) {
        logBox(
            $pdo,
            'ERRO_REGISTRAR_ENTREGA',
            $e->getMessage(),
            'ERRO'
        );

        jsonOut([
            'ok' => false,
            'erro' => $e->getMessage()
        ], 500);
    }
}

/* ------------------------------------------------------------
   Atualizar status
------------------------------------------------------------ */

if ($acao === 'atualizar_entrega') {
    $id = (int)($_POST['id'] ?? 0);
    $status = trim($_POST['status'] ?? '');

    $permitidos = [
        'PROCESSANDO',
        'BOX_CHEIO',
        'ABRINDO',
        'QUEDA_PENDENTE',
        'QUEDA_CONFIRMADA',
        'ENTREGA_CONFIRMADA',
        'ENTREGUE',
        'ERRO'
    ];

    if (!$id || !in_array($status, $permitidos, true)) {
        jsonOut([
            'ok' => false,
            'erro' => 'Status inválido.'
        ], 400);
    }

    $s = $pdo->prepare(
        'UPDATE entregas_box SET status=? WHERE id=?'
    );

    $s->execute([$status, $id]);

    logBox(
        $pdo,
        'STATUS_ENTREGA',
        "#{$id} -> {$status}",
        $status
    );

    jsonOut(['ok' => true]);
}

/* ------------------------------------------------------------
   ESP32 - log
------------------------------------------------------------ */

if ($acao === 'registrar_log_esp32') {
    $evento = trim($_POST['evento'] ?? 'ESP32');
    $msg = trim($_POST['mensagem'] ?? '');
    $st = trim($_POST['status'] ?? '');

    logBox($pdo, $evento, $msg, $st);

    jsonOut(['ok' => true]);
}

/* ------------------------------------------------------------
   Admin - configuração ESP
------------------------------------------------------------ */

if ($acao === 'config_esp') {
    $cmd = trim($_POST['cmd'] ?? '');

    $allowed = [
        'ULTRASSOM_ON',
        'ULTRASSOM_OFF',
        'IGNORAR_BOX_CHEIO_ON',
        'IGNORAR_BOX_CHEIO_OFF'
    ];

    if (!in_array($cmd, $allowed, true)) {
        jsonOut([
            'ok' => false,
            'erro' => 'Comando inválido'
        ], 400);
    }

    [$ok, $msg] = publishBox(
        $TOPICO_CONFIG,
        $cmd
    );

    logBox(
        $pdo,
        'CONFIG_ESP',
        $cmd,
        $ok ? 'ENVIADO' : 'ERRO'
    );

    jsonOut([
        'ok' => $ok,
        'msg' => $msg,
        'cmd' => $cmd
    ]);
}

if ($acao === 'teste_esp') {
    $cmd = trim($_POST['cmd'] ?? '');

    if (!in_array($cmd, ['GPIO', 'SENSORES'], true)) {
        jsonOut([
            'ok' => false,
            'erro' => 'Teste inválido'
        ], 400);
    }

    [$ok, $msg] = publishBox(
        $TOPICO_TESTE,
        $cmd
    );

    logBox(
        $pdo,
        'TESTE_ESP',
        $cmd,
        $ok ? 'ENVIADO' : 'ERRO'
    );

    jsonOut([
        'ok' => $ok,
        'msg' => $msg
    ]);
}

/* ------------------------------------------------------------
   Logs
------------------------------------------------------------ */

if ($acao === 'logs') {
    $s = $pdo->query(
        "SELECT id,evento,mensagem,status,criado_em
         FROM logs_box
         ORDER BY id DESC
         LIMIT 300"
    );

    jsonOut($s->fetchAll());
}

/* ------------------------------------------------------------
   Admin - geolocalização
------------------------------------------------------------ */

if ($acao === 'buscar_config_geolocalizacao') {
    $ativo = (int)obterConfig(
        $pdo,
        'VALIDAR_GEOLOCALIZACAO',
        '0'
    );

    $raio = (float)obterConfig(
        $pdo,
        'RAIO_METROS',
        (string)$RAIO_METROS_PADRAO
    );

    $accuracy = (float)obterConfig(
        $pdo,
        'ACCURACY_MAX_METROS',
        (string)$ACCURACY_MAX_METROS_PADRAO
    );

    jsonOut([
        'ok' => true,
        'ativo' => $ativo,
        'raio' => $raio,
        'accuracy' => $accuracy
    ]);
}

if ($acao === 'config_geolocalizacao') {
    $ativo = (int)($_POST['ativo'] ?? 0);

    if (!in_array($ativo, [0, 1], true)) {
        jsonOut([
            'ok' => false,
            'erro' => 'Valor inválido.'
        ], 400);
    }

    salvarConfig(
        $pdo,
        'VALIDAR_GEOLOCALIZACAO',
        (string)$ativo
    );

    logBox(
        $pdo,
        'CONFIG_GEOLOCALIZACAO',
        $ativo
            ? 'Validação por geolocalização ativada'
            : 'Validação por geolocalização desativada',
        $ativo ? 'ATIVADA' : 'DESATIVADA'
    );

    jsonOut([
        'ok' => true,
        'ativo' => $ativo
    ]);
}

/* ------------------------------------------------------------
   Publicar comando
------------------------------------------------------------ */

if ($acao === 'publicar_comando') {
    $cmd = trim($_POST['cmd'] ?? '');

    if ($cmd === '' || strlen($cmd) > 120) {
        jsonOut([
            'ok' => false,
            'msg' => 'Comando inválido.'
        ], 400);
    }

    if (
        !preg_match('/^abrir\|\d+$/', $cmd) &&
        !preg_match('/^abrir_morador\|\d+$/', $cmd)
    ) {
        jsonOut([
            'ok' => false,
            'msg' => 'Comando não permitido.'
        ], 400);
    }

    [$ok, $msg] = publishBox(
        $TOPICO_COMANDO,
        $cmd
    );

    logBox(
        $pdo,
        'COMANDO_MQTT',
        $cmd,
        $ok ? 'ENVIADO' : 'ERRO'
    );

    jsonOut([
        'ok' => $ok,
        'msg' => $msg
    ]);
}

/* ------------------------------------------------------------
   ESP32 -> confirmação final da entrega
------------------------------------------------------------ */

if ($acao === 'confirmar_entrega_esp') {
    $id = (int)($_POST['id'] ?? 0);

    if (!$id) {
        jsonOut([
            'ok' => false,
            'erro' => 'ID inválido'
        ], 400);
    }

    try {
        $s = $pdo->prepare(
            "SELECT *
             FROM entregas_box
             WHERE id=?
             LIMIT 1"
        );

        $s->execute([$id]);
        $entrega = $s->fetch();

        if (!$entrega) {
            jsonOut([
                'ok' => false,
                'erro' => 'Entrega não encontrada'
            ], 404);
        }

        if ($entrega['status'] === 'BOX_CHEIO') {
            jsonOut([
                'ok' => false,
                'erro' => 'Entrega bloqueada por BOX_CHEIO'
            ], 409);
        }

        /*
         * Idempotência:
         * se o ESP32 repetir a confirmação, não envia WhatsApp novamente.
         */
        $jaEntregue = $entrega['status'] === 'ENTREGUE';

        $pdo->beginTransaction();

        if (!$jaEntregue) {
            $s = $pdo->prepare(
                "UPDATE entregas_box
                 SET status='ENTREGUE'
                 WHERE id=?
                   AND status <> 'BOX_CHEIO'"
            );

            $s->execute([$id]);

            logBox(
                $pdo,
                'ENTREGA_FINALIZADA',
                "#{$id} confirmada pelo ESP32",
                'ENTREGUE'
            );
        }

        /*
         * Busca telefone diretamente na tabela moradores.
         * Não depende de telefone_morador existir em entregas_box.
         */
        $s = $pdo->prepare(
            "SELECT
                e.id,
                e.condominio_id,
                e.bloco,
                e.apartamento,
                e.empresa,
                e.status,
                m.nome_responsavel,
                m.telefone_whatsapp
             FROM entregas_box e
             LEFT JOIN moradores m
               ON m.condominio_id = e.condominio_id
              AND m.apartamento = e.apartamento
              AND (
                    m.bloco = e.bloco
                    OR (
                        e.bloco = ''
                        AND (m.bloco IS NULL OR m.bloco='')
                    )
              )
             WHERE e.id=?
             ORDER BY m.id
             LIMIT 1"
        );

        $s->execute([$id]);
        $dados = $s->fetch();

        $whatsapp = [
            'enviado' => false,
            'status' => 'DESATIVADO',
            'mensagem' => ''
        ];

        /*
         * O envio abaixo acontece SOMENTE depois que o banco
         * confirmou a entrega como ENTREGUE.
         */
        if (
            !$jaEntregue &&
            $dados &&
            columnExists(
                $pdo,
                'entregas_box',
                'whatsapp_retirada_enviado'
            )
        ) {
            $telefone = $dados['telefone_whatsapp'] ?? '';

            if ($telefone !== '') {
                [$waOk, $waMsg] =
                    enviarAvisoRetiradaNode(
                        $telefone,
                        (string)$id
                    );

                $statusWa =
                    $waOk
                        ? 'ENVIADO'
                        : 'ERRO';

                $s = $pdo->prepare(
                    "UPDATE entregas_box
                     SET whatsapp_retirada_enviado=?,
                         whatsapp_retirada_em=NOW(),
                         whatsapp_retirada_status=?,
                         whatsapp_retirada_resposta=?
                     WHERE id=?"
                );

                $s->execute([
                    $waOk ? 1 : 0,
                    $statusWa,
                    $waMsg,
                    $id
                ]);

                logBox(
                    $pdo,
                    'WHATSAPP_RETIRADA',
                    "#{$id} - {$waMsg}",
                    $statusWa
                );

                $whatsapp = [
                    'enviado' => $waOk,
                    'status' => $statusWa,
                    'mensagem' => $waMsg
                ];
            } else {
                logBox(
                    $pdo,
                    'WHATSAPP_RETIRADA',
                    "#{$id} sem telefone cadastrado",
                    'NAO_ENVIADO'
                );

                $s = $pdo->prepare(
                    "UPDATE entregas_box
                     SET whatsapp_retirada_enviado=0,
                         whatsapp_retirada_em=NOW(),
                         whatsapp_retirada_status='SEM_TELEFONE',
                         whatsapp_retirada_resposta='Telefone não cadastrado'
                     WHERE id=?"
                );

                $s->execute([$id]);

                $whatsapp = [
                    'enviado' => false,
                    'status' => 'SEM_TELEFONE',
                    'mensagem' => 'Telefone não cadastrado'
                ];
            }
        } elseif ($jaEntregue) {
            $whatsapp = [
                'enviado' => false,
                'status' => 'JA_PROCESSADA',
                'mensagem' => 'Confirmação repetida; nenhum novo WhatsApp foi enviado.'
            ];
        }

        $pdo->commit();

        jsonOut([
            'ok' => true,
            'status' => 'ENTREGUE',
            'whatsapp' => $whatsapp
        ]);

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        logBox(
            $pdo,
            'ERRO_CONFIRMAR_ENTREGA',
            $e->getMessage(),
            'ERRO'
        );

        jsonOut([
            'ok' => false,
            'erro' => $e->getMessage()
        ], 500);
    }
}

/* ------------------------------------------------------------
   Morador - autorização de abertura
------------------------------------------------------------ */

if ($acao === 'autorizar_abertura') {
    $token = trim($_POST['token'] ?? '');
    $lat = (float)($_POST['latitude'] ?? 0);
    $lon = (float)($_POST['longitude'] ?? 0);
    $acc = (float)($_POST['accuracy'] ?? 9999);

    if (!$token) {
        jsonOut([
            'ok' => false,
            'erro' => 'Token inválido.'
        ], 400);
    }

    $h = tokenHash($token);

    $s = $pdo->prepare(
        "SELECT
            t.*,
            e.bloco,
            e.apartamento,
            e.status
         FROM abertura_tokens t
         JOIN entregas_box e
           ON e.id=t.entrega_id
         WHERE t.token_hash=?
         LIMIT 1"
    );

    $s->execute([$h]);
    $t = $s->fetch();

    if (!$t) {
        jsonOut([
            'ok' => false,
            'erro' => 'Link inválido.'
        ], 403);
    }

    if (strtotime($t['expira_em']) < time()) {
        jsonOut([
            'ok' => false,
            'erro' => 'Este link expirou.'
        ], 403);
    }

    if ($t['abertura_em'] !== null) {
        jsonOut([
            'ok' => false,
            'erro' => 'Este link já foi utilizado.'
        ], 409);
    }

    if ($t['status'] === 'ENTREGUE') {
        jsonOut([
            'ok' => false,
            'erro' => 'Esta entrega já foi finalizada.'
        ], 409);
    }

    if ($t['status'] === 'BOX_CHEIO') {
        jsonOut([
            'ok' => false,
            'erro' => 'A abertura está bloqueada porque o Box está cheio.'
        ], 409);
    }

    $validarGeo = (int)obterConfig(
        $pdo,
        'VALIDAR_GEOLOCALIZACAO',
        '0'
    );

    $raio = (float)obterConfig(
        $pdo,
        'RAIO_METROS',
        (string)$RAIO_METROS_PADRAO
    );

    $accuracyMax = (float)obterConfig(
        $pdo,
        'ACCURACY_MAX_METROS',
        (string)$ACCURACY_MAX_METROS_PADRAO
    );

    $d = null;

    if ($validarGeo === 1) {

        if (!$lat || !$lon) {
            jsonOut([
                'ok' => false,
                'erro' => 'Localização inválida.'
            ], 400);
        }

        if ($acc > $accuracyMax) {
            jsonOut([
                'ok' => false,
                'erro' =>
                    'Precisão do GPS insuficiente.'
            ], 403);
        }

        $d = distanciaM(
            $lat,
            $lon,
            (float)$t['latitude'],
            (float)$t['longitude']
        );

        if ($d > $raio) {
            jsonOut([
                'ok' => false,
                'erro' =>
                    'Você está a ' .
                    round($d) .
                    ' m do condomínio. ' .
                    'A abertura exige até ' .
                    intval($raio) .
                    ' m.'
            ], 403);
        }

    } else {
        /*
         * Modo implantação:
         * GPS não é utilizado para autorizar a abertura.
         */
        $lat = 0;
        $lon = 0;
        $acc = 9999;
    }

    $payload =
        'abrir_morador|' .
        $t['entrega_id'];

    [$ok, $err] = publishBox(
        $TOPICO_COMANDO,
        $payload
    );

    if (!$ok) {
        logBox(
            $pdo,
            'ERRO_COMANDO_MORADOR',
            $err,
            'ERRO'
        );

        jsonOut([
            'ok' => false,
            'erro' =>
                'Não foi possível comunicar com o Box.'
        ], 503);
    }

    $s = $pdo->prepare(
        "UPDATE abertura_tokens
         SET usos=usos+1,
             abertura_em=NOW(),
             abertura_latitude=?,
             abertura_longitude=?,
             distancia_metros=?
         WHERE id=? AND abertura_em IS NULL"
    );

    $s->execute([
        $validarGeo ? $lat : null,
        $validarGeo ? $lon : null,
        $d,
        $t['id']
    ]);

    $s = $pdo->prepare(
        "UPDATE entregas_box
         SET status=?
         WHERE id=?
           AND status NOT IN ('ENTREGUE','BOX_CHEIO')"
    );

    $s->execute([
        'ABRINDO',
        $t['entrega_id']
    ]);

    logBox(
        $pdo,
        'ABERTURA_MORADOR',
        "Entrega #{$t['entrega_id']} autorizada" .
        (
            $validarGeo
                ? " a " . round((float)$d) . "m"
                : " - GPS desativado"
        ),
        'ABRINDO'
    );

    jsonOut([
        'ok' => true,
        'distancia' => $d,
        'geolocalizacao' => $validarGeo === 1
    ]);
}

jsonOut([
    'ok' => false,
    'erro' => 'Ação não encontrada.'
], 404);
