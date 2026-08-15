<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/helpers.php';

$abrirToken = trim($_GET['abrir'] ?? '');

if ($abrirToken !== '') {

    $h = tokenHash($abrirToken);

    $s = $pdo->prepare(
        "SELECT
            t.*,
            e.bloco,
            e.apartamento,
            e.empresa,
            e.status,
            m.nome_responsavel,
            c.nome AS condominio
         FROM abertura_tokens t
         JOIN entregas_box e
           ON e.id=t.entrega_id
         LEFT JOIN moradores m
           ON m.condominio_id=t.condominio_id
          AND m.apartamento=e.apartamento
          AND (
                m.bloco=e.bloco
                OR (
                    e.bloco=''
                    AND (m.bloco IS NULL OR m.bloco='')
                )
          )
         LEFT JOIN condominios c
           ON c.id=t.condominio_id
         WHERE t.token_hash=?
         LIMIT 1"
    );

    $s->execute([$h]);
    $t = $s->fetch();

    if (!$t) {
        http_response_code(404);
        exit('<h2>Link inválido.</h2>');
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

    $exp = strtotime($t['expira_em']);

    $bloqueado =
        $exp < time() ||
        $t['abertura_em'] !== null ||
        $t['status'] === 'ENTREGUE' ||
        $t['status'] === 'BOX_CHEIO';

    $dados = json_encode([
        'ok' => true,
        'nome' => $t['nome_responsavel'],
        'condominio' => $t['condominio'],
        'bloco' => $t['bloco'],
        'apartamento' => $t['apartamento'],
        'expira' => $t['expira_em'],
        'bloqueado' => $bloqueado,
        'token' => $abrirToken
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Abrir Box</title>
<style>
body{
    margin:0;
    background:#eef2f7;
    font-family:Arial,sans-serif;
    color:#172033;
    display:grid;
    place-items:center;
    min-height:100vh
}
.card{
    width:min(520px,92%);
    background:#fff;
    border-radius:24px;
    padding:30px;
    box-shadow:0 15px 45px #0002;
    text-align:center
}
.logo{
    font-size:30px;
    font-weight:900;
    color:#172554
}
.cond{
    font-size:20px;
    color:#2563eb;
    font-weight:700;
    margin:10px
}
.info{
    background:#f8fafc;
    border-radius:16px;
    padding:18px;
    margin:20px 0
}
.btn{
    width:100%;
    padding:18px;
    border:0;
    border-radius:15px;
    background:#16a34a;
    color:#fff;
    font-size:20px;
    font-weight:800
}
.btn:disabled{background:#94a3b8}
.gps{
    margin-top:14px;
    font-size:14px;
    color:#64748b
}
.ok{color:#15803d;font-weight:800}
.err{color:#b91c1c;font-weight:800}
.warn{
    background:#fff7ed;
    color:#9a3412;
    padding:12px;
    border-radius:12px;
    margin-top:15px;
    font-size:13px
}
</style>
</head>
<body>
<div class="card">
    <div class="logo">Box All in One</div>

    <div class="cond">
        <?=htmlspecialchars($t['condominio'] ?? 'Condomínio')?>
    </div>

    <div>Retirada de encomenda</div>

    <div class="info">
        <b><?=htmlspecialchars($t['nome_responsavel'] ?? 'Morador')?></b><br>

        <?=htmlspecialchars(
            $t['bloco']
                ? 'Bloco '.$t['bloco'].' • '
                : ''
        )?>

        Apt <?=htmlspecialchars($t['apartamento'])?><br>

        <small>
            Link válido até
            <?=htmlspecialchars($t['expira_em'])?>
        </small>
    </div>

    <?php if (!$validarGeo): ?>
        <div class="warn">
            Modo implantação: a validação por geolocalização
            está temporariamente desativada.
        </div>
    <?php endif; ?>

    <button
        id="abrirBtn"
        class="btn"
        <?=$bloqueado ? 'disabled' : ''?>
    >
        📦 ABRIR BOX
    </button>

    <div id="msg" class="gps"></div>
</div>

<script>
const D = <?=$dados?>;
const GEO_ATIVO = <?= $validarGeo ? 'true' : 'false' ?>;
const RAIO = <?=json_encode($raio)?>;

const msg = document.getElementById('msg');
const btn = document.getElementById('abrirBtn');

function texto(t, c){
    msg.className = 'gps ' + (c || '');
    msg.textContent = t;
}

if (D.bloqueado) {
    texto(
        'Este link não está mais disponível.',
        'err'
    );
} else if (GEO_ATIVO) {
    texto(
        'Ao tocar, o celular solicitará sua localização. ' +
        'A abertura exige estar dentro de ' +
        Math.round(RAIO) + ' metros.'
    );
} else {
    texto(
        'Modo implantação: a validação por geolocalização está desativada.'
    );
}

async function enviarLocalizacao(
    latitude,
    longitude,
    accuracy
){
    texto('Validando abertura...');

    try {
        const fd = new FormData();

        fd.append('token', D.token);
        fd.append('latitude', latitude);
        fd.append('longitude', longitude);
        fd.append('accuracy', accuracy);

        const r = await fetch(
            'api.php?acao=autorizar_abertura',
            {
                method:'POST',
                body:fd
            }
        );

        const j = await r.json();

        if (j.ok) {
            texto(
                '✓ Abertura autorizada. Aguarde o Box abrir.',
                'ok'
            );

            btn.textContent = 'BOX ABERTO';
        } else {
            texto(
                j.erro || 'Abertura não autorizada.',
                'err'
            );

            btn.disabled = false;
        }

    } catch(e) {
        texto(
            'Erro de comunicação com o servidor.',
            'err'
        );

        btn.disabled = false;
    }
}

async function autorizarSemGPS(){
    await enviarLocalizacao(
        0,
        0,
        9999
    );
}

function erroGPS(e){
    texto(
        'Não foi possível obter sua localização: ' +
        e.message,
        'err'
    );

    btn.disabled = false;
}

btn.onclick = () => {

    btn.disabled = true;

    if (!GEO_ATIVO) {
        autorizarSemGPS();
        return;
    }

    texto('Obtendo localização...');

    if (!navigator.geolocation) {
        texto(
            'Seu navegador não oferece geolocalização.',
            'err'
        );

        btn.disabled = false;
        return;
    }

    navigator.geolocation.getCurrentPosition(
        p => {
            enviarLocalizacao(
                p.coords.latitude,
                p.coords.longitude,
                p.coords.accuracy || 9999
            );
        },
        erroGPS,
        {
            enableHighAccuracy:true,
            timeout:15000,
            maximumAge:0
        }
    );
};
</script>
</body>
</html>
<?php
    exit;
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Box All in One - Entregador</title>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
:root{
    --primary:#172554;
    --blue:#2563eb;
    --green:#16a34a;
    --red:#dc2626;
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
    width:min(1100px,94%);
    margin:18px auto
}
.header{
    background:var(--white);
    border-radius:24px;
    padding:22px 24px;
    text-align:center;
    box-shadow:0 8px 30px #00000012
}
.header h1{
    margin:0;
    font-size:32px;
    color:var(--primary);
    font-weight:900
}
.header .cond{
    margin-top:8px;
    font-size:21px;
    font-weight:800;
    color:var(--blue)
}
.panel{
    background:#fff;
    border-radius:22px;
    padding:24px;
    margin-top:18px;
    box-shadow:0 8px 30px #00000012
}
.panel h2{
    margin-top:0;
    text-align:center
}
.grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
    gap:16px
}
.choice{
    min-height:120px;
    border:2px solid var(--border);
    border-radius:18px;
    background:#f8fafc;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    font-size:19px;
    font-weight:800;
    cursor:pointer
}
.choice:hover{
    border-color:var(--blue);
    background:#eff6ff
}
.choice i{
    font-size:38px;
    margin-bottom:10px
}
.btn{
    border:0;
    border-radius:13px;
    padding:14px 18px;
    font-size:16px;
    font-weight:800;
    color:#fff;
    cursor:pointer
}
.btn:disabled{
    opacity:.55;
    cursor:not-allowed
}
.blue{background:var(--blue)}
.green{background:var(--green)}
.red{background:var(--red)}
.gray{background:#64748b}
.row{
    display:flex;
    gap:12px;
    margin-top:18px
}
.row>*{flex:1}
.confirm{
    background:#f8fafc;
    border-radius:17px;
    padding:20px;
    text-align:center
}
.person{
    font-size:25px;
    font-weight:900;
    margin:10px 0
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
</style>
</head>

<body>
<div class="app">

<header class="header">
    <h1>Box All in One</h1>
    <div id="condNome" class="cond">
        Selecione o condomínio
    </div>
    <small>
        Controle de entregas
    </small>
</header>

<section id="s1" class="panel">
    <h2>Selecione o tipo de entrega</h2>

    <div class="grid">
        <div class="choice emp" data-e="Mercado Livre">
            <i class="fa-solid fa-box-open"></i>
            Mercado Livre
        </div>

        <div class="choice emp" data-e="Shopee">
            <i class="fa-solid fa-bag-shopping"></i>
            Shopee
        </div>

        <div class="choice emp" data-e="Correios">
            <i class="fa-solid fa-truck-fast"></i>
            Correios
        </div>

        <div class="choice emp" data-e="Outros">
            <i class="fa-solid fa-box"></i>
            Outros
        </div>
    </div>
</section>

<section id="s2" class="panel" style="display:none">
    <h2>Selecione o bloco</h2>
    <div id="blocos" class="grid"></div>
    <button class="btn red" onclick="go(1)">Voltar</button>
</section>

<section id="s3" class="panel" style="display:none">
    <h2>Selecione o apartamento</h2>
    <div id="apts" class="grid"></div>
    <button class="btn red" onclick="go(2)">Voltar</button>
</section>

<section id="s4" class="panel" style="display:none">
    <h2>Confirmar entrega</h2>

    <div class="confirm">
        <div>Responsável</div>
        <div id="resp" class="person">
            Buscando...
        </div>
        <div id="loc"></div>
    </div>

    <div class="row">
        <button class="btn red" onclick="resetForm()">
            Cancelar
        </button>

        <button class="btn green" id="confirmar">
            Registrar e abrir Box
        </button>
    </div>
</section>

</div>

<div id="modal" class="modal">
<div class="modalBox">
    <h2 id="mt">Aviso</h2>
    <p id="mm"></p>
    <button class="btn blue" onclick="closeModal()">
        OK
    </button>
</div>
</div>

<script>
let info = {
    id:0,
    e:'',
    b:'',
    a:'',
    cid:0
};

function modal(t,m){
    document.getElementById('mt').textContent=t;
    document.getElementById('mm').textContent=m;
    document.getElementById('modal').classList.add('show');
}

function closeModal(){
    document.getElementById('modal').classList.remove('show');
}

function go(n){
    document.querySelectorAll(
        '#s1,#s2,#s3,#s4'
    ).forEach(x => x.style.display='none');

    document.getElementById('s'+n).style.display='block';
}

async function api(url,opt){
    const r=await fetch(url,opt);
    return await r.json();
}

async function carregarBlocos(){

    const j=await api(
        'api.php?acao=buscar_blocos&condominio_id=' +
        encodeURIComponent(info.cid)
    );

    const box=document.getElementById('blocos');
    box.innerHTML='';

    if(!j.length){
        info.b='';
        await carregarApts();
        return;
    }

    j.forEach(b=>{
        const d=document.createElement('div');

        d.className='choice';
        d.textContent='Bloco '+b;

        d.onclick=()=>{
            info.b=b;
            carregarApts();
        };

        box.appendChild(d);
    });

    go(2);
}

async function carregarApts(){

    const j=await api(
        'api.php?acao=buscar_apartamentos' +
        '&condominio_id=' +
        encodeURIComponent(info.cid) +
        '&bloco=' +
        encodeURIComponent(info.b)
    );

    const box=document.getElementById('apts');
    box.innerHTML='';

    j.forEach(a=>{
        const d=document.createElement('div');

        d.className='choice';
        d.textContent='Apt '+a;

        d.onclick=()=>{
            info.a=a;
            carregarResp();
        };

        box.appendChild(d);
    });

    go(3);
}

async function carregarResp(){

    document.getElementById('resp').textContent =
        'Buscando...';

    document.getElementById('loc').textContent =
        info.e +
        ' • ' +
        (info.b ? 'Bloco '+info.b+' • ' : '') +
        'Apt '+info.a;

    const j=await api(
        'api.php?acao=buscar_responsavel' +
        '&condominio_id=' +
        encodeURIComponent(info.cid) +
        '&bloco=' +
        encodeURIComponent(info.b) +
        '&apartamento=' +
        encodeURIComponent(info.a)
    );

    document.getElementById('resp').textContent =
        j.nome || 'Não cadastrado';

    go(4);
}

document.querySelectorAll('.emp').forEach(x=>{

    x.onclick=async()=>{

        info.e=x.dataset.e;

        const params =
            new URLSearchParams(location.search);

        const forced =
            params.get('c') ||
            params.get('condominio');

        const j=await api(
            'api.php?acao=buscar_condominios'
        );

        if(forced){

            const c=j.find(
                v=>String(v.id)===String(forced)
            );

            if(!c){
                modal(
                    'Condomínio',
                    'Condomínio não encontrado.'
                );
                return;
            }

            info.cid=c.id;

            document.getElementById('condNome')
                .textContent=c.nome;

            carregarBlocos();
            return;
        }

        if(j.length===1){

            info.cid=j[0].id;

            document.getElementById('condNome')
                .textContent=j[0].nome;

            carregarBlocos();
            return;
        }

        modal(
            'Link do condomínio',
            'Use o link individual, por exemplo: index.php?c=3'
        );
    };
});

document.getElementById('confirmar').onclick =
async function(){

    const btn=this;
    btn.disabled=true;

    const fd=new FormData();

    fd.append('condominio_id',info.cid);
    fd.append('bloco',info.b);
    fd.append('apartamento',info.a);
    fd.append('empresa',info.e);

    try{

        const j=await api(
            'api.php?acao=registrar_entrega',
            {
                method:'POST',
                body:fd
            }
        );

        if(!j.ok){
            throw new Error(j.erro || 'Erro');
        }

        info.id=j.id;

        const cmdFd=new FormData();
        cmdFd.append(
            'cmd',
            'abrir|'+j.id
        );

        const cmd=await api(
            'api.php?acao=publicar_comando',
            {
                method:'POST',
                body:cmdFd
            }
        );

        if(!cmd.ok){
            throw new Error(
                'Entrega registrada, mas o comando MQTT não foi enviado: ' +
                (cmd.msg || '')
            );
        }

        modal(
            'Entrega em processamento',
            'O ESP32 recebeu o comando. ' +
            'A entrega só será marcada como ENTREGUE quando o ESP32 confirmar.'
        );

    }catch(e){

        modal(
            'Erro',
            e.message
        );

        btn.disabled=false;
    }
};

function resetForm(){

    info={
        id:0,
        e:'',
        b:'',
        a:'',
        cid:0
    };

    document.getElementById('confirmar')
        .disabled=false;

    document.getElementById('resp')
        .textContent='Buscando...';

    document.getElementById('loc')
        .textContent='';

    document.getElementById('condNome')
        .textContent='Selecione o condomínio';

    go(1);
}
</script>
</body>
</html>
