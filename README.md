# KYDRA — Fórum Online

Fórum web completo feito em **PHP + MySQL**, com cadastro e login, tópicos com imagens, comentários com respostas, perfis, notificações em tempo real e painel de moderação. O layout segue o estilo das redes sociais (timeline) e é **responsivo**: funciona no computador, no tablet e no celular.

> Projeto desenvolvido por **Alandre Nascimento** para praticar desenvolvimento web full stack.

<!-- Coloque aqui os prints do fórum (crie a pasta docs/ e salve as imagens nela):
![Feed no computador](docs/feed.png)
![Versão celular](docs/celular.png)
-->

---

## Funcionalidades

**Usuários**
- Cadastro e login com senha criptografada (`password_hash` / `password_verify`)
- Perfil com foto, banner e bio, aba de posts e aba de comentários
- Perfil público dos outros usuários

**Fórum**
- Criar e editar tópicos com até 3 imagens
- Comentar com imagem e responder comentários (respostas encadeadas)
- Busca por título, conteúdo ou autor
- Lateral com tópicos recentes, estatísticas do fórum (incluindo usuários online agora) e ranking dos mais ativos
- Envio de feedback para a moderação

**Notificações**
- Aviso quando alguém comenta no seu tópico ou responde seu comentário
- Contador no sino, no menu e no título da aba, atualizado a cada 30 segundos (AJAX)
- Clicar na notificação abre o tópico já rolando até o comentário
- Página com abas "Todas" e "Não lidas" e opção de marcar todas como lidas

**Moderação** (níveis de acesso: 0 usuário · 1 moderador · 2 administrador)
- Painel com estatísticas, gerenciamento de usuários e leitura de feedbacks
- Editar, desativar e excluir contas
- Hierarquia de permissões: moderador não apaga conteúdo de administrador

**Interface**
- Layout estilo timeline com menu lateral (computador) e barra inferior (celular)
- Datas relativas ("há 5 min"), post inteiro clicável, atalho `/` para buscar e botão de voltar ao topo

---

## Segurança

- **Senhas** guardadas com hash (`password_hash`), nunca em texto puro
- **SQL Injection:** todas as consultas usam *prepared statements* (PDO)
- **XSS:** conteúdo dos usuários exibido com `htmlspecialchars`
- **CSRF:** todo envio de formulário de usuário logado exige um token de sessão; exclusões só por POST
- **Upload de imagens:** o tipo é verificado pelo conteúdo do arquivo (`getimagesize`), o arquivo é salvo com nome gerado e extensão real, e a pasta `uploads/` não executa scripts (`.htaccess`)
- **Permissões** conferidas no servidor em toda ação de exclusão e moderação

---

## Tecnologias

| Camada | Tecnologia |
|---|---|
| Back-end | PHP 8 (PDO) |
| Banco de dados | MySQL / MariaDB |
| Front-end | HTML5, CSS3, JavaScript (sem frameworks) |
| Ícones | Font Awesome 6 |
| Ambiente | XAMPP (Apache + MySQL) |

---

## Como rodar

1. Instale o [XAMPP](https://www.apachefriends.org/) e inicie **Apache** e **MySQL**.
2. Copie a pasta do projeto para `C:\xampp\htdocs\projeto`.
3. Abra o **phpMyAdmin** (`http://localhost/phpmyadmin`), vá em **Importar** e envie o arquivo `forum.sql`. Ele cria o banco `forum` com todas as tabelas.
4. Acesse **http://localhost/projeto/** e crie uma conta.
5. (Opcional) Para virar administrador, no phpMyAdmin altere o campo `nivel_acesso` da sua conta para `2` (ou `1` para moderador).

> Os dados de conexão ficam em `conexao.php` (padrão do XAMPP: usuário `root`, sem senha).

---

## Estrutura

```
projeto/
├── index.php              # login e cadastro
├── Menu.php               # feed principal
├── topico.php             # tópico aberto + comentários
├── criartopico.php        # criar tópico com imagens
├── editartopico.php       # editar tópico (só o dono)
├── perfil.php             # meu perfil
├── perfilpublico.php      # perfil de outro usuário
├── notificacoes.php       # página de notificações
├── feedback.php           # enviar feedback
├── moderacao.php          # painel de moderação
├── navegacao.php          # menu lateral e barra do celular (incluído nas páginas)
├── ajax_notificacoes.php  # API JSON das notificações
├── deltopico.php / delcomentario.php / uploadperfil.php
├── sessao.php             # sessão, token CSRF e checagem de imagem
├── conexao.php            # conexão com o banco
├── kydra.css / kydra.js   # layout responsivo e scripts gerais
├── *.css                  # estilos de cada página
├── uploads/               # imagens enviadas (.htaccess bloqueia scripts)
└── forum.sql              # estrutura do banco de dados
```

### Banco de dados

| Tabela | Guarda |
|---|---|
| `usuarios` | contas, foto, banner, nível de acesso |
| `topicos` | tópicos e caminhos das imagens |
| `comentarios` | comentários e respostas (`responde_a`) |
| `notificacoes` | avisos de comentário/resposta, lida ou não |
| `feedbacks` | mensagens enviadas para a moderação |

---

## Próximos passos

- Curtidas em tópicos e comentários
- Editar comentários
- Menções com `@usuario`
- Carregar mais tópicos ao rolar (rolagem infinita)
- Publicar online
