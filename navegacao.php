<?php
// =====================================================================
// navegacao.php - menu lateral (computador) + barra de baixo (celular)
//
// Não é uma página sozinha: cada página puxa ele com  include 'navegacao.php';
// logo depois da barra do topo. Assim o menu fica escrito num lugar só
// (mudando um item aqui, muda no site todo).
// =====================================================================

// a página normalmente já conectou no banco ($pdo). se não, conecto aqui
if (!isset($pdo)) require 'conexao.php';

// marco a hora da última página aberta. o Menu.php conta como "online"
// quem abriu alguma página nos últimos 5 minutos (antes o número era sorteado)
$pdo->prepare("UPDATE usuarios SET ultimo_acesso = NOW() WHERE usuario_id = ?")->execute([$_SESSION['usuario_id'] ?? 0]);

// dados do usuário logado: nome, foto, nível e quantas notificações sem ler.
// o (SELECT COUNT(*) ...) é uma consulta dentro da outra, pra fazer tudo numa ida só ao banco.
// o "?" é trocado com segurança pelo id no execute (evita SQL injection)
$kd = $pdo->prepare("SELECT nome, avatar, nivel_acesso,
    (SELECT COUNT(*) FROM notificacoes WHERE usuario_id = u.usuario_id AND lida = 0) AS nao_lidas
    FROM usuarios u WHERE usuario_id = ?");
$kd->execute([$_SESSION['usuario_id'] ?? 0]);
$kd = $kd->fetch(PDO::FETCH_ASSOC) ?: [];   // se não achar ninguém vira array vazio (não dá erro)

// foto: se tem, pega da pasta uploads; se não, a imagem padrão.
// htmlspecialchars impede que um nome de arquivo com HTML quebre a página
$kd_avatar = !empty($kd['avatar']) ? 'uploads/' . htmlspecialchars($kd['avatar']) : 'profil default instagram.png';

$kd_nivel  = (int) ($kd['nivel_acesso'] ?? 0);   // 0 normal, 1 moderador, 2 admin
$kd_badge  = (int) ($kd['nao_lidas'] ?? 0);      // nº de notificações não lidas

// nome do arquivo da página atual (ex: "perfil.php") em minúsculo,
// pra pintar de azul o item do menu da página em que estou
$kd_pagina = strtolower(basename($_SERVER['PHP_SELF']));

// itens do menu:  'arquivo.php' => ['ícone', 'texto']
// ícones do Font Awesome (fa-house = casinha, fa-bell = sino...)
// pra adicionar item novo é só colocar mais uma linha aqui
$kd_links = [
    'Menu.php'          => ['fa-house', 'Início'],
    'notificacoes.php'  => ['fa-bell', 'Notificações'],
    'perfil.php'        => ['fa-user', 'Perfil'],
    'feedback.php'      => ['fa-comment-dots', 'Feedback'],
];

// "Moderação" só entra se for moderador (1) ou admin (2)
if ($kd_nivel >= 1) $kd_links['moderacao.php'] = ['fa-shield-halved', 'Moderação'];

// HTML da bolinha do nº de notificações (uso no menu lateral e na barra de baixo).
// com 0 já vem "hidden"; acima de 9 mostra "9+". depois o kydra.js atualiza sozinho a cada 30s
$kd_bolinha = '<b class="kd-badge"' . ($kd_badge ? '' : ' hidden') . '>' . ($kd_badge > 9 ? '9+' : $kd_badge) . '</b>';
?>

<!-- ===================== MENU LATERAL ===================== -->
<!-- data-csrf = token de segurança da sessão (criado no sessao.php).
     o kydra.js pega daqui e coloca em todo formulário/fetch que a página enviar -->
<aside class="kd-sidebar" data-csrf="<?= $_SESSION['csrf'] ?? '' ?>">

  <!-- percorro $kd_links e crio um link pra cada item.
       se for a página atual ganha a classe "ativo" (fica azul).
       no item do sino coloco a bolinha dentro do ícone -->
  <?php foreach ($kd_links as $arquivo => [$icone, $texto]): ?>
    <a href="<?= $arquivo ?>" class="kd-link<?= strtolower($arquivo) == $kd_pagina ? ' ativo' : '' ?>">
      <i class="fa-solid <?= $icone ?>"><?= $icone == 'fa-bell' ? $kd_bolinha : '' ?></i><span><?= $texto ?></span>
    </a>
  <?php endforeach; ?>

  <!-- botão grande de criar tópico (tipo o "Postar" do Twitter) -->
  <a href="criartopico.php" class="kd-criar"><i class="fa-solid fa-feather-pointed"></i><span>Criar Tópico</span></a>

  <!-- foto e nome no rodapé do menu (o CSS empurra pra baixo) -->
  <a href="perfil.php" class="kd-link kd-usuario">
    <img src="<?= $kd_avatar ?>" alt=""><span><?= htmlspecialchars($kd['nome'] ?? '') ?></span>
  </a>
</aside>

<!-- ===================== BARRA DE BAIXO (só aparece no celular, quem controla é o CSS) ===================== -->
<nav class="kd-bottombar">
  <a href="Menu.php"><i class="fa-solid fa-house"></i></a>                                     <!-- início -->
  <a href="#" data-kd="buscar"><i class="fa-solid fa-magnifying-glass"></i></a>                <!-- lupa: o kydra.js põe o cursor na busca -->
  <a href="criartopico.php" class="kd-criar"><i class="fa-solid fa-plus"></i></a>              <!-- "+" redondo do meio -->
  <a href="notificacoes.php"><i class="fa-solid fa-bell"><?= $kd_bolinha ?></i></a>            <!-- sino com a bolinha -->
  <a href="perfil.php"><img src="<?= $kd_avatar ?>" alt=""></a>                                 <!-- foto = perfil -->
</nav>
