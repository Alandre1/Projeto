<?php
// =====================================================================
// delcomentario.php - exclui um comentário (chamado pelo perfil e perfil público)
//
// esse arquivo era chamado pelo perfil.php e perfilpublico.php mas não existia,
// então excluir comentário por ali dava "Not Found". mesmas regras do topico.php:
//   dono sempre pode | admin pode tudo | moderador só de quem não é admin
// =====================================================================

require_once 'sessao.php';   // sessão + confere o token CSRF do POST
require_login();
require 'conexao.php';

// só por POST (com token). abrir pelo endereço não apaga nada
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: perfil.php');
    exit;
}

$usuario_id = (int) $_SESSION['usuario_id'];
$comentario_id = (int) ($_POST['id'] ?? 0);

// nível de quem está apagando (1 moderador, 2 admin)
$st = $pdo->prepare("SELECT nivel_acesso FROM usuarios WHERE usuario_id = ?");
$st->execute([$usuario_id]);
$meu_nivel = (int) $st->fetchColumn();

// dono do comentário e o nível dele
$st = $pdo->prepare("SELECT c.usuario_id, u.nivel_acesso FROM comentarios c
                     JOIN usuarios u ON u.usuario_id = c.usuario_id WHERE c.comentarios_id = ?");
$st->execute([$comentario_id]);
$com = $st->fetch(PDO::FETCH_ASSOC);

// confiro a permissão
$pode = $com && (
    $com['usuario_id'] == $usuario_id                           // é o dono
    || $meu_nivel == 2                                          // é admin
    || ($meu_nivel == 1 && (int) $com['nivel_acesso'] < 2)      // moderador apagando de não-admin
);

if ($pode) {
    // apago primeiro as respostas desse comentário e depois ele
    $pdo->prepare("DELETE FROM comentarios WHERE responde_a = ?")->execute([$comentario_id]);
    $pdo->prepare("DELETE FROM comentarios WHERE comentarios_id = ?")->execute([$comentario_id]);
}

// volto pra página de onde veio (perfil ou perfil público)
header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'perfil.php'));
exit;
