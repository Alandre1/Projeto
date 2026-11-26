<?php
// =====================================================================
// uploadperfil.php - recebe a foto (avatar) ou o banner do perfil
//
// o perfil.php manda a imagem já recortada por fetch, e aqui respondo em JSON:
//   { "avatar": "arquivo.png" }  ou  { "banner": "arquivo.png" }  ou  { "error": "..." }
//
// antes esse arquivo tinha ~230 linhas, a maioria gravando um debug_upload.log
// (com detalhes de cada envio) que qualquer um conseguia abrir pelo navegador.
// tirei o log e deixei só o necessário.
// =====================================================================

require 'conexao.php';
require 'sessao.php';   // sessão + token CSRF (vem no cabeçalho X-CSRF do fetch)
require_login();

header('Content-Type: application/json; charset=utf-8');

// o mesmo arquivo serve pros dois: vejo qual campo veio
$tipo = isset($_FILES['avatar']) ? 'avatar' : (isset($_FILES['banner']) ? 'banner' : null);
$file = $tipo ? $_FILES[$tipo] : null;

// limite de tamanho: foto 5MB, banner 10MB
$limite = $tipo == 'banner' ? 10 : 5;

if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
    exit(json_encode(['error' => 'Nenhum arquivo válido enviado.']));
}

// tipo descoberto pelo conteúdo (extensao_imagem fica no sessao.php)
$ext = extensao_imagem($file['tmp_name']);
if (!$ext) {
    exit(json_encode(['error' => 'Tipo de arquivo não permitido. Use JPEG, PNG, GIF ou WebP.']));
}
if ($file['size'] > $limite * 1024 * 1024) {
    exit(json_encode(['error' => "Arquivo muito grande (máximo {$limite}MB)."]));
}

// nome: avatar_ID_tempo.ext  ou  banner_ID_tempo.ext
$uid = (int) $_SESSION['usuario_id'];
$nome = "{$tipo}_{$uid}_" . time() . ".$ext";

if (!move_uploaded_file($file['tmp_name'], "uploads/$nome")) {
    exit(json_encode(['error' => 'Falha ao salvar o arquivo.']));
}

// salvo o nome no banco. $tipo só pode ser 'avatar' ou 'banner' (definido lá em cima),
// por isso é seguro usar ele como nome da coluna
$pdo->prepare("UPDATE usuarios SET $tipo = ? WHERE usuario_id = ?")->execute([$nome, $uid]);

echo json_encode([$tipo => $nome]);
