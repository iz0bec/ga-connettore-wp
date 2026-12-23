<!--
******************************************************
* Progetto:    Gestione Associazione - connettore WordPress
* Autore:      Bartolomeo Santoro aka IZ0BEC
* Email:       info@iz0bec.info
* Descrizione: Presentazione del progetto e guida per chi sviluppa il connettore WordPress
* Licenza:     CC0 1.0 Universal (pubblico dominio)
* SPDX-License-Identifier: CC0-1.0
******************************************************
-->

# ga-connettore-wp — connettore WordPress di Gestione Associazione

Plugin WordPress («Gestione Associazione») che collega il sito di un'associazione al gestionale
[Gestione Associazione](https://github.com/iz0bec/gestione_associazione) tramite le sue API v1,
come «integrazione esterna»: domanda di iscrizione, modulo contatti, eventi con adesione (calendario
proprio o articoli), organigramma, verifica della tessera, catalogo dei cimeli.

Ogni richiesta è **firmata** (RFC 9421, Ed25519) e i dati personali viaggiano **cifrati** per il
gestionale (JWE, X25519 + AES-GCM): il sito non conserva dati personali dei soci; se il gestionale
non risponde, l'invio resta in coda già cifrato e riparte da solo.

Il plugin non dipende dal codice del gestionale, solo dal contratto delle API
([`openapi.yaml`](https://github.com/iz0bec/gestione_associazione/blob/main/docs/api/openapi.yaml),
[guida alle API](https://github.com/iz0bec/gestione_associazione/blob/main/docs/api/README.md)).

## Requisiti

- WordPress 6.4 o successivo, PHP 8.1 o successivo con le estensioni **sodium** e **openssl**;
- Gestione Associazione **1.0.90** o successivo (**1.20.0** per il catalogo dei cimeli).

## Installazione

Scaricare `gestione-associazione-X.Y.Z.zip` dalle
[release](https://github.com/iz0bec/ga-connettore-wp/releases) e caricarlo da *Plugin → Aggiungi
nuovo → Carica plugin* (o copiare la cartella `gestione-associazione` in `wp-content/plugins/`).
Abbinamento e uso: la scheda **Guida** del plugin (*Impostazioni → Gestione Associazione*), `readme.txt` e la
[guida del gestionale](https://github.com/iz0bec/gestione_associazione/blob/main/docs/sistema/connettore-wordpress.md).

Aggiornando da una versione precedente (anche dalla 0.x distribuita con il gestionale) impostazioni,
chiavi e abbinamento restano: la cartella del plugin è sempre `gestione-associazione`.

## Struttura

| File | Cosa fa |
|---|---|
| `gestione-associazione.php` | file principale: costanti, caricamento, lavori periodici, blocchi |
| `includes/cripto.php` | base64url, impronte RFC 7638, Ed25519, X25519, Concat KDF, AES Key Wrap, JWE |
| `includes/firma.php` | firma RFC 9421 delle richieste, verifica delle risposte, Content-Digest |
| `includes/connettore.php` | abbinamento, richieste firmate, coda cifrata degli invii |
| `includes/eventi.php` | eventi e organigramma in cache, articoli degli eventi |
| `includes/calendario.php` | calendario proprio degli eventi (tipo `ga_evento`, viste, iCal, schema.org) |
| `includes/cimeli.php` | catalogo dei cimeli e copia delle foto pubblicate |
| `includes/moduli.php` | shortcode e moduli (domanda, contatti, adesioni, verifica tessera) |
| `includes/amministrazione.php` | Impostazioni → Gestione Associazione (schede Collegamento e Personalizza) |
| `includes/personalizza.php` | testi, campi, aspetto, avvisi email, organigramma; filtri per il codice |
| `includes/guida.php` | scheda Guida: stato del plugin e istruzioni d'uso |
| `assets/blocchi.js` | blocchi dell'editor (senza compilazione) |
| `assets/moduli.js` | rinnovo del gettone anti-spam al caricamento della pagina |
| `templates/` | modelli delle pagine del calendario |
| `tests/` | prove da riga di comando (non incluse nello zip) |

## Prove

```bash
php tests/esegui.php     # vettori RFC 9421, RFC 3394, JWE, firma e verifica
php tests/cimeli.php     # catalogo dei cimeli con un WordPress simulato
php tests/personalizza.php  # personalizzazioni: pulizia dei dati salvati, testi, campi, CSS
```

**Prova incrociata** con il gestionale: con questo repository accanto a quello del gestionale
(`../ga-connettore-wp`) o indicato in `GA_CONNETTORE_WP`, dal gestionale
`uv run pytest apps/api/tests/test_connettore_wordpress.py` fa firmare e cifrare al PHP e verifica
con il codice Python, e viceversa (`tests/interop.php`): le due implementazioni non possono divergere.

## Rilascio

```bash
scripts/crea-zip.sh vX.Y.Z   # dist/gestione-associazione-X.Y.Z.zip dal tag (senza tests, scripts, documenti di sviluppo)
```

Versione in tre punti: intestazione e `GA_VERSIONE` di `gestione-associazione.php`, `Stable tag` di
`readme.txt`; note in `CHANGELOG.md` e nel `== Changelog ==` di `readme.txt`.

## Licenza

[CC0 1.0 Universal](LICENSE) (pubblico dominio, compatibile con la GPL di WordPress).
