-- SIDEREAL — schema SQLite equivalente allo schema MySQL 8.
PRAGMA foreign_keys = OFF;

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

CREATE TABLE utenti (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  username      TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  ruolo         TEXT NOT NULL CHECK (ruolo IN ('sistemista','admin','segreteria','volontario')),
  nome          TEXT NOT NULL,
  attivo        INTEGER NOT NULL DEFAULT 1,
  created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE nuclei (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  id_tessera      TEXT NOT NULL UNIQUE,
  nome            TEXT NOT NULL,
  cognome         TEXT NOT NULL,
  telefono        TEXT,
  isee_presente   INTEGER NOT NULL DEFAULT 0,
  isee_data       TEXT,
  isee_file       TEXT,
  date_nascita    TEXT NOT NULL CHECK (json_valid(date_nascita)),
  stato           TEXT NOT NULL DEFAULT 'attivo' CHECK (stato IN ('attivo','sospeso')),
  sospeso_motivo  TEXT,
  sospeso_manuale INTEGER NOT NULL DEFAULT 0,
  created_at      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX ix_nuclei_stato ON nuclei(stato);

CREATE TABLE coefficienti (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  etichetta      TEXT NOT NULL,
  eta_min        INTEGER NOT NULL,
  eta_max        INTEGER NOT NULL,
  moltiplicatore NUMERIC NOT NULL,
  ordine         INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE carichi (
  id                       INTEGER PRIMARY KEY AUTOINCREMENT,
  id_op                    TEXT NOT NULL,
  prodotto                 TEXT NOT NULL,
  pallet                   INTEGER NOT NULL,
  cassette_per_pallet      INTEGER NOT NULL,
  peso_medio_cassetta_kg   NUMERIC NOT NULL,
  confezione_primaria      TEXT,
  pezzi_per_cassetta       INTEGER,
  frazionabile             INTEGER NOT NULL DEFAULT 0,
  granularita_minima       TEXT,
  totale_cassette          INTEGER NOT NULL,
  totale_kg                NUMERIC NOT NULL,
  ub_tipo                  TEXT CHECK (ub_tipo IS NULL OR ub_tipo IN ('cassetta','mezza_cassetta','quarto_cassetta','pezzo','confezione')),
  ub_kg                    NUMERIC,
  totale_ub                INTEGER,
  stato                    TEXT NOT NULL DEFAULT 'previsto' CHECK (stato IN ('previsto','confermato')),
  ricevuto_at              TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confermato_at            TEXT,
  confermato_da            INTEGER
);
CREATE INDEX ix_carichi_stato ON carichi(stato);

CREATE TABLE liste (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  carico_id    INTEGER NOT NULL,
  tipo         TEXT NOT NULL DEFAULT 'ordinaria' CHECK (tipo IN ('ordinaria','residuale')),
  stato        TEXT NOT NULL DEFAULT 'bloccata' CHECK (stato IN ('bloccata','annullata')),
  totale_ub    INTEGER NOT NULL,
  generata_at  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  generata_da  INTEGER NOT NULL,
  annullata_at TEXT,
  annullata_da INTEGER
);
CREATE INDEX ix_liste_carico ON liste(carico_id);

CREATE TABLE assegnazioni (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  lista_id       INTEGER NOT NULL,
  nucleo_id      INTEGER NOT NULL,
  coefficiente   NUMERIC NOT NULL,
  quota_ub       INTEGER NOT NULL,
  kg_equivalente NUMERIC NOT NULL,
  created_at     TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX ix_assegnazioni_lista ON assegnazioni(lista_id);
CREATE INDEX ix_assegnazioni_nucleo ON assegnazioni(nucleo_id);

CREATE TABLE consegne (
  id                     INTEGER PRIMARY KEY AUTOINCREMENT,
  assegnazione_id        INTEGER NOT NULL,
  esito                  TEXT NOT NULL CHECK (esito IN ('da_consegnare','consegnata','non_ritirata','annullata')),
  quantita_consegnata_ub INTEGER,
  operatore_id           INTEGER,
  note                   TEXT,
  ts                     TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX ix_consegne_asg ON consegne(assegnazione_id);
CREATE INDEX ix_consegne_ts ON consegne(ts);

CREATE TABLE log_ripartizioni (
  id        INTEGER PRIMARY KEY AUTOINCREMENT,
  lista_id  INTEGER NOT NULL,
  autore_id INTEGER NOT NULL,
  ts        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  payload   TEXT NOT NULL CHECK (json_valid(payload))
);
CREATE INDEX ix_log_lista ON log_ripartizioni(lista_id);

CREATE TABLE config (
  chiave TEXT PRIMARY KEY,
  valore TEXT NOT NULL
);

CREATE TABLE broadcast (
  id                INTEGER PRIMARY KEY AUTOINCREMENT,
  tipo              TEXT NOT NULL CHECK (tipo IN ('ordinaria','residuale')),
  lista_id          INTEGER,
  testo             TEXT NOT NULL,
  destinatari       TEXT NOT NULL CHECK (json_valid(destinatari)),
  destinatari_count INTEGER NOT NULL,
  inviato_da        INTEGER NOT NULL,
  inviato_at        TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX ix_broadcast_inviato ON broadcast(inviato_at);

PRAGMA foreign_keys = ON;
