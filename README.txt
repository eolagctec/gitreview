INTELIBOX - ESTRUTURA ATUALIZADA

ARQUIVOS
--------
index.php
    Interface do entregador + página pública do morador.

admin.php
    Painel administrativo separado.

api.php
    APIs de condomínio, entrega, ESP32, MQTT, logs e geolocalização.

includes/config.php
    Configurações de banco, MQTT, WhatsApp e parâmetros de GPS.

includes/database.php
    Conexão PDO.

includes/helpers.php
    Funções auxiliares.

includes/mqtt.php
    Publicação MQTT.

whatsapp/WhatsApp.php
    Integrações WhatsApp.

COMPORTAMENTO DA GEOLOCALIZAÇÃO
--------------------------------
Por padrão:
    VALIDAR_GEOLOCALIZACAO = 0

Isso significa:
    - o morador não precisa fornecer GPS;
    - a abertura é autorizada sem conferir distância.

No admin.php:
    Geolocalização -> Ativar

Depois:
    - GPS passa a ser exigido;
    - precisão máxima é conferida;
    - distância até o condomínio é conferida.

Os valores padrão são:
    raio = 100 metros
    precisão máxima = 100 metros

COMPORTAMENTO DA ENTREGA
------------------------
1. Entregador registra a entrega.
2. Sistema cria a entrega como PROCESSANDO.
3. Servidor publica abrir|ID no MQTT.
4. ESP32 processa.
5. ESP32 envia ENTREGA_CONFIRMADA|ID.
6. api.php?acao=confirmar_entrega_esp marca ENTREGUE.
7. Somente depois da confirmação do ESP32 é tratada a notificação de retirada.
8. Confirmações repetidas não geram novo WhatsApp.

IMPORTANTE
----------
O pacote foi feito para trabalhar com as tabelas existentes:
    condominios
    moradores
    entregas_box

O api.php cria/migra automaticamente:
    logs_box
    abertura_tokens
    configuracoes_box

E adiciona em entregas_box, se ainda não existirem:
    whatsapp_retirada_enviado
    whatsapp_retirada_em
    whatsapp_retirada_status
    whatsapp_retirada_resposta

SEGURANÇA
---------
As credenciais MQTT que apareceram anteriormente na conversa devem ser
consideradas comprometidas. Gere uma nova senha no HiveMQ e coloque-a
em includes/config.php.

ACESSO
------
Entregador:
    /index.php

Admin:
    /admin.php

Morador:
    /index.php?abrir=TOKEN

Se você usa URL individual por condomínio:
    /index.php?c=3

REQUISITO
---------
PHP com PDO_MYSQL e cURL habilitados.]]]]asdd
