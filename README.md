# SIDEREAL — Prototipo TRL-4 (bozza)

Sistema per il recupero e la distribuzione di eccedenze agricole.
Stack PHP 8.3 + Bootstrap 5, senza framework. Il database è configurabile:
MySQL 8 (predefinito) oppure SQLite.

Questa è la **spina dorsale demo-abile** (option-1): copre il ciclo completo
`simulazione AGEA → carico → scelta UB → Builder → Lista Odierna → consegna/firma`.
Non è il prodotto finito: WhatsApp reale, OCR-LLM e storico avanzato sono fuori da questa bozza.

## Avvio

Requisiti: PHP 8.1+ con `pdo_mysql` e/o `pdo_sqlite` abilitati. Per MySQL serve
un server MySQL 8 / MariaDB; con SQLite non servono altri servizi.

### Setup
```
cp .env.example .env        # poi configura la connessione al database
php resources/seed.php      # crea schema + dati demo
```

### Server di sviluppo (built-in PHP)
```
php -S localhost:8000 -t public
```
Poi apri http://localhost:8000 .
> Se compare `could not find driver`, il php.ini usato dalla CLI non ha
> `pdo_mysql`/`pdo_sqlite`: abilita l'estensione (o passalo con `-c ini`).

### Produzione (Apache / Nginx)
Imposta il DocumentRoot su `public/`. Il resto dell'applicazione (`src/`,
`resources/`, `storage/`) deve restare fuori dalla webroot.

La connessione è in `.env` (non committato). Il modello distribuibile è
`.env.example`. Il solo utente `sistemista` può modificarla dalla pagina
**Settings**; prima del salvataggio l'app verifica connessione, schema e account.

### Passaggio MySQL ↔ SQLite

Da **Settings** il sistemista può creare un'immagine completa del database e
passare automaticamente al nuovo driver:

- **MySQL → SQLite**: prima esegue un preflight SQLite reale nella cartella di
  destinazione; poi legge MySQL con `consistent snapshot`, copia le 10 tabelle,
  confronta i conteggi ed esegue `PRAGMA integrity_check`. Il file finale viene
  pubblicato solo alla fine e non sovrascrive mai un file esistente.
- **SQLite → MySQL**: testa server, permessi, scrittura e JSON. Se il database
  indicato non esiste prova a crearlo; se esiste deve essere completamente vuoto.
  Un database già popolato non viene sovrascritto.

In ogni direzione la sorgente resta invariata e `.env` cambia soltanto dopo il
completamento di tutte le verifiche. Per collegarsi a un database SIDEREAL già
popolato si usa invece **Verifica connessione e salva**, senza eseguire una copia.

Per inizializzare SQLite imposta, ad esempio:
```
SID_DB_DRIVER="sqlite"
SID_SQLITE_PATH="storage/sidereal.sqlite"
```
poi esegui `resources/seed.php`. Il comando ricrea completamente lo schema e i
dati demo del database selezionato.

## Utenti demo (password `demo1234`)
`sistemista` · `admin` · `segreteria` · `volontario`

## Il ciclo demo
1. **segreteria** → *Simula AGEA*: "spedisci" un carico (payload d'esempio precompilato) → il webhook lo registra.
2. **segreteria** → *Carichi* → *Conferma*: scegli l'Unità Base (cassetta / mezza / confezione).
3. *Genera Lista Odierna*: esegue il **Builder** (funzione pura) → assegnazioni bloccate.
4. **segreteria/admin** → *Lista*: anteprima broadcast WhatsApp, quote in UB/colli/kg, export log.
5. **volontario** → *Lista Odierna*: solo nome, tessera, colli → registra esito + firma.

## Mappa regole di progetto → codice
| Regola | Dove |
|---|---|
| 7 — Builder funzione pura | `src/builder.php` (`sidereal_builder`) + test `builder_test.php` |
| 8 — coefficienti = config | tabella `coefficienti`, pannello `?p=coefficienti` (Admin) |
| 10 — conversione unica UB↔colli↔kg | `sidereal_converti()` in `src/builder.php` |
| 11 — determinismo (maggiore resto, parità per id) | `sidereal_builder`, testato |
| 13 — Lista immutabile | tabella `liste` (stato `bloccata`), nessun UPDATE sulle assegnazioni |
| 14 — storico append-only | tabella `consegne`, solo INSERT (`src/pages/consegna.php`) |
| 16 — RBAC lato server | `require_role()` in `src/auth.php`, a ogni pagina |
| 17 — vista Volontario senza dati sensibili | query in `src/pages/volontario.php` (solo nome/tessera/colli) |
| 18 — documenti fuori webroot | `storage/` (fuori da `public/`) |
| 19 — password_hash | `src/auth.php`, seed |
| 20 — query parametrizzate ovunque | `src/db.php` (PDO MySQL/SQLite, prepared statement) |
| 21 — token AGEA in config | `.env` (`SID_AGEA_TOKEN`) |
| 24/25 — dati fittizi, solo date di nascita | `resources/seed.php`, `nuclei.date_nascita` (JSON) |

## Test
```
php builder_test.php     # 13 assert su C2/C7/C9 (somma UB, determinismo, parità, conversione)
```

## Fuori perimetro in questa bozza (stub / da fare)
- WhatsApp reale (qui solo anteprima del broadcast).
- Distribuzione residuale, buffer di magazzino, upload PDF ISEE, Modulo E (OCR-LLM).
- Regola "min 1 UB per nucleo quando il carico lo consente": non implementata (vedi commento `ponytail:` nel Builder).
- CSRF token sui POST: non presente in bozza (hardening successivo).
