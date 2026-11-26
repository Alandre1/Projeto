<?php
session_start();
require_once 'sessao.php'; // proteção CSRF (confere o token de segurança de todo POST)
require_once 'conexao.php';

// Verificar se usuário está logado
if (!isset($_SESSION['usuario_id'])) {
    header("Location: index.php"); // manda pro login. Antes mandava pra "login.php", que não existe (dava "Not Found"); o login é o index.php
    exit;
}

$usuario_id = $_SESSION['usuario_id'];

// Verificar nível de acesso
$stmtUser = $pdo->prepare("SELECT nivel_acesso FROM usuarios WHERE usuario_id = ?");
$stmtUser->execute([$usuario_id]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

$nivel_logado = $user['nivel_acesso'] ?? 0;
$is_moderador = ($nivel_logado >= 1); // Nível 1 ou 2
$is_admin = ($nivel_logado == 2);

// só aceito POST: antes a exclusão era por link (GET), e qualquer site podia
// fazer o navegador abrir "deltopico.php?id=5" e apagar o tópico sem a pessoa ver.
// com POST o sessao.php confere o token CSRF antes de chegar aqui
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: Menu.php");
    exit;
}

// ID do tópico a ser excluído (vem do formulário que o kydra.js monta)
$topico_id = $_POST['id'] ?? '';
if (empty($topico_id)) {
    $_SESSION['error'] = "ID do tópico não informado!";
    header("Location: Menu.php");
    exit;
}

// Buscar informações do tópico
$stmt_topic = $pdo->prepare("SELECT * FROM topicos WHERE topico_id = ?");
$stmt_topic->execute([$topico_id]);
$topico = $stmt_topic->fetch(PDO::FETCH_ASSOC);

if (!$topico) {
    $_SESSION['error'] = "Tópico não encontrado!";
    header("Location: Menu.php");
    exit;
}

$autor_id = $topico['usuario_id'];

// Verificar permissões: dono do tópico OU moderador/admin
$pode_excluir = ($autor_id == $usuario_id) || $is_moderador;

if (!$pode_excluir) {
    $_SESSION['error'] = "Você não tem permissão para excluir este tópico!";
    header("Location: Menu.php");
    exit;
}

// Verificar se moderador está tentando excluir outro moderador/admin.
// antes isso só era checado quando o link tinha "&mod=1"; o perfil mandava sem,
// e aí um moderador conseguia apagar post de admin. agora vale sempre que não for o dono
if ($autor_id != $usuario_id) {
    // Buscar nível do autor
    $stmt_autor = $pdo->prepare("SELECT nivel_acesso FROM usuarios WHERE usuario_id = ?");
    $stmt_autor->execute([$autor_id]);
    $autor = $stmt_autor->fetch(PDO::FETCH_ASSOC);
    $nivel_autor = $autor['nivel_acesso'] ?? 0;
    
    // Moderador comum (nível 1) não pode excluir conteúdo de outro moderador ou admin
    if ($is_moderador && !$is_admin && $nivel_autor >= 1) {
        $_SESSION['error'] = "Moderadores não podem excluir conteúdo de outros moderadores ou administradores!";
        header("Location: Menu.php");
        exit;
    }
}

try {
    // Iniciar transação
    $pdo->beginTransaction();
    
    // 1. Excluir todos os comentários deste tópico
    $stmt_delete_comments = $pdo->prepare("DELETE FROM comentarios WHERE topico_id = ?");
    $stmt_delete_comments->execute([$topico_id]);
    
    // 2. Excluir o tópico
    $stmt_delete_topic = $pdo->prepare("DELETE FROM topicos WHERE topico_id = ?");
    $stmt_delete_topic->execute([$topico_id]);
    
    // 3. Se houver imagens associadas, deletar do servidor
    if (!empty($topico['banner_path'])) {
        $imagens = explode(',', $topico['banner_path']);
        foreach ($imagens as $imagem) {
            $imagem = trim($imagem);
            if (!empty($imagem)) {
                $caminho_imagem = 'uploads/' . $imagem;
                if (file_exists($caminho_imagem)) {
                    unlink($caminho_imagem);
                }
            }
        }
    }
    
    // Confirmar transação
    $pdo->commit();
    
    // Mensagem de sucesso
    if ($autor_id == $usuario_id) {
        $_SESSION['msg'] = " Seu tópico foi excluído com sucesso!";
    } else {
        $_SESSION['msg'] = "Tópico excluído por moderação!";
    }
    
} catch (Exception $e) {
    // Reverter em caso de erro
    $pdo->rollBack();
    $_SESSION['error'] = "Erro ao excluir tópico: " . $e->getMessage();
}

// Redirecionar de volta
header("Location: Menu.php");
exit;