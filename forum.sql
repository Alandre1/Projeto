-- Banco de dados do fórum (reconstruído a partir do código PHP)
-- Importar no phpMyAdmin do XAMPP: aba "Importar" > escolher este arquivo > Executar.

CREATE DATABASE IF NOT EXISTS `forum` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `forum`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `notificacoes`, `feedbacks`, `comentarios`, `topicos`, `usuarios`;
SET FOREIGN_KEY_CHECKS = 1;

-- Usuários (nivel_acesso: 0 = usuário, 1 = moderador, 2 = admin)
CREATE TABLE `usuarios` (
  `usuario_id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome`         VARCHAR(100) NOT NULL,
  `email`        VARCHAR(150) NOT NULL,
  `senha`        VARCHAR(255) NOT NULL,
  `avatar`       VARCHAR(255) NULL DEFAULT NULL,
  `banner`       VARCHAR(255) NULL DEFAULT NULL,
  `bio`          TEXT NULL,
  `nivel_acesso` TINYINT NOT NULL DEFAULT 0,
  `inativo`      TINYINT(1) NOT NULL DEFAULT 0,
  `ultimo_acesso` DATETIME NULL DEFAULT NULL,     -- última página aberta (pra contar quem está online)
  `criado_em`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- apelidos usados como "plano B" em uploadperfil.php e criartopico.php
  `id`           INT UNSIGNED AS (`usuario_id`) VIRTUAL,
  `user_id`      INT UNSIGNED AS (`usuario_id`) VIRTUAL,
  PRIMARY KEY (`usuario_id`),
  UNIQUE KEY `uk_usuarios_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tópicos
CREATE TABLE `topicos` (
  `topico_id`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`  INT UNSIGNED NOT NULL,
  `titulo`      VARCHAR(255) NOT NULL,
  `conteudo`    TEXT NOT NULL,
  `banner_path` VARCHAR(255) NULL DEFAULT NULL,
  `criado_em`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`topico_id`),
  KEY `idx_topicos_usuario` (`usuario_id`),
  CONSTRAINT `fk_topicos_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`usuario_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comentários e respostas (responde_a = comentário pai)
CREATE TABLE `comentarios` (
  `comentarios_id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `topico_id`         INT UNSIGNED NOT NULL,
  `usuario_id`        INT UNSIGNED NOT NULL,
  `comentario`        TEXT NOT NULL,
  `Imagens`           VARCHAR(255) NULL DEFAULT NULL,
  `responde_a`        INT UNSIGNED NULL DEFAULT NULL,
  `comentario_pai_id` INT UNSIGNED NULL DEFAULT NULL, -- usado por responder.php
  `criado_em`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`comentarios_id`),
  KEY `idx_comentarios_topico` (`topico_id`),
  KEY `idx_comentarios_usuario` (`usuario_id`),
  KEY `idx_comentarios_responde` (`responde_a`),
  CONSTRAINT `fk_comentarios_topico`  FOREIGN KEY (`topico_id`)  REFERENCES `topicos` (`topico_id`)   ON DELETE CASCADE,
  CONSTRAINT `fk_comentarios_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`usuario_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Feedbacks enviados pelos usuários
CREATE TABLE `feedbacks` (
  `feedback_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`  INT UNSIGNED NULL DEFAULT NULL,
  `mensagem`    TEXT NOT NULL,
  `lido`        TINYINT(1) NOT NULL DEFAULT 0,
  `lido_por`    INT UNSIGNED NULL DEFAULT NULL,
  `lido_em`     DATETIME NULL DEFAULT NULL,
  `criado_em`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`feedback_id`),
  KEY `idx_feedbacks_usuario` (`usuario_id`),
  CONSTRAINT `fk_feedbacks_usuario`  FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`usuario_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_feedbacks_lido_por` FOREIGN KEY (`lido_por`)   REFERENCES `usuarios` (`usuario_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notificações
CREATE TABLE `notificacoes` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`  INT UNSIGNED NOT NULL,
  `tipo`        VARCHAR(50) NOT NULL,
  `origem_id`   INT UNSIGNED NULL DEFAULT NULL,
  `origem_tipo` VARCHAR(50) NULL DEFAULT NULL,
  `mensagem`    VARCHAR(500) NOT NULL,
  `link`        VARCHAR(255) NULL DEFAULT NULL,
  `lida`        TINYINT(1) NOT NULL DEFAULT 0,
  `criado_em`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notificacoes_usuario` (`usuario_id`, `lida`),
  CONSTRAINT `fk_notificacoes_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`usuario_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- responder.php grava o pai em comentario_pai_id; o resto do site lê responde_a.
-- Este gatilho copia um para o outro, para as respostas aparecerem.
DELIMITER $$
CREATE TRIGGER `trg_comentarios_pai` BEFORE INSERT ON `comentarios`
FOR EACH ROW
BEGIN
  IF NEW.responde_a IS NULL AND NEW.comentario_pai_id IS NOT NULL THEN
    SET NEW.responde_a = NEW.comentario_pai_id;
  END IF;
END$$
DELIMITER ;
