// =====================================================================
// kydra.js - script geral do layout novo, incluído no final de todas as páginas
//
// Tudo roda dentro do DOMContentLoaded (quando o HTML terminou de carregar).
// Deixei ele como ÚLTIMO script da página de propósito: assim ele roda depois
// do JS antigo de cada página e o sino novo substitui o antigo.
// =====================================================================


// =====================================================================
// 0) SEGURANÇA - token CSRF em todo envio
// o sessao.php recusa qualquer POST sem o token certo. em vez de mexer em
// formulário por formulário, coloco o token automaticamente aqui.
// (fica fora do DOMContentLoaded pra já valer antes de qualquer envio)
// =====================================================================
const CSRF = document.querySelector('.kd-sidebar')?.dataset.csrf || '';   // token que o navegacao.php deixou na página

// coloca (ou atualiza) o campo escondido "csrf" num formulário
function kdToken(form) {
    if (form.method.toLowerCase() != 'post') return;   // só POST precisa
    const campo = form.querySelector('input[name="csrf"]') || form.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: 'csrf' }));
    campo.value = CSRF;
}

// formulários enviados pelo botão normal: o evento "submit" passa por aqui antes de sair
document.addEventListener('submit', e => kdToken(e.target), true);

// formulários enviados por código (form.submit() no moderacao.php, por exemplo)
// não disparam o evento "submit", então adapto a própria função submit
const submitOriginal = HTMLFormElement.prototype.submit;
HTMLFormElement.prototype.submit = function () { kdToken(this); submitOriginal.call(this); };

// fetch com POST (upload da foto do perfil, por exemplo): mando o token no cabeçalho X-CSRF
const fetchOriginal = window.fetch;
window.fetch = (url, opcoes = {}) => {
    if ((opcoes.method || 'GET').toUpperCase() == 'POST')
        opcoes.headers = Object.assign({}, opcoes.headers, { 'X-CSRF': CSRF });
    return fetchOriginal(url, opcoes);
};

// kdPost('deltopico.php?id=5') -> envia esse endereço como POST em vez de abrir como link.
// uso nas exclusões: os parâmetros do endereço viram campos do formulário
function kdPost(url) {
    const form = Object.assign(document.createElement('form'), { method: 'post', action: url });
    new URL(url, location.href).searchParams.forEach((valor, nome) =>
        form.appendChild(Object.assign(document.createElement('input'), { type: 'hidden', name: nome, value: valor })));
    document.body.appendChild(form);
    form.submit();   // passa pelo submit adaptado acima, que coloca o token
}


document.addEventListener('DOMContentLoaded', () => {

    // ---------- atalhos ----------
    const API = 'ajax_notificacoes.php?action=';   // PHP que responde as notificações
    const TITULO = document.title;                  // guardo o título original da aba pra depois por o "(3)" na frente

    const $ = s => document.querySelector(s);       // pega o 1º elemento com esse seletor
    const $$ = s => document.querySelectorAll(s);   // pega todos

    // chama o PHP sem recarregar a página (fetch) e já converte a resposta JSON em objeto
    const api = acao => fetch(API + acao).then(r => r.json());


    // =================================================================
    // 1) NOTIFICAÇÕES
    // =================================================================

    // atualiza o número em todos os lugares de uma vez: sino do topo, menu lateral,
    // barra do celular e título da aba
    function contador(total) {
        const txt = total > 9 ? '9+' : total;   // passou de 9 mostra "9+" pra não ficar enorme

        // escreve o número em cada bolinha; com 0 eu escondo (hidden)
        $$('.kd-badge, #notificationCount').forEach(b => { b.textContent = txt; b.hidden = !total; });

        // título da aba fica "(3) Tópico • Comentários", tipo Twitter
        document.title = (total ? `(${txt}) ` : '') + TITULO;
    }

    // busca as notificações no banco e desenha dentro de "lista"
    // soNaoLidas = true -> só as não lidas (aba da página de notificações)
    function carregar(lista, soNaoLidas) {
        api('get' + (soNaoLidas ? '&nao_lidas=1' : '')).then(d => {
            // d = resposta do PHP -> { nao_lidas: 2, notificacoes: [...] }
            contador(d.nao_lidas);

            // .map() transforma cada notificação num <a> clicável e o .join('') junta tudo num texto só.
            // lista vazia -> mostra "Nenhuma notificação"
            lista.innerHTML = d.notificacoes.map(n => `
                <a class="kd-notif${n.lida ? '' : ' nao-lida'}" href="${n.link}" data-id="${n.id}">
                  <i class="fa-solid ${n.icone}"></i><span>${n.mensagem}<small>${n.tempo}</small></span>
                </a>`).join('') || '<p class="kd-vazio">Nenhuma notificação</p>';
        });
    }

    // cliques dentro de uma lista de notificações (no sino ou na página)
    function cliqueNaLista(e) {
        // .closest() acha o elemento clicado ou o "pai" dele com essa classe
        const item = e.target.closest('.kd-notif');

        // clicou numa notificação
        if (item) {
            e.preventDefault();   // seguro o link: primeiro marco como lida, depois abro

            api('mark_read&id=' + item.dataset.id).then(d => {
                contador(d.nao_lidas);               // atualiza o número
                item.classList.remove('nao-lida');   // tira o fundo azulado
                // agora sim abre o tópico ('#' = comentário foi apagado, então não abre nada)
                if (item.getAttribute('href') != '#') location.href = item.href;
            });
        }

        // clicou em "Marcar todas como lidas"
        if (e.target.closest('[data-kd="marcar-todas"]')) {
            api('mark_all_read').then(() => {
                contador(0);
                $$('.nao-lida').forEach(el => el.classList.remove('nao-lida'));   // tira o azulado de todas
            });
        }
    }

    // ---------- sino do topo ----------
    const sinoAntigo = $('#notificationIcon'), dropdown = $('#notificationDropdown');

    // só entra aqui se a página tiver sino (feedback.php por exemplo não tem)
    if (sinoAntigo && dropdown) {
        // topico.php e perfilpublico.php têm um loop antigo que busca notificação a cada 30s.
        // desligo ele pra não buscar duas vezes. (o typeof é pra não dar erro nas páginas que não têm essa variável)
        if (typeof notificationInterval != 'undefined') clearInterval(notificationInterval);

        // faço uma CÓPIA do sino e troco pelo original:
        // a cópia vem sem os cliques que o código antigo de cada página tinha colocado,
        // então só o código daqui controla o abrir/fechar
        const sino = sinoAntigo.cloneNode(true);
        sinoAntigo.replaceWith(sino);

        // se a página não tinha a bolinha do número, crio uma (começa escondida)
        if (!$('#notificationCount')) sino.insertAdjacentHTML('beforeend', '<span class="notification-count" id="notificationCount" hidden></span>');

        // monto o dropdown igual em todas as páginas: cabeçalho + lista vazia + "Ver todas"
        dropdown.innerHTML = `
            <div class="kd-notif-topo"><b>Notificações</b><button type="button" data-kd="marcar-todas">Marcar todas como lidas</button></div>
            <div class="kd-lista"></div>
            <a class="kd-ver-todas" href="notificacoes.php">Ver todas</a>`;
        dropdown.style.display = 'none';   // começa fechado

        // clique no sino: abre se tá fechado, fecha se tá aberto
        sino.addEventListener('click', e => {
            // stopPropagation: o clique não "sobe" pra página,
            // senão o "clique fora fecha" lá embaixo fecharia na mesma hora
            e.stopPropagation();
            const abrir = dropdown.style.display == 'none';
            dropdown.style.display = abrir ? 'block' : 'none';
            if (abrir) carregar(dropdown.querySelector('.kd-lista'));   // só busca no banco quando abre
        });

        // clique DENTRO do dropdown não fecha ele, e trata o clique (abrir notificação / marcar todas)
        dropdown.addEventListener('click', e => { e.stopPropagation(); cliqueNaLista(e); });

        // clique em qualquer outro lugar fecha
        document.addEventListener('click', () => dropdown.style.display = 'none');
    }

    // ---------- página notificacoes.php ----------
    // #kdPaginaNotif só existe nessa página, então nas outras isso é pulado
    const pagina = $('#kdPaginaNotif');
    if (pagina) {
        carregar(pagina);   // mostra todas ao abrir

        // reaproveito a mesma função de clique do sino
        document.querySelector('main').addEventListener('click', cliqueNaLista);

        // abas "Todas" / "Não lidas"
        $$('[data-filtro]').forEach(aba => aba.addEventListener('click', () => {
            $$('[data-filtro]').forEach(a => a.classList.toggle('ativa', a == aba));   // só a clicada fica "ativa" (risco azul)
            carregar(pagina, aba.dataset.filtro == '1');                               // data-filtro="1" = aba "Não lidas"
        }));
    }

    // ---------- número atualizando sozinho ----------
    // pergunta pro banco quantas não lidas (.catch ignora se o servidor cair)
    const atualizar = () => api('count').then(d => contador(d.nao_lidas)).catch(() => {});
    atualizar();                     // 1x quando a página abre
    setInterval(atualizar, 30000);   // depois a cada 30s (30000 ms)
    // e quando volto pra essa aba do navegador
    document.addEventListener('visibilitychange', () => document.hidden || atualizar());


    // =================================================================
    // 2) "HÁ 5 MIN" - troca "25/11/2026 14:30" por tempo relativo
    // =================================================================
    function tempoRelativo() {
        $$('.post-time').forEach(el => {
            // guardo a data original no próprio elemento (só na 1ª vez),
            // porque depois o texto vira "há X min" e eu perderia a data
            el.dataset.data = el.dataset.data || el.textContent;

            // regex pra achar dia/mês/ano hora:minuto no texto
            const m = el.dataset.data.match(/(\d+)\/(\d+)\/(\d+) (\d+):(\d+)/);
            if (!m) return;   // sem data, deixo como está

            // quantos segundos passaram desde o post (mês - 1 porque no JS janeiro = 0)
            const s = (Date.now() - new Date(m[3], m[2] - 1, m[1], m[4], m[5])) / 1000;

            el.title = m[0];   // passando o mouse ainda mostra a data completa

            // <1 min "agora" | <1h "há X min" | <1 dia "há X h" | <7 dias "há X d" | mais que isso "dd/mm"
            // ("| 0" é um jeito curto de tirar as casas decimais)
            el.textContent = '• ' + (s < 60 ? 'agora' : s < 3600 ? `há ${s / 60 | 0} min`
                : s < 86400 ? `há ${s / 3600 | 0} h` : s < 604800 ? `há ${s / 86400 | 0} d` : m[0].slice(0, 5));
        });
    }
    tempoRelativo();                    // roda ao abrir
    setInterval(tempoRelativo, 60000);  // e a cada 1 min pro "há X min" ir andando


    // =================================================================
    // 3) POST CLICÁVEL - clicar em qualquer parte do post abre o tópico
    // =================================================================
    document.addEventListener('click', e => {
        // só os posts do feed (Menu.php); na página do tópico não faz sentido
        const card = e.target.closest('section.area-posts > .post-card');

        // abre o tópico se clicou num post, mas NÃO num link/botão/imagem/menu "⋯",
        // e não tem texto selecionado (pra dar pra copiar texto sem abrir o tópico)
        if (card && !e.target.closest('a, button, img, .post-options') && !String(getSelection()))
            location.href = card.querySelector('.post-title a').href;   // uso o link do título
    });


    // =================================================================
    // 4) BUSCA - tecla "/" ou a lupa do celular colocam o cursor na busca
    // =================================================================
    const busca = $('.busca-menu input');

    document.addEventListener('keydown', e => {
        // "/" só funciona se eu não estiver digitando em outro campo (senão atrapalha)
        if (e.key == '/' && busca && !/INPUT|TEXTAREA/.test(document.activeElement.tagName)) {
            e.preventDefault();   // não escreve a "/"
            busca.focus();
        }
    });

    // lupa da barra de baixo (celular)
    $$('[data-kd="buscar"]').forEach(b => b.addEventListener('click', e => {
        e.preventDefault();
        $('.menu').classList.remove('kd-oculto');   // se o topo tava escondido, mostra
        busca ? busca.focus() : location.href = 'Menu.php';   // página sem busca -> vai pro feed
    }));


    // =================================================================
    // 5) ROLAGEM - botão "voltar ao topo" + topo some ao descer (celular)
    // =================================================================

    // crio o botão de seta no fim da página (o CSS deixa invisível até rolar)
    document.body.insertAdjacentHTML('beforeend', '<button class="kd-topo" aria-label="Voltar ao topo"><i class="fa-solid fa-arrow-up"></i></button>');
    const btnTopo = $('.kd-topo'), menu = $('.menu');

    btnTopo.onclick = () => scrollTo({ top: 0, behavior: 'smooth' });   // sobe suave

    let ultimo = 0;   // posição da rolagem da vez anterior (pra saber se subiu ou desceu)
    addEventListener('scroll', () => {
        const y = scrollY;   // quanto já rolou, em px

        btnTopo.classList.toggle('visivel', y > 600);   // botão aparece depois de 600px

        // celular (<= 700px): descendo esconde o topo, subindo mostra
        if (menu) menu.classList.toggle('kd-oculto', innerWidth <= 700 && y > ultimo && y > 80);

        ultimo = y;
    }, { passive: true });   // passive deixa a rolagem mais leve


    // =================================================================
    // 6) DESTAQUE - veio de uma notificação? rola até o comentário e pisca
    // =================================================================
    // o link da notificação termina com "#comentario-12" (hash da URL).
    // .slice(12) corta o "#comentario-" e sobra só o número
    const alvo = location.hash.startsWith('#comentario-') && $(`[data-comment-id="${location.hash.slice(12)}"]`);

    if (alvo) setTimeout(() => {   // espero 0,3s pra página terminar de montar
        // -90 desconta a altura do topo fixo, senão o comentário ficava escondido atrás dele
        scrollTo({ top: alvo.getBoundingClientRect().top + scrollY - 90, behavior: 'smooth' });
        alvo.classList.add('kd-destaque');   // classe do CSS que faz piscar azul
    }, 300);
});
