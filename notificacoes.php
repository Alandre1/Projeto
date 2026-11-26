<?php
// =====================================================================
// notificacoes.php - página "Ver todas as notificações"
//
// Aqui só tem a "casca" (topo, título, abas e uma caixa vazia).
// Quem preenche a lista é o kydra.js, com o mesmo código do sino.
// =====================================================================

require_once 'sessao.php';   // sessão (quem tá logado)
require_login();             // não logado -> volta pro login (index.php)
require 'conexao.php';       // conexão com o banco

// foto e nível do usuário logado pro canto do topo
$st = $pdo->prepare("SELECT avatar, nivel_acesso FROM usuarios WHERE usuario_id = ?");
$st->execute([$_SESSION['usuario_id']]);
$user = $st->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<!-- página se ajusta à largura do celular -->
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notificações • KYDRA</title>
<link rel="stylesheet" href="EstiloMenu.css">   <!-- visual original do fórum -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">   <!-- ícones -->
<link rel="stylesheet" href="kydra.css">        <!-- layout novo (por último pra ganhar dos outros) -->
</head>
<body>

<!-- ===================== TOPO (igual ao das outras páginas) ===================== -->
<nav class="menu">
  <ul class="lista-menu"><li><a href="Menu.php" style="color:#3498db;font-weight:bold;">KYDRA</a></li></ul>

  <!-- busca: mando o texto pro feed (Menu.php), que é quem faz a busca -->
  <div class="busca-menu">
    <form method="GET" action="Menu.php" style="display:flex;align-items:center;">
      <input type="text" name="busca" placeholder="Buscar...">
      <button type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
  </div>

  <div class="nav-direita">
    <!-- sino vazio, o kydra.js monta o conteúdo -->
    <div class="notification-wrapper">
      <div class="notification-icon" id="notificationIcon"><i class="fa-solid fa-bell"></i></div>
      <div class="notification-dropdown" id="notificationDropdown"></div>
    </div>

    <!-- menu da foto. a tag <details> abre e fecha sozinha ao clicar (sem JS);
         o <summary> é a parte clicável (a foto) -->
    <details class="user-menu">
      <summary class="user-icon">
        <img src="<?= !empty($user['avatar']) ? 'uploads/' . htmlspecialchars($user['avatar']) : 'profil default instagram.png' ?>" alt="Avatar">
      </summary>
      <ul class="dropdown">
        <li><a href="perfil.php">Perfil</a></li>
        <!-- "Moderação" só pra moderador (1) ou admin (2) -->
        <?php if ($user['nivel_acesso'] >= 1): ?><li><a href="moderacao.php">Moderação</a></li><?php endif; ?>
        <li><a href="logout.php">Sair</a></li>
      </ul>
    </details>
  </div>
</nav>

<!-- menu lateral (computador) + barra de baixo (celular) -->
<?php include 'navegacao.php'; ?>

<!-- ===================== CONTEÚDO ===================== -->
<main class="kd-pagina">
  <div class="kd-pagina-topo">
    <h1>Notificações</h1>
    <!-- o kydra.js reconhece esse botão pelo data-kd="marcar-todas" -->
    <button type="button" data-kd="marcar-todas"><i class="fa-solid fa-check-double"></i> Marcar todas como lidas</button>
  </div>

  <!-- abas: ao clicar o kydra.js recarrega a lista.
       data-filtro="0" = todas | data-filtro="1" = só não lidas -->
  <div class="kd-abas">
    <button type="button" class="ativa" data-filtro="0">Todas</button>
    <button type="button" data-filtro="1">Não lidas</button>
  </div>

  <!-- caixa vazia: o kydra.js acha ela pelo id e coloca as notificações aqui -->
  <div class="kd-lista" id="kdPaginaNotif"></div>
</main>

<!-- script que faz tudo funcionar (sempre no final) -->
<script src="kydra.js"></script>
</body>
</html>
