<?php
// ATIVAR TODOS OS ERROS
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

// INICIAR SESSÃO APENAS UMA VEZ
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Tentar carregar arquivos com tratamento de erro
try {
    if (!file_exists('conexao.php')) {
        throw new Exception("Arquivo conexao.php não encontrado");
    }
    require 'conexao.php';
} catch (Exception $e) {
    die("ERRO conexao.php: " . $e->getMessage());
}

try {
    if (!file_exists('sessao.php')) {
        throw new Exception("Arquivo sessao.php não encontrado");
    }
    require 'sessao.php';
} catch (Exception $e) {
    die("ERRO sessao.php: " . $e->getMessage());
}

// Verificar login
require_login();

// Determinar qual ID usar - baseado no que está na sessão
$user_id = $_SESSION['usuario_id'] ?? $_SESSION['user_id'] ?? null;

if (!$user_id) {
    die("ERRO: Nenhum ID de usuário encontrado na sessão. Faça login novamente.");
}

// Conectar ao banco e buscar usuário - USANDO usuario_id COMO REFERÊNCIA
try {
    // A tabela tem coluna 'usuario_id', não 'id'
    $stmt = $pdo->prepare("SELECT usuario_id, nome, avatar, banner, nivel_acesso FROM usuarios WHERE usuario_id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        // Tentar com 'user_id' se 'usuario_id' não funcionar
        $stmt = $pdo->prepare("SELECT usuario_id, nome, avatar, banner, nivel_acesso FROM usuarios WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
    }
    
    if (!$user) {
        die("ERRO: Usuário não encontrado no banco de dados com ID: " . htmlspecialchars($user_id));
    }
    
    // Verificar se o usuário é moderador (nivel_acesso >= 1)
    $is_moderador = ($user['nivel_acesso'] ?? 0) >= 1;
    $is_admin = ($user['nivel_acesso'] ?? 0) == 2;
    
} catch (PDOException $e) {
    die("ERRO no banco de dados: " . $e->getMessage());
}

// ===== BARRA DE PESQUISA FUNCIONAL =====
$busca = isset($_GET['busca']) ? trim($_GET['busca']) : '';

// Processar formulário se for POST
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    $titulo = trim($_POST['titulo'] ?? '');
    $conteudo = trim($_POST['conteudo'] ?? '');
    
    if (empty($titulo) || empty($conteudo)) {
        $erro = "Preencha todos os campos.";
    } else {
        try {
            // Processar imagens (até 3)
            $banner_paths = [];

            // Verificar se há arquivos enviados - corrigir a verificação
            if (isset($_FILES['imagem']) && is_array($_FILES['imagem']['name']) && !empty($_FILES['imagem']['name'][0])) {
                $file_count = count($_FILES['imagem']['name']);
                
                // Limitar a 3 imagens
                if ($file_count > 3) {
                    $erro = "Máximo de 3 imagens permitido!";
                } else {
                    // Processar cada imagem
                    
                    for ($i = 0; $i < $file_count; $i++) {
                        // Verificar se o arquivo foi enviado corretamente e não está vazio
                        if ($_FILES['imagem']['error'][$i] === UPLOAD_ERR_OK && 
                            !empty($_FILES['imagem']['name'][$i]) &&
                            $_FILES['imagem']['size'][$i] > 0) {
                            
                            // tipo descoberto pelo conteúdo do arquivo (extensao_imagem fica no sessao.php)
                            $tmp_name = $_FILES['imagem']['tmp_name'][$i];
                            $ext = extensao_imagem($tmp_name);

                            if ($ext) {
                                if ($_FILES['imagem']['size'][$i] <= 10 * 1024 * 1024) { // 10MB
                                    // antes o nome era o original do usuário (podia vir "x.php");
                                    // agora é tempo + número aleatório + a extensão real da imagem
                                    $nomeArquivo = time() . '_' . $i . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                                    $destino = 'uploads/' . $nomeArquivo;
                                    
                                    // Criar diretório se não existir
                                    if (!is_dir('uploads')) {
                                        mkdir('uploads', 0755, true);
                                    }
                                    
                                    if (move_uploaded_file($tmp_name, $destino)) {
                                        $banner_paths[] = $nomeArquivo;
                                    } else {
                                        $erro = "Erro ao fazer upload da imagem " . ($i + 1) . ".";
                                        break;
                                    }
                                } else {
                                    $erro = "Imagem " . ($i + 1) . " muito grande (máximo 10MB).";
                                    break;
                                }
                            } else {
                                $erro = "Tipo de arquivo não permitido para imagem " . ($i + 1) . ". Use JPEG, PNG, GIF ou WebP.";
                                break;
                            }
                        }
                    }
                }
            }
            
            if (!$erro) {
                $pdo->beginTransaction();
                
                // Inserir tópico - usando usuario_id como referência
                // Converter array de imagens para string separada por vírgula
                $imagens_string = !empty($banner_paths) ? implode(',', $banner_paths) : null;
                
                // Verificar se a tabela topicos tem coluna banner_path
                $sql_check = "SHOW COLUMNS FROM topicos LIKE 'banner_path'";
                $stmt_check = $pdo->query($sql_check);
                $has_banner_path = $stmt_check->fetch();
                
                if ($has_banner_path && $imagens_string) {
                    $stmt = $pdo->prepare("INSERT INTO topicos (usuario_id, titulo, conteudo, banner_path, criado_em) VALUES (?, ?, ?, ?, NOW())");
                    $stmt->execute([$user['usuario_id'], $titulo, $conteudo, $imagens_string]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO topicos (usuario_id, titulo, conteudo, criado_em) VALUES (?, ?, ?, NOW())");
                    $stmt->execute([$user['usuario_id'], $titulo, $conteudo]);
                }
                
                $topico_id = $pdo->lastInsertId();
                $pdo->commit();
                
                // Redirecionar
                header("Location: topico.php?id=$topico_id");
                exit;
            }
            
        } catch (Exception $e) {
            if (isset($pdo)) {
                $pdo->rollBack();
            }
            $erro = "Erro ao criar tópico: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Criar Tópico - Fórum</title>
<link rel="stylesheet" href="criartopico.css">
<link rel="stylesheet" href="EstiloMenu.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
<link rel="icon" type="icon" href="Simple_Typography_Minimalist_Art_Gallery_Brand_Logo.webp">
<style>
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
    
    /* Estilo para notificações */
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
</style>
<!-- layout novo (kydra.css). Fica por último porque, no CSS, a regra que vem depois ganha -->
<link rel="stylesheet" href="kydra.css" />
</head>
<body>

<nav class="menu">
  <ul class="lista-menu">
 <li><a href="#" style="color: #3498db; font-weight: bold;">
            <i class=""></i> KYDRA
    <li><a href="Menu.php">Página Inicial</a></li>
     <li><a href="Feedback.php">Feedback</a></li>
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
        <!-- antes aqui dizia "Sistema de notificações em desenvolvimento".
             Agora fica vazio e o kydra.js preenche com as notificações de verdade -->
      </div>
      <div class="notification-dropdown" id="notificationDropdown" style="display:none;"></div>
    </div>

    <!-- MENU DO USUÁRIO COM BADGE DE MODERADOR/ADMIN -->
    <div class="user-menu">
      <div class="user-icon" id="userIcon">
        <img src="<?php 
          if (!empty($user['avatar'])) {
              echo 'uploads/' . $user['avatar'] . '?t=' . time();
          } else {
              echo 'profil default instagram.png';
          }
        ?>" alt="Avatar">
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

<div class="container">
    <h2>Criar Novo Tópico</h2>
    
    <?php if (!empty($erro)): ?>
    <div style="color: #ff6b6b; background: rgba(255,107,107,0.1); padding: 10px; border-radius: 5px; margin-bottom: 15px; border: 1px solid #ff6b6b; text-align: center;">
        <i class="fa-solid fa-exclamation-circle"></i> <?php echo htmlspecialchars($erro); ?>
    </div>
    <?php endif; ?>
    
    <form class="form-topico" method="POST" enctype="multipart/form-data">
        <div class="form-group">
            <input type="text" id="titulo" name="titulo" placeholder="Título do tópico" maxlength="300" required 
                   value="<?php echo htmlspecialchars($_POST['titulo'] ?? ''); ?>">
            <div class="contador" id="contador-titulo">0/300</div>
        </div>
        
        <div class="form-group">
            <textarea id="conteudo" name="conteudo" rows="8" placeholder="Escreva sua mensagem..." maxlength="10000" required><?php echo htmlspecialchars($_POST['conteudo'] ?? ''); ?></textarea>
            <div class="contador" id="contador-conteudo">0/10000</div>
        </div>
        
        <div class="image-preview" id="image-preview"></div>
        
        <div class="form-actions">
            <button type="submit">Criar Tópico</button>
            <button type="button" class="btn-upload">Carregar imagens (máx. 3)</button>
            <input type="file" id="upload-imagem" name="imagem[]" accept="image/*" multiple style="display:none;">
        </div>
        
        <div style="font-size: 12px; color: #888; margin-top: 10px; text-align: center;">
            <i class="fa-solid fa-info-circle"></i> Máximo 3 imagens, até 10MB cada. Formatos: JPG, PNG, GIF, WebP.
        </div>
    </form>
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

// Contadores de caracteres
const tituloInput = document.getElementById('titulo');
const conteudoInput = document.getElementById('conteudo');
const contadorTitulo = document.getElementById('contador-titulo');
const contadorConteudo = document.getElementById('contador-conteudo');

function updateCounters() {
    contadorTitulo.textContent = tituloInput.value.length + '/300';
    contadorConteudo.textContent = conteudoInput.value.length + '/10000';
}

tituloInput.addEventListener('input', updateCounters);
conteudoInput.addEventListener('input', updateCounters);

// Inicializar contadores
updateCounters();

// Upload de imagens (até 3)
const uploadBtn = document.querySelector('.btn-upload');
const uploadInput = document.getElementById('upload-imagem');
const preview = document.getElementById('image-preview');

// Array para armazenar os arquivos selecionados
let selectedFiles = [];

uploadBtn.addEventListener('click', () => uploadInput.click());

uploadInput.addEventListener('change', function() {
    const newFiles = Array.from(this.files);
    
    // Limitar a 3 arquivos no total
    if (selectedFiles.length + newFiles.length > 3) {
        alert('Máximo de 3 imagens permitido!');
        this.value = '';
        return;
    }
    
    // Verificar tamanho de cada nova imagem
    const maxSize = 10 * 1024 * 1024; // 10MB por imagem
    for (let i = 0; i < newFiles.length; i++) {
        if (newFiles[i].size > maxSize) {
            alert(`Imagem "${newFiles[i].name}" excede 10MB!`);
            this.value = '';
            return;
        }
    }
    
    // Adicionar novos arquivos à lista
    selectedFiles = [...selectedFiles, ...newFiles];
    
    // Atualizar o input com todos os arquivos
    updateFileInput();
    
    // Mostrar preview
    updatePreview();
});

function updateFileInput() {
    // Criar um DataTransfer com todos os arquivos selecionados
    const dt = new DataTransfer();
    selectedFiles.forEach(file => {
        dt.items.add(file);
    });
    uploadInput.files = dt.files;
}

function updatePreview() {
    preview.innerHTML = '';
    
    // Mostrar preview de cada imagem
    selectedFiles.forEach((file, index) => {
        // Criar container para cada imagem
        const imgContainer = document.createElement('div');
        imgContainer.style.display = 'inline-block';
        imgContainer.style.margin = '10px';
        imgContainer.style.verticalAlign = 'top';
        imgContainer.style.position = 'relative';
        imgContainer.dataset.index = index;
        
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = document.createElement('img');
            img.src = e.target.result;
            img.alt = file.name;
            img.style.maxWidth = '200px';
            img.style.maxHeight = '200px';
            img.style.borderRadius = '5px';
            img.style.marginBottom = '5px';
            
            // Adicionar nome do arquivo
            const fileName = document.createElement('div');
            fileName.textContent = file.name.length > 20 ? file.name.substring(0, 17) + '...' : file.name;
            fileName.style.fontSize = '12px';
            fileName.style.color = '#666';
            fileName.style.textAlign = 'center';
            fileName.style.maxWidth = '200px';
            
            // Adicionar tamanho
            const fileSize = document.createElement('div');
            const sizeInMB = (file.size / (1024 * 1024)).toFixed(2);
            fileSize.textContent = `${sizeInMB} MB`;
            fileSize.style.fontSize = '11px';
            fileSize.style.color = '#999';
            fileSize.style.textAlign = 'center';
            
            // Botão para remover imagem específica
            const removeBtn = document.createElement('button');
            removeBtn.innerHTML = '<i class="fa-solid fa-times"></i>';
            removeBtn.title = 'Remover esta imagem';
            removeBtn.style.position = 'absolute';
            removeBtn.style.top = '0';
            removeBtn.style.right = '0';
            removeBtn.style.backgroundColor = '#e74c3c';
            removeBtn.style.color = 'white';
            removeBtn.style.border = 'none';
            removeBtn.style.borderRadius = '50%';
            removeBtn.style.width = '25px';
            removeBtn.style.height = '25px';
            removeBtn.style.cursor = 'pointer';
            removeBtn.style.fontSize = '12px';
            removeBtn.style.display = 'flex';
            removeBtn.style.alignItems = 'center';
            removeBtn.style.justifyContent = 'center';
            
            removeBtn.addEventListener('click', function() {
                // Remover esta imagem específica do array
                const indexToRemove = parseInt(imgContainer.dataset.index);
                selectedFiles = selectedFiles.filter((_, i) => i !== indexToRemove);
                
                // Atualizar o input e o preview
                updateFileInput();
                updatePreview();
            });
            
            imgContainer.appendChild(img);
            imgContainer.appendChild(fileName);
            imgContainer.appendChild(fileSize);
            imgContainer.appendChild(removeBtn);
            preview.appendChild(imgContainer);
        };
        
        reader.readAsDataURL(file);
    });
    
    // Adicionar botão para remover todas as imagens
    if (selectedFiles.length > 0) {
        const removeAllBtn = document.createElement('button');
        removeAllBtn.textContent = 'Remover todas as imagens';
        removeAllBtn.type = 'button';
        removeAllBtn.style.marginTop = '15px';
        removeAllBtn.style.padding = '8px 15px';
        removeAllBtn.style.backgroundColor = '#e74c3c';
        removeAllBtn.style.color = 'white';
        removeAllBtn.style.border = 'none';
        removeAllBtn.style.borderRadius = '4px';
        removeAllBtn.style.cursor = 'pointer';
        removeAllBtn.style.fontSize = '13px';
        removeAllBtn.style.display = 'block';
        removeAllBtn.style.marginLeft = 'auto';
        removeAllBtn.style.marginRight = 'auto';
        
        removeAllBtn.addEventListener('click', function() {
            selectedFiles = [];
            uploadInput.value = '';
            preview.innerHTML = '';
        });
        
        preview.appendChild(removeAllBtn);
        
        // Mostrar contador
        const counter = document.createElement('div');
        counter.textContent = `${selectedFiles.length}/3 imagens selecionadas`;
        counter.style.fontSize = '12px';
        counter.style.color = '#666';
        counter.style.textAlign = 'center';
        counter.style.marginTop = '10px';
        counter.style.marginBottom = '5px';
        preview.appendChild(counter);
    }
}

// =============================================
// DROPDOWNS DO MENU PRINCIPAL
// =============================================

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

// Prevenir envio do formulário se houver erro
document.querySelector('form').addEventListener('submit', function(e) {
    if (selectedFiles.length > 3) {
        e.preventDefault();
        alert('Máximo de 3 imagens permitido!');
        return false;
    }
    
    // Verificar tamanho de cada arquivo
    for (let file of selectedFiles) {
        if (file.size > 10 * 1024 * 1024) {
            e.preventDefault();
            alert(`A imagem "${file.name}" excede 10MB!`);
            return false;
        }
    }
    
    return true;
});
</script>

<!-- kydra.js: notificações, "há 5 min", atalhos etc. Tem que ser o ÚLTIMO script pra o sino novo substituir o antigo -->
<script src="kydra.js"></script>
</body>
</html>