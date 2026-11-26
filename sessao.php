<?php
if (defined('SESSAO_PHP_LOADED')) return;
define('SESSAO_PHP_LOADED', true);

// Só inicia a sessão se ela ainda não foi iniciada.
// O topico.php já chama session_start() antes de incluir este arquivo,
// e iniciar duas vezes mostrava o aviso "session is already active" na tela.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_logged_in() {
    return isset($_SESSION['usuario_id']);
}

function require_login() {
    if (!is_logged_in()) {
        header("Location: index.php"); // manda pro login. Antes mandava pra "login.php", que não existe (dava "Not Found"); o login é o index.php
        exit;
    }
}

// ===== PROTEÇÃO CSRF =====
// CSRF = outro site fazer o navegador do usuário logado enviar um formulário pro fórum
// sem ele perceber (ex: apagar um tópico). A defesa é um "token": um código aleatório
// guardado na sessão que só as páginas do próprio fórum conhecem.
// O kydra.js coloca esse código em todo formulário e fetch; aqui eu confiro.

// crio o token uma vez por sessão (64 caracteres aleatórios)
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// todo POST de usuário logado precisa trazer o token certo
// (no campo "csrf" do formulário ou no cabeçalho X-CSRF do fetch).
// o login e o cadastro ficam de fora porque ali ainda não tem ninguém logado.
// hash_equals compara sem dar pistas pelo tempo de resposta
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_logged_in()
    && !hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '')) {
    http_response_code(403);
    exit('Requisição bloqueada por segurança. Volte e recarregue a página.');
}

// ===== CHECAGEM DE IMAGEM =====
// descubro o tipo da imagem pelo CONTEÚDO do arquivo (getimagesize lê o arquivo de verdade),
// e não pelo nome ou pelo que o navegador diz, que dá pra falsificar.
// devolvo a extensão certa (jpg, png, gif, webp) ou false se não for imagem.
// o arquivo sempre é salvo com ESSA extensão, então um "ataque.php" nunca vira .php no servidor
function extensao_imagem($arquivo_tmp) {
    $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $info = @getimagesize($arquivo_tmp);   // @ = sem aviso na tela se não for imagem
    return $info ? ($tipos[$info['mime']] ?? false) : false;
}
