<?php
// =====================================================================
// editartopico.php - editar título e texto de um tópico
//
// o botão "Editar" do perfil já levava pra cá, mas o arquivo não existia (dava "Not Found").
// só o DONO do tópico pode editar. as imagens ficam como estão.
// =====================================================================

require_once 'sessao.php';   // sessão + token CSRF no POST
require_login();
require 'conexao.php';

$usuario_id = (int) $_SESSION['usuario_id'];
$topico_id = (int) ($_GET['id'] ?? 0);

// busco o tópico SÓ se for do usuário logado (o "AND usuario_id = ?" já garante isso)
$st = $pdo->prepare("SELECT titulo, conteudo FROM topicos WHERE topico_id = ? AND usuario_id = ?");
$st->execute([$topico_id, $usuario_id]);
$topico = $st->fetch(PDO::FETCH_ASSOC);

// não achou = não existe ou não é dono -> volto pro perfil
if (!$topico) {
    header('Location: perfil.php');
    exit;
}

$erro = '';

// salvar
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo = trim($_POST['titulo'] ?? '');
    $conteudo = trim($_POST['conteudo'] ?? '');

    // mesmas regras do criar tópico: os dois obrigatórios, título até 300 e texto até 10000
    if ($titulo === '' || $conteudo === '') {
        $erro = 'Preencha o título e o texto.';
    } else {
        $pdo->prepare("UPDATE topicos SET titulo = ?, conteudo = ? WHERE topico_id = ? AND usuario_id = ?")
            ->execute([mb_substr($titulo, 0, 300), mb_substr($conteudo, 0, 10000), $topico_id, $usuario_id]);
        header("Location: topico.php?id=$topico_id");   // salvou -> abro o tópico
        exit;
    }
    // deu erro: mantenho o que a pessoa digitou no formulário
    $topico = ['titulo' => $titulo, 'conteudo' => $conteudo];
}

// foto pro canto do topo
$st = $pdo->prepare("SELECT avatar FROM usuarios WHERE usuario_id = ?");
$st->execute([$usuario_id]);
$avatar = $st->fetchColumn();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editar Tópico • KYDRA</title>
<link rel="stylesheet" href="criartopico.css">   <!-- reaproveito o visual do "criar tópico" -->
<link rel="stylesheet" href="EstiloMenu.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
<link rel="stylesheet" href="kydra.css">        <!-- layout novo por último -->
</head>
<body>

<!-- topo (igual às outras páginas) -->
<nav class="menu">
  <ul class="lista-menu"><li><a href="Menu.php" style="color:#3498db;font-weight:bold;">KYDRA</a></li></ul>
  <div class="busca-menu">
    <form method="GET" action="Menu.php" style="display:flex;align-items:center;">
      <input type="text" name="busca" placeholder="Buscar...">
      <button type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
  </div>
  <div class="nav-direita">
    <div class="notification-wrapper">
      <div class="notification-icon" id="notificationIcon"><i class="fa-solid fa-bell"></i></div>
      <div class="notification-dropdown" id="notificationDropdown"></div>   <!-- kydra.js monta -->
    </div>
    <!-- menu da foto com <details> (abre/fecha sem JS) -->
    <details class="user-menu">
      <summary class="user-icon"><img src="<?= $avatar ? 'uploads/' . htmlspecialchars($avatar) : 'profil default instagram.png' ?>" alt="Avatar"></summary>
      <ul class="dropdown">
        <li><a href="perfil.php">Perfil</a></li>
        <li><a href="logout.php">Sair</a></li>
      </ul>
    </details>
  </div>
</nav>

<?php include 'navegacao.php'; ?>   <!-- menu lateral + barra do celular -->

<div class="container" style="margin-top: 80px;">
    <h2>Editar Tópico</h2>

    <?php if ($erro): ?>
      <div style="color:#ff6b6b; background:rgba(255,107,107,.1); padding:10px; border-radius:5px; margin-bottom:15px; border:1px solid #ff6b6b; text-align:center;">
        <?= htmlspecialchars($erro) ?>
      </div>
    <?php endif; ?>

    <!-- mesmo formulário do criar tópico, já preenchido -->
    <form class="form-topico" method="POST">
        <div class="form-group">
            <input type="text" name="titulo" maxlength="300" required value="<?= htmlspecialchars($topico['titulo']) ?>">
        </div>
        <div class="form-group">
            <textarea name="conteudo" rows="8" maxlength="10000" required><?= htmlspecialchars($topico['conteudo']) ?></textarea>
        </div>
        <div class="form-actions">
            <button type="submit">Salvar alterações</button>
            <a href="topico.php?id=<?= $topico_id ?>" style="color:#aaa; align-self:center;">Cancelar</a>
        </div>
    </form>
</div>

<script src="kydra.js"></script>   <!-- sino, token de segurança etc. (último script) -->
</body>
</html>
