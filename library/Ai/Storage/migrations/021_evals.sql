-- Ai library, етап 21: оценка на агентите (evals). Изпълнява се след 002.
-- Набор = тестови случаи за един агент. Пускане = всички случаи върху текущия или подменен модел/инструкции; резултатите се пазят за сравнение.

CREATE TABLE IF NOT EXISTS `AiEvalSets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(40) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `agentCode` VARCHAR(40) NOT NULL,
  `judgeAgent` VARCHAR(40) NULL,
  `created` DATETIME NOT NULL,
  `updated` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_AiEvalSets_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `AiEvalCases` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setId` INT UNSIGNED NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `input` TEXT NOT NULL,
  `checks` TEXT NOT NULL,
  `created` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_AiEvalCases_set` (`setId`),
  CONSTRAINT `fk_AiEvalCases_set` FOREIGN KEY (`setId`) REFERENCES `AiEvalSets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `AiEvalRuns` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setId` INT UNSIGNED NOT NULL,
  `agentCode` VARCHAR(40) NOT NULL,
  `label` VARCHAR(150) NOT NULL,
  `modelId` INT UNSIGNED NULL,
  `systemPrompt` MEDIUMTEXT NULL,
  `caseCount` INT UNSIGNED NOT NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'running',
  `passed` INT UNSIGNED NOT NULL DEFAULT 0,
  `errors` INT UNSIGNED NOT NULL DEFAULT 0,
  `inputTokens` INT UNSIGNED NOT NULL DEFAULT 0,
  `outputTokens` INT UNSIGNED NOT NULL DEFAULT 0,
  `cost` DECIMAL(12,6) NOT NULL DEFAULT 0,
  `durationMs` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `userId` INT UNSIGNED NULL,
  `created` DATETIME NOT NULL,
  `finished` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_AiEvalRuns_set` (`setId`, `id`),
  CONSTRAINT `fk_AiEvalRuns_set` FOREIGN KEY (`setId`) REFERENCES `AiEvalSets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `AiEvalResults` (
  `runId` INT UNSIGNED NOT NULL,
  `caseId` INT UNSIGNED NOT NULL,
  `caseName` VARCHAR(100) NOT NULL,
  `passed` TINYINT(1) NOT NULL DEFAULT 0,
  `error` VARCHAR(500) NULL,
  `failures` TEXT NULL,
  `answer` TEXT NULL,
  `inputTokens` INT UNSIGNED NOT NULL DEFAULT 0,
  `outputTokens` INT UNSIGNED NOT NULL DEFAULT 0,
  `cost` DECIMAL(12,6) NOT NULL DEFAULT 0,
  `durationMs` INT UNSIGNED NOT NULL DEFAULT 0,
  `created` DATETIME NOT NULL,
  PRIMARY KEY (`runId`, `caseId`),
  CONSTRAINT `fk_AiEvalResults_run` FOREIGN KEY (`runId`) REFERENCES `AiEvalRuns` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
