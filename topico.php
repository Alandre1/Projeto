<?php
// Iniciar sessão IMEDIATAMENTE
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// ambiente de desenvolvimento
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'sessao.php';
require_login();
require 'conexao.php';

// ID do usuário logado
$usuario_id = $_SESSION['usuario_id'] ?? null;
if (empty($usuario_id)) {
    header("Location: index.php"); // manda pro login. Antes mandava pra "login.php", que não existe (dava "Not Found"); o login é o index.php
    exit;
}

// Buscar dados do usuário logado INCLUINDO NIVEL DE ACESSO
$stmtUser = $pdo->prepare("SELECT *, nivel_acesso FROM usuarios WHERE usuario_id = ?");
$stmtUser->execute([$usuario_id]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

// Verificar níveis de acesso
$is_moderador = ($user['nivel_acesso'] ?? 0) >= 1;
$is_admin = ($user['nivel_acesso'] ?? 0) == 2;

// ===== BARRA DE PESQUISA FUNCIONAL =====
$busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';

// ============================================
// FUNÇÕES DE NOTIFICAÇÃO
// ============================================

function criarNotificacao($pdo, $para_usuario_id, $tipo, $origem_id, $origem_tipo, $mensagem) {
    $stmt = $pdo->prepare("INSERT INTO notificacoes (usuario_id, tipo, origem_id, origem_tipo, mensagem) 
                           VALUES (?, ?, ?, ?, ?)");
    return $stmt->execute([$para_usuario_id, $tipo, $origem_id, $origem_tipo, $mensagem]);
}

function contarNaoLidas($pdo, $usuario_id) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM notificacoes 
                           WHERE usuario_id = ? AND lida = 0");
    $stmt->execute([$usuario_id]);
    $result = $stmt->fetch();
    return $result['total'] ?? 0;
}

$topico_id = $_GET['id'] ?? null;
if (!$topico_id) {
    die("Erro: tópico não encontrado.");
}

// Processar envio de comentário COM IMAGEM
// (as exclusões agora também chegam por POST, então pulo esse bloco quando é exclusão)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['excluir_comentario']) && !isset($_POST['excluir_topico'])) {
    $comentario = trim($_POST['comentario'] ?? '');
    $responde_a = !empty($_POST['responde_a']) ? (int)$_POST['responde_a'] : 0;
    $imagem_path = null;
    
    // Processar upload de imagem
    if (isset($_FILES['imagem']) && $_FILES['imagem']['error'] !== 4) {
        $imagem = $_FILES['imagem'];
        
        if ($imagem['error'] === UPLOAD_ERR_OK) {
            // antes conferia $imagem['type'], que é o navegador que diz (dá pra falsificar),
            // e pegava a extensão do nome do arquivo. agora o tipo vem do conteúdo (sessao.php)
            $ext = extensao_imagem($imagem['tmp_name']);

            if ($ext) {
                if ($imagem['size'] <= 5 * 1024 * 1024) {
                    $upload_dir = 'uploads/';

                    $nome_arquivo = 'comentario_' . uniqid() . '_' . time() . '.' . $ext;
                    $caminho_completo = $upload_dir . $nome_arquivo;
                    
                    if (move_uploaded_file($imagem['tmp_name'], $caminho_completo)) {
                        $imagem_path = $caminho_completo;
                    } else {
                        $erro_comentario = "Falha ao salvar a imagem.";
                    }
                } else {
                    $erro_comentario = "Arquivo muito grande. Tamanho máximo: 5MB.";
                }
            } else {
                $erro_comentario = "Tipo de arquivo não permitido.";
            }
        } elseif ($imagem['error'] !== UPLOAD_ERR_NO_FILE) {
            $erro_comentario = "Erro no upload da imagem.";
        }
    }
    
    if (!empty($comentario) || $imagem_path) {
        try {
            if ($imagem_path) {
                $stmt = $pdo->prepare("INSERT INTO comentarios (topico_id, usuario_id, comentario, Imagens, responde_a, criado_em) VALUES (?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$topico_id, $usuario_id, $comentario, $imagem_path, $responde_a]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO comentarios (topico_id, usuario_id, comentario, Imagens, responde_a, criado_em) VALUES (?, ?, ?, '', ?, NOW())");
                $stmt->execute([$topico_id, $usuario_id, $comentario, $responde_a]);
            }
            
            // SISTEMA DE NOTIFICAÇÕES
            $novo_comentario_id = $pdo->lastInsertId();
            
            // Buscar informações do tópico para notificação
            $stmt = $pdo->prepare("SELECT titulo, usuario_id FROM topicos WHERE topico_id = ?");
            $stmt->execute([$topico_id]);
            $topico_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($topico_info) {
                $titulo_topico = $topico_info['titulo'];
                $dono_topico_id = $topico_info['usuario_id'];
                
                if ($responde_a > 0) {
                    // 1. Notificar quem escreveu o comentário respondido
                    $stmt = $pdo->prepare("SELECT usuario_id FROM comentarios WHERE comentarios_id = ?");
                    $stmt->execute([$responde_a]);
                    $dono_comentario = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($dono_comentario && $dono_comentario['usuario_id'] != $usuario_id) {
                        criarNotificacao(
                            $pdo,
                            $dono_comentario['usuario_id'],
                            'resposta_comentario',
                            $novo_comentario_id,
                            'comentario',
                            "{$user['nome']} respondeu seu comentário no tópico '{$titulo_topico}'"
                        );
                    }
                    
                    // 2. Notificar dono do tópico
                    if ($dono_topico_id != $usuario_id && 
                        $dono_topico_id != $dono_comentario['usuario_id']) {
                        
                        criarNotificacao(
                            $pdo,
                            $dono_topico_id,
                            'comentario_topico',
                            $novo_comentario_id,
                            'comentario',
                            "{$user['nome']} comentou no seu tópico '{$titulo_topico}'"
                        );
                    }
                } else {
                    // Notificar apenas o dono do tópico
                    if ($dono_topico_id != $usuario_id) {
                        criarNotificacao(
                            $pdo,
                            $dono_topico_id,
                            'comentario_topico',
                            $novo_comentario_id,
                            'comentario',
                            "{$user['nome']} comentou no seu tópico '{$titulo_topico}'"
                        );
                    }
                }
            }
            
            header("Location: topico.php?id=" . $topico_id);
            exit;
        } catch (Exception $e) {
            $erro_comentario = "Erro ao enviar comentário: " . $e->getMessage();
        }
    } elseif (empty($comentario) && !$imagem_path) {
        $erro_comentario = "Digite um comentário ou selecione uma imagem.";
    }
}

// Processar exclusões - COMENTÁRIOS (com hierarquia de níveis)
// antes era $_GET (um link apagava). agora só por POST, com o token CSRF conferido no sessao.php
if (isset($_POST['excluir_comentario'])) {
    $comentario_id = $_POST['excluir_comentario'];
    
    // Buscar dono do comentário e seu nível de acesso
    $stmt = $pdo->prepare("SELECT c.usuario_id, u.nivel_acesso 
                           FROM comentarios c 
                           JOIN usuarios u ON c.usuario_id = u.usuario_id 
                           WHERE c.comentarios_id = ?");
    $stmt->execute([$comentario_id]);
    $comentario_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($comentario_info) {
        $comentario_dono_id = $comentario_info['usuario_id'];
        $comentario_dono_nivel = $comentario_info['nivel_acesso'];
        
        $is_dono_comentario = ($comentario_dono_id == $usuario_id);
        
        // Lógica de permissões hierárquicas
        $pode_excluir = false;
        
        if ($is_dono_comentario) {
            $pode_excluir = true; // Dono sempre pode excluir
        } elseif ($is_admin) {
            $pode_excluir = true; // Admin pode excluir qualquer coisa
        } elseif ($is_moderador && $comentario_dono_nivel < 2) {
            // Moderador só pode excluir de não-admins (nível 0 ou 1)
            $pode_excluir = true;
        }
        
        if ($pode_excluir) {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("DELETE FROM comentarios WHERE responde_a = ?");
                $stmt->execute([$comentario_id]);
                
                $stmt = $pdo->prepare("DELETE FROM comentarios WHERE comentarios_id = ?");
                $stmt->execute([$comentario_id]);
                
                $pdo->commit();
                header("Location: topico.php?id=" . $topico_id);
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                die("Erro ao excluir comentário: " . $e->getMessage());
            }
        } else {
            die("Você não tem permissão para excluir este comentário.");
        }
    }
}

// Processar exclusões - TÓPICO (com hierarquia de níveis)
// mesma coisa: só por POST
if (isset($_POST['excluir_topico'])) {
    // Buscar dono do tópico e seu nível de acesso
    $stmt = $pdo->prepare("SELECT t.usuario_id, u.nivel_acesso 
                           FROM topicos t 
                           JOIN usuarios u ON t.usuario_id = u.usuario_id 
                           WHERE t.topico_id = ?");
    $stmt->execute([$topico_id]);
    $topico_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($topico_info) {
        $topico_dono_id = $topico_info['usuario_id'];
        $topico_dono_nivel = $topico_info['nivel_acesso'];
        
        $is_dono_topico = ($topico_dono_id == $usuario_id);
        
        // Lógica de permissões hierárquicas
        $pode_excluir = false;
        
        if ($is_dono_topico) {
            $pode_excluir = true; // Dono sempre pode excluir
        } elseif ($is_admin) {
            $pode_excluir = true; // Admin pode excluir qualquer coisa
        } elseif ($is_moderador && $topico_dono_nivel < 2) {
            // Moderador só pode excluir de não-admins (nível 0 ou 1)
            $pode_excluir = true;
        }
        
        if ($pode_excluir) {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("DELETE FROM comentarios WHERE topico_id = ?");
                $stmt->execute([$topico_id]);
                
                $stmt = $pdo->prepare("DELETE FROM topicos WHERE topico_id = ?");
                $stmt->execute([$topico_id]);
                
                $pdo->commit();
                
                echo '<script type="text/javascript">
                    alert("Tópico excluído com sucesso!");
                    window.location.href = "Menu.php";
                </script>';
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                die("Erro ao excluir tópico: " . $e->getMessage());
            }
        } else {
            die("Você não tem permissão para excluir este tópico.");
        }
    }
}

// Buscar tópico com nível de acesso do autor
$sql = "SELECT t.*, u.nome AS autor_nome, u.avatar AS autor_avatar, u.nivel_acesso 
        FROM topicos t 
        JOIN usuarios u ON t.usuario_id = u.usuario_id 
        WHERE t.topico_id = :id";
$stmt = $pdo->prepare($sql);
$stmt->execute(['id' => $topico_id]);
$topico = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$topico) {
    die("Erro: tópico não existe.");
}

$topico['data_formatada'] = date("d/m/Y H:i", strtotime($topico['criado_em']));
$is_dono_topico = ($topico['usuario_id'] == $usuario_id);
$topico_autor_nivel = $topico['nivel_acesso'] ?? 0;

// Calcular se pode excluir tópico (com hierarquia)
$pode_excluir_topico = false;
if ($is_dono_topico) {
    $pode_excluir_topico = true; // Dono sempre pode excluir
} elseif ($is_admin) {
    $pode_excluir_topico = true; // Admin pode excluir qualquer coisa
} elseif ($is_moderador && $topico_autor_nivel < 2) {
    // Moderador só pode excluir de não-admins (nível 0 ou 1)
    $pode_excluir_topico = true;
}

// Processar imagens múltiplas
$imagens = !empty($topico['banner_path']) ? array_map('trim', explode(',', $topico['banner_path'])) : [];

// Função para contar todas as respostas de um comentário
function contarRespostas($comentario_id, $comentarios_flat) {
    $contagem = 0;
    foreach ($comentarios_flat as $comentario) {
        if ($comentario['responde_a'] == $comentario_id) {
            $contagem++;
            $contagem += contarRespostas($comentario['comentarios_id'], $comentarios_flat);
        }
    }
    return $contagem;
}

// Função para construir árvore de comentários
function buildCommentTree(&$comentarios, $parent_id = 0) {
    $tree = [];
    foreach ($comentarios as $key => $comentario) {
        $comentario_responde_a = (int)$comentario['responde_a'];
        
        if ($comentario_responde_a == $parent_id) {
            $comentario['num_respostas'] = contarRespostas($comentario['comentarios_id'], $comentarios);
            $children = buildCommentTree($comentarios, $comentario['comentarios_id']);
            if ($children) {
                $comentario['respostas'] = $children;
            }
            $tree[] = $comentario;
            unset($comentarios[$key]);
        }
    }
    return $tree;
}

// Buscar todos os comentários do tópico com nível de acesso
$sql = "SELECT c.*, u.nome, u.avatar, u.nivel_acesso 
        FROM comentarios c 
        JOIN usuarios u ON c.usuario_id = u.usuario_id 
        WHERE c.topico_id = :id 
        ORDER BY c.criado_em ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute(['id' => $topico_id]);
$comentarios_flat = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_comentarios = count($comentarios_flat);

// Construir árvore hierárquica de comentários
$comentarios_tree = buildCommentTree($comentarios_flat, 0);

// Função para renderizar comentários recursivamente (com hierarquia de permissões)
function renderComentarios($comentarios, $usuario_id, $is_moderador, $is_admin, $nivel = 0) {
    global $topico_id;
    foreach ($comentarios as $comentario):
        $data_comentario = date("d/m/Y • H:i", strtotime($comentario['criado_em']));
        $is_owner = ($comentario['usuario_id'] == $usuario_id);
        $nivel_autor = $comentario['nivel_acesso'] ?? 0;
        
        // Calcular se pode excluir (com hierarquia)
        $pode_excluir_comentario = false;
        if ($is_owner) {
            $pode_excluir_comentario = true; // Dono sempre pode excluir
        } elseif ($is_admin) {
            $pode_excluir_comentario = true; // Admin pode excluir qualquer coisa
        } elseif ($is_moderador && $nivel_autor < 2) {
            // Moderador só pode excluir de não-admins (nível 0 ou 1)
            $pode_excluir_comentario = true;
        }
        
        $num_respostas = $comentario['num_respostas'] ?? 0;
        $link_perfil = ($comentario['usuario_id'] == $usuario_id) ? 'perfil.php' : 'perfilpublico.php?id=' . $comentario['usuario_id'];
?>
<div class="comentario" data-comment-id="<?= $comentario['comentarios_id'] ?>" data-nivel="<?= $nivel ?>">
    <div class="comentario-content">
        <img src="<?= !empty($comentario['avatar']) ? 'uploads/' . htmlspecialchars($comentario['avatar']) : 'profil default instagram.png' ?>" 
             alt="Avatar" class="comentario-avatar">
        
        <div class="comentario-texto">
            <div class="comentario-nome">
                <a href="<?= $link_perfil ?>" style="color: inherit; text-decoration: none;">
                    <?= htmlspecialchars($comentario['nome']) ?>
                </a>
                <?php if ($nivel_autor >= 1): ?>
                <span class="moderador-badge" style="font-size: 9px; margin-left: 5px;">
                    <?= ($nivel_autor == 2) ? 'ADMIN' : 'MOD' ?>
                </span>
                <?php endif; ?>
            </div>
            <div class="comentario-meta">
                <a href="<?= $link_perfil ?>" style="color: inherit; text-decoration: none;">
                    <span>@<?= htmlspecialchars($comentario['usuario_id']) ?></span>
                </a>
                <span>• <?= $data_comentario ?></span>
                <?php if ($num_respostas > 0): ?>
                <span class="resposta-counter">• <?= $num_respostas ?> resposta<?= $num_respostas > 1 ? 's' : '' ?></span>
                <?php endif; ?>
            </div>
            
            <div class="comentario-conteudo">
                <?= nl2br(htmlspecialchars($comentario['comentario'])) ?>
            </div>
            
            <?php if (!empty($comentario['Imagens'])): ?>
            <div class="comentario-imagem-container">
                <img src="<?= htmlspecialchars($comentario['Imagens']) ?>" 
                     alt="Imagem do comentário" 
                     class="comentario-imagem"
                     onclick="abrirImagemModal('<?= htmlspecialchars($comentario['Imagens']) ?>')">
            </div>
            <?php endif; ?>
            
            <div class="comentario-acoes">
                <i class="fa-regular fa-comment reply-icon" 
                   data-comment-id="<?= $comentario['comentarios_id'] ?>"
                   data-author="<?= htmlspecialchars($comentario['nome']) ?>"></i>
                <span>Responder</span>
                
                <?php if (!empty($comentario['respostas']) || $num_respostas > 0): ?>
                <i class="fa-solid fa-chevron-down toggle-respostas" 
                   data-comment-id="<?= $comentario['comentarios_id'] ?>"
                   data-expanded="true"></i>
                <span class="toggle-text">Ocultar respostas</span>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if ($pode_excluir_comentario): ?>
        <i class="fa-solid fa-ellipsis-vertical three-dots" 
           data-target="comentario" 
           data-id="<?= $comentario['comentarios_id'] ?>"
           data-nome="<?= htmlspecialchars($comentario['nome']) ?>"
           data-moderator="<?= ($is_moderador && !$is_owner && !$is_admin && $nivel_autor < 2) ? '1' : '0' ?>"
           data-admin="<?= ($is_admin && !$is_owner) ? '1' : '0' ?>"></i>
        <?php endif; ?>
    </div>
    
    <!-- Formulário inline para resposta COM UPLOAD DE IMAGEM -->
    <div class="reply-form-inline" id="replyForm-<?= $comentario['comentarios_id'] ?>">
        <form method="POST" class="inline-reply-form" enctype="multipart/form-data">
            <div class="comentario-input-wrapper">
                <textarea name="comentario" class="comentario-input" 
                          placeholder="Responder a <?= htmlspecialchars($comentario['nome']) ?>..."></textarea>
                
                <div class="upload-container">
                    <button type="button" class="upload-imagem-btn" onclick="document.getElementById('imagem-<?= $comentario['comentarios_id'] ?>').click()">
                        <i class="fa-solid fa-image"></i> Anexar imagem
                    </button>
                    <input type="file" 
                           id="imagem-<?= $comentario['comentarios_id'] ?>" 
                           name="imagem" 
                           accept="image/*" 
                           style="display: none;"
                           onchange="previewImagem(this, 'preview-<?= $comentario['comentarios_id'] ?>')">
                    <div class="imagem-preview" id="preview-<?= $comentario['comentarios_id'] ?>"></div>
                </div>
            </div>
            <input type="hidden" name="responde_a" value="<?= $comentario['comentarios_id'] ?>">
            <div class="form-actions">
                <button type="button" class="btn-cancel cancel-inline-reply" 
                        data-comment-id="<?= $comentario['comentarios_id'] ?>">
                    Cancelar
                </button>
                <button type="submit" class="enviar-comentario">Responder</button>
            </div>
        </form>
    </div>
    
    <!-- Respostas deste comentário -->
    <?php if (!empty($comentario['respostas'])): ?>
    <div class="comentario-respostas" id="respostas-<?= $comentario['comentarios_id'] ?>">
        <?php renderComentarios($comentario['respostas'], $usuario_id, $is_moderador, $is_admin, $nivel + 1); ?>
    </div>
    <?php endif; ?>
</div>
<?php
    endforeach;
}

// Contar notificações não lidas
$total_notificacoes = contarNaoLidas($pdo, $usuario_id);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($topico['titulo']) ?> • Comentários</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
<link rel="stylesheet" href="topico.css">
<style>
    /* ESTILO PARA NOTIFICAÇÕES */
    .notification-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 10px 15px;
        border-bottom: 1px solid #eee;
    }
    
    .notification-header h4 {
        margin: 0;
        font-size: 14px;
        font-weight: 600;
    }
    
    .mark-all-read {
        background: none;
        border: none;
        color: #3498db;
        font-size: 12px;
        cursor: pointer;
        padding: 3px 8px;
    }
    
    .notification-list {
        max-height: 300px;
        overflow-y: auto;
        min-width: 300px;
    }
    
    .notification-item {
        padding: 10px 15px;
        border-bottom: 1px solid #f5f5f5;
        cursor: pointer;
        transition: background 0.2s;
    }
    
    .notification-item:hover {
        background: #f9f9f9;
    }
    
    .notification-item.unread {
        background: #f0f7ff;
        font-weight: 500;
    }
    
    .notification-text {
        margin: 0 0 5px 0;
        font-size: 13px;
        line-height: 1.4;
    }
    
    .notification-time {
        color: #888;
        font-size: 11px;
    }
    
    .notification-footer {
        text-align: center;
        padding: 8px;
        border-top: 1px solid #eee;
    }
    
    .notification-footer a {
        color: #3498db;
        text-decoration: none;
        font-size: 12px;
    }
    
    .no-notifications {
        padding: 20px;
        text-align: center;
        color: #888;
        font-style: italic;
        font-size: 13px;
    }
    
    .notification-count {
        background: #e74c3c;
        color: white;
        font-size: 11px;
        font-weight: bold;
        border-radius: 50%;
        width: 18px;
        height: 18px;
        display: flex;
        align-items: center;
        justify-content: center;
        position: absolute;
        top: -5px;
        right: -5px;
    }
    
    /* Badges de moderador e admin */
    .moderador-badge {
        background: linear-gradient(135deg, #ff6b6b 0%, #ff8e8e 100%);
        color: white;
        font-size: 10px;
        padding: 2px 6px;
        border-radius: 10px;
        margin-left: 5px;
        font-weight: bold;
    }

    .admin-badge {
        background: linear-gradient(135deg, #8B0000 0%, #dc3545 100%);
        color: white;
        font-size: 10px;
        padding: 2px 6px;
        border-radius: 10px;
        margin-left: 5px;
        font-weight: bold;
    }
</style>
<!-- layout novo (kydra.css). Fica por último porque, no CSS, a regra que vem depois ganha -->
<link rel="stylesheet" href="kydra.css" />
</head>
<body>

<?php if (isset($erro_comentario)): ?>
<div class="erro-comentario" style="color: #ff6b6b; background: rgba(255,107,107,0.1); padding: 10px; border-radius: 5px; margin-bottom: 15px; border: 1px solid #ff6b6b; text-align: center;">
    <i class="fa-solid fa-exclamation-circle"></i> <?= htmlspecialchars($erro_comentario) ?>
</div>
<?php endif; ?>

<!-- MENU -->
<nav class="menu">
    <ul class="lista-menu">
        <li><a href="#" style="color: #3498db; font-weight: bold;">
            <i class=""></i> KYDRA
        <li><a href="Menu.php">Página inicial</a></li>
        <li><a href="feedback.php">Feedback</a></li>
    </ul>

    <!-- BARRA DE PESQUISA FUNCIONAL -->
    <div class="busca-menu">
        <form method="GET" action="Menu.php" style="display: flex; align-items: center;">
            <input type="text" name="busca" placeholder="Buscar..." value="<?= htmlspecialchars($busca) ?>">
            <button type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
        </form>
    </div>

    <div class="nav-direita">
        <a href="criartopico.php" class="btn-topico">+ Criar Tópico</a>

        <!-- NOTIFICAÇÕES -->
        <div class="notification-wrapper">
            <div class="notification-icon" id="notificationIcon">
                <i class="fa-solid fa-bell"></i>
                <?php if ($total_notificacoes > 0): ?>
                <span class="notification-count" id="notificationCount"><?= ($total_notificacoes > 9) ? '9+' : $total_notificacoes ?></span>
                <?php endif; ?>
            </div>
            <div class="notification-dropdown" id="notificationDropdown">
                <div class="notification-header">
                    <h4>Notificações</h4>
                    <button class="mark-all-read" id="markAllReadBtn">Marcar todas</button>
                </div>
                <div class="notification-list" id="notificationList">
                    <div class="no-notifications">Carregando notificações...</div>
                </div>
                <div class="notification-footer">
                    <a href="#" onclick="verTodasNotificacoes()">Ver todas</a>
                </div>
            </div>
        </div>

        <!-- MENU DO USUÁRIO COM BADGE -->
        <div class="user-menu">
            <div class="user-icon" id="userIcon">
                <img src="<?php echo !empty($user['avatar']) ? 'uploads/' . htmlspecialchars($user['avatar']) : 'profil default instagram.png'; ?>" alt="Avatar">
                <?php if ($is_moderador): ?>
                    <div style="position: absolute; bottom: -5px; right: -5px; background: <?php echo $is_admin ? '#dc3545' : '#28a745'; ?>; color: white; width: 16px; height: 16px; border-radius: 50%; font-size: 10px; display: flex; align-items: center; justify-content: center; border: 2px solid white;">
                        <?php echo $is_admin ? 'A' : 'M'; ?>
                    </div>
                <?php endif; ?>
            </div>
            <ul class="dropdown" id="userDropdown">
                <li><a href="perfil.php">Perfil</a></li>
                
                <?php if ($is_moderador): ?>
                    <li>
                        <a href="moderacao.php">
                            <i class="fa-solid fa-shield-halved" style="margin-right: 8px; color: #ff6b6b;"></i>
                            Moderação
                        </a>
                    </li>
                <?php endif; ?>
                <li><a href="logout.php">Sair</a></li>
            </ul>
        </div>
    </div>
</nav>

<!-- puxa o menu lateral (computador) e a barra de baixo (celular) do arquivo navegacao.php -->
<?php include 'navegacao.php'; ?>

<!-- CONTEÚDO PRINCIPAL -->
<div class="conteudo-forum">
    <div class="area-posts">
        <!-- TÓPICO -->
        <div class="post-card">
            <div class="post-header">
                <img src="<?= !empty($topico['autor_avatar']) ? 'uploads/' . htmlspecialchars($topico['autor_avatar']) : 'profil default instagram.png' ?>" 
                     alt="Avatar" class="post-avatar">
                <div class="post-info">
                    <div class="post-name">
                        <a href="<?= ($topico['usuario_id'] == $usuario_id) ? 'perfil.php' : 'perfilpublico.php?id=' . $topico['usuario_id'] ?>" 
                           style="color: inherit; text-decoration: none;">
                            <?= htmlspecialchars($topico['autor_nome']) ?>
                        </a>
                        <?php if ($topico['nivel_acesso'] >= 1): ?>
                            <span class="moderador-badge" style="font-size: 9px; margin-left: 5px;">
                                <?= ($topico['nivel_acesso'] == 2) ? 'ADMIN' : 'MOD' ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="post-meta">
                        <a href="<?= ($topico['usuario_id'] == $usuario_id) ? 'perfil.php' : 'perfilpublico.php?id=' . $topico['usuario_id'] ?>" 
                           style="color: inherit; text-decoration: none;">
                            <span>@<?= htmlspecialchars($topico['usuario_id']) ?></span>
                        </a>
                        <span>• <?= $topico['data_formatada'] ?></span>
                        <span>• <?= $total_comentarios ?> comentário<?= $total_comentarios != 1 ? 's' : '' ?></span>
                    </div>
                </div>
                <?php if ($pode_excluir_topico): ?>
                <i class="fa-solid fa-ellipsis-vertical three-dots" 
                   data-target="topico" 
                   data-id="<?= $topico['topico_id'] ?>"
                   data-nome="<?= htmlspecialchars($topico['autor_nome']) ?>"
                   data-moderator="<?= ($is_moderador && !$is_dono_topico && !$is_admin && $topico_autor_nivel < 2) ? '1' : '0' ?>"
                   data-admin="<?= ($is_admin && !$is_dono_topico) ? '1' : '0' ?>"></i>
                <?php endif; ?>
            </div>
            
            <h1 class="post-titulo"><?= htmlspecialchars($topico['titulo']) ?></h1>
            
            <div class="post-texto">
                <?= nl2br(htmlspecialchars($topico['conteudo'])) ?>
            </div>
            
            <?php if (!empty($imagens)): ?>
            <!-- SISTEMA DE GRID DE IMAGENS -->
            <div class="post-imagens-grid">
                <?php if (count($imagens) === 1): ?>
                    <div class="single-image">
                        <img src="uploads/<?= htmlspecialchars(trim($imagens[0])) ?>" 
                             alt="Imagem do tópico" 
                             class="post-imagem"
                             onclick="abrirImagemModal('uploads/<?= htmlspecialchars(trim($imagens[0])) ?>')">
                    </div>
                <?php elseif (count($imagens) === 2): ?>
                    <div class="two-images-grid">
                        <?php foreach ($imagens as $index => $imagem): ?>
                        <div class="grid-item">
                            <img src="uploads/<?= htmlspecialchars(trim($imagem)) ?>" 
                                 alt="Imagem <?= $index + 1 ?> do tópico" 
                                 class="post-imagem"
                                 onclick="abrirImagemModal('uploads/<?= htmlspecialchars(trim($imagem)) ?>')">
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php elseif (count($imagens) >= 3): ?>
                    <div class="multi-images-grid">
                        <?php for ($i = 0; $i < min(4, count($imagens)); $i++): ?>
                        <div class="grid-item <?= $i === 3 && count($imagens) > 4 ? 'with-overlay' : '' ?>">
                            <img src="uploads/<?= htmlspecialchars(trim($imagens[$i])) ?>" 
                                 alt="Imagem <?= $i + 1 ?> do tópico" 
                                 class="post-imagem"
                                 onclick="abrirImagemModal('uploads/<?= htmlspecialchars(trim($imagens[$i])) ?>')">
                            <?php if ($i === 3 && count($imagens) > 4): ?>
                            <div class="image-overlay" onclick="mostrarTodasImagens()">
                                +<?= count($imagens) - 4 ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            
            <div class="post-acoes">
                <i class="fa-regular fa-comment" id="showMainCommentForm"></i>
                <span class="comment-count"><?= $total_comentarios ?></span>
            </div>
        </div>

        <!-- INDICADOR DE RESPOSTA -->
        <div class="reply-indicator" id="replyIndicator">
            <span>Respondendo a <span id="replyingUser"></span></span>
            <button id="cancelReply">Cancelar</button>
        </div>

        <!-- COMENTÁRIOS -->
        <div class="comentarios-container">
            <div class="comentario-header">
                <h3>Comentários (<?= $total_comentarios ?>)</h3>
                <button class="show-comment-form" id="showCommentFormBtn">
                    <i class="fa-regular fa-comment"></i> Adicionar Comentário
                </button>
            </div>
            
            <!-- Formulário principal de comentário -->
            <form method="POST" class="comentario-form" id="mainCommentForm" enctype="multipart/form-data">
                <div class="comentario-input-wrapper">
                    <textarea name="comentario" class="comentario-input" id="comentarioInput" 
                              placeholder="Adicione um comentário..."></textarea>
                    
                    <div class="upload-container">
                        <button type="button" class="upload-imagem-btn" onclick="document.getElementById('mainImagemInput').click()">
                            <i class="fa-solid fa-image"></i> Anexar imagem
                        </button>
                        <input type="file" 
                               id="mainImagemInput" 
                               name="imagem" 
                               accept="image/*" 
                               style="display: none;"
                               onchange="previewImagem(this, 'mainImagePreview')">
                        <div class="imagem-preview" id="mainImagePreview"></div>
                    </div>
                </div>
                <input type="hidden" name="responde_a" id="respondeA" value="0">
                <div class="form-actions">
                    <div></div>
                    <button type="submit" class="enviar-comentario">Comentar</button>
                </div>
            </form>
            
            <div class="comentarios-list" id="comentariosList">
                <?php if (!empty($comentarios_tree)): ?>
                    <?php renderComentarios($comentarios_tree, $usuario_id, $is_moderador, $is_admin); ?>
                <?php else: ?>
                    <p style="color: #aaa; text-align: center; padding: 20px;">Nenhum comentário ainda. Seja o primeiro a comentar!</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- SIDEBAR -->
    <div class="lateral-direita">
        <div class="box-lateral">
            <h2>Sobre o Tópico</h2>
            <p>Postado por: <strong><?= htmlspecialchars($topico['autor_nome']) ?></strong></p>
            <p>Data: <?= $topico['data_formatada'] ?></p>
            <p>Comentários: <?= $total_comentarios ?></p>
            <?php if (!empty($imagens)): ?>
            <p>Imagens: <?= count($imagens) ?></p>
            <?php endif; ?>
        </div>
        
        <div class="box-lateral">
            <h2>Regras</h2>
            <ul style="padding-left: 20px; margin-top: 10px;">
                <li>Seja respeitoso</li>
                <li>Mantenha o foco no tema</li>
                <li>Evite spam</li>
            </ul>
        </div>
    </div>
</div>

<!-- MODAL PARA IMAGEM EM TELA CHEIA -->
<div class="imagem-modal" id="imagemModal">
    <div class="imagem-modal-content">
        <span class="fechar-modal" onclick="fecharModalImagem()">&times;</span>
        <img id="modalImagem" src="" alt="Imagem ampliada">
    </div>
</div>

<!-- MENUS DE OPÇÕES -->
<div class="options-menu" id="optionsMenu">
    <button id="replyBtn">Responder</button>
    <button id="deleteBtn">Excluir</button>
</div>

<!-- MODAL DE CONFIRMAÇÃO -->
<div class="confirm-backdrop" id="confirmModal">
    <div class="confirm-modal">
        <h3 id="modalTitle">Confirmar exclusão</h3>
        <p id="modalText">Tem certeza que deseja excluir este item? Esta ação não pode ser desfeita.</p>
        <div class="confirm-actions">
            <button class="btn-cancel" id="cancelBtn">Cancelar</button>
            <a id="confirmLink" href="#">
                <button class="btn-confirm">Excluir</button>
            </a>
        </div>
    </div>
</div>

<script>
// =============================================
// BARRA DE PESQUISA FUNCIONAL
// =============================================
document.addEventListener('DOMContentLoaded', function() {
  const buscaInput = document.querySelector('.busca-menu input[name="busca"]');
  if (buscaInput) {
    buscaInput.addEventListener('keypress', function(e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        this.form.submit();
      }
    });
  }
});

// =============================================
// SISTEMA DE NOTIFICAÇÕES
// =============================================

let notificationInterval;

// 1. Carregar notificações
async function carregarNotificacoes() {
    try {
        const response = await fetch('ajax_notificacoes.php?action=get');
        const data = await response.json();
        
        if (data.success) {
            atualizarContadorNotificacoes(data.nao_lidas);
            renderizarNotificacoes(data.notificacoes);
        }
    } catch (error) {
        console.error('Erro ao carregar notificações:', error);
    }
}

// 2. Atualizar contador
function atualizarContadorNotificacoes(count) {
    let counter = document.getElementById('notificationCount');
    
    if (!counter) {
        counter = document.createElement('span');
        counter.className = 'notification-count';
        counter.id = 'notificationCount';
        const icon = document.querySelector('#notificationIcon i');
        if (icon) {
            icon.parentNode.insertBefore(counter, icon.nextSibling);
        }
    }
    
    if (count > 0) {
        counter.textContent = count > 9 ? '9+' : count;
        counter.style.display = 'flex';
    } else {
        counter.style.display = 'none';
    }
}

// 3. Renderizar lista
function renderizarNotificacoes(notificacoes) {
    const list = document.getElementById('notificationList');
    if (!list) return;
    
    if (!notificacoes || notificacoes.length === 0) {
        list.innerHTML = '<div class="no-notifications">Nenhuma notificação</div>';
        return;
    }
    
    let html = '';
    notificacoes.forEach(notif => {
        html += `
            <div class="notification-item ${notif.lida ? '' : 'unread'}" 
                 onclick="abrirNotificacao(${notif.id}, '${notif.link}', this)">
                <div class="notification-text">${notif.mensagem}</div>
                <div class="notification-time">${notif.tempo}</div>
            </div>
        `;
    });
    
    list.innerHTML = html;
}

// 4. Abrir notificação
async function abrirNotificacao(notificacaoId, link, elemento) {
    try {
        await fetch(`ajax_notificacoes.php?action=mark_read&id=${notificacaoId}`);
        
        if (elemento) {
            elemento.classList.remove('unread');
            
            const counter = document.getElementById('notificationCount');
            if (counter) {
                let count = parseInt(counter.textContent) || 0;
                if (count > 0) {
                    count--;
                    atualizarContadorNotificacoes(count);
                }
            }
        }
        
        document.getElementById('notificationDropdown').style.display = 'none';
        
        if (link && link !== '#') {
            setTimeout(() => {
                window.location.href = link;
            }, 100);
        }
    } catch (error) {
        console.error('Erro ao processar notificação:', error);
    }
}

// 5. Marcar todas como lidas
async function marcarTodasComoLidas() {
    try {
        await fetch('ajax_notificacoes.php?action=mark_all_read');
        
        document.querySelectorAll('.notification-item.unread').forEach(item => {
            item.classList.remove('unread');
        });
        
        atualizarContadorNotificacoes(0);
    } catch (error) {
        console.error('Erro:', error);
    }
}

// 6. Ver todas notificações
function verTodasNotificacoes() {
    window.location.href = 'notificacoes.php';
}

// 7. Inicializar notificações
function inicializarNotificacoes() {
    const notificationIcon = document.getElementById('notificationIcon');
    const notificationDropdown = document.getElementById('notificationDropdown');
    
    if (notificationIcon && notificationDropdown) {
        notificationIcon.addEventListener('click', function(e) {
            e.stopPropagation();
            const isVisible = notificationDropdown.style.display === 'block';
            
            document.querySelectorAll('.dropdown').forEach(d => {
                d.style.display = 'none';
            });
            
            if (!isVisible) {
                notificationDropdown.style.display = 'block';
                carregarNotificacoes();
            } else {
                notificationDropdown.style.display = 'none';
            }
        });
    }
    
    const markAllBtn = document.getElementById('markAllReadBtn');
    if (markAllBtn) {
        markAllBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            marcarTodasComoLidas();
        });
    }
    
    carregarNotificacoes();
    notificationInterval = setInterval(carregarNotificacoes, 30000);
}

// =============================================
// FUNÇÕES PARA O GRID DE IMAGENS
// =============================================

function mostrarTodasImagens() {
    const imagens = <?= json_encode($imagens) ?>;
    const modal = document.createElement('div');
    modal.className = 'imagens-modal';
    modal.id = 'todasImagensModal';
    
    let modalContent = `
        <div class="imagens-modal-content">
            <div class="modal-header">
                <h3>Todas as Imagens (${imagens.length})</h3>
                <button class="fechar-modal-btn" onclick="fecharTodasImagens()">Fechar</button>
            </div>
            <div class="imagens-grid-modal">
    `;
    
    imagens.forEach((imagem, index) => {
        const imagemPath = 'uploads/' + imagem.trim();
        modalContent += `
            <div class="imagem-modal-item" onclick="abrirImagemModal('${imagemPath}')">
                <img src="${imagemPath}" alt="Imagem ${index + 1}">
            </div>
        `;
    });
    
    modalContent += `
            </div>
        </div>
    `;
    
    modal.innerHTML = modalContent;
    document.body.appendChild(modal);
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function fecharTodasImagens() {
    const modal = document.getElementById('todasImagensModal');
    if (modal) {
        modal.remove();
        document.body.style.overflow = 'auto';
    }
}

// =============================================
// FUNÇÕES PARA UPLOAD DE IMAGEM
// =============================================

function previewImagem(input, previewId) {
    const preview = document.getElementById(previewId);
    if (!preview) return;
    
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        
        reader.onload = function(e) {
            preview.innerHTML = `
                <img src="${e.target.result}" alt="Pré-visualização">
                <button type="button" class="remover-imagem" onclick="removerImagem('${input.id}', '${previewId}')">
                    Remover imagem
                </button>
            `;
        };
        
        reader.readAsDataURL(input.files[0]);
    }
}

function removerImagem(inputId, previewId) {
    const input = document.getElementById(inputId);
    const preview = document.getElementById(previewId);
    
    if (input) input.value = '';
    if (preview) preview.innerHTML = '';
}

// =============================================
// FUNÇÃO PARA ABRIR IMAGEM EM MODAL
// =============================================

function abrirImagemModal(src) {
    const modal = document.getElementById('imagemModal');
    const modalImg = document.getElementById('modalImagem');
    
    modalImg.src = src;
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function fecharModalImagem() {
    const modal = document.getElementById('imagemModal');
    modal.style.display = 'none';
    document.body.style.overflow = 'auto';
}

// =============================================
// VARIÁVEIS GLOBAIS
// =============================================

let currentTargetType = null;
let currentTargetId = null;
let currentTargetName = null;

// =============================================
// SISTEMA DE EXPANDIR/RECOLHER RESPOSTAS
// =============================================

function toggleRespostas(comentarioId) {
    const respostasDiv = document.getElementById(`respostas-${comentarioId}`);
    const toggleIcon = document.querySelector(`.toggle-respostas[data-comment-id="${comentarioId}"]`);
    const toggleText = toggleIcon?.nextElementSibling;
    
    if (respostasDiv) {
        if (respostasDiv.classList.contains('hidden')) {
            respostasDiv.classList.remove('hidden');
            if (toggleIcon) toggleIcon.classList.remove('rotated');
            if (toggleText) toggleText.textContent = 'Ocultar respostas';
        } else {
            respostasDiv.classList.add('hidden');
            if (toggleIcon) toggleIcon.classList.add('rotated');
            if (toggleText) toggleText.textContent = 'Mostrar respostas';
        }
    }
}

// =============================================
// DROPDOWNS DO MENU PRINCIPAL
// =============================================

const userIcon = document.getElementById('userIcon');
const userDropdown = document.getElementById('userDropdown');
const notificationIcon = document.getElementById('notificationIcon');
const notificationDropdown = document.getElementById('notificationDropdown');

function closeAllDropdowns() {
    userDropdown.style.display = 'none';
    notificationDropdown.style.display = 'none';
    document.getElementById('optionsMenu').style.display = 'none';
}

userIcon.addEventListener('click', (e) => {
    e.stopPropagation();
    const isVisible = userDropdown.style.display === 'block';
    closeAllDropdowns();
    userDropdown.style.display = isVisible ? 'none' : 'block';
});

document.addEventListener('click', closeAllDropdowns);

// =============================================
// SISTEMA DE RESPOSTA
// =============================================

const replyIndicator = document.getElementById('replyIndicator');
const replyingUserSpan = document.getElementById('replyingUser');
const comentarioInput = document.getElementById('comentarioInput');
const respondeAInput = document.getElementById('respondeA');
const cancelReplyBtn = document.getElementById('cancelReply');
const mainCommentForm = document.getElementById('mainCommentForm');

function showMainCommentForm(respondeA = 0, nomeUsuario = '') {
    mainCommentForm.classList.add('active');
    mainCommentForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
    
    if (respondeA && respondeA !== 0) {
        replyIndicator.style.display = 'flex';
        replyingUserSpan.textContent = nomeUsuario;
        respondeAInput.value = respondeA;
        comentarioInput.placeholder = `Respondendo a ${nomeUsuario}...`;
    } else {
        replyIndicator.style.display = 'none';
        respondeAInput.value = 0;
        comentarioInput.placeholder = 'Adicione um comentário...';
    }
    
    comentarioInput.focus();
}

function hideMainCommentForm() {
    mainCommentForm.classList.remove('active');
    replyIndicator.style.display = 'none';
    respondeAInput.value = 0;
    comentarioInput.value = '';
    comentarioInput.placeholder = 'Adicione um comentário...';
    removerImagem('mainImagemInput', 'mainImagePreview');
}

document.getElementById('showCommentFormBtn').addEventListener('click', () => {
    showMainCommentForm();
});

document.getElementById('showMainCommentForm').addEventListener('click', () => {
    showMainCommentForm();
});

cancelReplyBtn.addEventListener('click', () => {
    hideMainCommentForm();
});

document.addEventListener('click', (e) => {
    if (e.target.classList.contains('reply-icon') || e.target.closest('.reply-icon')) {
        const icon = e.target.classList.contains('reply-icon') ? 
                     e.target : e.target.closest('.reply-icon');
        const comentarioId = icon.dataset.commentId;
        
        hideMainCommentForm();
        
        if (comentarioId) {
            const inlineForm = document.getElementById(`replyForm-${comentarioId}`);
            if (inlineForm) {
                document.querySelectorAll('.reply-form-inline').forEach(form => {
                    form.classList.remove('active');
                });
                
                inlineForm.classList.toggle('active');
                
                const textarea = inlineForm.querySelector('textarea');
                if (textarea && inlineForm.classList.contains('active')) {
                    setTimeout(() => {
                        textarea.focus();
                    }, 100);
                }
            }
        }
    }
    
    if (e.target.classList.contains('toggle-respostas') || e.target.closest('.toggle-respostas')) {
        const icon = e.target.classList.contains('toggle-respostas') ? 
                     e.target : e.target.closest('.toggle-respostas');
        const comentarioId = icon.dataset.commentId;
        
        if (comentarioId) {
            toggleRespostas(comentarioId);
        }
    }
    
    if (e.target.classList.contains('toggle-text')) {
        const toggleText = e.target;
        const toggleIcon = toggleText.previousElementSibling;
        if (toggleIcon && toggleIcon.classList.contains('toggle-respostas')) {
            const comentarioId = toggleIcon.dataset.commentId;
            if (comentarioId) {
                toggleRespostas(comentarioId);
            }
        }
    }
});

// =============================================
// SISTEMA DE TRÊS PONTOS
// =============================================

const optionsMenu = document.getElementById('optionsMenu');

document.addEventListener('click', function(e) {
    const threeDots = e.target.closest('.three-dots');
    
    if (threeDots) {
        e.stopPropagation();
        e.preventDefault();
        
        closeAllDropdowns();
        
        currentTargetType = threeDots.dataset.target;
        currentTargetId = threeDots.dataset.id;
        currentTargetName = threeDots.dataset.nome;
        
        const rect = threeDots.getBoundingClientRect();
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        const scrollLeft = window.pageXOffset || document.documentElement.scrollLeft;
        
        let top = rect.top + scrollTop;
        let left = rect.left + scrollLeft;
        
        top += rect.height + 5;
        left -= 100;
        
        if (left + optionsMenu.offsetWidth > window.innerWidth) {
            left = window.innerWidth - optionsMenu.offsetWidth - 10;
        }
        
        if (left < 10) {
            left = 10;
        }
        
        if (top + optionsMenu.offsetHeight > window.innerHeight + scrollTop) {
            top = rect.top + scrollTop - optionsMenu.offsetHeight - 5;
        }
        
        optionsMenu.style.position = 'absolute';
        optionsMenu.style.top = top + 'px';
        optionsMenu.style.left = left + 'px';
        optionsMenu.style.display = 'block';
    } else {
        if (!e.target.closest('.options-menu')) {
            optionsMenu.style.display = 'none';
        }
    }
});

// =============================================
// AÇÕES DO MENU DE OPÇÕES
// =============================================

document.getElementById('replyBtn').addEventListener('click', () => {
    if (currentTargetType === 'topico') {
        showMainCommentForm(0, currentTargetName);
    } else if (currentTargetType === 'comentario') {
        showMainCommentForm(currentTargetId, currentTargetName);
    }
    optionsMenu.style.display = 'none';
});

document.getElementById('deleteBtn').addEventListener('click', () => {
    const modal = document.getElementById('confirmModal');
    const title = document.getElementById('modalTitle');
    const text = document.getElementById('modalText');
    const link = document.getElementById('confirmLink');
    
    const threeDotsElement = document.querySelector('.three-dots[data-target="' + currentTargetType + '"][data-id="' + currentTargetId + '"]');
    const isModeratorAction = threeDotsElement?.dataset.moderator === '1';
    const isAdminAction = threeDotsElement?.dataset.admin === '1';
    
    if (currentTargetType === 'topico') {
        if (isAdminAction) {
            title.textContent = 'Ação de Administrador';
            text.textContent = 'Você está prestes a excluir este tópico como administrador. Esta ação não pode ser desfeita.';
            link.href = `topico.php?id=<?= $topico_id ?>&excluir_topico=1&mod=1&admin=1`;
        } else if (isModeratorAction) {
            title.textContent = 'Ação de Moderação';
            text.textContent = 'Você está prestes a excluir este tópico como moderador. Esta ação não pode ser desfeita.';
            link.href = `topico.php?id=<?= $topico_id ?>&excluir_topico=1&mod=1`;
        } else {
            title.textContent = 'Excluir Tópico';
            text.textContent = 'Tem certeza que deseja excluir este tópico? Todos os comentários também serão removidos.';
            link.href = `topico.php?id=<?= $topico_id ?>&excluir_topico=1`;
        }
    } else if (currentTargetType === 'comentario') {
        if (isAdminAction) {
            title.textContent = 'Ação de Administrador';
            text.textContent = 'Você está prestes a excluir este comentário como administrador. Esta ação não pode ser desfeita.';
            link.href = `topico.php?id=<?= $topico_id ?>&excluir_comentario=${currentTargetId}&mod=1&admin=1`;
        } else if (isModeratorAction) {
            title.textContent = 'Ação de Moderação';
            text.textContent = 'Você está prestes a excluir este comentário como moderador. Esta ação não pode ser desfeita.';
            link.href = `topico.php?id=<?= $topico_id ?>&excluir_comentario=${currentTargetId}&mod=1`;
        } else {
            title.textContent = 'Excluir Comentário';
            text.textContent = 'Tem certeza que deseja excluir este comentário?';
            link.href = `topico.php?id=<?= $topico_id ?>&excluir_comentario=${currentTargetId}`;
        }
    }
    
    modal.classList.add('show');
    optionsMenu.style.display = 'none';
});

// botão "Excluir" do modal: em vez de abrir o link (GET), envio o mesmo endereço
// como POST com o token de segurança (kdPost fica no kydra.js)
document.getElementById('confirmLink').addEventListener('click', e => {
    e.preventDefault();
    kdPost(document.getElementById('confirmLink').href);
});

// =============================================
// MODAL DE CONFIRMAÇÃO
// =============================================

document.getElementById('cancelBtn').addEventListener('click', () => {
    document.getElementById('confirmModal').classList.remove('show');
});

// =============================================
// AUTO-AJUSTE DA TEXTAREA
// =============================================

comentarioInput.addEventListener('input', function() {
    this.style.height = 'auto';
    this.style.height = (this.scrollHeight) + 'px';
});

document.querySelectorAll('.comentario-input').forEach(textarea => {
    textarea.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = (this.scrollHeight) + 'px';
    });
});

// =============================================
// INICIALIZAÇÃO
// =============================================

document.addEventListener('DOMContentLoaded', function() {
    // Adicionar listener para cancelar respostas inline
    document.querySelectorAll('.cancel-inline-reply').forEach(button => {
        button.addEventListener('click', function() {
            const commentId = this.dataset.commentId;
            const inlineForm = document.getElementById(`replyForm-${commentId}`);
            if (inlineForm) {
                inlineForm.classList.remove('active');
                inlineForm.querySelector('textarea').value = '';
                const previewId = `preview-${commentId}`;
                const inputId = `imagem-${commentId}`;
                removerImagem(inputId, previewId);
            }
        });
    });
    
    // Fechar modal ao clicar fora
    document.getElementById('confirmModal').addEventListener('click', function(e) {
        if (e.target === this) {
            this.classList.remove('show');
        }
    });
    
    // Fechar modal de imagem ao clicar fora
    document.getElementById('imagemModal').addEventListener('click', function(e) {
        if (e.target === this) {
            fecharModalImagem();
        }
    });
    
    // Fechar modal de imagem com ESC
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            fecharModalImagem();
        }
    });
    
    // Inicializar todos os toggles de respostas como expandidos
    document.querySelectorAll('.toggle-respostas').forEach(toggle => {
        const comentarioId = toggle.dataset.commentId;
        const respostasDiv = document.getElementById(`respostas-${comentarioId}`);
        if (respostasDiv) {
            respostasDiv.classList.remove('hidden');
            toggle.classList.remove('rotated');
        }
    });
    
    // Fechar dropdowns ao clicar fora
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.notification-wrapper')) {
            document.getElementById('notificationDropdown').style.display = 'none';
        }
    });
    
    // Inicializar sistema de notificações
    inicializarNotificacoes();
});

// =============================================
// LIMPAR INTERVALOS
// =============================================

window.addEventListener('beforeunload', function() {
    if (notificationInterval) {
        clearInterval(notificationInterval);
    }
    
    fecharModalImagem();
    fecharTodasImagens();
});
</script>
<!-- kydra.js: notificações, "há 5 min", atalhos etc. Tem que ser o ÚLTIMO script pra o sino novo substituir o antigo -->
<script src="kydra.js"></script>
</body>
</html>