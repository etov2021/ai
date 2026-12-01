-- Ai library, етап 22: откъде е импортирано умението (адрес в GitHub). Изпълнява се еднократно след 020 (ALTER TABLE).
-- Празно = създадено ръчно. По него импортът знае кои умения може да обнови, без да пипа ръчно писани.

ALTER TABLE `AiSkills` ADD COLUMN `source` VARCHAR(500) NULL AFTER `instructions`;
