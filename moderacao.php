<?php
// ambiente de desenvolvimento
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'sessao.php'; // proteção CSRF (confere o token de segurança de todo POST)
require_once 'conexao.php';

// Verificar se usuário está logado
if (!isset($_SESSION['usuario_id'])) {
    header("Location: index.php"); // manda pro login. Antes mandava pra "login.php", que não existe (dava "Not Found"); o login é o index.php
    exit;
}

// ID do usuário logado
$usuario_id = $_SESSION['usuario_id'];

// Verificar nível de acesso
$stmtUser = $pdo->prepare("SELECT nivel_acesso, nome, email FROM usuarios WHERE usuario_id = ?");
$stmtUser->execute([$usuario_id]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

$nivel_logado = $user['nivel_acesso'] ?? 0;
$nome_logado = $user['nome'] ?? 'Usuário';
$email_logado = $user['email'] ?? '';

// Verificar se tem acesso à moderação (nível 1 ou 2)
$tem_acesso_moderacao = ($nivel_logado >= 1); // Nível 1 ou 2

if (!$tem_acesso_moderacao) {
    $_SESSION['error'] = "Acesso restrito! Apenas moderadores e administradores podem acessar esta página.";
    header("Location: Menu.php");
    exit;
}

// Verificar se é administrador
$is_admin = ($nivel_logado == 2);
$is_moderador = ($nivel_logado == 1);

// Função para verificar permissões de edição
function podeEditarUsuario($nivel_editor, $nivel_alvo) {
    // Administrador (nível 2) pode editar todos
    if ($nivel_editor == 2) {
        return true;
    }
    
    // Moderador (nível 1) só pode editar usuários com nível 0 (usuários comuns)
    if ($nivel_editor == 1) {
        return ($nivel_alvo == 0);
    }
    
    // Usuário comum (nível 0) não pode editar ninguém
    return false;
}

// ===== BARRA DE PESQUISA =====
$busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';
$where_busca = '';
$params_busca = [];

if (!empty($busca)) {
    $where_busca = "WHERE (u.nome LIKE ? OR u.usuario_id LIKE ? OR u.email LIKE ?)";
    $termo_busca = "%{$busca}%";
    $params_busca = [$termo_busca, $termo_busca, $termo_busca];
}

// ===== PROCESSAR AÇÕES =====
$action = $_POST['action'] ?? '';
$target_id = $_POST['id'] ?? '';

if ($action && $target_id) {
    try {
        // Verificar permissões para ações que modificam usuários
        if (in_array($action, ['inativar_usuario', 'ativar_usuario', 'update_user', 'update_password', 'delete_user', 'delete_topicos'])) {
            $stmt_target = $pdo->prepare("SELECT nivel_acesso FROM usuarios WHERE usuario_id = ?");
            $stmt_target->execute([$target_id]);
            $target_user = $stmt_target->fetch(PDO::FETCH_ASSOC);
            
            if ($target_user) {
                $nivel_alvo = $target_user['nivel_acesso'] ?? 0;
                
                // Verificar se o usuário logado pode editar o alvo
                if (!podeEditarUsuario($nivel_logado, $nivel_alvo)) {
                    $_SESSION['error'] = "Você não tem permissão para realizar esta ação!";
                    header("Location: moderacao.php" . (!empty($busca) ? "?busca=" . urlencode($busca) : ""));
                    exit;
                }
            }
        }
        
        switch ($action) {
            case 'inativar_usuario':
                // Marcar usuário como INATIVO
                $stmt = $pdo->prepare("UPDATE usuarios SET inativo = 1 WHERE usuario_id = ?");
                $stmt->execute([$target_id]);
                $_SESSION['msg'] = " Usuário INATIVADO com sucesso!";
                break;
                
            case 'ativar_usuario':
                // Marcar usuário como ATIVO
                $stmt = $pdo->prepare("UPDATE usuarios SET inativo = 0 WHERE usuario_id = ?");
                $stmt->execute([$target_id]);
                $_SESSION['msg'] = " Usuário ATIVADO com sucesso!";
                break;
                
            case 'update_user':
                $nome = $_POST['nome'] ?? '';
                $email = $_POST['email'] ?? '';
                $nivel_acesso = $_POST['nivel_acesso'] ?? 0;
                $nivel_acesso = (int)$nivel_acesso;
                
                // Moderador não pode definir nível 1 ou 2
                if ($is_moderador && $nivel_acesso > 0) {
                    $_SESSION['error'] = "Moderadores não podem alterar níveis de acesso!";
                    break;
                }
                
                if (!empty($nome) && !empty($email)) {
                    // Verificar se email já existe (excluindo o próprio usuário)
                    $stmt_check = $pdo->prepare("SELECT usuario_id FROM usuarios WHERE email = ? AND usuario_id != ?");
                    $stmt_check->execute([$email, $target_id]);
                    
                    if ($stmt_check->fetch()) {
                        $_SESSION['error'] = "Este email já está em uso por outro usuário!";
                    } else {
                        $stmt = $pdo->prepare("UPDATE usuarios SET nome = ?, email = ?, nivel_acesso = ? WHERE usuario_id = ?");
                        $stmt->execute([$nome, $email, $nivel_acesso, $target_id]);
                        $_SESSION['msg'] = " Usuário atualizado!";
                    }
                }
                break;
                
            case 'update_password':
                $senha_nova = $_POST['senha_nova'] ?? '';
                if (!empty($senha_nova) && strlen($senha_nova) >= 6) {
                    $senha_hash = password_hash($senha_nova, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE usuarios SET senha = ? WHERE usuario_id = ?");
                    $stmt->execute([$senha_hash, $target_id]);
                    $_SESSION['msg'] = " Senha atualizada!";
                } else {
                    $_SESSION['error'] = " A senha deve ter pelo menos 6 caracteres!";
                }
                break;
                
            case 'delete_user':
                // Primeiro excluir todos os tópicos do usuário
                $stmt_topicos = $pdo->prepare("SELECT topico_id FROM topicos WHERE usuario_id = ?");
                $stmt_topicos->execute([$target_id]);
                $topicos = $stmt_topicos->fetchAll(PDO::FETCH_COLUMN);
                
                if ($topicos) {
                    // Excluir comentários dos tópicos
                    $placeholders = str_repeat('?,', count($topicos) - 1) . '?';
                    $stmt_comentarios = $pdo->prepare("DELETE FROM comentarios WHERE topico_id IN ($placeholders)");
                    $stmt_comentarios->execute($topicos);
                    
                    // Excluir tópicos
                    $stmt_delete_topicos = $pdo->prepare("DELETE FROM topicos WHERE usuario_id = ?");
                    $stmt_delete_topicos->execute([$target_id]);
                }
                
                // Excluir comentários feitos pelo usuário
                $stmt_delete_comentarios = $pdo->prepare("DELETE FROM comentarios WHERE usuario_id = ?");
                $stmt_delete_comentarios->execute([$target_id]);
                
                // Excluir feedbacks do usuário
                $stmt_delete_feedbacks = $pdo->prepare("DELETE FROM feedbacks WHERE usuario_id = ?");
                $stmt_delete_feedbacks->execute([$target_id]);
                
                // Finalmente excluir o usuário
                $stmt = $pdo->prepare("DELETE FROM usuarios WHERE usuario_id = ?");
                $stmt->execute([$target_id]);
                
                $_SESSION['msg'] = " Usuário e todos os seus conteúdos foram excluídos!";
                break;
                
            case 'delete_topicos':
                // Excluir apenas os tópicos do usuário
                $stmt_topicos = $pdo->prepare("SELECT topico_id FROM topicos WHERE usuario_id = ?");
                $stmt_topicos->execute([$target_id]);
                $topicos = $stmt_topicos->fetchAll(PDO::FETCH_COLUMN);
                
                if ($topicos) {
                    // Excluir comentários dos tópicos
                    $placeholders = str_repeat('?,', count($topicos) - 1) . '?';
                    $stmt_comentarios = $pdo->prepare("DELETE FROM comentarios WHERE topico_id IN ($placeholders)");
                    $stmt_comentarios->execute($topicos);
                    
                    // Excluir tópicos
                    $stmt_delete_topicos = $pdo->prepare("DELETE FROM topicos WHERE usuario_id = ?");
                    $stmt_delete_topicos->execute([$target_id]);
                    $_SESSION['msg'] = "Todos os tópicos do usuário foram excluídos!";
                } else {
                    $_SESSION['msg'] = "ℹ O usuário não possui tópicos para excluir!";
                }
                break;
                
            case 'marcar_feedback_lido':
                $feedback_id = $_POST['feedback_id'] ?? '';
                if ($feedback_id) {
                    $stmt = $pdo->prepare("UPDATE feedbacks SET lido = 1, lido_por = ?, lido_em = NOW() WHERE feedback_id = ?");
                    $stmt->execute([$usuario_id, $feedback_id]);
                    $_SESSION['msg'] = " Feedback marcado como lido!";
                }
                break;
                
            case 'excluir_feedback':
                $feedback_id = $_POST['feedback_id'] ?? '';
                if ($feedback_id) {
                    $stmt = $pdo->prepare("DELETE FROM feedbacks WHERE feedback_id = ?");
                    $stmt->execute([$feedback_id]);
                    $_SESSION['msg'] = " Feedback excluído!";
                }
                break;
        }
        
        // Redirecionar para evitar reenvio do formulário
        if (in_array($action, ['marcar_feedback_lido', 'excluir_feedback'])) {
            header("Location: moderacao.php?secao=feedbacks");
        } else {
            header("Location: moderacao.php" . (!empty($busca) ? "?busca=" . urlencode($busca) : ""));
        }
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error'] = " Erro: " . $e->getMessage();
        header("Location: moderacao.php");
        exit;
    }
}

// ===== BUSCAR USUÁRIOS =====
$sql_usuarios = "
    SELECT u.*, 
           COUNT(DISTINCT t.topico_id) as total_topicos,
           COUNT(DISTINCT c.comentarios_id) as total_comentarios
    FROM usuarios u
    LEFT JOIN topicos t ON u.usuario_id = t.usuario_id
    LEFT JOIN comentarios c ON u.usuario_id = c.usuario_id
    {$where_busca}
    GROUP BY u.usuario_id
    ORDER BY u.criado_em DESC
";

$stmt_usuarios = $pdo->prepare($sql_usuarios);
$stmt_usuarios->execute($params_busca);
$usuarios = $stmt_usuarios->fetchAll(PDO::FETCH_ASSOC);

// ===== BUSCAR FEEDBACKS =====
$feedbacks = [];
$busca_feedback = isset($_GET['busca_feedback']) ? trim($_GET['busca_feedback']) : '';

// Verificar se estamos na seção de feedbacks
$secao_atual = isset($_GET['secao']) && $_GET['secao'] === 'feedbacks' ? 'feedbacks' : 'usuarios';

// SEMPRE BUSCAR FEEDBACKS QUANDO A SEÇÃO FOR FEEDBACKS
if ($secao_atual === 'feedbacks') {
    if (!empty($busca_feedback)) {
        // Buscar feedbacks com filtro
        $stmt_feedbacks = $pdo->prepare("
            SELECT f.*, u.nome as usuario_nome, u.avatar, u.email as usuario_email,
                   u2.nome as moderador_nome, u2.email as moderador_email
            FROM feedbacks f
            LEFT JOIN usuarios u ON f.usuario_id = u.usuario_id
            LEFT JOIN usuarios u2 ON f.lido_por = u2.usuario_id
            WHERE u.nome LIKE ? OR u.email LIKE ? OR f.mensagem LIKE ?
            ORDER BY f.criado_em DESC
        ");
        $termo_busca_feedback = "%{$busca_feedback}%";
        $stmt_feedbacks->execute([$termo_busca_feedback, $termo_busca_feedback, $termo_busca_feedback]);
    } else {
        // Buscar todos os feedbacks
        $stmt_feedbacks = $pdo->prepare("
            SELECT f.*, u.nome as usuario_nome, u.avatar, u.email as usuario_email,
                   u2.nome as moderador_nome, u2.email as moderador_email
            FROM feedbacks f
            LEFT JOIN usuarios u ON f.usuario_id = u.usuario_id
            LEFT JOIN usuarios u2 ON f.lido_por = u2.usuario_id
            ORDER BY f.criado_em DESC
        ");
        $stmt_feedbacks->execute();
    }
    $feedbacks = $stmt_feedbacks->fetchAll(PDO::FETCH_ASSOC);
}

// ===== GERAR RELATÓRIOS =====
// Esta semana (domingo a sábado)
$inicio_semana = date('Y-m-d', strtotime('monday this week'));
$fim_semana = date('Y-m-d', strtotime('sunday this week'));

// Este mês
$inicio_mes = date('Y-m-01');
$fim_mes = date('Y-m-t');

// Usuários cadastrados
$stmt_semana_usuarios = $pdo->prepare("SELECT COUNT(*) as total FROM usuarios WHERE DATE(criado_em) BETWEEN ? AND ?");
$stmt_semana_usuarios->execute([$inicio_semana, $fim_semana]);
$usuarios_semana = $stmt_semana_usuarios->fetch(PDO::FETCH_ASSOC)['total'];

$stmt_mes_usuarios = $pdo->prepare("SELECT COUNT(*) as total FROM usuarios WHERE DATE(criado_em) BETWEEN ? AND ?");
$stmt_mes_usuarios->execute([$inicio_mes, $fim_mes]);
$usuarios_mes = $stmt_mes_usuarios->fetch(PDO::FETCH_ASSOC)['total'];

// Tópicos criados
$stmt_semana_topicos = $pdo->prepare("SELECT COUNT(*) as total FROM topicos WHERE DATE(criado_em) BETWEEN ? AND ?");
$stmt_semana_topicos->execute([$inicio_semana, $fim_semana]);
$topicos_semana = $stmt_semana_topicos->fetch(PDO::FETCH_ASSOC)['total'];

$stmt_mes_topicos = $pdo->prepare("SELECT COUNT(*) as total FROM topicos WHERE DATE(criado_em) BETWEEN ? AND ?");
$stmt_mes_topicos->execute([$inicio_mes, $fim_mes]);
$topicos_mes = $stmt_mes_topicos->fetch(PDO::FETCH_ASSOC)['total'];

// Feedbacks recebidos
$stmt_feedbacks_semana = $pdo->prepare("SELECT COUNT(*) as total FROM feedbacks WHERE DATE(criado_em) BETWEEN ? AND ?");
$stmt_feedbacks_semana->execute([$inicio_semana, $fim_semana]);
$feedbacks_semana = $stmt_feedbacks_semana->fetch(PDO::FETCH_ASSOC)['total'];

$stmt_feedbacks_mes = $pdo->prepare("SELECT COUNT(*) as total FROM feedbacks WHERE DATE(criado_em) BETWEEN ? AND ?");
$stmt_feedbacks_mes->execute([$inicio_mes, $fim_mes]);
$feedbacks_mes = $stmt_feedbacks_mes->fetch(PDO::FETCH_ASSOC)['total'];

// Feedbacks não lidos
$stmt_feedbacks_nao_lidos = $pdo->prepare("SELECT COUNT(*) as total FROM feedbacks WHERE lido = 0");
$stmt_feedbacks_nao_lidos->execute();
$feedbacks_nao_lidos = $stmt_feedbacks_nao_lidos->fetch(PDO::FETCH_ASSOC)['total'];

// ===== BUSCAR DADOS DO USUÁRIO LOGADO PARA O MENU =====
$stmt_logado = $pdo->prepare("SELECT nome, avatar FROM usuarios WHERE usuario_id = ?");
$stmt_logado->execute([$usuario_id]);
$usuario_logado = $stmt_logado->fetch(PDO::FETCH_ASSOC);

// Mensagens de feedback
$msg = $_SESSION['msg'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['msg'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Painel de Moderação</title>
<link rel="stylesheet" href="EstiloMenu.css" />
<style>
/* ESTILOS ESPECÍFICOS DO PAINEL DE MODERAÇÃO - TEMA ESCURO */
.painel-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 20px;
    padding-top: 80px; /* Espaço para o menu fixo */
}

.painel-header {
    background: linear-gradient(90deg, #6dd5fa 0%, #3498db 100%);
    color: white;
    padding: 30px;
    border-radius: 10px;
    margin-bottom: 30px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}

.painel-header h1 {
    margin: 0;
    font-size: 28px;
    display: flex;
    align-items: center;
    gap: 15px;
}

.painel-header p {
    margin: 10px 0 0 0;
    opacity: 0.9;
}

/* Cards de estatísticas */
.estatisticas-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.estatistica-card {
    background: #232526;
    padding: 25px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    border-left: 4px solid #667eea;
    color: #f1f1f1;
}

.estatistica-card h3 {
    margin: 0 0 10px 0;
    color: #f1f1f1;
    font-size: 16px;
}

.estatistica-valor {
    font-size: 32px;
    font-weight: bold;
    color: #667eea;
    margin: 5px 0;
}

.estatistica-periodo {
    color: #aaa;
    font-size: 14px;
}

/* Tabela de usuários */
.usuarios-table {
    width: 100%;
    background: #232526;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 30px;
    color: #f1f1f1;
}

.usuarios-table table {
    width: 100%;
    border-collapse: collapse;
}

.usuarios-table th {
    background: #2c2c2c;
    padding: 15px;
    text-align: left;
    font-weight: 600;
    color: #f1f1f1;
    border-bottom: 2px solid #444;
}

.usuarios-table td {
    padding: 15px;
    border-bottom: 1px solid #444;
    vertical-align: middle;
}

.usuarios-table tr:hover {
    background: #2c2c2c;
}

/* Status badges */
.status-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.status-ativo {
    background: #d4edda;
    color: #155724;
}

.status-inativo {
    background: #f8d7da;
    color: #721c24;
}

/* Nível de acesso */
.nivel-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.nivel-0 { background: #e3f2fd; color: #0d47a1; } /* Usuário */
.nivel-1 { background: #fff3cd; color: #856404; } /* Moderador */
.nivel-2 { background: #f8d7da; color: #721c24; } /* Administrador */

/* Nível protegido (admin) */
.nivel-protegido {
    background: #8B0000 !important;
    color: white !important;
    border: 1px solid #660000 !important;
}

/* Tags de Moderador e Administrador */
.tag-moderador {
    display: inline-block;
    background: #ffc107;
    color: #856404;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: bold;
    margin-left: 8px;
    vertical-align: middle;
}

.tag-administrador {
    display: inline-block;
    background: #dc3545;
    color: white;
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: bold;
    margin-left: 8px;
    vertical-align: middle;
}

/* Botões de ação */
.btn-acao {
    padding: 6px 12px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
    transition: all 0.2s;
    margin-right: 5px;
    margin-bottom: 3px;
}

.btn-editar { background: #17a2b8; color: white; }
.btn-senha { background: #28a745; color: white; }
.btn-inativar { background: #ffc107; color: black; }
.btn-ativar { background: #28a745; color: white; }
.btn-delete-topics { background: #fd7e14; color: white; }

/* Botão desabilitado */
.btn-desabilitado {
    background-color: #666 !important;
    color: #999 !important;
    cursor: not-allowed !important;
    opacity: 0.6;
    border: 1px solid #555 !important;
}

.btn-desabilitado:hover {
    background-color: #666 !important;
    color: #999 !important;
    transform: none !important;
}

.btn-acao:hover {
    opacity: 0.9;
    transform: translateY(-1px);
}

/* Modal */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.7);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}

.modal-content {
    background: #232526;
    padding: 30px;
    border-radius: 10px;
    width: 90%;
    max-width: 500px;
    max-height: 80vh;
    overflow-y: auto;
    box-shadow: 0 10px 30px rgba(0,0,0,0.4);
    color: #f1f1f1;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.modal-header h3 {
    margin: 0;
    color: #f1f1f1;
}

.modal-close {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: #aaa;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 5px;
    color: #f1f1f1;
    font-weight: 600;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 10px;
    background: #2c2c2c;
    border: 1px solid #444;
    border-radius: 4px;
    font-size: 14px;
    color: #f1f1f1;
}

.form-group input:focus,
.form-group select:focus {
    outline: none;
    border-color: #667eea;
}

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 20px;
}

.btn-primary {
    background: #667eea;
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: 600;
}

.btn-secondary {
    background: #6c757d;
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: 600;
}

/* Mensagens de feedback */
.alert {
    padding: 15px;
    border-radius: 4px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.alert-success {
    background: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.alert-error {
    background: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

/* Barra de busca */
.busca-container {
    background: #232526;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    margin-bottom: 30px;
}

.busca-container form {
    display: flex;
    gap: 10px;
}

.busca-container input {
    flex: 1;
    padding: 10px;
    background: #2c2c2c;
    border: 1px solid #444;
    border-radius: 4px;
    font-size: 14px;
    color: #f1f1f1;
}

.busca-container input::placeholder {
    color: #888;
}

.busca-container button {
    background: #667eea;
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: 600;
}

/* Estilos para a seção de feedbacks */
.feedback-item {
    background: #232526;
    padding: 15px;
    margin-bottom: 15px;
    border-radius: 8px;
    border-left: 4px solid #3498db;
}

.feedback-nao-lido {
    border-left-color: #3498db;
    background: rgba(52, 152, 219, 0.1);
}

.feedback-lido {
    border-left-color: #27ae60;
    background: rgba(39, 174, 96, 0.1);
}

.feedback-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 10px;
}

.feedback-user {
    display: flex;
    align-items: center;
    gap: 10px;
}

.feedback-user img {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    object-fit: cover;
}

.feedback-date {
    color: #aaa;
    font-size: 12px;
}

.feedback-content {
    background: #2c2c2c;
    padding: 15px;
    border-radius: 6px;
    margin: 10px 0;
    white-space: pre-wrap;
}

.feedback-actions {
    display: flex;
    gap: 10px;
    margin-top: 10px;
    flex-wrap: wrap;
}

.feedback-email {
    font-size: 12px;
    color: #3498db;
    margin-top: 5px;
}

/* Responsividade */
@media (max-width: 768px) {
    .usuarios-table {
        overflow-x: auto;
        display: block;
    }
    
    .estatisticas-grid {
        grid-template-columns: 1fr;
    }
    
    .painel-header h1 {
        font-size: 22px;
    }
    
    .btn-acao {
        padding: 4px 8px;
        font-size: 11px;
        margin-right: 3px;
        margin-bottom: 3px;
    }
    
    .modal-content {
        padding: 20px;
        width: 95%;
    }
    
    .busca-container form {
        flex-direction: column;
    }
    
    .feedback-actions {
        flex-direction: column;
    }
    
    .feedback-actions button, 
    .feedback-actions a {
        width: 100%;
        text-align: center;
        justify-content: center;
    }
}

/* Estilo para os botões de navegação entre seções */
.secao-navegacao {
    display: flex;
    gap: 10px;
    margin-bottom: 30px;
    padding-bottom: 15px;
    border-bottom: 1px solid #444;
}

.secao-link {
    display: inline-block;
    text-decoration: none;
    padding: 12px 24px;
    border-radius: 5px;
    font-size: 14px;
    font-weight: 600;
    transition: all 0.3s;
    border: none;
    cursor: pointer;
}

.secao-link:hover {
    opacity: 0.9;
    transform: translateY(-2px);
}
</style>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
<!-- layout novo (kydra.css). Fica por último porque, no CSS, a regra que vem depois ganha -->
<link rel="stylesheet" href="kydra.css" />
</head>
<body>

<!-- MENU CORRIGIDO -->
<nav class="menu">
  <ul class="lista-menu">
     <li><a href="#" style="color: #3498db; font-weight: bold;">
            <i class=""></i> KYDRA
    <li><a href="Menu.php">Inicio</a></li>
    <li><a href="feedback.php">
        <i class="fa-solid fa-comment-dots"></i> Enviar Feedback
    </a></li>
  </ul>

  <div class="busca-menu">
    <form method="GET" action="" style="display: flex; align-items: center;">
      <input type="text" name="busca" placeholder="Buscar usuários..." value="<?= htmlspecialchars($busca) ?>">
      <button type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
  </div>

  <div class="nav-direita">
    <a href="criartopico.php" class="btn-topico">+ Criar Tópico</a>

    <!-- MENU DO USUÁRIO -->
    <div class="user-menu">
      <div class="user-icon" id="userIcon">
        <img src="<?php echo !empty($usuario_logado['avatar']) ? 'uploads/' . htmlspecialchars($usuario_logado['avatar']) : 'profil default instagram.png'; ?>" alt="Avatar">
      </div>
      <ul class="dropdown" id="userDropdown" style="display:none;">
        <li><a href="perfil.php">Perfil</a></li>
        <li><a href="moderacao.php"><i class="fa-solid fa-shield-halved" style="margin-right: 8px; color: #ff6b6b;"></i>Moderação</a></li>
        <li><a href="logout.php">Sair</a></li>
      </ul>
    </div>
  </div>
</nav>

<!-- puxa o menu lateral (computador) e a barra de baixo (celular) do arquivo navegacao.php -->
<?php include 'navegacao.php'; ?>

<!-- CONTEÚDO DO PAINEL -->
<main class="painel-container">
  
  <!-- Cabeçalho -->
  <div class="painel-header">
    <h1>
      <i class="fa-solid fa-shield-halved"></i>
      Painel de Moderação
      <?php if ($is_moderador): ?>
        <span class="tag-moderador">
          <i class="fa-solid fa-user-tie"></i> Moderador
        </span>
      <?php elseif ($is_admin): ?>
        <span class="tag-administrador">
          <i class="fa-solid fa-crown"></i> Administrador
        </span>
      <?php endif; ?>
    </h1>
    <p>Gerencie usuários, visualize estatísticas e mantenha o fórum organizado</p>
  </div>

  <!-- Navegação entre seções - AGORA COM LINKS REAIS -->
  <div class="secao-navegacao">
    <a href="moderacao.php?secao=usuarios" class="secao-link" style="background: <?= $secao_atual === 'usuarios' ? '#667eea' : '#3a3a3a' ?>; color: <?= $secao_atual === 'usuarios' ? 'white' : '#ddd' ?>;">
      <i class="fa-solid fa-users"></i> Usuários
    </a>
    <a href="moderacao.php?secao=feedbacks" class="secao-link" style="background: <?= $secao_atual === 'feedbacks' ? '#667eea' : '#3a3a3a' ?>; color: <?= $secao_atual === 'feedbacks' ? 'white' : '#ddd' ?>;">
      <i class="fa-solid fa-comments"></i> Feedbacks
      <?php if ($feedbacks_nao_lidos > 0): ?>
        <span style="background: #e74c3c; color: white; border-radius: 50%; width: 20px; height: 20px; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; margin-left: 5px;">
          <?= $feedbacks_nao_lidos ?>
        </span>
      <?php endif; ?>
    </a>
  </div>

  <!-- Mensagens de feedback -->
  <?php if ($msg): ?>
    <div class="alert alert-success">
      <i class="fa-solid fa-check-circle"></i> <?= htmlspecialchars($msg) ?>
    </div>
  <?php endif; ?>
  
  <?php if ($error): ?>
    <div class="alert alert-error">
      <i class="fa-solid fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
    </div>
  <?php endif; ?>

  <!-- Seção de Usuários -->
  <?php if ($secao_atual === 'usuarios'): ?>
    <!-- Estatísticas -->
    <div class="estatisticas-grid">
      <div class="estatistica-card">
        <h3><i class="fa-solid fa-user-plus"></i> Usuários Cadastrados</h3>
        <div class="estatistica-valor"><?= $usuarios_semana ?></div>
        <div class="estatistica-periodo">Esta semana</div>
        <div class="estatistica-valor" style="font-size: 24px; color: #aaa;"><?= $usuarios_mes ?></div>
        <div class="estatistica-periodo">Este mês</div>
      </div>

      <div class="estatistica-card">
        <h3><i class="fa-solid fa-file-lines"></i> Tópicos Criados</h3>
        <div class="estatistica-valor"><?= $topicos_semana ?></div>
        <div class="estatistica-periodo">Esta semana</div>
        <div class="estatistica-valor" style="font-size: 24px; color: #aaa;"><?= $topicos_mes ?></div>
        <div class="estatistica-periodo">Este mês</div>
      </div>

      <div class="estatistica-card">
        <h3><i class="fa-solid fa-comments"></i> Feedbacks</h3>
        <div class="estatistica-valor"><?= $feedbacks_semana ?></div>
        <div class="estatistica-periodo">Esta semana</div>
        <div class="estatistica-valor" style="font-size: 24px; color: #aaa;"><?= $feedbacks_mes ?></div>
        <div class="estatistica-periodo">Este mês</div>
      </div>

      <div class="estatistica-card">
        <h3><i class="fa-solid fa-chart-line"></i> Atividade</h3>
        <div class="estatistica-valor"><?= $topicos_semana + $usuarios_semana ?></div>
        <div class="estatistica-periodo">Ações esta semana</div>
      </div>
    </div>

    <!-- Barra de busca -->
    <div class="busca-container">
      <form method="GET" action="">
        <input type="hidden" name="secao" value="usuarios">
        <input type="text" name="busca" placeholder="Buscar por nome, ID ou email..." value="<?= htmlspecialchars($busca) ?>">
        <button type="submit"><i class="fa-solid fa-search"></i> Buscar</button>
        <?php if (!empty($busca)): ?>
          <a href="moderacao.php?secao=usuarios" class="btn-secondary" style="text-decoration: none; padding: 10px 15px;">Limpar</a>
        <?php endif; ?>
      </form>
    </div>

    <!-- Tabela de Usuários -->
    <div class="usuarios-table">
      <div style="padding: 20px; border-bottom: 1px solid #444;">
        <h2 style="margin: 0; color: #f1f1f1;">
          <i class="fa-solid fa-users"></i> Lista de Usuários
          <span style="font-size: 14px; color: #aaa; margin-left: 10px;">(<?= count($usuarios) ?> registros)</span>
        </h2>
        <?php if ($is_moderador): ?>
          <p style="margin: 5px 0 0 0; color: #ff6b6b; font-size: 14px;">
            <i class="fa-solid fa-info-circle"></i> Você é moderador e só pode modificar usuários comuns (nível 0)
          </p>
        <?php endif; ?>
      </div>
      
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Nome</th>
            <th>Situação</th>
            <th>Nível</th>
            <th>Tópicos</th>
            <th>Comentários</th>
            <th>Cadastro</th>
            <th>Ações</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($usuarios)): ?>
            <tr>
              <td colspan="8" style="text-align: center; padding: 40px; color: #aaa;">
                <i class="fa-solid fa-users-slash" style="font-size: 48px; margin-bottom: 15px;"></i>
                <p>Nenhum usuário encontrado</p>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach($usuarios as $usuario): ?>
              <?php 
              // Definir situação do usuário (inativo = 1, ativo = 0 ou null)
              $inativo = $usuario['inativo'] ?? 0;
              $situacao_class = $inativo == 1 ? 'status-inativo' : 'status-ativo';
              $situacao_text = $inativo == 1 ? 'INATIVO' : 'ATIVO';
              
              $nivel_alvo = $usuario['nivel_acesso'] ?? 0;
              $pode_editar = podeEditarUsuario($nivel_logado, $nivel_alvo);
              
              $nivel_class = 'nivel-' . $nivel_alvo;
              $nivel_text = match($nivel_alvo) {
                  0 => 'Usuário',
                  1 => 'Moderador',
                  2 => 'Administrador',
                  default => 'Usuário'
              };
              
              // Adicionar classe especial para moderadores e administradores (quando não podem ser editados)
              if ($nivel_alvo > 0 && !$pode_editar) {
                  $nivel_class .= ' nivel-protegido';
              }
              
              // Verificar se é o próprio perfil
              $eh_proprio_perfil = ($usuario['usuario_id'] == $usuario_id);
              $link_perfil = $eh_proprio_perfil ? 'perfil.php' : 'perfilpublico.php?usuario_id=' . $usuario['usuario_id'];
              ?>
              <tr>
                <td><strong><?= htmlspecialchars($usuario['usuario_id']) ?></strong></td>
                <td>
                  <a href="<?= $link_perfil ?>" style="text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;">
                    <img src="<?= !empty($usuario['avatar']) ? 'uploads/' . htmlspecialchars($usuario['avatar']) : 'profil default instagram.png'; ?>" 
                         alt="Avatar" 
                         style="width: 30px; height: 30px; border-radius: 50%; object-fit: cover;">
                    <div>
                      <?= htmlspecialchars($usuario['nome']) ?>
                      <?php if ($nivel_alvo == 1): ?>
                        <span class="tag-moderador">MOD</span>
                      <?php elseif ($nivel_alvo == 2): ?>
                        <span class="tag-administrador">ADMIN</span>
                      <?php endif; ?>
                      <div style="font-size: 11px; color: #888; margin-top: 2px;">
                        <i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($usuario['email']) ?>
                      </div>
                    </div>
                  </a>
                </td>
                <td>
                  <span class="status-badge <?= $situacao_class ?>">
                    <?php if ($inativo == 1): ?>
                      <i class="fa-solid fa-user-slash"></i> <?= $situacao_text ?>
                    <?php else: ?>
                      <i class="fa-solid fa-user-check"></i> <?= $situacao_text ?>
                    <?php endif; ?>
                  </span>
                </td>
                <td>
                  <span class="nivel-badge <?= $nivel_class ?>">
                    <?= $nivel_text ?>
                    <?php if ($nivel_alvo > 0 && !$pode_editar): ?>
                      <i class="fa-solid fa-shield" style="margin-left: 5px;"></i>
                    <?php endif; ?>
                  </span>
                </td>
                <td><?= htmlspecialchars($usuario['total_topicos'] ?? 0) ?></td>
                <td><?= htmlspecialchars($usuario['total_comentarios'] ?? 0) ?></td>
                <td><?= date('d/m/Y', strtotime($usuario['criado_em'])) ?></td>
                <td>
                  <?php if ($pode_editar): ?>
                    <button class="btn-acao btn-editar" onclick="abrirModalEditar('<?= htmlspecialchars($usuario['usuario_id']) ?>', '<?= htmlspecialchars(addslashes($usuario['nome'])) ?>', '<?= htmlspecialchars(addslashes($usuario['email'])) ?>', <?= $usuario['nivel_acesso'] ?? 0 ?>)" title="Editar usuário">
                      <i class="fa-solid fa-edit"></i>
                    </button>
                  <?php else: ?>
                    <button class="btn-acao btn-desabilitado" title="Sem permissão para editar este nível" disabled>
                      <i class="fa-solid fa-ban"></i>
                    </button>
                  <?php endif; ?>
                  
                  <?php if ($pode_editar): ?>
                    <button class="btn-acao btn-senha" onclick="abrirModalSenha('<?= htmlspecialchars($usuario['usuario_id']) ?>', <?= $nivel_alvo ?>)" title="Alterar senha">
                      <i class="fa-solid fa-key"></i>
                    </button>
                  <?php else: ?>
                    <button class="btn-acao btn-desabilitado" title="Sem permissão para alterar senha" disabled>
                      <i class="fa-solid fa-ban"></i>
                    </button>
                  <?php endif; ?>
                  
                  <?php if ($pode_editar): ?>
                    <?php if ($inativo == 0): ?>
                      <button class="btn-acao btn-inativar" onclick="inativarUsuario('<?= htmlspecialchars($usuario['usuario_id']) ?>', '<?= htmlspecialchars(addslashes($usuario['nome'])) ?>', <?= $nivel_alvo ?>)" title="Inativar usuário">
                        <i class="fa-solid fa-user-slash"></i>
                      </button>
                    <?php else: ?>
                      <button class="btn-acao btn-ativar" onclick="ativarUsuario('<?= htmlspecialchars($usuario['usuario_id']) ?>', '<?= htmlspecialchars(addslashes($usuario['nome'])) ?>', <?= $nivel_alvo ?>)" title="Ativar usuário">
                        <i class="fa-solid fa-user-check"></i>
                      </button>
                    <?php endif; ?>
                  <?php else: ?>
                    <button class="btn-acao btn-desabilitado" title="Sem permissão para alterar status" disabled>
                      <i class="fa-solid fa-ban"></i>
                    </button>
                  <?php endif; ?>
                  
                  <?php if ($pode_editar): ?>
                    <button class="btn-acao btn-delete-topics" onclick="confirmarExclusaoTopicos('<?= htmlspecialchars($usuario['usuario_id']) ?>', '<?= htmlspecialchars(addslashes($usuario['nome'])) ?>', <?= $nivel_alvo ?>)" title="Excluir tópicos do usuário">
                      <i class="fa-solid fa-trash-alt"></i>
                    </button>
                  <?php else: ?>
                    <button class="btn-acao btn-desabilitado" title="Sem permissão para excluir tópicos" disabled>
                      <i class="fa-solid fa-ban"></i>
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <!-- Seção de Feedbacks -->
  <?php if ($secao_atual === 'feedbacks'): ?>
    <div class="usuarios-table">
      <div style="padding: 20px; border-bottom: 1px solid #444;">
        <h2 style="margin: 0; color: #f1f1f1;">
          <i class="fa-solid fa-comments"></i> Feedbacks dos Usuários
          <span style="font-size: 14px; color: #aaa; margin-left: 10px;">(<?= count($feedbacks) ?> feedbacks)</span>
        </h2>
        <p style="margin: 5px 0 0 0; color: #aaa; font-size: 14px;">
          <i class="fa-solid fa-info-circle"></i> Feedbacks enviados pelos usuários do sistema
        </p>
      </div>
      
      <div style="padding: 20px;">
        <!-- Barra de busca de feedbacks -->
        <div class="busca-container">
          <form method="GET" action="">
            <input type="hidden" name="secao" value="feedbacks">
            <input type="text" name="busca_feedback" placeholder="Buscar por nome, email ou mensagem..." 
                   value="<?= htmlspecialchars($busca_feedback) ?>">
            <button type="submit"><i class="fa-solid fa-search"></i> Buscar</button>
            <?php if (!empty($busca_feedback)): ?>
              <a href="moderacao.php?secao=feedbacks" class="btn-secondary" style="text-decoration: none; padding: 10px 15px;">Limpar</a>
            <?php endif; ?>
          </form>
        </div>
        
        <?php if (empty($feedbacks)): ?>
          <div style="text-align: center; padding: 40px; color: #aaa;">
            <i class="fa-solid fa-comments-slash" style="font-size: 48px; margin-bottom: 15px;"></i>
            <p>Nenhum feedback encontrado</p>
            <p style="font-size: 14px; margin-top: 10px;">
              <a href="feedback.php" style="color: #3498db; text-decoration: none;">
                <i class="fa-solid fa-plus"></i> Envie um feedback
              </a>
            </p>
          </div>
        <?php else: ?>
          <?php foreach($feedbacks as $feedback): ?>
            <div class="feedback-item <?= $feedback['lido'] ? 'feedback-lido' : 'feedback-nao-lido' ?>">
              <div class="feedback-header">
                <div class="feedback-user">
                  <img src="<?= !empty($feedback['avatar']) ? 'uploads/' . htmlspecialchars($feedback['avatar']) : 'profil default instagram.png'; ?>" 
                       alt="Avatar" 
                       style="width: 30px; height: 30px; border-radius: 50%; object-fit: cover;">
                  <div>
                    <strong><?= htmlspecialchars($feedback['usuario_nome']) ?></strong>
                    <div class="feedback-email">
                      <i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($feedback['usuario_email']) ?>
                    </div>
                    <div style="font-size: 12px; color: #aaa;">ID: <?= $feedback['usuario_id'] ?></div>
                  </div>
                </div>
                <div class="feedback-date">
                  <i class="fa-solid fa-calendar"></i> <?= date('d/m/Y H:i', strtotime($feedback['criado_em'])) ?>
                  <?php if ($feedback['lido']): ?>
                    <br><small><i class="fa-solid fa-eye"></i> Lido por: <?= htmlspecialchars($feedback['moderador_nome'] ?? 'Sistema') ?></small>
                    <br><small><i class="fa-solid fa-clock"></i> Em: <?= date('d/m/Y H:i', strtotime($feedback['lido_em'])) ?></small>
                  <?php endif; ?>
                </div>
              </div>
              
              <div class="feedback-content">
                <?= nl2br(htmlspecialchars($feedback['mensagem'])) ?>
              </div>
              
              <div class="feedback-actions">
                <?php if (!$feedback['lido']): ?>
                  <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="marcar_feedback_lido">
                    <input type="hidden" name="feedback_id" value="<?= $feedback['feedback_id'] ?>">
                  </form>
                <?php endif; ?>
                
                <form method="POST" style="display: inline;" onsubmit="return confirm('Tem certeza que deseja excluir este feedback?');">
                  <input type="hidden" name="action" value="excluir_feedback">
                  <input type="hidden" name="feedback_id" value="<?= $feedback['feedback_id'] ?>">
                </form>
                
               
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

</main>

<!-- Modal Editar Usuário -->
<div id="modalEditar" class="modal">
  <div class="modal-content">
    <div class="modal-header">
      <h3><i class="fa-solid fa-user-edit"></i> Editar Usuário</h3>
      <button class="modal-close" onclick="fecharModal('modalEditar')">&times;</button>
    </div>
    <form id="formEditar" method="POST">
      <input type="hidden" name="action" value="update_user">
      <input type="hidden" name="id" id="editarId">
      
      <div class="form-group">
        <label for="editarNome">Nome:</label>
        <input type="text" id="editarNome" name="nome" required>
      </div>
      
      <div class="form-group">
        <label for="editarEmail">Email:</label>
        <input type="email" id="editarEmail" name="email" required>
      </div>
      
      <div class="form-group">
        <label for="editarNivel">Nível de Acesso:</label>
        <select id="editarNivel" name="nivel_acesso" <?php echo ($is_moderador) ? 'disabled' : ''; ?>>
          <option value="0">Usuário</option>
          <option value="1">Moderador</option>
          <option value="2">Administrador</option>
        </select>
        <?php if ($is_moderador): ?>
          <p style="color: #ff6b6b; font-size: 12px; margin-top: 5px;">
            <i class="fa-solid fa-info-circle"></i> Moderadores não podem alterar níveis de acesso
          </p>
        <?php endif; ?>
      </div>
      
      <div class="form-actions">
        <button type="button" class="btn-secondary" onclick="fecharModal('modalEditar')">Cancelar</button>
        <button type="submit" class="btn-primary">Salvar Alterações</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Alterar Senha -->
<div id="modalSenha" class="modal">
  <div class="modal-content">
    <div class="modal-header">
      <h3><i class="fa-solid fa-key"></i> Alterar Senha</h3>
      <button class="modal-close" onclick="fecharModal('modalSenha')">&times;</button>
    </div>
    <form id="formSenha" method="POST">
      <input type="hidden" name="action" value="update_password">
      <input type="hidden" name="id" id="senhaId">
      
      <div class="form-group">
        <label for="senhaNova">Nova Senha:</label>
        <input type="password" id="senhaNova" name="senha_nova" required minlength="6" placeholder="Mínimo 6 caracteres">
      </div>
      
      <div class="form-group">
        <label for="senhaConfirm">Confirmar Senha:</label>
        <input type="password" id="senhaConfirm" required placeholder="Digite novamente">
      </div>
      
      <div class="form-actions">
        <button type="button" class="btn-secondary" onclick="fecharModal('modalSenha')">Cancelar</button>
        <button type="submit" class="btn-primary">Alterar Senha</button>
      </div>
    </form>
  </div>
</div>

<script>
// Configurar dropdown do usuário
document.addEventListener('DOMContentLoaded', function() {
    const userIcon = document.getElementById('userIcon');
    const userDropdown = document.getElementById('userDropdown');
    
    if (userIcon && userDropdown) {
        userIcon.addEventListener('click', function(e) {
            e.stopPropagation();
            userDropdown.style.display = userDropdown.style.display === 'block' ? 'none' : 'block';
        });
        
        document.addEventListener('click', function(e) {
            if (!userIcon.contains(e.target) && !userDropdown.contains(e.target)) {
                userDropdown.style.display = 'none';
            }
        });
    }
});

// Funções para modais
function abrirModal(modalId) {
    document.getElementById(modalId).style.display = 'flex';
}

function fecharModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

function abrirModalEditar(userId, userName, userEmail, userLevel) {
    <?php if ($is_moderador): ?>
        if (userLevel > 0) {
            alert(" ATENÇÃO \n\nVocê não tem permissão para editar moderadores ou administradores!");
            return false;
        }
    <?php endif; ?>
    
    document.getElementById('editarId').value = userId;
    document.getElementById('editarNome').value = userName;
    document.getElementById('editarEmail').value = userEmail;
    document.getElementById('editarNivel').value = userLevel;
    
    <?php if ($is_moderador): ?>
        document.getElementById('editarNivel').disabled = true;
    <?php endif; ?>
    
    abrirModal('modalEditar');
}

function abrirModalSenha(userId, userLevel) {
    <?php if ($is_moderador): ?>
        if (userLevel > 0) {
            alert(" ATENÇÃO \n\nVocê não tem permissão para alterar senha de moderadores ou administradores!");
            return false;
        }
    <?php endif; ?>
    
    document.getElementById('senhaId').value = userId;
    document.getElementById('senhaNova').value = '';
    document.getElementById('senhaConfirm').value = '';
    abrirModal('modalSenha');
}

// Validação de senha
const formSenha = document.getElementById('formSenha');
if (formSenha) {
    formSenha.addEventListener('submit', function(e) {
        const senhaNova = document.getElementById('senhaNova').value;
        const senhaConfirm = document.getElementById('senhaConfirm').value;
        
        if (senhaNova !== senhaConfirm) {
            e.preventDefault();
            alert('As senhas não coincidem!');
            return false;
        }
        
        if (senhaNova.length < 6) {
            e.preventDefault();
            alert('A senha deve ter no mínimo 6 caracteres!');
            return false;
        }
        
        return true;
    });
}

// Função para INATIVAR usuário
function inativarUsuario(userId, userName, userLevel) {
    <?php if ($is_moderador): ?>
        if (userLevel > 0) {
            alert(" ATENÇÃO \n\nVocê não tem permissão para inativar moderadores ou administradores!");
            return false;
        }
    <?php endif; ?>
    
    if (confirm(` CONFIRMAR INATIVAÇÃO \n\nDeseja INATIVAR o usuário:\n\n Nome: ${userName}\n ID: ${userId}\n\n O usuário será marcado como INATIVO no banco de dados\n Ele NÃO será excluído, apenas inativado\n Pode ser reativado a qualquer momento`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'inativar_usuario';
        form.appendChild(actionInput);
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'id';
        idInput.value = userId;
        form.appendChild(idInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

// Função para ATIVAR usuário
function ativarUsuario(userId, userName, userLevel) {
    <?php if ($is_moderador): ?>
        if (userLevel > 0) {
            alert(" ATENÇÃO \n\nVocê não tem permissão para ativar moderadores ou administradores!");
            return false;
        }
    <?php endif; ?>
    
    if (confirm(` CONFIRMAR ATIVAÇÃO \n\nDeseja ATIVAR o usuário:\n\n Nome: ${userName}\n ID: ${userId}\n\n O usuário será marcado como ATIVO no banco de dados\n Ele poderá acessar o sistema normalmente`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'ativar_usuario';
        form.appendChild(actionInput);
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'id';
        idInput.value = userId;
        form.appendChild(idInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

// Confirmar exclusão de tópicos
function confirmarExclusaoTopicos(userId, userName, userLevel) {
    <?php if ($is_moderador): ?>
        if (userLevel > 0) {
            alert(" ATENÇÃO \n\nVocê não tem permissão para excluir tópicos de moderadores ou administradores!");
            return false;
        }
    <?php endif; ?>
    
    if (confirm(`ATENÇÃO!\n\nDeseja excluir TODOS os tópicos do usuário "${userName}"?\n\nEsta ação não pode ser desfeita!`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '';
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'delete_topicos';
        form.appendChild(actionInput);
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'id';
        idInput.value = userId;
        form.appendChild(idInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

// Função para copiar email
function copiarEmail(email) {
    navigator.clipboard.writeText(email).then(function() {
        alert('Email copiado para a área de transferência: ' + email);
    }, function(err) {
        console.error('Erro ao copiar email: ', err);
        // Fallback para navegadores antigos
        var tempInput = document.createElement('input');
        tempInput.value = email;
        document.body.appendChild(tempInput);
        tempInput.select();
        document.execCommand('copy');
        document.body.removeChild(tempInput);
        alert('Email copiado para a área de transferência: ' + email);
    });
}

// Fechar modal ao clicar fora
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
}

// Auto-remover mensagens após 5 segundos
setTimeout(() => {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        alert.style.opacity = '0';
        alert.style.transition = 'opacity 0.3s';
        setTimeout(() => alert.remove(), 300);
    });
}, 5000);
</script>

<!-- kydra.js: notificações, "há 5 min", atalhos etc. Tem que ser o ÚLTIMO script pra o sino novo substituir o antigo -->
<script src="kydra.js"></script>
</body>
</html>