<?php
// Iniciar sessão
session_start();
require 'conexao.php';
require 'sessao.php';
require_login();

// ===== BARRA DE PESQUISA FUNCIONAL =====
$busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';

// ID do perfil visitado
$perfil_id = $_GET['id'] ?? null;

if (!$perfil_id) {
    header("Location: Menu.php");
    exit;
}

// ID do usuário logado
$usuario_id = $_SESSION['usuario_id'] ?? null;

// Buscar dados do usuário visitado INCLUINDO NÍVEL DE ACESSO
$stmt = $pdo->prepare("SELECT usuario_id, nome, avatar, banner, bio, nivel_acesso FROM usuarios WHERE usuario_id = ?");
$stmt->execute([$perfil_id]);
$perfil = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$perfil) {
    echo "Usuário não encontrado.";
    exit;
}

// Buscar dados do usuário logado para o menu (com nível de acesso)
$stmtLogado = $pdo->prepare("SELECT nome, avatar, nivel_acesso FROM usuarios WHERE usuario_id = ?");
$stmtLogado->execute([$usuario_id]);
$usuarioLogado = $stmtLogado->fetch(PDO::FETCH_ASSOC);

// Verificar nível de acesso do usuário logado
$nivel_logado = $usuarioLogado['nivel_acesso'] ?? 0;
$is_moderador = ($nivel_logado >= 1); // Nível 1 ou 2
$is_admin = ($nivel_logado == 2);

// Nível de acesso do perfil visitado
$nivel_perfil = $perfil['nivel_acesso'] ?? 0;

// BUSCAR POSTS DO USUÁRIO
try {
    $stmtPosts = $pdo->prepare("
        SELECT t.topico_id, t.titulo, t.conteudo, t.banner_path, t.criado_em, t.usuario_id,
               COUNT(c.comentarios_id) as total_comentarios,
               u.nivel_acesso as autor_nivel
        FROM topicos t
        LEFT JOIN comentarios c ON t.topico_id = c.topico_id
        JOIN usuarios u ON t.usuario_id = u.usuario_id
        WHERE t.usuario_id = ? 
        GROUP BY t.topico_id
        ORDER BY t.criado_em DESC
        LIMIT 10
    ");
    $stmtPosts->execute([$perfil_id]);
    $posts = $stmtPosts->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($posts)) $posts = [];
} catch (\Throwable $e) {
    $posts = [];
}

// BUSCAR COMENTÁRIOS DO USUÁRIO
try {
    $stmtComentarios = $pdo->prepare("
        SELECT c.comentarios_id, c.comentario, c.criado_em, c.Imagens, 
               t.topico_id, t.titulo as topico_titulo, t.usuario_id as topico_autor_id,
               u.nome as topico_autor_nome, u.nivel_acesso as topico_autor_nivel
        FROM comentarios c
        JOIN topicos t ON c.topico_id = t.topico_id
        JOIN usuarios u ON t.usuario_id = u.usuario_id
        WHERE c.usuario_id = ? 
        ORDER BY c.criado_em DESC
        LIMit 10
    ");
    $stmtComentarios->execute([$perfil_id]);
    $comentarios = $stmtComentarios->fetchAll(PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    $comentarios = [];
}

// Contar estatísticas
$stmtEstatisticas = $pdo->prepare("
    SELECT 
        (SELECT COUNT(*) FROM topicos WHERE usuario_id = ?) as total_posts,
        (SELECT COUNT(*) FROM comentarios WHERE usuario_id = ?) as total_comentarios
");
$stmtEstatisticas->execute([$perfil_id, $perfil_id]);
$estatisticas = $stmtEstatisticas->fetch(PDO::FETCH_ASSOC);

// Contar notificações não lidas
function contarNotificacoesNaoLidas($pdo, $usuario_id) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM notificacoes WHERE usuario_id = ? AND lida = 0");
    $stmt->execute([$usuario_id]);
    $result = $stmt->fetch();
    return $result['total'] ?? 0;
}

$total_notificacoes = contarNotificacoesNaoLidas($pdo, $usuario_id);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Perfil de <?php echo htmlspecialchars($perfil['nome']); ?></title>

  <!-- Usa os CSS existentes -->
  <link rel="stylesheet" href="perfil.css?v=<?php echo time(); ?>">
  <link rel="stylesheet" href="EstiloMenu.css?v=<?php echo time(); ?>">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" />
  <style>
    /* Estilos para badges de nível */
    .nivel-badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 12px;
        font-size: 11px;
        font-weight: bold;
        margin-left: 8px;
        vertical-align: middle;
    }
    
    .nivel-1 { 
          background: linear-gradient(135deg, #ff6b6b 0%, #ff8e8e 100%);
        color: #ffffffff; 
    }
    
    .nivel-2 { 
        background: linear-gradient(135deg, #ff6b6b 0%, #ff8e8e 100%);
        color: #ffffffff; 
    }
    
    /* Estilo para botões de moderação */
    .moderator-action {
        background: #dc3545 !important;
        border: 1px solid #c82333 !important;
    }
    
    .admin-action {
        background: #8B0000 !important;
        border: 1px solid #660000 !important;
    }
    
    /* Badge no avatar do menu */
    .avatar-badge {
        position: absolute;
        bottom: -5px;
        right: -5px;
        width: 16px;
        height: 16px;
        border-radius: 50%;
        font-size: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 2px solid white;
        font-weight: bold;
    }
    
    .badge-admin {
        background: #8B0000;
        color: white;
    }
    
    .badge-moderator {
        background: #ff6b6b;
        color: white;
    }
    
    /* Opções de moderação no perfil público */
    .options-btn-publico {
        background: none;
        border: none;
        color: #aaa;
        cursor: pointer;
        font-size: 20px;
        padding: 0 8px;
    }
    
    .options-menu-publico {
        display: none;
        position: absolute;
        right: 0;
        top: 25px;
        background: #1a1a1a;
        border: 1px solid #333;
        border-radius: 6px;
        padding: 8px 0;
        min-width: 120px;
        z-index: 1000;
    }
    
    .moderator-delete-publico {
        display: block;
        width: 100%;
        padding: 8px 15px;
        color: white;
        text-align: left;
        cursor: pointer;
        font-size: 13px;
        border-radius: 4px;
        margin-bottom: 5px;
        border: none;
    }
    
    .moderator-btn-publico {
        background: #dc3545;
        border: 1px solid #c82333;
    }
    
    .admin-btn-publico {
        background: #8B0000;
        border: 1px solid #660000;
    }
  </style>
<!-- layout novo (kydra.css). Fica por último porque, no CSS, a regra que vem depois ganha -->
<link rel="stylesheet" href="kydra.css" />
</head>
<body>

<!-- NAVBAR - Igual ao menu.php -->
<nav class="menu">
  <div class="nav-esquerda">
    <ul class="lista-menu">
     <li><a href="#" style="color: #3498db; font-weight: bold;">
            <i class=""></i> KYDRA
      <li><a href="Menu.php">Página inicial</a></li>
      <li><a href="Feedback.php">Feeback</a></li>
    </ul>
  </div>

  <!-- BARRA DE PESQUISA FUNCIONAL - MESMA DO MENU.PHP -->
  <div class="nav-centro">
    <div class="busca-menu">
      <form method="GET" action="Menu.php" style="display: flex; align-items: center;">
        <input type="text" name="busca" placeholder="Buscar..." value="<?= isset($_GET['busca']) ? htmlspecialchars($_GET['busca']) : '' ?>">
        <button type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
      </form>
    </div>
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
        <div class="notification-header">Notificações</div>
        <div class="notification-list" id="notificationList">
          <div class="no-notifications">Carregando notificações...</div>
        </div>
      </div>
    </div>

    <!-- MENU DO USUÁRIO -->
    <div class="user-menu">
      <div class="user-icon" id="userIcon" style="position: relative;">
        <img src="<?php echo !empty($usuarioLogado['avatar']) ? 'uploads/' . htmlspecialchars($usuarioLogado['avatar']) : 'profil default instagram.png'; ?>" alt="Meu avatar">
        <?php if ($is_moderador): ?>
          <div class="avatar-badge <?php echo $is_admin ? 'badge-admin' : 'badge-moderator'; ?>">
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
              <?php if ($is_admin): ?>
               
              <?php else: ?>
                
              <?php endif; ?>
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

<!-- PERFIL PÚBLICO -->
<div class="profile-container">

  <!-- Banner -->
  <div class="profile-banner">
    <img src="<?php echo !empty($perfil['banner']) ? 'uploads/' . htmlspecialchars($perfil['banner']) : 'banner cinza para canal no Youtube.png'; ?>" 
         alt="Banner do Usuário" class="banner-img"/>
  </div>

  <!-- Avatar + Informações -->
  <div class="profile-info" style="display: grid; grid-template-columns: 100px 1fr; gap: 20px; align-items: start;">
    
    <!-- AVATAR (coluna 1) -->
    <div class="profile-pic">
      <img src="<?php echo !empty($perfil['avatar']) ? 'uploads/' . htmlspecialchars($perfil['avatar']) : 'profil default instagram.png'; ?>" 
           alt="Foto de Perfil" class="avatar"/>
    </div>
    
    <!-- CONTEÚDO (coluna 2) -->
    <div>
      <!-- NOME E NÍVEL -->
      <div style="margin-bottom: 15px;">
        <h2 class="username" style="margin: 0 0 5px 0; font-size: 28px; color: #f1f1f1; display: flex; align-items: center;">
          <?php echo htmlspecialchars($perfil['nome']); ?>
          <span class="nivel-badge nivel-<?php echo $nivel_perfil; ?>" title="<?php 
            switch($nivel_perfil) {
                case 1: echo 'Moderador'; break;
                case 2: echo 'Administrador'; break;
            }
          ?>">
            <?php 
            switch($nivel_perfil) {
                case 1: echo 'MODERADOR'; break;
                case 2: echo 'ADMIN'; break;
            }
            ?>
          </span>
        </h2>
        <p class="email" style="margin: 0; color: #aaa; font-size: 14px;">@<?php echo htmlspecialchars($perfil['usuario_id']); ?></p>
      </div>
      
      <!-- BIOGRÁFIA SIMPLIFICADA -->
      <?php if (!empty($perfil['bio'])): ?>
        <div class="bio-simplificada" style="margin: 0 0 15px 0; padding: 10px 0; border-top: 1px solid #333; border-bottom: 1px solid #333;">
          <div style="color: #d1d1d1; line-height: 1.5; font-size: 14px;">
            <i class="fa-solid fa-user-edit" style="color: #00bfff; margin-right: 8px;"></i>
            <?php 
            $bio = htmlspecialchars($perfil['bio']);
            if (strlen($bio) > 150) {
              echo nl2br(substr($bio, 0, 150) . '...');
            } else {
              echo nl2br($bio);
            }
            ?>
          </div>
        </div>
      <?php endif; ?>
      
      <!-- Estatísticas -->
      <div class="stats-container" style="display: flex; gap: 25px; margin: 15px 0; padding: 15px 0;">
        <div class="stat-item" style="text-align: center;">
          <div class="stat-number" style="font-size: 20px; font-weight: bold; color: #00bfff;"><?php echo $estatisticas['total_posts'] ?? 0; ?></div>
          <div class="stat-label" style="font-size: 13px; color: #aaa;">Posts</div>
        </div>
        <div class="stat-item" style="text-align: center;">
          <div class="stat-number" style="font-size: 20px; font-weight: bold; color: #00bfff;"><?php echo $estatisticas['total_comentarios'] ?? 0; ?></div>
          <div class="stat-label" style="font-size: 13px; color: #aaa;">Comentários</div>
        </div>
      </div>
      
      <!-- Abas de navegação -->
      <div class="tabs-navigation" style="display: flex; margin-top: 10px; border-bottom: 1px solid #333;">
        <button class="tab-btn-publico active" data-tab="posts" style="padding: 14px 25px; background: none; border: none; color: #00bfff; font-size: 15px; font-weight: 600; cursor: pointer; position: relative;">
          <i class="fa-solid fa-file-lines"></i> Posts
        </button>
        <button class="tab-btn-publico" data-tab="comentarios" style="padding: 14px 25px; background: none; border: none; color: #aaa; font-size: 15px; cursor: pointer; position: relative;">
          <i class="fa-solid fa-comments"></i> Comentários
        </button>
      </div>
    </div>
  </div>

  <!-- CONTEÚDO DAS ABAS -->
  <div class="tab-content-publico" style="padding: 25px;">
    
    <!-- ABA: POSTS -->
    <div class="tab-pane-publico active" id="posts-pane">
      <?php if (empty($posts)): ?>
        <div class="empty-message" style="text-align: center; padding: 50px 20px; color: #888;">
          <div class="empty-icon" style="font-size: 48px; color: #333; margin-bottom: 15px;">
            <i class="fa-regular fa-file"></i>
          </div>
          <p class="empty-text" style="font-size: 14px;">Este usuário ainda não publicou nenhum tópico.</p>
        </div>
      <?php else: ?>
        <?php foreach($posts as $post): ?>
          <?php 
          $autor_id = $post['usuario_id'];
          $autor_nivel = $post['autor_nivel'] ?? 0;
          ?>
          <div class="post-card-publico" style="background: #232526; border: 1px solid #333; border-radius: 8px; padding: 15px; margin-bottom: 15px; transition: all 0.2s; position: relative;">
            <!-- Botão de opções (só aparece se for moderador/admin) -->
            <?php if ($is_moderador && $perfil_id != $usuario_id): ?>
              <?php 
              // Verificar permissões de exclusão
              $pode_excluir = false;
              $tipo_acao = '';
              $btn_texto = '';
              $btn_class = '';
              $btn_color = '';
              
              if ($is_admin) {
                  // Administrador (nível 2) pode excluir qualquer tópico
                  $pode_excluir = true;
                  $tipo_acao = 'admin';
                  $btn_texto = 'Excluir (Admin)';
                  $btn_class = 'admin-btn-publico';
                  $btn_color = '#8B0000';
              } else {
                  // Moderador (nível 1) só pode excluir tópicos de usuários comuns (nível 0)
                  if ($autor_nivel == 0) {
                      $pode_excluir = true;
                      $tipo_acao = 'moderador';
                      $btn_texto = 'Excluir (Moderação)';
                      $btn_class = 'moderator-btn-publico';
                      $btn_color = '#dc3545';
                  }
              }
              ?>
              
              <?php if ($pode_excluir): ?>
                <div style="position: absolute; top: 15px; right: 15px;">
                  <div class="options-menu-publico" aria-hidden="true" style="display: none;">
                    <!-- Ação de moderação/admin -->
                    <button class="moderator-delete-publico <?php echo $btn_class; ?>" 
                            data-id="<?php echo (int)$post['topico_id']; ?>" 
                            data-tipo="<?php echo $tipo_acao; ?>"
                            data-nivel-autor="<?php echo $autor_nivel; ?>"
                            style="background: <?php echo $btn_color; ?>;">
                      <i class="fa-solid <?php echo $tipo_acao == 'admin' ? 'fa-crown' : 'fa-shield-halved'; ?>" style="margin-right: 8px;"></i> 
                      <?php echo $btn_texto; ?>
                    </button>
                  </div>
                </div>
              <?php endif; ?>
            <?php endif; ?>
            
            <div class="post-header-publico" style="display: flex; align-items: center; margin-bottom: 10px;">
              <img src="<?php echo !empty($perfil['avatar']) ? 'uploads/' . htmlspecialchars($perfil['avatar']) : 'profil default instagram.png'; ?>" 
                   class="post-avatar-publico" alt="avatar" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover; margin-right: 10px; border: 2px solid #00bfff;">
              <div class="post-info-publico" style="flex: 1;">
                <div class="post-name-publico" style="font-weight: 600; color: #00bfff; font-size: 14px;">
                  <?php echo htmlspecialchars($perfil['nome']); ?>
                  <?php if ($nivel_perfil > 0): ?>
                    <span class="nivel-badge nivel-<?php echo $nivel_perfil; ?>" style="font-size: 9px;">
                      <?php echo ($nivel_perfil == 2) ? 'ADMIN' : 'MOD'; ?>
                    </span>
                  <?php endif; ?>
                </div>
                <div class="post-time-publico" style="color: #888; font-size: 12px;">
                  <?php echo date('d/m/Y • H:i', strtotime($post['criado_em'])); ?>
                </div>
              </div>
            </div>
            
            <div class="post-title-publico" style="font-size: 16px; font-weight: 600; margin-bottom: 8px; color: #f1f1f1;">
              <a href="topico.php?id=<?php echo (int)$post['topico_id']; ?>" style="color: #f1f1f1; text-decoration: none;">
                <?php echo htmlspecialchars($post['titulo']); ?>
              </a>
            </div>
            
            <div class="post-content-publico" style="color: #ccc; line-height: 1.5; font-size: 14px;">
              <?php 
              $conteudo = htmlspecialchars($post['conteudo']);
              if (strlen($conteudo) > 200) {
                echo nl2br(substr($conteudo, 0, 200) . '...');
                echo ' <a href="topico.php?id=' . (int)$post['topico_id'] . '" style="color: #00bfff;">Ver mais</a>';
              } else {
                echo nl2br($conteudo);
              }
              ?>
            </div>
            
            <?php if (!empty($post['banner_path'])): 
              $imagens = array_map('trim', explode(',', $post['banner_path']));
              if (!empty($imagens[0])): ?>
                <div style="margin-top: 10px;">
                  <img src="uploads/<?php echo htmlspecialchars($imagens[0]); ?>" 
                       alt="Imagem do post" 
                       style="max-width: 100%; max-height: 200px; border-radius: 8px; cursor: pointer;"
                       onclick="window.location.href='topico.php?id=<?php echo (int)$post['topico_id']; ?>'">
                </div>
              <?php endif; ?>
            <?php endif; ?>
            
            <div class="post-stats-publico" style="display: flex; gap: 15px; margin-top: 10px; color: #888; font-size: 12px;">
              <span>
                <i class="fa-regular fa-comment"></i>
                <?php echo $post['total_comentarios']; ?> comentários
              </span>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
    
    <!-- ABA: COMENTÁRIOS -->
    <div class="tab-pane-publico" id="comentarios-pane" style="display: none;">
      <?php if (empty($comentarios)): ?>
        <div class="empty-message" style="text-align: center; padding: 50px 20px; color: #888;">
          <div class="empty-icon" style="font-size: 48px; color: #333; margin-bottom: 15px;">
            <i class="fa-regular fa-comment"></i>
          </div>
          <p class="empty-text" style="font-size: 14px;">Este usuário ainda não fez nenhum comentário.</p>
        </div>
      <?php else: ?>
        <?php foreach($comentarios as $comentario): ?>
          <?php 
          $topico_autor_nivel = $comentario['topico_autor_nivel'] ?? 0;
          $comentario_id = $comentario['comentarios_id'];
          ?>
          <div class="comment-card-publico" style="background: #232526; border: 1px solid #333; border-radius: 8px; padding: 15px; margin-bottom: 15px; position: relative;">
            <?php if ($is_moderador && $perfil_id != $usuario_id): ?>
              <?php 
              // Verificar permissões para excluir comentário
              $pode_excluir_comentario = false;
              
              if ($is_admin) {
                  // Administrador pode excluir qualquer comentário
                  $pode_excluir_comentario = true;
                  $btn_class = 'admin-btn-publico';
                  $btn_text = 'Excluir (Admin)';
              } else {
                  // Moderador só pode excluir comentários de usuários comuns
                  if ($nivel_perfil == 0) {
                      $pode_excluir_comentario = true;
                      $btn_class = 'moderator-btn-publico';
                      $btn_text = 'Excluir (Moderação)';
                  }
              }
              ?>
              
              <?php if ($pode_excluir_comentario): ?>
                <div style="position: absolute; top: 15px; right: 15px;">
                  <div class="options-menu-publico" aria-hidden="true" style="display: none;">
                    <button class="moderator-delete-publico <?php echo $btn_class; ?>" 
                            data-id="<?php echo (int)$comentario_id; ?>"
                            data-tipo="<?php echo $is_admin ? 'admin' : 'moderador'; ?>"
                            style="background: <?php echo $is_admin ? '#8B0000' : '#dc3545'; ?>;">
                      <i class="fa-solid <?php echo $is_admin ? 'fa-crown' : 'fa-shield-halved'; ?>" style="margin-right: 8px;"></i> 
                      <?php echo $btn_text; ?>
                    </button>
                  </div>
                </div>
              <?php endif; ?>
            <?php endif; ?>
            
            <div class="comment-header-publico" style="display: flex; justify-content: space-between; margin-bottom: 8px;">
              <a href="topico.php?id=<?php echo (int)$comentario['topico_id']; ?>" class="comment-topic-publico" style="font-weight: 600; color: #00bfff; text-decoration: none; font-size: 14px;">
                <i class="fa-solid fa-link"></i> 
                <?php echo htmlspecialchars($comentario['topico_titulo']); ?>
                <span style="color: #aaa; font-size: 12px; margin-left: 5px;">
                  (por <?php echo htmlspecialchars($comentario['topico_autor_nome']); ?>)
                  <?php if ($topico_autor_nivel > 0): ?>
                    <span class="nivel-badge nivel-<?php echo $topico_autor_nivel; ?>" style="font-size: 8px;">
                      <?php echo ($topico_autor_nivel == 2) ? 'ADMIN' : 'MOD'; ?>
                    </span>
                  <?php endif; ?>
                </span>
              </a>
              <span class="comment-time-publico" style="color: #888; font-size: 12px;">
                <?php echo date('d/m/Y • H:i', strtotime($comentario['criado_em'])); ?>
              </span>
            </div>
            
            <div class="comment-text-publico" style="color: #ccc; line-height: 1.5; font-size: 14px; margin: 10px 0;">
              <?php 
              $texto = htmlspecialchars($comentario['comentario']);
              if (strlen($texto) > 300) {
                echo nl2br(substr($texto, 0, 300) . '...');
                echo ' <a href="topico.php?id=' . (int)$comentario['topico_id'] . '" style="color: #00bfff;">Ver post completo</a>';
              } else {
                echo nl2br($texto);
              }
              ?>
            </div>
            
            <?php if (!empty($comentario['Imagens'])): ?>
              <img src="<?php echo htmlspecialchars($comentario['Imagens']); ?>" 
                   alt="Imagem do comentário" 
                   style="max-width: 150px; max-height: 150px; border-radius: 6px; cursor: pointer; margin-top: 10px;"
                   onclick="window.location.href='topico.php?id=<?php echo (int)$comentario['topico_id']; ?>'">
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
    
  </div>
</div>

<script>
// =============================================
// BARRA DE PESQUISA FUNCIONAL - IGUAL AO MENU.PHP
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

function atualizarContadorNotificacoes(count) {
    let counter = document.getElementById('notificationCount');
    
    if (count > 0) {
        if (!counter) {
            counter = document.createElement('span');
            counter.className = 'notification-count';
            counter.id = 'notificationCount';
            const icon = document.querySelector('#notificationIcon i');
            if (icon) {
                icon.parentNode.appendChild(counter);
            }
        }
        counter.textContent = count > 9 ? '9+' : count;
        counter.style.display = 'flex';
    } else if (counter) {
        counter.style.display = 'none';
    }
}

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
            <div class="notification-item ${notif.lida == 0 ? 'unread' : ''}" 
                 onclick="abrirNotificacao(${notif.id}, '${notif.link || '#'}', this)">
                <div class="notification-text">${notif.mensagem}</div>
                <div class="notification-time">${notif.tempo}</div>
            </div>
        `;
    });
    
    list.innerHTML = html;
}

async function abrirNotificacao(notificacaoId, link, elemento) {
    try {
        if (elemento && elemento.classList.contains('unread')) {
            await fetch(`ajax_notificacoes.php?action=mark_read&id=${notificacaoId}`);
            elemento.classList.remove('unread');
            atualizarContadorAposMarcarComoLida();
        }
        
        document.getElementById('notificationDropdown').style.display = 'none';
        
        if (link && link !== '#') {
            window.location.href = link;
        }
    } catch (error) {
        console.error('Erro ao processar notificação:', error);
    }
}

async function atualizarContadorAposMarcarComoLida() {
    try {
        const response = await fetch('ajax_notificacoes.php?action=get');
        const data = await response.json();
        if (data.success) {
            atualizarContadorNotificacoes(data.nao_lidas);
        }
    } catch (error) {
        console.error('Erro:', error);
    }
}

// =============================================
// SISTEMA DE ABAS (CORRIGIDO)
// =============================================

function inicializarAbas() {
    const tabBtns = document.querySelectorAll('.tab-btn-publico');
    const tabPanes = {
        'posts': document.getElementById('posts-pane'),
        'comentarios': document.getElementById('comentarios-pane')
    };
    
    tabBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            // Remove active de todos os botões
            tabBtns.forEach(b => {
                b.classList.remove('active');
                b.style.color = '#aaa';
                b.style.fontWeight = 'normal';
            });
            
            // Adiciona active ao botão clicado
            this.classList.add('active');
            this.style.color = '#00bfff';
            this.style.fontWeight = '600';
            
            // Esconde todos os painéis
            Object.values(tabPanes).forEach(pane => {
                if (pane) pane.style.display = 'none';
            });
            
            // Mostra o painel correspondente
            const tabName = this.dataset.tab;
            if (tabPanes[tabName]) {
                tabPanes[tabName].style.display = 'block';
            }
        });
    });
}

// =============================================
// DROPDOWNS DO MENU
// =============================================

function inicializarDropdowns() {
    const userIcon = document.getElementById('userIcon');
    const userDropdown = document.getElementById('userDropdown');
    const notificationIcon = document.getElementById('notificationIcon');
    const notificationDropdown = document.getElementById('notificationDropdown');
    
    // Menu do usuário
    if (userIcon && userDropdown) {
        userIcon.addEventListener('click', function(e) {
            e.stopPropagation();
            const isVisible = userDropdown.style.display === 'block';
            
            if (notificationDropdown) notificationDropdown.style.display = 'none';
            
            if (!isVisible) {
                userDropdown.style.display = 'block';
            } else {
                userDropdown.style.display = 'none';
            }
        });
    }
    
    // Notificações
    if (notificationIcon && notificationDropdown) {
        notificationIcon.addEventListener('click', function(e) {
            e.stopPropagation();
            const isVisible = notificationDropdown.style.display === 'block';
            
            if (userDropdown) userDropdown.style.display = 'none';
            
            if (!isVisible) {
                notificationDropdown.style.display = 'block';
                carregarNotificacoes();
            } else {
                notificationDropdown.style.display = 'none';
            }
        });
    }
    
    // Fechar dropdowns ao clicar fora
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.user-menu')) {
            if (userDropdown) userDropdown.style.display = 'none';
        }
        if (!e.target.closest('.notification-wrapper')) {
            if (notificationDropdown) notificationDropdown.style.display = 'none';
        }
    });
}

// =============================================
// OPÇÕES DE MODERAÇÃO NO PERFIL PÚBLICO
// =============================================

function inicializarOpcoesModeracao() {
    // Opções para posts no perfil público
    document.querySelectorAll('.options-btn-publico').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const menu = this.nextElementSibling;
            const isVisible = menu.style.display === 'block';
            
            document.querySelectorAll('.options-menu-publico').forEach(m => {
                if (m !== menu) m.style.display = 'none';
            });
            
            menu.style.display = isVisible ? 'none' : 'block';
        });
    });
    
    document.addEventListener('click', function() {
        document.querySelectorAll('.options-menu-publico').forEach(menu => {
            menu.style.display = 'none';
        });
    });
    
    // Exclusão de posts por moderação/admin no perfil público
    document.querySelectorAll('.moderator-delete-publico').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const postId = this.getAttribute('data-id');
            const tipo = this.getAttribute('data-tipo');
            const nivelAutor = parseInt(this.getAttribute('data-nivel-autor') || '0');
            
            // Verificar se moderador (não-admin) está tentando excluir moderador/admin
            if (tipo === 'moderador' && nivelAutor >= 1) {
                alert("⚠️ ATENÇÃO!\n\nModeradores não podem excluir conteúdo de outros moderadores ou administradores!\n\nApenas administradores podem excluir conteúdo de outros moderadores.");
                return;
            }
            
            const confirmMsg = tipo === 'admin' 
                ? 'Você está prestes a excluir este post como administrador. Esta ação será registrada. Confirmar?'
                : 'Você está prestes a excluir este post como moderador. Esta ação será registrada. Confirmar?';
            
            if (confirm(confirmMsg)) {
                kdPost('deltopico.php?id=' + postId + '&tipo=' + tipo); // exclusão vai por POST com token (antes era link GET)
            }
        });
    });
    
    // Exclusão de comentários por moderação no perfil público
    document.querySelectorAll('.moderator-delete-publico[data-tipo]').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const comentarioId = this.getAttribute('data-id');
            const tipo = this.getAttribute('data-tipo');
            
            const confirmMsg = tipo === 'admin' 
                ? 'Você está prestes a excluir este comentário como administrador. Confirmar?'
                : 'Você está prestes a excluir este comentário como moderador. Confirmar?';
            
            if (confirm(confirmMsg)) {
                kdPost('delcomentario.php?id=' + comentarioId + '&tipo=' + tipo); // exclusão vai por POST com token (antes era link GET)
            }
        });
    });
}

// =============================================
// INICIALIZAÇÃO GERAL
// =============================================

document.addEventListener('DOMContentLoaded', function() {
    inicializarDropdowns();
    inicializarAbas();
    inicializarOpcoesModeracao();
    carregarNotificacoes();
    
    // Atualizar notificações a cada 30 segundos
    notificationInterval = setInterval(carregarNotificacoes, 30000);
});

// Limpar intervalo ao sair
window.addEventListener('beforeunload', function() {
    if (notificationInterval) {
        clearInterval(notificationInterval);
    }
});
</script>
<!-- kydra.js: notificações, "há 5 min", atalhos etc. Tem que ser o ÚLTIMO script pra o sino novo substituir o antigo -->
<script src="kydra.js"></script>
</body>
</html>