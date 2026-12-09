-- Dump FICTIF au format phpMyAdmin, pour les tests de la reprise.
-- Aucune donnée réelle : noms, matricules, numéros et comptes sont inventés.
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

CREATE TABLE `agents` (
  `id` int(11) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `middlename` varchar(255) DEFAULT NULL,
  `firstname` varchar(255) DEFAULT NULL,
  `gender` varchar(25) DEFAULT NULL,
  `birthday` varchar(50) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `address` varchar(500) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `matricule` varchar(50) DEFAULT NULL,
  `division_id` int(11) DEFAULT NULL,
  `bureau_id` int(11) DEFAULT NULL,
  `date_arrete_admiss` datetime DEFAULT NULL,
  `grade_arrete_admiss` varchar(100) DEFAULT NULL,
  `reference_arrete_admiss` varchar(255) DEFAULT NULL,
  `grade_actuel` varchar(100) DEFAULT NULL,
  `reference_doc_avance_grade` varchar(255) DEFAULT NULL,
  `reference_mise_service` varchar(255) DEFAULT NULL,
  `date_mise_service` datetime DEFAULT NULL,
  `studies_level` varchar(255) DEFAULT NULL,
  `domain` varchar(255) DEFAULT NULL,
  `frap` int(11) DEFAULT NULL,
  `salaire_base` int(11) DEFAULT NULL,
  `prime_etat` int(11) DEFAULT NULL,
  `prime_direction` int(11) DEFAULT NULL,
  `compte` varchar(100) DEFAULT NULL,
  `etat_civil` varchar(25) DEFAULT NULL,
  `conjoint` varchar(255) DEFAULT NULL,
  `telephone_famille` varchar(50) DEFAULT NULL,
  `nb_enfants` int(11) DEFAULT NULL,
  `mobilite` varchar(50) DEFAULT NULL,
  `date_transfert` varchar(100) DEFAULT NULL,
  `position` varchar(50) DEFAULT NULL,
  `besoin_formation` int(11) DEFAULT NULL,
  `domaine_formation` varchar(255) DEFAULT NULL,
  `avatar` varchar(255) DEFAULT NULL,
  `uuid` varchar(255) DEFAULT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `divisions` (
  `id` int(11) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `slug` text,
  `uuid` varchar(255) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT '1',
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  `updating` text
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `enfants` (
  `id` int(11) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `agent_id` int(11) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT '1',
  `uuid` varchar(255) DEFAULT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `offices` (
  `id` int(11) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `description` text,
  `slug` varchar(500) DEFAULT NULL,
  `uuid` varchar(255) DEFAULT NULL,
  `division_id` int(11) DEFAULT NULL,
  `status` int(11) NOT NULL DEFAULT '1',
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `update_at` text
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `users` (`id`, `username`) VALUES
(1, 'ignoree; meme avec un point-virgule');

INSERT INTO `divisions` (`id`, `name`, `description`, `slug`, `uuid`, `status`, `created_by`, `created_at`, `updating`) VALUES
(1, 'Division Sources des Recettes', NULL, 'sr', 'u1', 1, 1, '2019-01-01 00:00:00', NULL),
(2, 'RB', 'Risques budgétaires', 'rb', 'u2', 1, 1, '2019-01-01 00:00:00', NULL),
(3, 'Division fantôme', NULL, 'df', 'u3', 1, 1, '2019-01-01 00:00:00', NULL);

INSERT INTO `offices` (`id`, `name`, `description`, `slug`, `uuid`, `division_id`, `status`, `created_by`, `created_at`, `update_at`) VALUES
(7, 'Bureau Secteur primaire', NULL, 'p', 'o7', 1, 1, 1, '2019-01-01 00:00:00', NULL),
(9, 'Bureau X', 'ancien intitulé', 'x', 'o9', 1, 1, 1, '2019-01-01 00:00:00', NULL);

INSERT INTO `agents` (`id`, `name`, `middlename`, `firstname`, `gender`, `birthday`, `city`, `country`, `address`, `phone`, `email`, `matricule`, `division_id`, `bureau_id`, `date_arrete_admiss`, `grade_arrete_admiss`, `reference_arrete_admiss`, `grade_actuel`, `reference_doc_avance_grade`, `reference_mise_service`, `date_mise_service`, `studies_level`, `domain`, `frap`, `salaire_base`, `prime_etat`, `prime_direction`, `compte`, `etat_civil`, `conjoint`, `telephone_famille`, `nb_enfants`, `mobilite`, `date_transfert`, `position`, `besoin_formation`, `domaine_formation`, `avatar`, `uuid`, `slug`, `status`, `created_at`, `created_by`) VALUES
(11, 'n\'fictif', 'Testeur', 'jean-paul', 'Masculin', '15/03/1980', 'Kinshasa', 'RDC', 'Avenue Fictive 1;\nGombe', '081 234 5678', 'JP.Fictif@exemple.test', '123 456', 1, 7, '2010-02-01 00:00:00', 'ATA2', 'ARR/FICTIF/01', 'Chef de Bureau', 'AV/FICTIF/02', 'COM/FICTIF/03', '2011-05-02 00:00:00', 'Licence', 'Économie', 1, 1, 0, NULL, '0001-2345-6789', 'Marié', 'CONJOINTE FICTIVE', '+243 99 000 0001', 1, 'Oui', '10/01/2020', 'Activité', 1, 'Statistiques', 'avatar11.jpg', 'x', 'x', 1, '2019-01-01 00:00:00', 1),
(12, 'FICTIVE', 'Deux', 'Marie', 'F', '1990-02-31', NULL, NULL, NULL, 'pas un numéro', 'invalide', 'N.U', 2, NULL, NULL, NULL, NULL, 'Attaché 1ère cl.', NULL, NULL, NULL, 'Bac+5', NULL, 0, 1, 1, 1, NULL, 'Célibataire', NULL, NULL, 0, 'Non', NULL, 'En détachement', 0, NULL, '', 'y', 'y', 0, '2019-01-01 00:00:00', 1),
(13, 'FICTIF', 'Trois', 'Paul', 'M', NULL, NULL, NULL, NULL, NULL, NULL, '7654321', 3, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'z', 'z', 1, '2019-01-01 00:00:00', 1),
(14, 'FICTIF', 'Doublon', 'Luc', 'M', NULL, NULL, NULL, NULL, NULL, NULL, '123456', 1, 7, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'w', 'w', 1, '2019-01-01 00:00:00', 1),
(15, 'FICTIF', 'Cinq', 'Eric', 'Homme', NULL, NULL, NULL, NULL, NULL, NULL, '1 112 223', 1, 9, NULL, NULL, NULL, 'ATA1', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'v', 'v', 1, '2019-01-01 00:00:00', 1);

INSERT INTO `enfants` VALUES
(1, 'ENFANT FICTIF UN', 11, 1, 'e1', 'e1', '2019-01-01 00:00:00'),
(2, 'ENFANT SUPPRIMÉ', 11, 0, 'e2', 'e2', '2019-01-01 00:00:00'),
(3, 'enfant fictif deux', 11, 1, 'e3', 'e3', '2019-01-01 00:00:00');
