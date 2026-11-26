<?php
require 'conexao.php'; // Conecta ao banco

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Filtra e valida os campos
    $email = filter_var($_POST['email'], FILTER_VALIDATE_EMAIL);
    $nome = trim($_POST['nome']);
    $senha = $_POST['senha'] ?? '';
    $senha2 = $_POST['senha2'] ?? '';

    // Verifica campos obrigatórios
    if (!$email || !$nome || !$senha || !$senha2) {
        die('Preencha todos os campos corretamente.');
    }

    // Confere se as senhas coincidem
    if ($senha !== $senha2) {
        die('As senhas não coincidem.');
    }

    // Verifica se o e-mail já está cadastrado
    $check = $pdo->prepare("SELECT usuario_id FROM usuarios WHERE email = ?");
    $check->execute([$email]);
    if ($check->fetch()) {
        die('E-mail já cadastrado.');
    }

    // 🔒 Cria o hash da senha
    $senha_hash = password_hash($senha, PASSWORD_DEFAULT);

    // Insere o novo usuário no banco
    $stmt = $pdo->prepare("INSERT INTO usuarios (email, nome, senha) VALUES (?, ?, ?)");
    $stmt->execute([$email, $nome, $senha_hash]);

    // Redireciona automaticamente para o login com mensagem de sucesso
    header('Location: index.php?msg=cadastrado');
    exit;
}
?>
