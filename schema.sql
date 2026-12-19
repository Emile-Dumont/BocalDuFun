-- =========================================================
-- Bocal.app — structure de la base de données (MySQL / MariaDB)
-- À importer dans une base vide : phpMyAdmin > Importer, ou
--   mysql -u UTILISATEUR -p NOM_DE_LA_BASE < schema.sql
-- =========================================================

SET NAMES utf8mb4;

-- Comptes
CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(30)  NOT NULL,
    email         VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    avatar        VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Bocaux (listes de films partagées)
CREATE TABLE groups_table (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    invite_code VARCHAR(10)  NOT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_groups_invite_code (invite_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Membres de chaque bocal
CREATE TABLE group_users (
    user_id  INT NOT NULL,
    group_id INT NOT NULL,
    PRIMARY KEY (user_id, group_id),
    KEY idx_group_users_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Films ajoutés dans les bocaux
CREATE TABLE films (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    group_id    INT NOT NULL,
    title       VARCHAR(255) NOT NULL,
    description TEXT NULL,
    poster_url  VARCHAR(500) NOT NULL,
    added_by    INT NOT NULL,
    tmdb_id     INT NULL,
    genres      VARCHAR(255) NULL,
    runtime     INT NULL,
    providers   VARCHAR(255) NULL,
    seen        TINYINT(1) NOT NULL DEFAULT 0,
    quote       TEXT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_films_group (group_id, seen),
    KEY idx_films_tmdb (tmdb_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notes sur 5 (par demi-étoile), une par personne et par film
CREATE TABLE ratings (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    film_id    INT NOT NULL,
    user_id    INT NOT NULL,
    rating     DECIMAL(2,1) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ratings_film_user (film_id, user_id),
    KEY idx_ratings_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Amitiés : status = 'pending' (demande envoyée par user_id) ou 'accepted'
CREATE TABLE friends (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    user_id   INT NOT NULL,
    friend_id INT NOT NULL,
    status    ENUM('pending', 'accepted') NOT NULL DEFAULT 'pending',
    KEY idx_friends_user (user_id),
    KEY idx_friends_friend (friend_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Invitations à rejoindre un bocal
CREATE TABLE group_invitations (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    group_id   INT NOT NULL,
    inviter_id INT NOT NULL,
    invitee_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invitation (group_id, invitee_id),
    KEY idx_invitations_invitee (invitee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Liens « mot de passe oublié » (seul le hash du lien est stocké)
CREATE TABLE password_resets (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_token (token_hash),
    KEY idx_resets_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
