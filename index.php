<?php
require 'conexao.php';
require 'sessao.php';

// trata login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = filter_var($_POST['email'], FILTER_VALIDATE_EMAIL);
    $senha = $_POST['senha'] ?? '';

    if (!$email || !$senha) {
        $error = "Preencha email e senha corretamente.";
    } else {
        // Adiciona verificação do campo inativo na consulta
        $stmt = $pdo->prepare("SELECT usuario_id, senha, nome, inativo FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Verifica se a conta está inativa
            if ($user['inativo'] == 1) {
                $error = "Esta conta foi desativada.";
            } 
            // Verifica se a senha está correta
            elseif (password_verify($senha, $user['senha'])) {
                
                session_regenerate_id(true);

                $_SESSION['usuario_id'] = $user['usuario_id'];
                $_SESSION['user_name'] = $user['nome'];

                header('Location: Menu.php');
                exit;

            } else {
                $error = "Email ou senha inválidos.";
            }
        } else {
            $error = "Email ou senha inválidos.";
        }
    }
}
?>
 
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tela de Login</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>

  <div style="display: flex; gap: 32px; flex-wrap: wrap; justify-content: center; align-items: flex-start;">
   
    <!-- Caixa do formulário de login -->
    <div class="caixalogin" id="loginBox">
      <h2>Login</h2>

      <!-- formulário de login corrigido -->
      <form method="POST" action="">
        <input type="email" name="email" placeholder="E-mail" required>
        <input type="password" name="senha" placeholder="Senha" required>
        <button type="submit">Entrar</button>
        <button type="button" id="showCadastro">Cadastro</button>
      </form>

      <?php
        if (!empty($error)) {
            echo "<p style='color:red; text-align:center; margin-top:8px;'>$error</p>";
        }
      ?>

      <a href="Menu.php" class="caixalogin-menu-btn">
      </a>
    </div>

    <!-- Caixa do formulário de cadastro -->
    <div class="caixalogin hidden" id="cadastroBox">
      <h2>Cadastro</h2>
      <form method="POST" action="registrar.php">
        <input type="email" name="email" placeholder="E-mail" required>
        <input type="text" name="nome" placeholder="Usuário" required>
        <input type="password" name="senha" placeholder="Senha" required>
        <input type="password" name="senha2" placeholder="Confirme a senha" required>
        <button type="submit">Cadastrar</button>
        <button type="button" id="voltarLogin">Voltar</button>
      </form>
    </div>
  </div>

  <!-- Script para alternar entre login e cadastro -->
  <script>
const showCadastroBtn = document.getElementById('showCadastro');
const cadastroBox = document.getElementById('cadastroBox');
const loginBox = document.getElementById('loginBox');
const voltarLoginBtn = document.getElementById('voltarLogin');

showCadastroBtn.addEventListener('click', function() {
  cadastroBox.classList.remove('hidden');
  loginBox.classList.add('hidden');
});

voltarLoginBtn.addEventListener('click', function() {
  cadastroBox.classList.add('hidden');
  loginBox.classList.remove('hidden');
});

// Script das curtidas
document.querySelectorAll('.like-icon').forEach(icon => {
  icon.addEventListener('click', function(e){
    e.stopPropagation();
    this.classList.toggle('liked');

    const countEl = this.nextElementSibling;
    let count = parseInt(countEl.textContent);
    count = this.classList.contains('liked') ? count + 1 : count - 1;
    countEl.textContent = count;
  });
});
</script>

</body>
</html>