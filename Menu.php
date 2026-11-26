<?php
// ambiente de desenvolvimento (opcional)
// não imprime nada antes de header/session
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'sessao.php';
require_login();
require 'conexao.php';

// ID do usuário logado (garante que existe)
$usuario_id = $_SESSION['usuario_id'] ?? null;
if (empty($usuario_id)) {
    // segurança: se por algum motivo não houver sessão, força logout/login
    header("Location: index.php"); // manda pro login. Antes mandava pra "login.php", que não existe (dava "Not Found"); o login é o index.php
    exit;
}

// Buscar dados do usuário logado INCLUINDO NIVEL DE ACESSO
$stmtUser = $pdo->prepare("SELECT *, nivel_acesso FROM usuarios WHERE usuario_id = ?");
$stmtUser->execute([$usuario_id]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

// Verificar se o usuário é moderador (nivel_acesso >= 1)
$is_moderador = ($user['nivel_acesso'] ?? 0) >= 1;
$is_admin = ($user['nivel_acesso'] ?? 0) == 2;

// ===== BARRA DE PESQUISA FUNCIONAL =====
$busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';
$where_busca = '';
$params_busca = [];

if (!empty($busca)) {
    $where_busca = "WHERE t.titulo LIKE ? OR t.conteudo LIKE ? OR u.nome LIKE ?";
    $termo_busca = "%{$busca}%";
    $params_busca = [$termo_busca, $termo_busca, $termo_busca];
}

// CORREÇÃO: Buscar lista de tópicos incluindo banner_path E CONTAGEM DE COMENTÁRIOS
$sql_topicos = "
    SELECT 
        t.*, 
        u.nome, 
        u.usuario_id AS autor_id, 
        u.avatar,
        COUNT(c.comentarios_id) AS total_comentarios
    FROM topicos t
    JOIN usuarios u ON t.usuario_id = u.usuario_id
    LEFT JOIN comentarios c ON t.topico_id = c.topico_id
    {$where_busca}
    GROUP BY t.topico_id
    ORDER BY t.criado_em DESC
    LIMIT 100
";

$stmt = $pdo->prepare($sql_topicos);
$stmt->execute($params_busca);
$topicos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== DADOS PARA OS ASIDES FUNCIONAIS =====

// 1. Tópicos mais recentes (limite 5)
$stmt_recentes = $pdo->prepare("
    SELECT t.titulo, t.topico_id, u.nome 
    FROM topicos t
    JOIN usuarios u ON t.usuario_id = u.usuario_id
    ORDER BY t.criado_em DESC 
    LIMIT 5
");
$stmt_recentes->execute();
$topicos_recentes = $stmt_recentes->fetchAll(PDO::FETCH_ASSOC);

// 2. Estatísticas do fórum
$stmt_contas = $pdo->prepare("SELECT COUNT(*) as total FROM usuarios");
$stmt_contas->execute();
$total_contas = $stmt_contas->fetch(PDO::FETCH_ASSOC)['total'];

$stmt_topicos = $pdo->prepare("SELECT COUNT(*) as total FROM topicos");
$stmt_topicos->execute();
$total_topicos = $stmt_topicos->fetch(PDO::FETCH_ASSOC)['total'];

$stmt_comentarios = $pdo->prepare("SELECT COUNT(*) as total FROM comentarios");
$stmt_comentarios->execute();
$total_comentarios = $stmt_comentarios->fetch(PDO::FETCH_ASSOC)['total'];

// Usuários online: quem abriu alguma página nos últimos 5 minutos.
// antes era rand(5, 15) (número sorteado). o ultimo_acesso é atualizado no navegacao.php
$usuarios_online = $pdo->query("SELECT COUNT(*) FROM usuarios WHERE ultimo_acesso > NOW() - INTERVAL 5 MINUTE")->fetchColumn();

// 3. Top usuários ativos (soma de tópicos + comentários) - AUMENTADO PARA 10 USUÁRIOS
$stmt_top_usuarios = $pdo->prepare("
    SELECT 
        u.usuario_id,
        u.nome,
        u.avatar,
        u.nivel_acesso,
        COALESCE(COUNT(DISTINCT t.topico_id), 0) as total_topicos,
        COALESCE(COUNT(DISTINCT c.comentarios_id), 0) as total_comentarios,
        (COALESCE(COUNT(DISTINCT t.topico_id), 0) + COALESCE(COUNT(DISTINCT c.comentarios_id), 0)) as pontuacao_total
    FROM usuarios u
    LEFT JOIN topicos t ON u.usuario_id = t.usuario_id
    LEFT JOIN comentarios c ON u.usuario_id = c.usuario_id
    GROUP BY u.usuario_id
    HAVING pontuacao_total > 0
    ORDER BY pontuacao_total DESC
    LIMIT 5
");
$stmt_top_usuarios->execute();
$top_usuarios = $stmt_top_usuarios->fetchAll(PDO::FETCH_ASSOC);

// Mapear avatares padrão para os usuários (caso não tenham avatar)
$avatars_padrao = [
    'https://i.imgur.com/8Km9tLL.png',
    'https://i.imgur.com/uIgDDDd.png',
    'https://i.imgur.com/2vQtZBb.png',
    'https://i.imgur.com/xwhJ8Gs.png',
    'https://i.imgur.com/AKLx3Fq.png'
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Tópico • Comentários</title>
<link rel="stylesheet" href="EstiloMenu.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
<style>
/* ESTILO DO GRID DE IMAGENS */
.imagens-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 4px;
    margin-top: 10px;
    border-radius: 8px;
    overflow: hidden;
}

.imagem-item img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

/* Para 2 imagens */
.imagens-grid[data-count="2"] {
    grid-template-columns: repeat(2, 1fr);
}

/* Para 1 imagem */
.imagens-grid[data-count="1"] {
    grid-template-columns: 1fr;
}

/* Ajuste especial para 1 imagem - mostrar conteúdo inteiro */
.imagens-grid[data-count="1"] .imagem-item img {
    object-fit: contain;
    max-height: 400px;
    width: auto;
    margin: 0 auto;
}

/* Estilo para mensagem de imagem não encontrada */
.imagem-nao-encontrada {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 10px;
    background: #f8f9fa;
    color: #666;
    text-align: center;
    font-size: 12px;
    height: 100%;
}

.imagem-nao-encontrada i {
    font-size: 24px;
    margin-bottom: 5px;
    color: #ccc;
}

/* Estilo para os cards de usuário no ranking */
.usuario-topo a {
    text-decoration: none;
    display: flex;
    align-items: center;
    color: #00bfff;
}

.usuario-topo .info-usuario {
    flex: 1;
    margin-left: 10px;
}

.usuario-topo .user-score {
    padding: 4px 8px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: bold;
    min-width: 24px;
    text-align: center;
}

/* Hover para tópicos sugeridos igual ao menu */
.topico-sugerido a {
    color: inherit;
    text-decoration: none;
    transition: color 0.2s;
}

.topico-sugerido a:hover {
    color: #00bfff;
}

/* Resultado da busca */
.resultado-busca {
    margin-bottom: 20px;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 8px;
    border-left: 4px solid #00bfff;
}

.resultado-busca h3 {
    margin-top: 0;
    color: #333;
}

.resultado-busca p {
    margin-bottom: 10px;
    color: #666;
}

.resultado-busca a {
    color: #00bfff;
    text-decoration: none;
}

.resultado-busca a:hover {
    text-decoration: underline;
}

/* Indicador de moderador no ranking */
.moderador-badge {
    background: linear-gradient(135deg, #ff6b6b 0%, #ff8e8e 100%);
    color: white;
    font-size: 10px;
    padding: 2px 6px;
    border-radius: 10px;
    margin-left: 5px;
    font-weight: bold;
}

/* Badge de admin */
.admin-badge {
    background: linear-gradient(135deg, #ff6b6b 0%, #ff8e8e 100%);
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

  <!-- MENU -->
  <nav class="menu">
    <ul class="lista-menu">
      <li><a href="#" style="color: #3498db; font-weight: bold;">
            <i class=""></i> KYDRA
      <li><a href="Menu.php">Paginal incial</a></li>
    <li><a href="Feedback.php">Feedback</a></li>
    </ul>

    <div class="busca-menu">
      <form method="GET" action="" style="display: flex; align-items: center;">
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
          <!-- aqui antes tinha um "3" escrito fixo e 3 avisos de exemplo (falsos).
               Agora fica vazio e o kydra.js preenche com as notificações de verdade -->
        </div>
        <div class="notification-dropdown" id="notificationDropdown" style="display:none;"></div>
      </div>

      <!-- MENU DO USUÁRIO -->
      <div class="user-menu">
        <div class="user-icon" id="userIcon">
          <img src="<?php echo !empty($user['avatar']) ? 'uploads/' . htmlspecialchars($user['avatar']) : 'profil default instagram.png'; ?>" alt="Avatar">
          <?php if ($is_moderador): ?>
            <div style="position: absolute; bottom: -5px; right: -5px; background: <?php echo $is_admin ? '#dc3545' : '#28a745'; ?>; color: white; width: 16px; height: 16px; border-radius: 50%; font-size: 10px; display: flex; align-items: center; justify-content: center; border: 2px solid white;">
              <?php echo $is_admin ? 'A' : 'M'; ?>
            </div>
          <?php endif; ?>
        </div>
        <ul class="dropdown" id="userDropdown" style="display:none;">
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

  <!-- CONTEÚDO -->
  <main class="conteudo-forum">
    
    <!-- FEED CENTRAL -->
    <section class="area-posts">
      <?php if (!empty($busca)): ?>
        <div class="resultado-busca">
          <h3>Resultados da busca por: "<?= htmlspecialchars($busca) ?>"</h3>
          <p>Encontrado(s) <?= count($topicos) ?> tópico(s)</p>
          <a href="?" style="font-size: 14px;">↶ Limpar busca</a>
        </div>
      <?php endif; ?>
      
      <?php if (empty($topicos)): ?>
        <div style="text-align: center; padding: 40px; color: #666;">
          <?php if (!empty($busca)): ?>
            <i class="fa-solid fa-search" style="font-size: 48px; color: #ccc; margin-bottom: 15px;"></i>
            <h3>Nenhum resultado encontrado</h3>
            <p>Não encontramos tópicos para "<?= htmlspecialchars($busca) ?>"</p>
            <a href="?" style="color: #00bfff;">Ver todos os tópicos</a>
          <?php else: ?>
            <i class="fa-solid fa-newspaper" style="font-size: 48px; color: #ccc; margin-bottom: 15px;"></i>
            <h3>Nenhum tópico disponível</h3>
            <p>Seja o primeiro a criar um tópico!</p>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <?php foreach($topicos as $post): ?>
        <article class="post-card" data-topico-id="<?= htmlspecialchars($post['topico_id']) ?>">
          <div class="post-content">
              <?php 
              $autor_id = $post['autor_id'] ?? $post['usuario_id'];
              $e_dono = ($autor_id == $usuario_id);
              $pode_excluir = $e_dono || $is_moderador;
              
              if ($pode_excluir): 
              ?>
              <div class="post-options">
                <button class="options-btn" aria-label="Mais">⋯</button>

                <div class="options-menu" aria-hidden="true">
                  <?php if ($e_dono): ?>
                    <!-- Dono do tópico pode excluir -->
                    <button class="options-delete" data-id="<?= htmlspecialchars($post['topico_id']) ?>">
                      <i class="fa-solid fa-trash"></i> Excluir meu tópico
                    </button>
                  <?php elseif ($is_moderador): ?>
                    <!-- Moderador pode excluir (com mensagem diferente) -->
                    <button class="options-delete moderator-delete" data-id="<?= htmlspecialchars($post['topico_id']) ?>" 
                            style="background: #dc3545; color: white;">
                      <i class="fa-solid fa-shield-halved"></i> Excluir (Moderação)
                    </button>
                  <?php endif; ?>

                  </button>
                </div>
              </div>
              <?php endif; ?>

              <!-- Cabeçalho -->
              <div class="post-header">
                <!-- Verifica se é o próprio usuário para ir para perfil.php ou perfilpublico.php -->
                <?php 
                if ($autor_id == $usuario_id) {
                    $link_perfil = 'perfil.php';
                } else {
                    $link_perfil = 'perfilpublico.php?id=' . urlencode($autor_id);
                }
                ?>
                <a href="<?= $link_perfil ?>">
                  <img class="post-avatar" 
                       src="<?= !empty($post['avatar']) ? 'uploads/'.htmlspecialchars($post['avatar']) : 'profil default instagram.png'; ?>" 
                       alt="<?= htmlspecialchars($post['nome']) ?>">
                </a>

                <div class="post-info">
                    <span class="post-name"><?= htmlspecialchars($post['nome']) ?></span>
                    <?php 
                    // Mostrar badge de moderador se for moderador
                    $nivel_autor = $post['nivel_acesso'] ?? 0;
                    if ($nivel_autor >= 1): 
                    ?>
                      <span class="moderador-badge" style="font-size: 9px; margin-left: 5px;">
                        <?= ($nivel_autor == 2) ? 'ADMIN' : 'MOD' ?>
                      </span>
                    <?php endif; ?>
                    <span class="post-time">• <?= (!empty($post['criado_em']) ? date("d/m/Y H:i", strtotime($post['criado_em'])) : '') ?></span>
                </div>
              </div>

              <!-- Título -->
              <div class="post-title">
                  <a href="topico.php?id=<?= urlencode($post['topico_id']) ?>">
                      <?= htmlspecialchars($post['titulo']) ?>
                  </a>
              </div>

              <!-- Conteúdo (opcional reduzido) -->
              <p class="post-text">
                  <?= nl2br(htmlspecialchars((mb_substr($post['conteudo'] ?? '', 0, 250)))) ?>
              </p>

              <!-- CORREÇÃO: Grid para até 3 fotos - CORRIGIDO PARA BANNER_PATH -->
              <?php if (!empty($post['banner_path'])): ?>
                <?php
                // Separar múltiplas imagens se houver vírgula
                $imagens = explode(',', $post['banner_path']);
                $imagens = array_map('trim', $imagens);
                $imagens = array_slice($imagens, 0, 3); // Limitar a 3 imagens
                $total_imagens = count($imagens);
                
                if ($total_imagens > 0):
                ?>
                <div class="imagens-grid" data-count="<?= $total_imagens ?>">
                  <?php foreach($imagens as $index => $nome_imagem): ?>
                    <?php
                    // CORREÇÃO PRINCIPAL: Adicionar o caminho 'uploads/' se necessário
                    $caminho_imagem = trim($nome_imagem);
                    
                    // Verifica se já tem o caminho 'uploads/' no nome
                    if (!empty($caminho_imagem) && !preg_match('/^uploads\//', $caminho_imagem)) {
                        $caminho_imagem = 'uploads/' . $caminho_imagem;
                    }
                    
                    // Remover qualquer "uploads/uploads/" duplicado
                    $caminho_imagem = preg_replace('/^uploads\/uploads\//', 'uploads/', $caminho_imagem);
                    
                    $caminho_imagem_html = htmlspecialchars($caminho_imagem);
                    $imagem_existe = file_exists($caminho_imagem);
                    ?>
                    <div class="imagem-item" data-index="<?= $index + 1 ?>">
                      <?php if ($imagem_existe && !empty($caminho_imagem)): ?>
                        <img src="<?= $caminho_imagem_html ?>" 
                             alt="Imagem <?= $index + 1 ?> do tópico <?= htmlspecialchars($post['titulo']) ?>"
                             onerror="this.style.display='none'; this.parentElement.innerHTML='<div class=\'imagem-nao-encontrada\'><i class=\'fa-solid fa-image\'></i><small>Erro ao carregar</small></div>';">
                      <?php else: ?>
                        <div class="imagem-nao-encontrada">
                          <i class="fa-solid fa-image"></i>
                          <small>Imagem não encontrada</small>
                          <?php if (!empty($caminho_imagem)): ?>
                          <small style="font-size:10px;color:#999;">(<?= basename($caminho_imagem) ?>)</small>
                          <?php endif; ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <?php endif; ?>
              <?php endif; ?>

              <!-- ações -->
              <div class="post-actions">
                

                  <i class="fa-regular fa-comment comment-icon"></i>
                  <!-- Mostra o número real de comentários -->
                  <span class="comment-count"><?= htmlspecialchars($post['total_comentarios'] ?? 0) ?></span>
              </div>
          </div>
        </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>

    <!-- LATERAL DIREITA -->
    <aside class="lateral-direita">

      <!-- Box 1 - Tópicos Recentes -->
      <section class="box-lateral box-sugeridos">
        <h2>Tópicos Recentes</h2>
        <?php foreach($topicos_recentes as $index => $topico): ?>
        <div class="topico-sugerido">
          <p>
            <a href="topico.php?id=<?= urlencode($topico['topico_id']) ?>">
              <?= htmlspecialchars($topico['titulo']) ?>
            </a>
            <br>
            <small style="color: #666;">por <?= htmlspecialchars($topico['nome']) ?></small>
          </p>
        </div>
        <?php endforeach; ?>
        <?php if (empty($topicos_recentes)): ?>
          <p style="color: #666; font-style: italic;">Nenhum tópico recente</p>
        <?php endif; ?>
      </section>

      <div style="height:16px;"></div>

      <!-- Box 2 - Estatísticas -->
      <section class="box-lateral box-estatisticas">
        <h2>Estatísticas do Fórum</h2>
        <ul class="stats-lista" style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:8px;">
          <li><strong>Contas criadas:</strong> <?= htmlspecialchars($total_contas) ?></li>
          <li><strong>Tópicos criados:</strong> <?= htmlspecialchars($total_topicos) ?></li>
          <li><strong>Comentários totais:</strong> <?= htmlspecialchars($total_comentarios) ?></li>
          <!-- a variável já existia mas não aparecia na tela -->
          <li><strong>Online agora:</strong> <span style="color:#2ecc71;">●</span> <?= (int) $usuarios_online ?></li>
        </ul>
        <div style="height:16px;"></div>
      </section>

      <div style="height:16px;"></div>

      <!-- Box 3 - Top Usuários Ativos -->
      <section class="box-lateral">
        <h2>Top Usuários Ativos</h2>
        <?php if (!empty($top_usuarios)): ?>
          <?php foreach($top_usuarios as $index => $usuario): ?>
            <?php 
            // Determinar avatar - CORREÇÃO: usa avatar padrão quando não tem
            $avatar = !empty($usuario['avatar']) ? 'uploads/' . htmlspecialchars($usuario['avatar']) : 'profil default instagram.png';
            
            // Determinar link do perfil
            $link_perfil_top = ($usuario['usuario_id'] == $usuario_id) ? 'perfil.php' : 'perfilpublico.php?id=' . urlencode($usuario['usuario_id']);
            
            // Verificar nível de acesso
            $nivel_usuario = $usuario['nivel_acesso'] ?? 0;
            ?>
            <div class="usuario-topo">
              <a href="<?= $link_perfil_top ?>">
                <img src="<?= $avatar ?>" 
                     alt="<?= htmlspecialchars($usuario['nome']) ?>" 
                     class="user-avatar user-icon"
                     onerror="this.src='profil default instagram.png'">
                <div class="info-usuario">
                  <strong><?= htmlspecialchars($usuario['nome']) ?>
                    <?php if ($nivel_usuario >= 1): ?>
                      <span class="<?= ($nivel_usuario == 2) ? 'admin-badge' : 'moderador-badge' ?>" title="<?= ($nivel_usuario == 2) ? 'Administrador' : 'Moderador' ?>">
                        <?= ($nivel_usuario == 2) ? 'ADMIN' : 'MOD' ?>
                      </span>
                    <?php endif; ?>
                  </strong><br>
                  <span style="font-size: 12px; color: #666;">
                    <?= htmlspecialchars($usuario['total_topicos']) ?> tópicos • 
                    <?= htmlspecialchars($usuario['total_comentarios']) ?> comentários
                  </span>
                </div>
                <span class="user-score"><?= htmlspecialchars($usuario['pontuacao_total']) ?></span>
              </a>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <p style="color: #666; font-style: italic;">Nenhum usuário ativo ainda</p>
        <?php endif; ?>
      </section>

    </aside>

  </main>

  <!-- Modal de confirmação de exclusão -->
<div id="confirmBackdrop" class="confirm-backdrop" aria-hidden="true" role="dialog" aria-modal="true">
  <div class="confirm-modal" role="document" aria-labelledby="confirmTitle" aria-describedby="confirmDesc">
    <h3 id="confirmTitle">Confirmar exclusão</h3>
    <p id="confirmDesc">Tem certeza que quer excluir este post? Esta ação não pode ser desfeita.</p>
    <div class="confirm-actions">
      <button id="confirmCancel" class="btn-cancel" type="button">Cancelar</button>
      <button id="confirmOk" class="btn-confirm" type="button">Excluir</button>
    </div>
  </div>
</div>

<script>
  // BARRA DE PESQUISA FUNCIONAL
  document.addEventListener('DOMContentLoaded', function() {
    const buscaInput = document.querySelector('.busca-menu input[name="busca"]');
    if (buscaInput) {
      // Submissão do formulário de busca ao pressionar Enter
      buscaInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
          this.form.submit();
        }
      });
    }
  });
</script>

 <script>
  // Dropdowns do menu do usuário / notificações
  const userIcon = document.getElementById('userIcon');
  const userDropdown = document.getElementById('userDropdown');
  const notificationIcon = document.getElementById('notificationIcon');
  const notificationDropdown = document.getElementById('notificationDropdown');

  function closeDropdowns() {
    if (userDropdown) userDropdown.style.display = 'none';
    if (notificationDropdown) notificationDropdown.style.display = 'none';
  }

  if (userIcon) userIcon.addEventListener('click', (e) => {
    e.stopPropagation();
    const isVisible = userDropdown.style.display === 'block';
    closeDropdowns();
    userDropdown.style.display = isVisible ? 'none' : 'block';
  });

  if (notificationIcon) notificationIcon.addEventListener('click', (e) => {
    e.stopPropagation();
    const isVisible = notificationDropdown.style.display === 'block';
    closeDropdowns();
    notificationDropdown.style.display = isVisible ? 'none' : 'block';
  });

  document.addEventListener('click', () => closeDropdowns());

// ===== opções (três pontos) com atualização durante scroll/resize =====
function getScrollableAncestors(el) {
  const ancestors = [];
  let parent = el.parentElement;
  while (parent) {
    const style = window.getComputedStyle(parent);
    const overflowY = style.overflowY;
    if (/(auto|scroll|overlay)/.test(overflowY)) ancestors.push(parent);
    parent = parent.parentElement;
  }
  // sempre incluir window/document
  ancestors.push(window);
  return ancestors;
}

function attachPositionListeners(menu, btn, updateFn) {
  // guarda alvos para remover depois
  const targets = getScrollableAncestors(btn);
  menu.__scrollTargets = targets;
  menu.__positionHandler = updateFn;
  targets.forEach(t => {
    t.addEventListener('scroll', updateFn, { passive: true, capture: true });
  });
  window.addEventListener('resize', updateFn, { passive: true });
}

function removePositionListeners(menu) {
  if (!menu.__positionHandler || !menu.__scrollTargets) return;
  menu.__scrollTargets.forEach(t => {
    t.removeEventListener('scroll', menu.__positionHandler, { capture: true });
  });
  window.removeEventListener('resize', menu.__positionHandler);
  delete menu.__positionHandler;
  delete menu.__scrollTargets;
}

document.querySelectorAll('.options-btn').forEach(btn => {
  btn.addEventListener('click', function(e){
    e.stopPropagation();
    const menu = this.nextElementSibling;
    if (!menu) return;

    // fecha outros menus (e restaura)
    document.querySelectorAll('.options-menu.show').forEach(m => {
      if (m !== menu) {
        m.classList.remove('show');
        m.style.display = 'none';
        removePositionListeners(m);
        if (m.__origParent) {
          m.__origParent.insertBefore(m, m.__origNext || null);
          delete m.__origParent;
          delete m.__origNext;
        }
      }
    });

    // se já está aberto, fecha e restaura
    if (menu.classList.contains('show')) {
      menu.classList.remove('show');
      menu.style.display = 'none';
      removePositionListeners(menu);
      if (menu.__origParent) {
        menu.__origParent.insertBefore(menu, menu.__origNext || null);
        delete menu.__origParent;
        delete menu.__origNext;
      }
      if (document.querySelectorAll('.options-menu.show').length === 0) {
        document.body.classList.remove('options-open');
      }
      return;
    }

    // mostra temporariamente para medir
    menu.style.display = 'block';
    menu.style.visibility = 'hidden';
    menu.style.position = 'fixed';
    menu.style.zIndex = 9999;

    // fixa largura mínima para evitar shake
    const measuredW = Math.max(menu.offsetWidth, 140);
    menu.style.minWidth = measuredW + 'px';

    // função que posiciona o menu com base no botão
    const updatePosition = () => {
      const rect = btn.getBoundingClientRect();
      const mw = menu.offsetWidth;
      const mh = menu.offsetHeight;

      let left = rect.right - mw;
      if (left < 8) left = 8;

      let top = rect.bottom + 6;
      const vwH = window.innerHeight;
      if (top + mh > vwH - 8) {
        top = rect.top - mh - 6;
      }

      menu.style.left = (Math.round(left)) + 'px';
      menu.style.top = (Math.round(top)) + 'px';
    };

    // move o menu para o body para evitar transform/overflow do ancestor
    if (!menu.__origParent) {
      menu.__origParent = menu.parentNode;
      menu.__origNext = menu.nextSibling;
      document.body.appendChild(menu);
    }

    // aplica posição inicial e mostra
    updatePosition();
    menu.style.visibility = 'visible';
    menu.classList.add('show');

    // adiciona listeners para manter o menu alinhado enquanto rola/redimensiona
    attachPositionListeners(menu, btn, updatePosition);

    // marca que há um menu aberto (bloqueia hover-transform dos cards)
    document.body.classList.add('options-open');
  });
});

// Fecha todos os menus ao clicar fora e remove listeners
document.addEventListener('click', () => {
  document.querySelectorAll('.options-menu.show').forEach(m => {
    m.classList.remove('show');
    m.style.display = 'none';
    removePositionListeners(m);
    if (m.__origParent) {
      m.__origParent.insertBefore(m, m.__origNext || null);
      delete m.__origParent;
      delete m.__origNext;
    }
  });
  document.body.classList.remove('options-open');
});

// ---- Modal de confirmação: lógica ----
const confirmBackdrop = document.getElementById('confirmBackdrop');
const confirmOk = document.getElementById('confirmOk');
const confirmCancel = document.getElementById('confirmCancel');

let confirmTargetId = null;
let isModeratorAction = false;

// Abre modal e configura alvo (id)
function openConfirmModal(id, moderatorAction = false) {
  console.log('Abrindo modal para exclusão do tópico ID:', id, 'Moderator action:', moderatorAction);
  confirmTargetId = id;
  isModeratorAction = moderatorAction;
  
  // Atualizar mensagem se for ação de moderação
  const confirmTitle = document.getElementById('confirmTitle');
  const confirmDesc = document.getElementById('confirmDesc');
  
  if (moderatorAction) {
    confirmTitle.textContent = 'Ação de Moderação';
    confirmDesc.textContent = 'Você está prestes a excluir este tópico como moderador/administrador.Essa ação não pode ser desfeita.';
    confirmOk.innerHTML = '<i class="fa-solid fa-shield-halved"></i> Excluir como Moderador/administrador';
    confirmOk.style.background = '#dc3545';
  } else {
    confirmTitle.textContent = 'Confirmar exclusão';
    confirmDesc.textContent = 'Tem certeza que quer excluir este post? Esta ação não pode ser desfeita.';
    confirmOk.innerHTML = '<i class="fa-solid fa-trash"></i> Excluir';
    confirmOk.style.background = '';
  }
  
  // fecha menus abertos (se quiser)
  document.querySelectorAll('.options-menu.show').forEach(m => {
    m.classList.remove('show');
    m.style.display = 'none';
    removePositionListeners(m);
    if (m.__origParent) {
      m.__origParent.insertBefore(m, m.__origNext || null);
      delete m.__origParent;
      delete m.__origNext;
    }
  });
  
  document.body.classList.add('options-open');
  confirmBackdrop.setAttribute('aria-hidden', 'false');
  confirmBackdrop.style.display = 'flex';
  confirmBackdrop.classList.add('show');
  
  // foco no botão confirmar por padrão
  setTimeout(() => {
    confirmOk.focus();
  }, 100);
}

// Fecha modal e limpa alvo
function closeConfirmModal() {
  console.log('Fechando modal de confirmação');
  confirmTargetId = null;
  isModeratorAction = false;
  confirmBackdrop.setAttribute('aria-hidden', 'true');
  confirmBackdrop.style.display = 'none';
  confirmBackdrop.classList.remove('show');
  document.body.classList.remove('options-open');
}

// Delegation: quando clicar no botão excluir do menu, abre o modal
document.addEventListener('click', function(e) {
  const delBtn = e.target.closest('.options-delete');
  if (!delBtn) return;
  
  e.preventDefault();
  e.stopPropagation();
  
  const id = delBtn.getAttribute('data-id');
  const isModAction = delBtn.classList.contains('moderator-delete') || 
                      delBtn.innerHTML.includes('Moderação');
  
  console.log('Botão delete clicado, ID do tópico:', id, 'Mod action:', isModAction);
  
  if (!id) {
    console.error('ID não encontrado no botão delete');
    return;
  }
  
  openConfirmModal(id, isModAction);
});

// Ações dos botões do modal
confirmCancel.addEventListener('click', (e) => {
  e.stopPropagation();
  closeConfirmModal();
});

confirmOk.addEventListener('click', (e) => {
  e.stopPropagation();
  console.log('Confirmando exclusão para ID:', confirmTargetId, 'Moderator:', isModeratorAction);
  
  if (!confirmTargetId) {
    console.error('Nenhum ID definido para exclusão');
    closeConfirmModal();
    return;
  }
  
  // Mostra mensagem de carregamento
  const originalText = confirmOk.innerHTML;
  confirmOk.innerHTML = isModeratorAction ? 
    '<i class="fa-solid fa-spinner fa-spin"></i> Excluindo...' : 
    '<i class="fa-solid fa-spinner fa-spin"></i> Excluindo...';
  confirmOk.disabled = true;
  
  // Redireciona para deltopico.php com parâmetro de moderação
  let url = 'deltopico.php?id=' + encodeURIComponent(confirmTargetId);
  if (isModeratorAction) {
    url += '&mod=1';
  }
  
  kdPost(url); // exclusão vai por POST com token (antes era link GET)
});

// Fecha ao clicar fora do modal (na backdrop)
confirmBackdrop.addEventListener('click', (e) => {
  if (e.target === confirmBackdrop) closeConfirmModal();
});

// Fecha com ESC
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && confirmBackdrop.classList.contains('show')) {
    closeConfirmModal();
  }
});

// Inicialização - esconde o modal no carregamento
document.addEventListener('DOMContentLoaded', function() {
  if (confirmBackdrop) {
    confirmBackdrop.style.display = 'none';
  }
});
</script>
<!-- kydra.js: notificações, "há 5 min", atalhos etc. Tem que ser o ÚLTIMO script pra o sino novo substituir o antigo -->
<script src="kydra.js"></script>
</body>
</html>