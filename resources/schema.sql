-- SIDEREAL — schema TRL-4 (bozza option-1)
-- MySQL 8 / utf8mb4. Tutte le tabelle InnoDB, PK presente, audit minimo.
-- Regole rispettate: query parametrizzate lato app, password_hash, storico append-only.

SET NAMES utf8mb4;

DROP TABLE IF EXISTS config;
DROP TABLE IF EXISTS broadcast;
DROP TABLE IF EXISTS log_ripartizioni;
DROP TABLE IF EXISTS consegne;
DROP TABLE IF EXISTS assegnazioni;
DROP TABLE IF EXISTS liste;
DROP TABLE IF EXISTS carichi;
DROP TABLE IF EXISTS coefficienti;
DROP TABLE IF EXISTS nuclei;
DROP TABLE IF EXISTS utenti;

-- Login + RBAC (regola 16: controllo ruolo lato server)
CREATE TABLE utenti (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(64)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,               -- regola 19: password_hash, mai MD5/SHA1
  ruolo         ENUM('sistemista','admin','segreteria','volontario') NOT NULL,
  nome          VARCHAR(128) NOT NULL,
  attivo        TINYINT NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Modulo A — anagrafica nuclei (famiglie)
CREATE TABLE nuclei (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  id_tessera     VARCHAR(32)  NOT NULL,
  nome           VARCHAR(128) NOT NULL,
  cognome        VARCHAR(128) NOT NULL,
  telefono       VARCHAR(32)  NULL,                  -- formattato WhatsApp
  isee_presente  TINYINT NOT NULL DEFAULT 0,
  isee_data      DATE NULL,
  isee_file      VARCHAR(255) NULL,                  -- nome anonimizzato in storage/ (fuori webroot, regola 18)
  date_nascita   JSON NOT NULL,                      -- SOLO date di nascita del nucleo (regola 25)
  stato          ENUM('attivo','sospeso') NOT NULL DEFAULT 'attivo', -- EFFETTIVO, derivato dalla regola ISEE
  sospeso_motivo VARCHAR(255) NULL,
  sospeso_manuale TINYINT NOT NULL DEFAULT 0,        -- sospensione decisa dall'operatore (oltre alla regola ISEE)
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tessera (id_tessera),
  KEY ix_stato (stato)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Moltiplicatori per fascia d'eta (regola 8: configurazione, non codice)
CREATE TABLE coefficienti (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  etichetta     VARCHAR(64) NOT NULL,
  eta_min       INT NOT NULL,                        -- anni, inclusivo
  eta_max       INT NOT NULL,                        -- anni, inclusivo
  moltiplicatore DECIMAL(6,3) NOT NULL,
  ordine        INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Modulo B — carico ricevuto dal webhook AGEA (mock) + scelta UB
CREATE TABLE carichi (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  id_op                VARCHAR(128) NOT NULL,
  prodotto             VARCHAR(128) NOT NULL,
  pallet               INT NOT NULL,
  cassette_per_pallet  INT NOT NULL,
  peso_medio_cassetta_kg DECIMAL(8,3) NOT NULL,
  confezione_primaria  VARCHAR(64) NULL,
  pezzi_per_cassetta   INT NULL,                     -- per ortaggi a pezzo (abilita UB "pezzo")
  frazionabile         TINYINT NOT NULL DEFAULT 0,
  granularita_minima   VARCHAR(32) NULL,
  totale_cassette      INT NOT NULL,                 -- derivato: pallet * cassette_per_pallet
  totale_kg            DECIMAL(14,3) NOT NULL,       -- derivato (C9): totale_cassette * peso_medio
  ub_tipo              ENUM('cassetta','mezza_cassetta','quarto_cassetta','pezzo','confezione') NULL,
  ub_kg                DECIMAL(8,3) NULL,            -- kg per singola UB (conversione unica, regola 10)
  totale_ub            INT NULL,                     -- derivato dalla scelta UB
  stato                ENUM('previsto','confermato') NOT NULL DEFAULT 'previsto',
  ricevuto_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confermato_at        DATETIME NULL,
  confermato_da        BIGINT UNSIGNED NULL,
  KEY ix_stato (stato)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lista di Distribuzione Odierna (regola 13: immutabile una volta generata)
CREATE TABLE liste (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  carico_id    BIGINT UNSIGNED NOT NULL,
  tipo         ENUM('ordinaria','residuale') NOT NULL DEFAULT 'ordinaria',
  stato        ENUM('bloccata','annullata') NOT NULL DEFAULT 'bloccata',
  totale_ub    INT NOT NULL,
  generata_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  generata_da  BIGINT UNSIGNED NOT NULL,
  annullata_at DATETIME NULL,
  annullata_da BIGINT UNSIGNED NULL,
  KEY ix_carico (carico_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Assegnazioni per nucleo (output del Builder, bloccato con la lista)
CREATE TABLE assegnazioni (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lista_id       BIGINT UNSIGNED NOT NULL,
  nucleo_id      BIGINT UNSIGNED NOT NULL,
  coefficiente   DECIMAL(10,3) NOT NULL,
  quota_ub       INT NOT NULL,
  kg_equivalente DECIMAL(14,3) NOT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_lista (lista_id),
  KEY ix_nucleo (nucleo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Storico consegne — APPEND ONLY (regola 14): una correzione e un nuovo evento
CREATE TABLE consegne (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  assegnazione_id       BIGINT UNSIGNED NOT NULL,
  esito                 ENUM('da_consegnare','consegnata','non_ritirata','annullata') NOT NULL,
  quantita_consegnata_ub INT NULL,
  operatore_id          BIGINT UNSIGNED NULL,
  note                  VARCHAR(255) NULL,
  ts                    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_asg (assegnazione_id),
  KEY ix_ts (ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log ripartizioni (regola 5 / C5: export con autore, coefficienti, UB, esclusi)
CREATE TABLE log_ripartizioni (
  id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lista_id  BIGINT UNSIGNED NOT NULL,
  autore_id BIGINT UNSIGNED NOT NULL,
  ts        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  payload   JSON NOT NULL,                           -- coefficienti applicati, def UB, sospesi esclusi, totali
  KEY ix_lista (lista_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Parametri di configurazione (chiave/valore)
CREATE TABLE config (
  chiave VARCHAR(64) NOT NULL PRIMARY KEY,
  valore VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Modulo D — broadcast WhatsApp (nel TRL-4 l'invio è simulato)
CREATE TABLE broadcast (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo              ENUM('ordinaria','residuale') NOT NULL,
  lista_id          BIGINT UNSIGNED NULL,
  testo             TEXT NOT NULL,
  destinatari       JSON NOT NULL,                    -- snapshot [{cognome,nome,telefono}]
  destinatari_count INT NOT NULL,
  inviato_da        BIGINT UNSIGNED NOT NULL,
  inviato_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_inviato (inviato_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
