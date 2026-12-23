<!--
******************************************************
* Progetto:    Gestione Associazione - connettore WordPress
* Autore:      Bartolomeo Santoro aka IZ0BEC
* Email:       info@iz0bec.info
* Descrizione: Istruzioni per chi lavora al progetto con Claude Code
* Licenza:     CC0 1.0 Universal (pubblico dominio)
* SPDX-License-Identifier: CC0-1.0
******************************************************
-->

# CLAUDE.md — ga-connettore-wp

Plugin WordPress «Gestione Associazione» (cartella e slug `gestione-associazione`, prefisso `ga_`/`GA_`)
che collega un sito al gestionale [Gestione Associazione](https://github.com/iz0bec/gestione_associazione)
(`~/sviluppo/gestione_associazione`) tramite le API v1. Fino alla 0.3.0 stava nel gestionale
(`integrazioni/wordpress`); dalla 1.0.0 (22/12/2026) è un progetto a sé.

## Regole

- **Solo il contratto delle API** (`docs/api/openapi.yaml` del gestionale): mai dipendere dal codice Django.
  Un ambito o un percorso nuovo si fa prima nel gestionale, poi qui.
- **Mai cambiare slug, nome della cartella, prefisso delle opzioni** (`ga_*`): i siti installati perderebbero
  chiavi e abbinamento. Nessun nome di un'associazione precisa (ANCR, sezioni) nel codice o nei testi.
- **Nessun dato personale dei soci sul sito**: i dati delle domande e dei contatti partono cifrati (JWE) e la
  coda conserva solo il cifrato; mai chiedere l'ambito `soci:lettura`.
- Crittografia e firma solo in `includes/cripto.php` e `includes/firma.php` (sodium e openssl, nessuna
  libreria esterna), con i vettori ufficiali in `tests/esegui.php`.
- Niente dipendenze né compilazione: blocchi in JavaScript semplice (`wp.element.createElement`).
- Intestazione su ogni file (Progetto «Gestione Associazione - connettore WordPress», Autore «Bartolomeo
  Santoro aka IZ0BEC», Email «info@iz0bec.info», Descrizione, Licenza «CC0 1.0 Universal (pubblico dominio)»,
  `SPDX-License-Identifier: CC0-1.0`). Licenza CC0: niente codice copiato con licenze incompatibili.
- Testi, commenti, documentazione e commit in **italiano** (`Feat:`, `Fix:`, `Docs:`).
- Coding standard di WordPress (escape dell'output, nonce e `current_user_can` nelle azioni di amministrazione,
  `$wpdb->prepare`), così il plugin resta pubblicabile su WordPress.org.

## Prove

`php tests/esegui.php`, `php tests/cimeli.php`, `php tests/personalizza.php` e, dal gestionale, la prova incrociata
`uv run pytest apps/api/tests/test_connettore_wordpress.py` (trova questo repository in `../ga-connettore-wp`
o in `GA_CONNETTORE_WP`). Le prove su WordPress vero si fanno sul WordPress di prova in Docker collegato
alla demo del gestionale.

## Rilascio

1. Versione in `gestione-associazione.php` (intestazione e `GA_VERSIONE`) e `readme.txt` (`Stable tag`),
   note in `CHANGELOG.md` e `readme.txt`; commit `Rilascio X.Y.Z`, tag `vX.Y.Z`.
2. `scripts/crea-zip.sh vX.Y.Z` → `dist/gestione-associazione-X.Y.Z.zip`.
3. Push su GitLab (`origin`, https://mygitlab.iz0bec.info/sbart64/ga-connettore-wp) e GitHub (`github`,
   https://github.com/iz0bec/ga-connettore-wp) con il tag; release su entrambi con lo zip allegato.
4. Siti installati: www.ancravigliano.it (**CT 133**, `/var/www/html/wordpress`; il CT 436 è una copia
   spenta, utile solo per prove) e ancrfedpzmt.iz0bec.info (CT 129, `/var/www/wordpress`): si aggiornano
   solo con il via dell'utente. Prima di toccare un sito verificare chi lo serve
   (`/wp-content/plugins/gestione-associazione/readme.txt` → Stable tag).
5. Ogni novità visibile all'utente va spiegata anche nella scheda Guida (`includes/guida.php`).
