<?php
// feedback.php - Página para enviar feedbacks
session_start();
require_once 'sessao.php'; // proteção CSRF (confere o token de segurança de todo POST)
require_once 'conexao.php';

// Verificar se usuário está logado
if (!isset($_SESSION['usuario_id'])) {
    $_SESSION['error'] = "Você precisa estar logado para enviar feedback!";
    header("Location: index.php"); // manda pro login. Antes mandava pra "login.php", que não existe (dava "Not Found"); o login é o index.php
    exit;
}

$usuario_id = $_SESSION['usuario_id'];

// Buscar dados do usuário
$stmt = $pdo->prepare("SELECT nome, email, avatar, nivel_acesso FROM usuarios WHERE usuario_id = ?");
$stmt->execute([$usuario_id]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    session_destroy();
    header("Location: index.php"); // manda pro login. Antes mandava pra "login.php", que não existe (dava "Not Found"); o login é o index.php
    exit;
}

$nome_usuario = $usuario['nome'];
$email_usuario = $usuario['email'];
$avatar_usuario = $usuario['avatar'] ?? 'profil default instagram.png';
$nivel_acesso = $usuario['nivel_acesso'];

// Processar envio do feedback
$mensagem = '';
$erro = '';
$sucesso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $feedback_texto = trim($_POST['feedback'] ?? '');
    
    if (empty($feedback_texto)) {
        $erro = "Por favor, escreva sua mensagem de feedback!";
    } elseif (strlen($feedback_texto) < 10) {
        $erro = "O feedback deve ter pelo menos 10 caracteres!";
    } elseif (strlen($feedback_texto) > 2000) {
        $erro = "O feedback não pode ultrapassar 2000 caracteres!";
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO feedbacks (usuario_id, mensagem, criado_em) VALUES (?, ?, NOW())");
            $stmt->execute([$usuario_id, $feedback_texto]);
            
            $sucesso = "✅ Feedback enviado com sucesso! Agradecemos sua contribuição.";
            $feedback_texto = ''; // Limpar o campo após envio
        } catch (Exception $e) {
            $erro = "Erro ao enviar feedback: " . $e->getMessage();
        }
    }
}

// Buscar feedbacks recentes do usuário (opcional, para mostrar histórico)
$feedbacks_recentes = [];
try {
    $stmt = $pdo->prepare("
        SELECT mensagem, criado_em, lido 
        FROM feedbacks 
        WHERE usuario_id = ? 
        ORDER BY criado_em DESC 
        LIMIT 5
    ");
    $stmt->execute([$usuario_id]);
    $feedbacks_recentes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Silenciar erro, não é crítico
}

// Buscar dados para o menu (avatar do usuário logado)
$stmt_menu = $pdo->prepare("SELECT nome, avatar FROM usuarios WHERE usuario_id = ?");
$stmt_menu->execute([$usuario_id]);
$usuario_menu = $stmt_menu->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enviar Feedback - Fórum</title>
    <link rel="stylesheet" href="EstiloMenu.css">
    <style>
        /* ESTILOS ESPECÍFICOS PARA FEEDBACK.PHP */
        .feedback-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
            padding-top: 80px; /* Espaço para o menu fixo */
        }

        .feedback-header {
            background: linear-gradient(90deg, #6dd5fa 0%, #3498db 100%);
            color: white;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .feedback-header h1 {
            margin: 0;
            font-size: 28px;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .feedback-content {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
        }

        @media (max-width: 768px) {
            .feedback-content {
                grid-template-columns: 1fr;
            }
        }

        .feedback-form-card {
            background: #232526;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .feedback-info-card {
            background: #232526;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #f1f1f1;
            font-weight: 600;
        }

        textarea {
            width: 100%;
            padding: 15px;
            background: #2c2c2c;
            border: 1px solid #444;
            border-radius: 8px;
            font-size: 14px;
            color: #f1f1f1;
            font-family: inherit;
            resize: vertical;
            min-height: 150px;
        }

        textarea:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 2px rgba(52, 152, 219, 0.2);
        }

        .char-counter {
            text-align: right;
            font-size: 12px;
            color: #aaa;
            margin-top: 5px;
        }

        .btn-submit {
            background: #3498db;
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 6px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-submit:hover {
            background: #2980b9;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(52, 152, 219, 0.3);
        }

        .alert {
            padding: 15px;
            border-radius: 6px;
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

        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .feedback-history {
            margin-top: 25px;
        }

        .feedback-history h3 {
            color: #f1f1f1;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #444;
        }

        .feedback-item {
            background: #2c2c2c;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 10px;
            border-left: 4px solid #3498db;
        }

        .feedback-item.lido {
            border-left-color: #27ae60;
            opacity: 0.8;
        }

        .feedback-meta {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: #aaa;
            margin-bottom: 8px;
        }

        .feedback-status {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: bold;
        }

        .status-lido {
            background: #27ae60;
            color: white;
        }

        .status-nao-lido {
            background: #3498db;
            color: white;
        }

        .feedback-message {
            color: #f1f1f1;
            font-size: 14px;
            line-height: 1.5;
            word-wrap: break-word;
        }

        .info-box {
            background: #2c2c2c;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #f39c12;
        }

        .info-box h4 {
            color: #f1f1f1;
            margin: 0 0 10px 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-box p {
            color: #aaa;
            font-size: 14px;
            margin: 0;
            line-height: 1.5;
        }

        .user-badge {
            display: inline-block;
            background: #3498db;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }

        /* Estilo para o contador de caracteres quando estiver perto do limite */
        .char-counter.warning {
            color: #f39c12;
        }

        .char-counter.danger {
            color: #e74c3c;
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
<!-- layout novo (kydra.css). Fica por último porque, no CSS, a regra que vem depois ganha -->
<link rel="stylesheet" href="kydra.css" />
</head>
<body>

<!-- MENU IDÊNTICO AO DA MODERAÇÃO -->
<nav class="menu">
    <ul class="lista-menu">
         <li><a href="#" style="color: #3498db; font-weight: bold;">
            <i class=""></i> KYDRA
        <li><a href="Menu.php">Início</a></li>
        <?php if ($nivel_acesso >= 1): ?>
            <li><a href="moderacao.php">Moderação</a></li>
        <?php endif; ?>
        </a></li>
    </ul>

    <div class="busca-menu">
        <form method="GET" action="Menu.php" style="display: flex; align-items: center;">
            <input type="text" name="busca" placeholder="Buscar tópicos...">
            <button type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
        </form>
    </div>

    <div class="nav-direita">
        <a href="criartopico.php" class="btn-topico">+ Criar Tópico</a>

        <!-- MENU DO USUÁRIO -->
        <div class="user-menu">
            <div class="user-icon" id="userIcon">
                <img src="<?php echo !empty($usuario_menu['avatar']) ? 'uploads/' . htmlspecialchars($usuario_menu['avatar']) : 'profil default instagram.png'; ?>" alt="Avatar">
            </div>
            <ul class="dropdown" id="userDropdown" style="display:none;">
                <li><a href="perfil.php">Perfil</a></li>
                <?php if ($nivel_acesso >= 1): ?>
                    <li><a href="moderacao.php"><i class="fa-solid fa-shield-halved" style="margin-right: 8px; color: #ff6b6b;"></i>Moderação</a></li>
                <?php endif; ?>
                <li><a href="logout.php">Sair</a></li>
            </ul>
        </div>
    </div>
</nav>

<!-- puxa o menu lateral (computador) e a barra de baixo (celular) do arquivo navegacao.php -->
<?php include 'navegacao.php'; ?>

<!-- CONTEÚDO PRINCIPAL -->
<main class="feedback-container">
    
    <!-- Cabeçalho -->
    <div class="feedback-header">
        <h1>
            <i class="fa-solid fa-comment-dots"></i>
            Enviar Feedback
            <span class="user-badge">
                <?= htmlspecialchars($nome_usuario) ?>
            </span>
        </h1>
        <p>Compartilhe suas ideias, sugestões ou reporte problemas para melhorarmos o fórum</p>
    </div>

    <!-- Mensagens de alerta -->
    <?php if ($sucesso): ?>
        <div class="alert alert-success">
            <i class="fa-solid fa-check-circle"></i> <?= htmlspecialchars($sucesso) ?>
        </div>
    <?php endif; ?>
    
    <?php if ($erro): ?>
        <div class="alert alert-error">
            <i class="fa-solid fa-exclamation-circle"></i> <?= htmlspecialchars($erro) ?>
        </div>
    <?php endif; ?>

    <div class="feedback-content">
        <!-- Formulário de Feedback -->
        <div class="feedback-form-card">
            <h2 style="color: #f1f1f1; margin-bottom: 20px;">
                <i class="fa-solid fa-pen-to-square"></i> Escreva seu feedback
            </h2>
            
            <form method="POST" action="" id="feedbackForm">
                <div class="form-group">
                    <label for="feedback">
                        <i class="fa-solid fa-message"></i> Sua mensagem:
                    </label>
                    <textarea 
                        id="feedback" 
                        name="feedback" 
                        placeholder="Descreva detalhadamente sua sugestão, crítica ou problema encontrado. Seja claro e objetivo para que possamos entender e melhorar."
                        maxlength="2000"
                        oninput="updateCharCounter(this)"
                    ><?= isset($feedback_texto) ? htmlspecialchars($feedback_texto) : '' ?></textarea>
                    <div class="char-counter" id="charCounter">
                        <span id="charCount">0</span>/2000 caracteres
                    </div>
                </div>
                
                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-paper-plane"></i> Enviar Feedback
                </button>
            </form>

            <!-- Histórico de Feedbacks (se houver) -->
            <?php if (!empty($feedbacks_recentes)): ?>
                <div class="feedback-history">
                    <h3>
                        <i class="fa-solid fa-clock-rotate-left"></i> 
                        Seus feedbacks recentes
                    </h3>
                    
                    <?php foreach($feedbacks_recentes as $feedback): ?>
                        <div class="feedback-item <?= $feedback['lido'] ? 'lido' : '' ?>">
                            <div class="feedback-meta">
                                <span>
                                    <i class="fa-solid fa-calendar"></i>
                                    <?= date('d/m/Y H:i', strtotime($feedback['criado_em'])) ?>
                               
                            </div>
                            <div class="feedback-message">
                                <?= nl2br(htmlspecialchars($feedback['mensagem'])) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Informações e Dicas -->
        <div class="feedback-info-card">
            <h2 style="color: #f1f1f1; margin-bottom: 20px;">
                <i class="fa-solid fa-circle-info"></i> Informações
            </h2>
            
            <div class="info-box">
                <h4><i class="fa-solid fa-user-tie"></i> Quem recebe?</h4>
                <p>Seu feedback será enviado para a equipe de moderação e administração do fórum.</p>
            </div>
            
            
            <div class="info-box">
                <h4><i class="fa-solid fa-lightbulb"></i> Dicas para um bom feedback</h4>
                <p>
                    1. Seja específico e claro<br>
                    2. Inclua exemplos quando possível<br>
                    3. Sugira soluções se tiver ideias<br>
                    4. Mantenha um tom respeitoso
                </p>
            </div>
            
            <div class="info-box">
                <h4><i class="fa-solid fa-shield-halved"></i> Privacidade</h4>
                <p>Seu nome e email serão visíveis apenas para moderadores e administradores. Sua mensagem é confidencial.</p>
            </div>
            
            <?php if ($nivel_acesso >= 1): ?>
                <div class="info-box" style="border-left-color: #27ae60;">
                    <h4><i class="fa-solid fa-star"></i> Acesso à Moderação</h4>
                    <p>
                        Como você tem nível de acesso <?= $nivel_acesso == 1 ? 'Moderador' : 'Administrador' ?>, 
                        você também pode visualizar outros feedbacks na 
                        <a href="moderacao.php?secao=feedbacks" style="color: #3498db; text-decoration: none;">
                            <i class="fa-solid fa-table-list"></i> página de moderação
                        </a>.
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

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
    
    // Inicializar contador de caracteres
    const textarea = document.getElementById('feedback');
    if (textarea) {
        updateCharCounter(textarea);
    }
});

// Função para atualizar contador de caracteres
function updateCharCounter(textarea) {
    const charCount = textarea.value.length;
    const maxLength = 2000;
    const counter = document.getElementById('charCounter');
    const countSpan = document.getElementById('charCount');
    
    if (countSpan) {
        countSpan.textContent = charCount;
    }
    
    if (counter) {
        counter.className = 'char-counter';
        
        if (charCount > maxLength * 0.9) {
            counter.classList.add('warning');
        }
        
        if (charCount > maxLength * 0.95) {
            counter.classList.add('danger');
        }
    }
}

// Validação do formulário
document.getElementById('feedbackForm').addEventListener('submit', function(e) {
    const textarea = document.getElementById('feedback');
    const message = textarea.value.trim();
    
    if (message.length < 10) {
        e.preventDefault();
        alert('Por favor, escreva um feedback com pelo menos 10 caracteres.');
        textarea.focus();
        return false;
    }
    
    if (message.length > 2000) {
        e.preventDefault();
        alert('O feedback não pode ultrapassar 2000 caracteres.');
        textarea.focus();
        return false;
    }
    
    return true;
});

// Auto-remover mensagens de alerta após 5 segundos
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