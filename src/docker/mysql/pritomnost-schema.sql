-- Local stand-in for the external Pritomnost ("dochadzka") database.
-- The two tables this app reads and writes (PritomnostUser, PritomnostAbsence), exactly as production
-- has them (structure dumped 14. 11. 2026, task 0.4): utf8mb3_slovak_ci, one absence per user and day,
-- unique personal number, e-mail and username. The other tables of Pritomnost (holidays, deadlines,
-- holidays_budget) are left out: the app does not use them.
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `personal_id` int DEFAULT NULL,
  `username` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_slovak_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb3 COLLATE utf8mb3_slovak_ci NOT NULL,
  `name` varchar(63) CHARACTER SET utf8mb3 COLLATE utf8mb3_slovak_ci NOT NULL,
  `surname` varchar(63) CHARACTER SET utf8mb3 COLLATE utf8mb3_slovak_ci NOT NULL,
  `email` varchar(127) CHARACTER SET utf8mb3 COLLATE utf8mb3_slovak_ci NOT NULL,
  `status` int NOT NULL,
  `last_login` datetime DEFAULT NULL,
  `token` varchar(127) CHARACTER SET utf8mb3 COLLATE utf8mb3_slovak_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `personal_id` (`personal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_slovak_ci;

CREATE TABLE `absence` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `date_time` date NOT NULL,
  `from_time` time DEFAULT NULL,
  `to_time` time DEFAULT NULL,
  `description` text CHARACTER SET utf8mb3 COLLATE utf8mb3_slovak_ci NOT NULL,
  `type` int NOT NULL,
  `insert_time` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `public` int NOT NULL DEFAULT '1',
  `confirmation` int NOT NULL DEFAULT '1',
  `cesty_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id_2` (`user_id`,`date_time`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `absence_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_slovak_ci;
