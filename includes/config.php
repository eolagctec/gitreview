<?php
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

/*
 * INTELIBOX - CONFIGURAÇÃO
 *
 * IMPORTANTE:
 * Troque as credenciais abaixo pelas suas.
 * Como as credenciais MQTT foram expostas anteriormente na conversa,
 * recomenda-se gerar uma nova senha no HiveMQ.
 */

$dbHost = 'localhost';
$dbName = 'intelibox';
$dbUser = 'root';
$dbPass = '';

$mqttHost   = '877bb85638df4b838c8dd98b125282cc.s1.eu.hivemq.cloud';
$mqttPort   = 8883;
$mqttWsPort = 8884;
$mqttUser   = 'user_mqtt';
$mqttPass   = '@@MqttUser@@';

$TOPICO_COMANDO = 'box/comando';
$TOPICO_STATUS  = 'box/status';
$TOPICO_ALARME  = 'box/alarme';
$TOPICO_VOLUME  = 'box/volume';
$TOPICO_CONFIG  = 'box/config';
$TOPICO_TESTE   = 'box/teste';
$TOPICO_LOG     = 'box/log';

$PUBLIC_BASE_URL = 'localhost/esp32/';
$TOKEN_MINUTOS =720;

$WA_ENABLED = false;
$WA_PHONE_NUMBER_ID = 'COLOQUE_PHONE_NUMBER_ID';
$WA_TOKEN = 'COLOQUE_ACCESS_TOKEN';
$WA_TEMPLATE = 'box_all_in_one';
$WA_GRAPH_VERSION = 'v23.0';

/* Notificação opcional de retirada concluída via API Node local. */
$WA_RETIRADA_NODE_ENABLED = true;
$WA_RETIRADA_NODE_URL = 'http://localhost:3000/enviar-aviso';

$RAIO_METROS_PADRAO = 100.0;
$ACCURACY_MAX_METROS_PADRAO = 100.0;
