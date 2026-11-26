<?php
// =====================================================================
// ajax_notificacoes.php - ponte entre o JavaScript e o banco nas notificações
//
// Não mostra página nenhuma: o kydra.js chama ele por trás (fetch)
// e ele responde em JSON (formato de texto que o JS entende fácil).
//
// A ação vem no endereço, depois de "?action=":
//   ?action=get              -> lista as notificações + quantas não lidas
//                               (&nao_lidas=1 traz só as não lidas)
//   ?action=count            -> só o nº de não lidas
//   ?action=mark_read&id=5   -> marca a notificação 5 como lida
//   ?action=mark_all_read    -> marca todas como lidas
// =====================================================================

require_once 'sessao.php';   // sessão (pra saber quem tá logado)
require 'conexao.php';       // conexão com o banco ($pdo)

// aviso o navegador que a resposta é JSON e não HTML
header('Content-Type: application/json; charset=utf-8');

// segurança: não logado -> erro 401 ("não autorizado") e para aqui
if (!is_logged_in()) {
    http_response_code(401);
    exit(json_encode(['success' => false]));
}

$uid = (int) $_SESSION['usuario_id'];   // id de quem tá logado ((int) garante que é número)
$action = $_GET['action'] ?? 'get';     // ação pedida; sem nenhuma, uso "get"

// ---------- marcar como lida ----------
// o "AND usuario_id = ?" garante que só marca se a notificação for do usuário logado.
// sem isso dava pra trocar o número no endereço e mexer na notificação dos outros
if ($action == 'mark_read') {
    $pdo->prepare("UPDATE notificacoes SET lida = 1 WHERE id = ? AND usuario_id = ?")->execute([(int) ($_GET['id'] ?? 0), $uid]);
} elseif ($action == 'mark_all_read') {
    $pdo->prepare("UPDATE notificacoes SET lida = 1 WHERE usuario_id = ?")->execute([$uid]);
}

// ---------- quantas não lidas ----------
// roda em todas as ações, assim o JS sempre recebe o número atualizado
$st = $pdo->prepare("SELECT COUNT(*) FROM notificacoes WHERE usuario_id = ? AND lida = 0");
$st->execute([$uid]);
$resposta = ['success' => true, 'nao_lidas' => (int) $st->fetchColumn()];

// ---------- lista (só na ação "get") ----------
if ($action == 'get') {
    // pediu só as não lidas? acrescento essa condição na consulta
    $filtro = !empty($_GET['nao_lidas']) ? 'AND n.lida = 0' : '';

    // a notificação guarda o id do COMENTÁRIO (origem_id). pro link preciso do TÓPICO
    // desse comentário, então junto (LEFT JOIN) com a tabela comentarios.
    //
    // TIMESTAMPDIFF calcula quantos segundos passaram desde a notificação.
    // faço isso no próprio MySQL porque o PHP do XAMPP tá em outro fuso horário
    // e uma notificação de agora aparecia como "há 4 h".
    //
    // ORDER BY n.id DESC = mais novas primeiro | LIMIT 50 = no máximo 50
    $st = $pdo->prepare("SELECT n.id, n.tipo, n.mensagem, n.lida, c.topico_id, n.origem_id,
            TIMESTAMPDIFF(SECOND, n.criado_em, NOW()) AS seg
        FROM notificacoes n
        LEFT JOIN comentarios c ON n.origem_tipo = 'comentario' AND c.comentarios_id = n.origem_id
        WHERE n.usuario_id = ? $filtro
        ORDER BY n.id DESC LIMIT 50");
    $st->execute([$uid]);

    // array_map passa por cada notificação do banco e transforma no formato que o kydra.js espera
    $resposta['notificacoes'] = array_map(function ($n) {
        $s = (int) $n['seg'];   // idade em segundos
        return [
            'id'       => (int) $n['id'],
            'lida'     => (int) $n['lida'],   // 0 não lida, 1 lida

            // htmlspecialchars: se alguém puser HTML no nome ou no título do tópico,
            // aparece como texto em vez de rodar na página
            'mensagem' => htmlspecialchars($n['mensagem']),

            // ícone: setinha de responder pra resposta, balãozinho pra comentário
            'icone'    => $n['tipo'] == 'resposta_comentario' ? 'fa-reply' : 'fa-comment',

            // link que abre o tópico e rola até o comentário ("#comentario-12" no fim).
            // comentário apagado = sem tópico = link vira "#" (não leva a lugar nenhum)
            'link'     => $n['topico_id'] ? "topico.php?id={$n['topico_id']}#comentario-{$n['origem_id']}" : '#',

            // <60s "agora" | <1h "há X min" | <1 dia "há X h" | mais "há X d"
            // (intdiv = divisão que joga fora as casas decimais)
            'tempo'    => $s < 60 ? 'agora' : ($s < 3600 ? 'há ' . intdiv($s, 60) . ' min'
                        : ($s < 86400 ? 'há ' . intdiv($s, 3600) . ' h' : 'há ' . intdiv($s, 86400) . ' d')),
        ];
    }, $st->fetchAll(PDO::FETCH_ASSOC));
}

// transformo a resposta em JSON e mando pro JavaScript
echo json_encode($resposta);
