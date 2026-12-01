-- Ai library, етап 20: умения (skills) за агентите. Изпълнява се след 002.
-- Умението е кратко описание (вижда се във всяка заявка) и подробни инструкции (зареждат се само когато агентът ги поиска).

CREATE TABLE IF NOT EXISTS `AiSkills` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(300) NOT NULL,
  `instructions` MEDIUMTEXT NOT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created` DATETIME NOT NULL,
  `updated` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_AiSkills_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `AiAgentSkills` (
  `agentId` INT UNSIGNED NOT NULL,
  `skillId` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`agentId`, `skillId`),
  CONSTRAINT `fk_AiAgentSkills_agent` FOREIGN KEY (`agentId`) REFERENCES `AiAgents` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_AiAgentSkills_skill` FOREIGN KEY (`skillId`) REFERENCES `AiSkills` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
