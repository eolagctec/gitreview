php
<?php

// ============================================================
// INTELIBOX - BACKEND ACOES
// ============================================================

header('Content-Type: application/json; charset=utf-8');

mysqli_report(MYSQLI_REPORT_OFF);


// ============================================================
// FUNÇÃO DE RESPOSTA JSON
// ============================================================

function resposta($dados, $codigo = 200)
{
    http_response_code($codigo);

    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}


// ============================================================
// CONEXÃO
// ============================================================

$conn = new mysqli(
    "localhost",
    "root",
    "",
    "intelibox"
);

if ($conn->connect_error) {

    resposta(
        [
            "status" => "erro",
            "msg" =>
                "Falha na conexão com o banco de dados.",
            "sql_erro" =>
                $conn->connect_error
        ],
        500
    );

}

$conn->set_charset("utf8mb4");


// ============================================================
// AÇÃO
// ============================================================

$acao =
    isset($_GET['acao'])
        ? trim($_GET['acao'])
        : '';


// ============================================================
// FUNÇÕES
// ============================================================

function obterCondominio($conn, $condominio_id)
{

    $condominio_id =
        (int)$condominio_id;

    if ($condominio_id <= 0) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Condomínio não informado."
            ],
            400
        );

    }


    $stmt =
        $conn->prepare(
            "
            SELECT
                id,
                nome,
                latitude,
                longitude,
                raio_maximo_metros
            FROM condominios
            WHERE id = ?
            LIMIT 1
            "
        );


    if (!$stmt) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Erro ao preparar consulta do condomínio.",
                "sql_erro" =>
                    $conn->error
            ],
            500
        );

    }


    $stmt->bind_param(
        "i",
        $condominio_id
    );

    $stmt->execute();

    $resultado =
        $stmt->get_result();


    if (
        !$resultado ||
        $resultado->num_rows === 0
    ) {

        $stmt->close();

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Condomínio não encontrado."
            ],
            404
        );

    }


    $dados =
        $resultado->fetch_assoc();

    $stmt->close();


    return $dados;
}


// ============================================================
// LISTAR BLOCOS
// ============================================================

if ($acao === 'listar_blocos') {

    $condominio_id =
        (int)($_POST['condominio_id'] ?? 0);


    if ($condominio_id <= 0) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
						"Condomínio não informado."
            ],
            400
        );

    }


    obterCondominio(
        $conn,
        $condominio_id
    );


    $stmt =
        $conn->prepare(
            "
            SELECT DISTINCT bloco
            FROM moradores
            WHERE condominio_id = ?
              AND bloco IS NOT NULL
              AND TRIM(bloco) <> ''
              AND bloco <> 'Sem Bloco'
            ORDER BY bloco
            "
        );


    if (!$stmt) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Erro ao buscar blocos.",
                "sql_erro" =>
                    $conn->error
            ],
            500
        );

    }


    $stmt->bind_param(
        "i",
        $condominio_id
    );

    $stmt->execute();

    $resultado =
        $stmt->get_result();


    $blocos = [];


    if ($resultado) {

        while (
            $row =
                $resultado->fetch_assoc()
        ) {

            $blocos[] =
                $row['bloco'];

        }

    }


    $stmt->close();


    echo json_encode(
        $blocos,
        JSON_UNESCAPED_UNICODE
    );

    $conn->close();

    exit;
}


// ============================================================
// LISTAR APARTAMENTOS
// ============================================================

if ($acao === 'listar_apartamentos') {

    $condominio_id =
        (int)($_POST['condominio_id'] ?? 0);

    $bloco =
        trim($_POST['bloco'] ?? '');


    if ($condominio_id <= 0) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Condomínio não informado."
            ],
            400
        );

    }


    if ($bloco === '') {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Bloco não informado."
            ],
            400
        );

    }


    obterCondominio(
        $conn,
        $condominio_id
    );


    $stmt =
        $conn->prepare(
            "
            SELECT DISTINCT apartamento
            FROM moradores
            WHERE condominio_id = ?
              AND bloco = ?
              AND apartamento IS NOT NULL
              AND TRIM(apartamento) <> ''
            ORDER BY
                CAST(apartamento AS UNSIGNED),
                apartamento
            "
        );


    if (!$stmt) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Erro ao buscar apartamentos.",
                "sql_erro" =>
                    $conn->error
            ],
            500
        );

    }


    $stmt->bind_param(
        "is",
        $condominio_id,
        $bloco
    );

    $stmt->execute();

    $resultado =
        $stmt->get_result();


    $apartamentos = [];


    if ($resultado) {

        while (
            $row =
                $resultado->fetch_assoc()
        ) {

            $apartamentos[] =
                $row['apartamento'];

        }

    }


    $stmt->close();


    echo json_encode(
        $apartamentos,
        JSON_UNESCAPED_UNICODE
    );

    $conn->close();

    exit;
}


// ============================================================
// VALIDAR MORADOR
// ============================================================

if ($acao === 'validar_morador') {

    $condominio_id =
        (int)($_POST['condominio_id'] ?? 0);

    $bloco =
        trim($_POST['bloco'] ?? '');

    $apartamento =
        trim($_POST['apartamento'] ?? '');


    if ($condominio_id <= 0) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Condomínio não informado."
            ],
            400
        );

    }


    if ($apartamento === '') {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Apartamento inválido ou não informado."
            ],
            400
        );

    }


    obterCondominio(
        $conn,
        $condominio_id
    );


    $stmt =
        $conn->prepare(
            "
            SELECT
                id,
                nome_responsavel,
                telefone_whatsapp,
                bloco,
                apartamento
            FROM moradores
            WHERE condominio_id = ?
              AND bloco = ?
              AND apartamento = ?
            LIMIT 1
            "
        );


    if (!$stmt) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Erro ao validar morador.",
                "sql_erro" =>
                    $conn->error
            ],
            500
        );

    }


    $stmt->bind_param(
        "iss",
        $condominio_id,
        $bloco,
        $apartamento
    );

    $stmt->execute();

    $resultado =
        $stmt->get_result();


    if (
        !$resultado ||
        $resultado->num_rows === 0
    ) {

        $stmt->close();

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Morador não encontrado para este condomínio, bloco e apartamento."
            ],
            404
        );

    }


    $morador =
        $resultado->fetch_assoc();

    $stmt->close();


    resposta(
        [
            "status" => "sucesso",
            "id" => (int)$morador['id'],
            "nome" =>
                $morador['nome_responsavel'],
            "telefone" =>
                $morador['telefone_whatsapp'],
            "bloco" =>
                $morador['bloco'],
            "apartamento" =>
                $morador['apartamento']
        ]
    );
}


// ============================================================
// VALIDAR GEOLOCALIZAÇÃO
// ============================================================

if ($acao === 'validar_geolocalizacao') {

    $condominio_id =
        (int)($_POST['condominio_id'] ?? 0);

    $latitude =
        (float)($_POST['latitude'] ?? 0);

    $longitude =
        (float)($_POST['longitude'] ?? 0);


    if ($condominio_id <= 0) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Condomínio não informado."
            ],
            400
        );

    }


    if (
        $latitude == 0 ||
        $longitude == 0
    ) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Localização inválida."
            ],
            400
        );

    }


    $condominio =
        obterCondominio(
            $conn,
            $condominio_id
        );


    $lat1 =
        (float)$condominio['latitude'];

    $lon1 =
        (float)$condominio['longitude'];

    $raio =
        !empty(
            $condominio['raio_maximo_metros']
        )
        ? (float)$condominio['raio_maximo_metros']
        : 100;


    // Nunca permitir mais de 100 metros.
    $raio =
        min(100, $raio);


    // Fórmula Haversine.
    $earth =
        6371000;


    $dLat =
        deg2rad(
            $latitude - $lat1
        );

    $dLon =
        deg2rad(
            $longitude - $lon1
        );


    $a =
        sin($dLat / 2) *
        sin($dLat / 2) +

        cos(deg2rad($lat1)) *
        cos(deg2rad($latitude)) *
        sin($dLon / 2) *
        sin($dLon / 2);


    $c =
        2 *
        atan2(
            sqrt($a),
            sqrt(1 - $a)
        );


    $distancia =
        $earth * $c;


    if ($distancia > $raio) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Você está fora do raio permitido para retirada.",
                "distancia_metros" =>
                    round($distancia, 2),
                "raio_permitido" =>
                    $raio
            ],
            403
        );

    }


    resposta(
        [
            "status" => "sucesso",
            "msg" =>
                "Localização validada.",
            "distancia_metros" =>
                round($distancia, 2),
            "raio_permitido" =>
                $raio
        ]
    );
}


// ============================================================
// PROCESSAR ENTREGA
// ============================================================

if ($acao === 'processar_entrega') {

    $condominio_id =
        (int)($_POST['condominio_id'] ?? 0);

    $empresa =
        trim($_POST['empresa'] ?? '');

    $bloco =
        trim($_POST['bloco'] ?? '');

    $apartamento =
        trim($_POST['apartamento'] ?? '');

    $latitude =
        (float)($_POST['latitude'] ?? 0);

    $longitude =
        (float)($_POST['longitude'] ?? 0);

    $distancia_enviada =
        (float)($_POST['distancia'] ?? 0);

    $acao_comando =
        trim($_POST['comando'] ?? 'abrir');


    // --------------------------------------------------------
    // Validações
    // --------------------------------------------------------

    if ($condominio_id <= 0) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Condomínio não informado."
            ],
            400
        );

    }


    if ($empresa === '') {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Empresa não informada."
            ],
            400
        );

    }


    if ($apartamento === '') {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Apartamento inválido ou não informado."
            ],
            400
        );

    }


    if ($bloco === '') {

        $bloco = 'Sem Bloco';

    }


    // --------------------------------------------------------
    // Valida condomínio
    // --------------------------------------------------------

    $condominio =
        obterCondominio(
            $conn,
            $condominio_id
        );


    // --------------------------------------------------------
    // Confirma que o apartamento realmente pertence
    // ao condomínio e ao bloco informado
    // --------------------------------------------------------

    $stmt =
        $conn->prepare(
            "
            SELECT
                id,
                nome_responsavel,
                telefone_whatsapp
            FROM moradores
            WHERE condominio_id = ?
              AND bloco = ?
              AND apartamento = ?
            LIMIT 1
            "
        );


    if (!$stmt) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Erro ao validar apartamento.",
                "sql_erro" =>
                    $conn->error
            ],
            500
        );

    }


    $stmt->bind_param(
        "iss",
        $condominio_id,
        $bloco,
        $apartamento
    );

    $stmt->execute();

    $resultado =
        $stmt->get_result();


    if (
        !$resultado ||
        $resultado->num_rows === 0
    ) {

        $stmt->close();

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Apartamento inválido para este condomínio/bloco."
            ],
            404
        );

    }


    $morador =
        $resultado->fetch_assoc();

    $stmt->close();


    // --------------------------------------------------------
    // Validação obrigatória de GPS
    // --------------------------------------------------------

    if (
        $latitude == 0 ||
        $longitude == 0
    ) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Localização não informada."
            ],
            403
        );

    }


    // --------------------------------------------------------
    // Calcula novamente no servidor
    // Nunca confiar somente no JavaScript.
    // --------------------------------------------------------

    $lat1 =
        (float)$condominio['latitude'];

    $lon1 =
        (float)$condominio['longitude'];


    $raio =
        !empty(
            $condominio['raio_maximo_metros']
        )
        ? (float)$condominio['raio_maximo_metros']
        : 100;


    $raio =
        min(100, $raio);


    $earth =
        6371000;


    $dLat =
        deg2rad(
            $latitude - $lat1
        );

    $dLon =
        deg2rad(
            $longitude - $lon1
        );


    $a =
        sin($dLat / 2) *
        sin($dLat / 2) +

        cos(deg2rad($lat1)) *
        cos(deg2rad($latitude)) *
        sin($dLon / 2) *
        sin($dLon / 2);


    $c =
        2 *
        atan2(
            sqrt($a),
            sqrt(1 - $a)
        );


    $distancia_real =
        $earth * $c;


    if ($distancia_real > $raio) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Retirada bloqueada. O dispositivo está fora do raio permitido.",
                "distancia_metros" =>
                    round($distancia_real, 2),
                "raio_permitido" =>
                    $raio
            ],
            403
        );

    }


    // --------------------------------------------------------
    // CONFIGURAÇÃO HIVEMQ
    // --------------------------------------------------------

    $cluster_id =
        "877bb85638df4b838c8dd98b125282cc";

    $hivemq_url =
        "https://" .
        $cluster_id .
        ".s1.eu.hivemq.cloud:8884/api/v1/publish";

    $api_user =
        "esp32";

    $api_pass =
        "10203040";


    $topico =
        "box/comando";


    $payload =
        json_encode(
            [
                "topic" =>
                    $topico,

                "payload" =>
                    base64_encode(
                        $acao_comando
                    ),

                "qos" =>
                    1
            ]
        );


    // --------------------------------------------------------
    // ENVIA COMANDO PARA O BOX
    // --------------------------------------------------------

    $ch =
        curl_init(
            $hivemq_url
        );


    curl_setopt(
        $ch,
        CURLOPT_RETURNTRANSFER,
        true
    );

    curl_setopt(
        $ch,
        CURLOPT_POST,
        true
    );

    curl_setopt(
        $ch,
        CURLOPT_POSTFIELDS,
        $payload
    );

    curl_setopt(
        $ch,
        CURLOPT_HTTPHEADER,
        [
            'Content-Type: application/json'
        ]
    );

    curl_setopt(
        $ch,
        CURLOPT_USERPWD,
        $api_user . ':' . $api_pass
    );

    curl_setopt(
        $ch,
        CURLOPT_SSL_VERIFYPEER,
        false
    );


    $response =
        curl_exec($ch);

    $http_code =
        curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );

    $curl_error =
        curl_error($ch);


    curl_close($ch);


    // --------------------------------------------------------
    // FALHA NO HIVEMQ
    // --------------------------------------------------------

    if (
        $response === false ||
        !in_array(
            $http_code,
            [200, 204],
            true
        )
    ) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "O Box está offline ou houve falha na API da Nuvem.",
                "codigo_http" =>
                    $http_code,
                "api_erro" =>
                    $curl_error,
                "api_retorno" =>
                    $response
            ],
            502
        );

    }


    // --------------------------------------------------------
    // GRAVA ENTREGA
    // --------------------------------------------------------

    $status_inicial =
        ($acao_comando === 'abrir')
        ? 'SIMULADO_OK'
        : 'AGUARDANDO';


    // IMPORTANTE:
    // Aqui usamos condominio_id.
    //
    // Caso sua tabela ainda NÃO tenha essa coluna,
    // execute o SQL enviado anteriormente.
    // --------------------------------------------------------

    $stmt =
        $conn->prepare(
            "
            INSERT INTO entregas_box
            (
                condominio_id,
                empresa,
                bloco,
                apartamento,
                status_queda,
                status_volume
            )
            VALUES
            (?, ?, ?, ?, ?, 'PENDENTE')
            "
        );


    if (!$stmt) {

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Não foi possível preparar a gravação da entrega.",
                "sql_erro" =>
                    $conn->error
            ],
            500
        );

    }


    $stmt->bind_param(
        "issss",
        $condominio_id,
        $empresa,
        $bloco,
        $apartamento,
        $status_inicial
    );


    if (!$stmt->execute()) {

        $erro_sql =
            $stmt->error;

        $stmt->close();

        resposta(
            [
                "status" => "erro",
                "msg" =>
                    "Falha ao gravar a entrega no banco de dados.",
                "sql_erro" =>
                    $erro_sql
            ],
            500
        );

    }


    $entrega_id =
        $conn->insert_id;


    $stmt->close();


    // --------------------------------------------------------
    // SUCESSO
    // --------------------------------------------------------

    resposta(
        [
            "status" => "sucesso",

            "msg" =>
                "Entrega registrada! Comando '" .
                $acao_comando .
                "' enviado ao Box com sucesso.",

            "entrega_id" =>
                $entrega_id,

            "condominio_id" =>
                $condominio_id,

            "bloco" =>
                $bloco,

            "apartamento" =>
                $apartamento,

            "distancia_metros" =>
                round($distancia_real, 2)
        ]
    );
}


// ============================================================
// AÇÃO DESCONHECIDA
// ============================================================

resposta(
    [
        "status" => "erro",
        "msg" =>
            "Ação não informada ou desconhecida.",
        "acao_recebida" =>
            $acao
    ],
    400
);

?>
```
