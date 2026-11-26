<?php
require 'conexao.php';
require 'sessao.php';
require_login();

// Tenta obter o ID do usuário
$user_id = $_SESSION['usuario_id'] ?? null;

if (!$user_id) {
    header('Location: index.php'); // manda pro login. Antes mandava pra "login.php", que não existe (dava "Not Found"); o login é o index.php
    exit;
}

// ===== BARRA DE PESQUISA FUNCIONAL =====
$busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';

// salvar a bio (formulário "Editar bio" embaixo do nome). corto em 160 caracteres, igual Twitter.
// o perfil público já mostrava a bio, mas não tinha onde escrever ela
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bio'])) {
    $pdo->prepare("UPDATE usuarios SET bio = ? WHERE usuario_id = ?")->execute([mb_substr(trim($_POST['bio']), 0, 160), $user_id]);
    header('Location: perfil.php');   // recarrego a página (evita reenviar o formulário no F5)
    exit;
}

// busca dados do usuário INCLUINDO NÍVEL DE ACESSO (e a bio)
$stmt = $pdo->prepare("SELECT nome, usuario_id, avatar, banner, bio, nivel_acesso FROM usuarios WHERE usuario_id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: index.php');
    exit;
}

// Verificar nível de acesso do usuário logado
$nivel_logado = $user['nivel_acesso'] ?? 0;
$is_moderador = ($nivel_logado >= 1); // Nível 1 ou 2
$is_admin = ($nivel_logado == 2);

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
    $stmtPosts->execute([$user_id]);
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
        LIMIT 10
    ");
    $stmtComentarios->execute([$user_id]);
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
$stmtEstatisticas->execute([$user_id, $user_id]);
$estatisticas = $stmtEstatisticas->fetch(PDO::FETCH_ASSOC);

// Contar notificações não lidas
function contarNotificacoesNaoLidas($pdo, $usuario_id) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM notificacoes WHERE usuario_id = ? AND lida = 0");
    $stmt->execute([$usuario_id]);
    $result = $stmt->fetch();
    return $result['total'] ?? 0;
}

$total_notificacoes = contarNotificacoesNaoLidas($pdo, $user_id);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Meu Perfil</title>
  <link rel="stylesheet" href="perfil.css?v=<?php echo time(); ?>" />
  <link rel="stylesheet" href="EstiloMenu.css?v=<?php echo time(); ?>" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" />
  <link href="https://unpkg.com/cropperjs@1.6.2/dist/cropper.min.css" rel="stylesheet" />
  <script src="https://unpkg.com/cropperjs@1.6.2/dist/cropper.min.js"></script>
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
    
    /* Estilo para ações de moderação em comentários */
    .comment-actions {
        margin-top: 10px;
        padding-top: 10px;
        border-top: 1px solid #333;
    }
    
    .moderator-btn {
        background: #dc3545;
        color: white;
        border: none;
        padding: 5px 10px;
        border-radius: 4px;
        font-size: 12px;
        cursor: pointer;
        margin-right: 5px;
    }
    
    .admin-btn {
        background: #8B0000;
        color: white;
        border: none;
        padding: 5px 10px;
        border-radius: 4px;
        font-size: 12px;
        cursor: pointer;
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
  </style>
<!-- layout novo (kydra.css). Fica por último porque, no CSS, a regra que vem depois ganha -->
<link rel="stylesheet" href="kydra.css" />
</head>
<body>

<!-- NAVBAR -->
<nav class="menu">
  <div class="nav-esquerda">
    <ul class="lista-menu">
       <li><a href="#" style="color: #3498db; font-weight: bold;">
            <i class=""></i> KYDRA
      <li><a href="Menu.php">Página inicial</a></li>
       <li><a href="Feedback.php">Feedback</a></li>
    </ul>
  </div>

  <!-- BARRA DE PESQUISA -->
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
        <img src="<?php echo !empty($user['avatar']) ? 'uploads/' . $user['avatar'] : 'profil default instagram.png'; ?>" alt="Avatar">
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

<!-- PERFIL -->
<div class="profile-container">
  <!-- Banner -->
  <div class="profile-banner">
    <img src="<?php echo !empty($user['banner']) ? 'uploads/' . $user['banner'] : 'banner cinza para canal no Youtube.png'; ?>" 
         alt="Banner do Usuário" class="banner-img banner-preview" />
    <label class="btn-edit">
      <i class="fa-solid fa-camera"></i> Trocar Banner
      <input type="file" class="banner-input" accept="image/*" hidden />
    </label>
  </div>

  <!-- Avatar + Informações -->
  <div class="profile-info" style="display: grid; grid-template-columns: 100px 1fr; gap: 20px; align-items: start;">
    
    <!-- AVATAR -->
    <div class="profile-pic">
      <img src="<?php echo !empty($user['avatar']) ? 'uploads/' . $user['avatar'] : 'profil default instagram.png'; ?>" 
           alt="Foto de Perfil" class="avatar avatar-preview" />
      <label class="btn-edit" style="margin-top: 10px;">
        <i class="fa-solid fa-camera"></i> Trocar Foto
        <input type="file" class="avatar-input" accept="image/*" hidden />
      </label>
    </div>
    
    <!-- CONTEÚDO -->
    <div>
      <!-- NOME E NÍVEL -->
      <div style="margin-bottom: 20px;">
        <h2 class="username" style="margin: 0 0 8px 0; font-size: 28px; color: #00bfff;
; display: flex; align-items: center;">
          <?php echo htmlspecialchars($user['nome']); ?>
          <span class="nivel-badge nivel-<?php echo $nivel_logado; ?>" title="<?php 
            switch($nivel_logado) {
                case 0: echo 'Usuário Comum'; break;
                case 1: echo 'Moderador'; break;
                case 2: echo 'Administrador'; break;
            }
          ?>">
            <?php 
            switch($nivel_logado) {
                case 1: echo 'MODERADOR'; break;
                case 2: echo 'ADMIN'; break;
            }
            ?>
          </span>
        </h2>
        <p class="email" style="margin: 0; color: #aaa; font-size: 14px;">@<?php echo htmlspecialchars($user['usuario_id']); ?></p>

        <!-- BIO: mostro o texto e um "Editar bio" que abre o formulário.
             <details> abre/fecha sozinho, sem JavaScript -->
        <?php if (!empty($user['bio'])): ?>
          <p class="kd-bio"><?php echo nl2br(htmlspecialchars($user['bio'])); ?></p>
        <?php endif; ?>
        <details class="kd-bio-editar">
          <summary><i class="fa-solid fa-pen"></i> <?php echo empty($user['bio']) ? 'Adicionar bio' : 'Editar bio'; ?></summary>
          <form method="POST">
            <textarea name="bio" maxlength="160" rows="3" placeholder="Fale um pouco sobre você (até 160 caracteres)"><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
            <button type="submit">Salvar</button>
          </form>
        </details>
      </div>
      
      <!-- Estatísticas -->
      <div class="stats-container" style="display: flex; gap: 25px; margin: 20px 0; padding: 15px 0; border-top: 1px solid #333; border-bottom: 1px solid #333;">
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
      <div class="tabs-navigation" style="display: flex; margin-top: 15px; border-bottom: 1px solid #333;">
        <button class="tab-btn active" data-tab="posts" style="padding: 14px 25px; background: none; border: none; color: #00bfff; font-size: 15px; font-weight: 600; cursor: pointer; position: relative;">
          <i class="fa-solid fa-file-lines"></i> Meus Posts
        </button>
        <button class="tab-btn" data-tab="comentarios" style="padding: 14px 25px; background: none; border: none; color: #aaa; font-size: 15px; cursor: pointer; position: relative;">
          <i class="fa-solid fa-comments"></i> Meus Comentários
        </button>
      </div>
    </div>
  </div>

  <!-- CONTEÚDO DAS ABAS -->
  <div class="tab-content" style="padding: 25px;">
    
    <!-- ABA: POSTS -->
    <div class="tab-pane active" id="posts-pane">
      <?php if (empty($posts)): ?>
        <div class="empty-message" style="text-align: center; padding: 50px 20px; color: #888;">
          <div class="empty-icon" style="font-size: 48px; color: #333; margin-bottom: 15px;">
            <i class="fa-regular fa-file"></i>
          </div>
          <p class="empty-text" style="font-size: 14px;">Você ainda não publicou nenhum tópico.</p>
          <a href="criartopico.php" style="color: #00bfff; text-decoration: none; font-weight: 600;">
            <i class="fa-solid fa-plus"></i> Criar primeiro tópico
          </a>
        </div>
      <?php else: ?>
        <?php foreach($posts as $post): ?>
          <?php 
          $autor_id = $post['usuario_id'];
          $autor_nivel = $post['autor_nivel'] ?? 0;
          ?>
          <div class="post-card" style="background: #232526; border: 1px solid #333; border-radius: 8px; padding: 15px; margin-bottom: 15px; transition: all 0.2s; position: relative;">
            <!-- Botão de opções -->
            <?php if ($autor_id == $user_id || $is_moderador): ?>
              <?php 
              // Verificar permissões de exclusão
              $pode_excluir = false;
              $tipo_acao = '';
              $btn_texto = '';
              $btn_class = '';
              $btn_color = '';
              
              if ($autor_id == $user_id) {
                  // Dono sempre pode excluir seu próprio tópico
                  $pode_excluir = true;
                  $tipo_acao = 'dono';
                  $btn_texto = 'Excluir meu tópico';
                  $btn_class = '';
                  $btn_color = '';
              } elseif ($is_moderador) {
                  if ($is_admin) {
                      // Administrador (nível 2) pode excluir qualquer tópico
                      $pode_excluir = true;
                      $tipo_acao = 'admin';
                      $btn_texto = 'Excluir (Admin)';
                      $btn_class = 'admin-action';
                      $btn_color = '#8B0000';
                  } else {
                      // Moderador (nível 1) só pode excluir tópicos de usuários comuns (nível 0)
                      if ($autor_nivel == 0) {
                          $pode_excluir = true;
                          $tipo_acao = 'moderador';
                          $btn_texto = 'Excluir (Moderação)';
                          $btn_class = 'moderator-action';
                          $btn_color = '#dc3545';
                      }
                  }
              }
              ?>
              
              <?php if ($pode_excluir): ?>
                <div style="position: absolute; top: 15px; right: 15px;">
                  <button class="options-btn" aria-label="Mais" style="background: none; border: none; color: #aaa; cursor: pointer; font-size: 20px; padding: 0 8px;">⋯</button>
                  <div class="options-menu" aria-hidden="true" style="display: none; position: absolute; right: 0; top: 25px; background: #1a1a1a; border: 1px solid #333; border-radius: 6px; padding: 8px 0; min-width: 120px; z-index: 1000;">
                    <?php if ($autor_id == $user_id): ?>
                      <!-- Dono pode editar -->
                      <button class="options-edit" data-id="<?php echo (int)$post['topico_id']; ?>" style="display: block; width: 100%; padding: 8px 15px; background: none; border: none; color: #ccc; text-align: left; cursor: pointer; font-size: 13px;">
                        <i class="fa-solid fa-pen" style="margin-right: 8px;"></i> Editar
                      </button>
                      <button class="options-delete" data-id="<?php echo (int)$post['topico_id']; ?>" 
                              data-tipo="dono"
                              style="display: block; width: 100%; padding: 8px 15px; background: none; border: none; color: #ff6b6b; text-align: left; cursor: pointer; font-size: 13px;">
                        <i class="fa-solid fa-trash" style="margin-right: 8px;"></i> Excluir
                      </button>
                    <?php else: ?>
                      <!-- Ação de moderação/admin -->
                      <button class="options-delete moderator-delete <?php echo $btn_class; ?>" 
                              data-id="<?php echo (int)$post['topico_id']; ?>" 
                              data-tipo="<?php echo $tipo_acao; ?>"
                              data-nivel-autor="<?php echo $autor_nivel; ?>"
                              style="display: block; width: 100%; padding: 8px 15px; background: <?php echo $btn_color; ?>; border: 1px solid <?php echo $btn_color == '#8B0000' ? '#660000' : '#c82333'; ?>; color: white; text-align: left; cursor: pointer; font-size: 13px; border-radius: 4px; margin-bottom: 5px;">
                        <i class="fa-solid <?php echo $tipo_acao == 'admin' ? 'fa-crown' : 'fa-shield-halved'; ?>" style="margin-right: 8px;"></i> 
                        <?php echo $btn_texto; ?>
                      </button>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>
            <?php endif; ?>
            
            <div class="post-header" style="display: flex; align-items: center; margin-bottom: 10px;">
              <img src="<?php echo !empty($user['avatar']) ? 'uploads/' . htmlspecialchars($user['avatar']) : 'profil default instagram.png'; ?>" 
                   class="post-avatar" alt="avatar" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover; margin-right: 10px;">
              <div class="post-info" style="flex: 1;">
                <div class="post-name" style="font-weight: 600; color: #00bfff; font-size: 14px;">
                  <?php echo htmlspecialchars($user['nome']); ?>
                  <?php if ($nivel_logado > 0): ?>
                    <span class="nivel-badge nivel-<?php echo $nivel_logado; ?>" style="font-size: 9px;">
                      <?php echo ($nivel_logado == 2) ? 'ADMIN' : 'MOD'; ?>
                    </span>
                  <?php endif; ?>
                </div>
                <div class="post-time" style="color: #888; font-size: 12px;">
                  <?php echo date('d/m/Y • H:i', strtotime($post['criado_em'])); ?>
                </div>
              </div>
            </div>
            
            <div class="post-title" style="font-size: 16px; font-weight: 600; margin-bottom: 8px; color: #f1f1f1;">
              <a href="topico.php?id=<?php echo (int)$post['topico_id']; ?>" style="color: #f1f1f1; text-decoration: none;">
                <?php echo htmlspecialchars($post['titulo']); ?>
              </a>
            </div>
            
            <div class="post-content" style="color: #ccc; line-height: 1.5; font-size: 14px;">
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
            
            <div class="post-stats" style="display: flex; gap: 15px; margin-top: 10px; color: #888; font-size: 12px;">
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
    <div class="tab-pane" id="comentarios-pane" style="display: none;">
      <?php if (empty($comentarios)): ?>
        <div class="empty-message" style="text-align: center; padding: 50px 20px; color: #888;">
          <div class="empty-icon" style="font-size: 48px; color: #333; margin-bottom: 15px;">
            <i class="fa-regular fa-comment"></i>
          </div>
          <p class="empty-text" style="font-size: 14px;">Você ainda não fez nenhum comentário.</p>
        </div>
      <?php else: ?>
        <?php foreach($comentarios as $comentario): ?>
          <?php 
          $topico_autor_nivel = $comentario['topico_autor_nivel'] ?? 0;
          $comentario_id = $comentario['comentarios_id'];
          ?>
          <div class="comment-card" style="background: #232526; border: 1px solid #333; border-radius: 8px; padding: 15px; margin-bottom: 15px; position: relative;">
            <?php if ($is_moderador): ?>
              <?php 
              // Verificar permissões para excluir comentário
              $pode_excluir_comentario = false;
              
              if ($is_admin) {
                  // Administrador pode excluir qualquer comentário
                  $pode_excluir_comentario = true;
                  $btn_class = 'admin-btn';
                  $btn_text = 'Excluir (Admin)';
              } else {
                  // Moderador só pode excluir comentários de usuários comuns
                  if ($topico_autor_nivel == 0) {
                      $pode_excluir_comentario = true;
                      $btn_class = 'moderator-btn';
                      $btn_text = 'Excluir (Moderação)';
                  }
              }
              ?>
              
              <?php if ($pode_excluir_comentario): ?>
                <div style="position: absolute; top: 15px; right: 15px;">
                  <button class="options-btn" aria-label="Mais" style="background: none; border: none; color: #aaa; cursor: pointer; font-size: 20px; padding: 0 8px;">⋯</button>
                  <div class="options-menu" aria-hidden="true" style="display: none; position: absolute; right: 0; top: 25px; background: #1a1a1a; border: 1px solid #333; border-radius: 6px; padding: 8px 0; min-width: 120px; z-index: 1000;">
                    <button class="options-delete-comment <?php echo $btn_class; ?>" 
                            data-id="<?php echo (int)$comentario_id; ?>"
                            data-tipo="<?php echo $is_admin ? 'admin' : 'moderador'; ?>"
                            style="display: block; width: 100%; padding: 8px 15px; background: <?php echo $is_admin ? '#8B0000' : '#dc3545'; ?>; border: 1px solid <?php echo $is_admin ? '#660000' : '#c82333'; ?>; color: white; text-align: left; cursor: pointer; font-size: 13px; border-radius: 4px;">
                      <i class="fa-solid <?php echo $is_admin ? 'fa-crown' : 'fa-shield-halved'; ?>" style="margin-right: 8px;"></i> 
                      <?php echo $btn_text; ?>
                    </button>
                  </div>
                </div>
              <?php endif; ?>
            <?php endif; ?>
            
            <div class="comment-header" style="display: flex; justify-content: space-between; margin-bottom: 8px;">
              <a href="topico.php?id=<?php echo (int)$comentario['topico_id']; ?>" class="comment-topic" style="font-weight: 600; color: #00bfff; text-decoration: none; font-size: 14px;">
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
              <span class="comment-time" style="color: #888; font-size: 12px;">
                <?php echo date('d/m/Y • H:i', strtotime($comentario['criado_em'])); ?>
              </span>
            </div>
            
            <div class="comment-text" style="color: #ccc; line-height: 1.5; font-size: 14px; margin: 10px 0;">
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

<!-- Modal de recorte -->
<div class="crop-modal" style="display:none;">
  <div class="crop-container">
    <img class="crop-image" style="border-radius:8px; max-width: 100%; max-height: 70vh;" />
    <div class="crop-buttons">
      <button class="crop-cancel" style="background: #666; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: 600;">Cancelar</button>
      <button class="crop-confirm" style="background: #00bfff; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; font-weight: 600;">Confirmar Recorte</button>
    </div>
  </div>
</div>

<!-- Modal de confirmação de exclusão -->
<div id="confirmBackdrop" class="confirm-backdrop" aria-hidden="true" role="dialog" aria-modal="true" style="display:none;">
  <div class="confirm-modal" role="document" aria-labelledby="confirmTitle" aria-describedby="confirmDesc">
    <h3 id="confirmTitle">Confirmar exclusão</h3>
    <p id="confirmDesc">Tem certeza que quer excluir este comentário? Esta ação não pode ser desfeita.</p>
    <div class="confirm-actions">
      <button id="confirmCancel" class="btn-cancel" type="button">Cancelar</button>
      <button id="confirmOk" class="btn-confirm" type="button">Excluir</button>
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
// SISTEMA DE ABAS
// =============================================
function inicializarAbas() {
    const tabBtns = document.querySelectorAll('.tab-btn');
    const tabPanes = {
        'posts': document.getElementById('posts-pane'),
        'comentarios': document.getElementById('comentarios-pane')
    };
    
    tabBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            tabBtns.forEach(b => {
                b.classList.remove('active');
                b.style.color = '#aaa';
                b.style.fontWeight = 'normal';
            });
            
            this.classList.add('active');
            this.style.color = '#00bfff';
            this.style.fontWeight = '600';
            
            Object.values(tabPanes).forEach(pane => {
                if (pane) pane.style.display = 'none';
            });
            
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
    
    if (notificationIcon && notificationDropdown) {
        notificationIcon.addEventListener('click', function(e) {
            e.stopPropagation();
            const isVisible = notificationDropdown.style.display === 'block';
            
            if (userDropdown) userDropdown.style.display = 'none';
            
            if (!isVisible) {
                notificationDropdown.style.display = 'block';
            } else {
                notificationDropdown.style.display = 'none';
            }
        });
    }
    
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
// OPÇÕES DOS POSTS E COMENTÁRIOS
// =============================================
function inicializarOpcoes() {
    // Opções para posts
    document.querySelectorAll('.options-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const menu = this.nextElementSibling;
            const isVisible = menu.style.display === 'block';
            
            document.querySelectorAll('.options-menu').forEach(m => {
                if (m !== menu) m.style.display = 'none';
            });
            
            menu.style.display = isVisible ? 'none' : 'block';
        });
    });
    
    document.addEventListener('click', function() {
        document.querySelectorAll('.options-menu').forEach(menu => {
            menu.style.display = 'none';
        });
    });
    
    // Exclusão de posts
    document.querySelectorAll('.options-delete[data-tipo="dono"]').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const postId = this.getAttribute('data-id');
            if (confirm('Tem certeza que deseja excluir este post?')) {
                kdPost('deltopico.php?id=' + postId + '&tipo=dono'); // exclusão vai por POST com token (antes era link GET)
            }
        });
    });
    
    // Exclusão de posts por moderação/admin
    document.querySelectorAll('.options-delete.moderator-delete').forEach(btn => {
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
    
    // Edição de posts
    document.querySelectorAll('.options-edit').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const postId = this.getAttribute('data-id');
            window.location.href = 'editartopico.php?id=' + postId;
        });
    });
    
    // Exclusão de comentários por moderação
    document.querySelectorAll('.options-delete-comment').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            const comentarioId = this.getAttribute('data-id');
            const tipo = this.getAttribute('data-tipo');
            
            const confirmMsg = tipo === 'admin' 
                ? 'Você está prestes a excluir este comentário como administrador. Confirmar?'
                : 'Você está prestes a excluir este comentário como moderador. Confirmar?';
            
            if (confirm(confirmMsg)) {
                // Redirecionar para script de exclusão de comentários
                kdPost('delcomentario.php?id=' + comentarioId + '&tipo=' + tipo); // exclusão vai por POST com token (antes era link GET)
            }
        });
    });
}

// =============================================
// CROPPER PARA AVATAR E BANNER
// =============================================
let cropper;
let currentTarget = null;
const modal = document.querySelector('.crop-modal');
const cropImage = modal.querySelector('.crop-image');
const cancelBtn = modal.querySelector('.crop-cancel');
const confirmBtn = modal.querySelector('.crop-confirm');

function setupCropUpload(inputSelector, previewSelector, aspectRatio) {
  const input = document.querySelector(inputSelector);
  const preview = document.querySelector(previewSelector);

  input.addEventListener('click', () => input.value = '');

  input.addEventListener('change', e => {
    const file = e.target.files[0];
    if(!file) return;

    const reader = new FileReader();
    reader.onload = function(e) {
      cropImage.src = e.target.result;
      modal.style.display = 'flex';
      currentTarget = { preview, aspectRatio };

      if(cropper) cropper.destroy();
      
      cropper = new Cropper(cropImage, {
        aspectRatio,
        viewMode: 1,
        autoCropArea: 1,
        background: false,
        responsive: true,
        restore: false,
        guides: true,
        center: true,
        highlight: true,
        cropBoxMovable: true,
        cropBoxResizable: true,
        toggleDragModeOnDblclick: false
      });
    };
    reader.readAsDataURL(file);
  });
}

setupCropUpload('.avatar-input', '.avatar-preview', 1);
setupCropUpload('.banner-input', '.banner-preview', 16/5);

cancelBtn.addEventListener('click', () => {
  modal.style.display = 'none';
  if(cropper) {
    cropper.destroy();
    cropper = null;
  }
  currentTarget = null;
});

confirmBtn.addEventListener('click', () => {
  if(!cropper || !currentTarget) return;

  const width = currentTarget.aspectRatio === 1 ? 300 : 1000;
  const height = currentTarget.aspectRatio === 1 ? 300 : 312;

  cropper.getCroppedCanvas({ width, height }).toBlob(blob => {
    const formData = new FormData();
    const tipo = currentTarget.preview.classList.contains('avatar-preview') ? 'avatar' : 'banner';
    formData.append(tipo, blob, tipo + '_' + Date.now() + '.png');
    formData.append('user_id', '<?php echo $user_id; ?>');

    fetch('uploadperfil.php', { 
      method: 'POST', 
      body: formData 
    })
      .then(res => {
        const contentType = res.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
          return res.text().then(text => {
            console.error('Resposta não JSON:', text);
            throw new Error('Resposta do servidor não é JSON');
          });
        }
        return res.json();
      })
      .then(data => {
        console.log('Resposta:', data);
        if (data.error) {
          alert('Erro: ' + data.error);
          return;
        }
        
        if(data.avatar) {
          const newAvatarUrl = 'uploads/' + data.avatar + '?t=' + Date.now();
          document.querySelector('.avatar-preview').src = newAvatarUrl;
          document.querySelector('#userIcon img').src = newAvatarUrl;
          document.querySelectorAll('.post-avatar').forEach(img => {
            img.src = newAvatarUrl;
          });
          alert('Avatar atualizado com sucesso!');
        }
        if(data.banner) {
          const newBannerUrl = 'uploads/' + data.banner + '?t=' + Date.now();
          document.querySelector('.banner-preview').src = newBannerUrl;
          alert('Banner atualizado com sucesso!');
        }
        
        modal.style.display = 'none';
        if(cropper) {
          cropper.destroy();
          cropper = null;
        }
        currentTarget = null;
        
        if(tipo === 'avatar') {
          document.querySelector('.avatar-input').value = '';
        } else {
          document.querySelector('.banner-input').value = '';
        }
      })
      .catch(err => {
        console.error('Erro completo:', err);
        alert('Erro no upload: ' + err.message);
        modal.style.display = 'none';
        if(cropper) {
          cropper.destroy();
          cropper = null;
        }
        currentTarget = null;
      });
  }, 'image/png');
});

modal.addEventListener('click', (e) => {
  if (e.target === modal) {
    modal.style.display = 'none';
    if(cropper) {
      cropper.destroy();
      cropper = null;
    }
    currentTarget = null;
  }
});

// =============================================
// INICIALIZAÇÃO GERAL
// =============================================
document.addEventListener('DOMContentLoaded', function() {
    inicializarDropdowns();
    inicializarAbas();
    inicializarOpcoes();
});
</script>
<!-- kydra.js: notificações, "há 5 min", atalhos etc. Tem que ser o ÚLTIMO script pra o sino novo substituir o antigo -->
<script src="kydra.js"></script>
</body>
</html>