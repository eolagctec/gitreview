<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/config.php';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Box All in One - Admin</title>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<script src="https://unpkg.com/mqtt/dist/mqtt.min.js"></script>

<style>
:root{
    --primary:#172554;
    --blue:#2563eb;
    --green:#16a34a;
    --red:#dc2626;
    --yellow:#f59e0b;
    --dark:#0f172a;
    --bg:#eef2f7;
    --white:#fff;
    --muted:#64748b;
    --border:#e2e8f0
}
*{box-sizing:border-box}
body{
    margin:0;
    background:var(--bg);
    font-family:Arial,Helvetica,sans-serif;
    color:#172033
}
.app{
    width:min(1150px,94%);
    margin:18px auto
}
.header{
    background:#fff;
    border-radius:24px;
    padding:22px 24px;
    text-align:center;
    box-shadow:0 8px 30px #00000012
}
.header h1{
    margin:0;
    color:var(--primary);
    font-size:32px
}
.statusbar{
    margin:14px 0;
    background:#111827;
    color:#fff;
    border-radius:16px;
    padding:12px 16px;
    display:flex;
    gap:18px;
    justify-content:center;
    flex-wrap:wrap
}
.online{color:#4ade80;font-weight:900}
.offline{color:#f87171;font-weight:900}
.warn{color:#fbbf24;font-weight:900}
.adminCards{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(250px,1fr));
    gap:16px
}
.card{
    background:#fff;
    border:1px solid var(--border);
    border-radius:18px;
    padding:18px
}
.card h3{margin-top:0}
.big{
    font-size:25px;
    font-weight:900;
    margin:10px 0 15px
}
.actions{
    display:flex;
    flex-wrap:wrap;
    gap:8px
}
.btn{
    border:0;
    border-radius:13px;
    padding:13px 17px;
    font-size:15px;
    font-weight:800;
    color:#fff;
    cursor:pointer
}
.green{background:var(--green)}
.red{background:var(--red)}
.blue{background:var(--blue)}
.yellow{background:var(--yellow)}
.gray{background:#64748b}
.badge{
    display:inline-block;
    border-radius:999px;
    padding:6px 10px;
    font-weight:800;
    font-size:13px
}
.badge.green{background:#dcfce7;color:#166534}
.badge.red{background:#fee2e2;color:#991b1b}
.badge.yellow{background:#fef3c7;color:#92400e}
.badge.blue{background:#dbeafe;color:#1e40af}
.log{
    background:#020617;
    color:#d1fae5;
    border-radius:14px;
    padding:15px;
    max-height:500px;
    overflow:auto;
    font:13px/1.45 monospace
}
.log div{
    padding:7px 0;
    border-bottom:1px solid #1e293b
}
.modal{
    display:none;
    position:fixed;
    inset:0;
    background:#0009;
    z-index:50;
    place-items:center;
    padding:20px
}
.modal.show{display:grid}
.modalBox{
    background:#fff;
    border-radius:20px;
    padding:28px;
    width:min(520px,100%);
    text-align:center
}
.note{
    color:#64748b;
    font-size:13px;
    line-height:1.5
}
</style>
</head>

<body>
<div class="app">

<header class="header">
    <h1>Box All in One</h1>
    <small>Painel administrativo</small>
</header>

<div class="statusbar">
    <span>
        ESP32:
        <b id="esp" class="offline">Verificando...</b>
    </span>

    <span>
        MQTT:
        <b id="mq" class="offline">Desconectado</b>
    </span>

    <span>
        Ultrassom:
        <b id="ultra" class="warn">Verificando...</b>
    </span>

    <span>
        Box:
        <b id="boxState">Normal</b>
    </span>
</div>

<div class="adminCards">

<div class="card">
    <h3>ESP32</h3>

    <div id="aesp" class="big">
        Verificando...
    </div>

    <span id="lastSeen" class="badge blue">
        aguardando heartbeat
    </span>
</div>

<div class="card">
    <h3>Ultrassônicos</h3>

    <div id="aultra" class="big">
        ATIVOS
    </div>

    <div class="actions">
        <button class="btn green"
                onclick="setUltra(true)">
            Ativar
        </button>

        <button class="btn red"
                onclick="setUltra(false)">
            Desativar
        </button>
    </div>
</div>

<div class="card">
    <h3>BOX CHEIO</h3>

    <div id="acheio" class="big">
        NORMAL
    </div>

    <div class="actions">
        <button class="btn yellow"
                onclick="setIgnorar(true)">
            Ignorar cheio
        </button>

        <button class="btn gray"
                onclick="setIgnorar(false)">
            Voltar normal
        </button>
    </div>
</div>

<div class="card">
    <h3>Geolocalização</h3>

    <div id="ageo" class="big">
        Verificando...
    </div>

    <span id="geoBadge" class="badge blue">
        carregando
    </span>

    <p class="note">
        Quando ativada, o servidor exige localização,
        precisão e distância do condomínio antes de
        autorizar a abertura pelo morador.
    </p>

    <div class="actions">
        <button class="btn green"
                onclick="setGeo(true)">
            Ativar
        </button>

        <button class="btn red"
                onclick="setGeo(false)">
            Desativar
        </button>
    </div>

    <p id="geoConfig" class="note">
        Raio: -- m<br>
        Precisão máxima: -- m
    </p>
</div>

<div class="card">
    <h3>Testes</h3>

    <div class="actions">
        <button class="btn blue"
                onclick="teste('GPIO')">
            Testar GPIO
        </button>

        <button class="btn blue"
                onclick="teste('SENSORES')">
            Testar sensores
        </button>
    </div>
</div>

</div>

<h3>Monitor remoto do ESP32</h3>

<div id="logs" class="log">
    Carregando...
</div>

</div>

<div id="modal" class="modal">
<div class="modalBox">
    <h2 id="mt">Aviso</h2>
    <p id="mm"></p>

    <button class="btn blue"
            onclick="closeModal()">
        OK
    </button>
</div>
</div>

<script>
const CFG = {
    host: <?=json_encode($mqttHost)?>,
    port: <?=json_encode($mqttWsPort)?>,
    user: <?=json_encode($mqttUser)?>,
    pass: <?=json_encode($mqttPass)?>,

    status: <?=json_encode($TOPICO_STATUS)?>,
    alarm: <?=json_encode($TOPICO_ALARME)?>,
    vol: <?=json_encode($TOPICO_VOLUME)?>,
    log: <?=json_encode($TOPICO_LOG)?>
};

let mc=null;
let online=false;
let ultra=true;
let ignorarCheio=false;
let ultimoOnline=0;

function modal(t,m){
    document.getElementById('mt').textContent=t;
    document.getElementById('mm').textContent=m;
    document.getElementById('modal').classList.add('show');
}

function closeModal(){
    document.getElementById('modal').classList.remove('show');
}

async function api(url,opt){
    const r=await fetch(url,opt);
    return await r.json();
}

function mqttConnect(){

    if(typeof mqtt==='undefined'){
        return;
    }

    mc=mqtt.connect(
        'wss://'+CFG.host+':'+CFG.port+'/mqtt',
        {
            username:CFG.user,
            password:CFG.pass,
            clientId:'ADMIN-'+
                Math.random().toString(16).slice(2),
            clean:true,
            reconnectPeriod:1500,
            connectTimeout:10000
        }
    );

    mc.on('connect',()=>{

        mc.subscribe(
            [
                CFG.status,
                CFG.alarm,
                CFG.vol,
                CFG.log
            ],
            {qos:0}
        );

        document.getElementById('mq').textContent =
            'Conectado';

        document.getElementById('mq').className =
            'online';
    });

    mc.on('reconnect',()=>{
        document.getElementById('mq').textContent =
            'Reconectando...';

        document.getElementById('mq').className =
            'warn';
    });

    mc.on('offline',()=>{
        document.getElementById('mq').textContent =
            'Offline';

        document.getElementById('mq').className =
            'offline';
    });

    mc.on('message',(topic,payload)=>{
        rx(topic,payload.toString().trim());
    });
}

function rx(topic,payload){

    if(topic===CFG.status){

        if(payload==='ONLINE' ||
           payload==='Online'){

            online=true;
            ultimoOnline=Date.now();

            document.getElementById('esp')
                .textContent='ONLINE';

            document.getElementById('esp')
                .className='online';

            document.getElementById('aesp')
                .textContent='ONLINE';

            document.getElementById('lastSeen')
                .textContent='último sinal: agora';
        }

        if(payload==='OFFLINE' ||
           payload==='Offline'){

            online=false;

            document.getElementById('esp')
                .textContent='OFFLINE';

            document.getElementById('esp')
                .className='offline';

            document.getElementById('aesp')
                .textContent='OFFLINE';
        }

        if(payload==='ULTRASSOM_ON'){
            ultra=true;
            updateUltra();
        }

        if(payload==='ULTRASSOM_OFF'){
            ultra=false;
            updateUltra();
        }

        if(payload==='IGNORAR_BOX_CHEIO_ON'){
            ignorarCheio=true;
            updateCheio();
        }

        if(payload==='IGNORAR_BOX_CHEIO_OFF'){
            ignorarCheio=false;
            updateCheio();
        }

        if(payload==='BOX_CHEIO'){
            document.getElementById('boxState')
                .textContent='CHEIO';

            modal(
                'BOX CHEIO',
                'O Box está cheio.'
            );
        }
    }

    if(topic===CFG.alarm &&
       payload.indexOf('BOX_CHEIO')>=0){

        document.getElementById('boxState')
            .textContent='CHEIO';
    }
}

function updateUltra(){
    document.getElementById('ultra')
        .textContent=ultra?'ATIVOS':'DESATIVADOS';

    document.getElementById('aultra')
        .textContent=ultra?'ATIVOS':'DESATIVADOS';
}

function updateCheio(){
    document.getElementById('acheio')
        .textContent=ignorarCheio?'IGNORAR':'NORMAL';
}

async function setUltra(ativo){

    const fd=new FormData();

    fd.append(
        'cmd',
        ativo?'ULTRASSOM_ON':'ULTRASSOM_OFF'
    );

    const j=await api(
        'api.php?acao=config_esp',
        {
            method:'POST',
            body:fd
        }
    );

    if(j.ok){

        ultra=ativo;
        updateUltra();

        modal(
            'Configuração enviada',
            ativo
                ? 'Ultrassônicos ativados.'
                : 'Ultrassônicos desativados.'
        );

    }else{
        modal(
            'Erro',
            j.msg || j.erro || 'Falha ao enviar.'
        );
    }
}

async function setIgnorar(ativo){

    const fd=new FormData();

    fd.append(
        'cmd',
        ativo
            ? 'IGNORAR_BOX_CHEIO_ON'
            : 'IGNORAR_BOX_CHEIO_OFF'
    );

    const j=await api(
        'api.php?acao=config_esp',
        {
            method:'POST',
            body:fd
        }
    );

    if(j.ok){

        ignorarCheio=ativo;
        updateCheio();

        modal(
            'Modo BOX CHEIO',
            ativo
                ? 'Bloqueio de box cheio ignorado.'
                : 'Bloqueio de box cheio normal.'
        );

    }else{
        modal(
            'Erro',
            j.msg || j.erro || 'Falha ao enviar.'
        );
    }
}

async function teste(cmd){

    const fd=new FormData();
    fd.append('cmd',cmd);

    const j=await api(
        'api.php?acao=teste_esp',
        {
            method:'POST',
            body:fd
        }
    );

    modal(
        j.ok?'Comando enviado':'Erro',
        j.ok
            ? 'Comando enviado ao ESP32.'
            : (j.msg || j.erro || 'Falha.')
    );
}

async function carregarGeo(){

    try{

        const j=await api(
            'api.php?acao=buscar_config_geolocalizacao'
        );

        if(!j.ok){
            throw new Error(
                j.erro || 'Erro'
            );
        }

        atualizarGeo(
            Number(j.ativo)===1,
            j.raio,
            j.accuracy
        );

    }catch(e){

        document.getElementById('ageo')
            .textContent='ERRO';

        document.getElementById('geoBadge')
            .textContent='não disponível';
    }
}

function atualizarGeo(ativo,raio,accuracy){

    const titulo =
        document.getElementById('ageo');

    const badge =
        document.getElementById('geoBadge');

    const cfg =
        document.getElementById('geoConfig');

    if(ativo){

        titulo.textContent='ATIVADA';
        titulo.style.color='#16a34a';

        badge.textContent='GPS obrigatório';
        badge.className='badge green';

    }else{

        titulo.textContent='DESATIVADA';
        titulo.style.color='#dc2626';

        badge.textContent='Modo implantação';
        badge.className='badge red';
    }

    cfg.innerHTML =
        'Raio: '+Number(raio).toFixed(0)+' m<br>'+
        'Precisão máxima: '+
        Number(accuracy).toFixed(0)+' m';
}

async function setGeo(ativo){

    const fd=new FormData();

    fd.append(
        'ativo',
        ativo?'1':'0'
    );

    try{

        const j=await api(
            'api.php?acao=config_geolocalizacao',
            {
                method:'POST',
                body:fd
            }
        );

        if(!j.ok){

            modal(
                'Erro',
                j.erro || 'Não foi possível alterar.'
            );

            return;
        }

        carregarGeo();

        modal(
            'Geolocalização',
            ativo
                ? 'Validação por geolocalização ATIVADA.'
                : 'Validação por geolocalização DESATIVADA. Sistema em modo implantação.'
        );

    }catch(e){

        modal(
            'Erro',
            'Falha de comunicação com o servidor.'
        );
    }
}

async function loadLogs(){

    try{

        const j=await api(
            'api.php?acao=logs'
        );

        const box=document.getElementById('logs');

        box.innerHTML='';

        j.forEach(x=>{

            const d=document.createElement('div');

            d.textContent =
                '['+x.criado_em+'] '+
                x.evento+' | '+
                (x.status||'')+' | '+
                (x.mensagem||'');

            box.appendChild(d);
        });

    }catch(e){}
}

setInterval(()=>{

    if(
        ultimoOnline>0 &&
        Date.now()-ultimoOnline>35000
    ){

        online=false;

        document.getElementById('esp')
            .textContent='SEM SINAL';

        document.getElementById('esp')
            .className='offline';

        document.getElementById('aesp')
            .textContent='SEM SINAL';

        document.getElementById('lastSeen')
            .textContent='sem heartbeat há mais de 35s';
    }

},5000);

mqttConnect();
carregarGeo();
loadLogs();

setInterval(loadLogs,2500);
</script>

</body>
</html>
