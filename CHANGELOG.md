<!--
******************************************************
* Progetto:    Gestione Associazione - connettore WordPress
* Autore:      Bartolomeo Santoro aka IZ0BEC
* Email:       info@iz0bec.info
* Descrizione: Registro delle modifiche del connettore WordPress
* Licenza:     CC0 1.0 Universal (pubblico dominio)
* SPDX-License-Identifier: CC0-1.0
******************************************************
-->

# Changelog

Tutte le modifiche rilevanti del connettore. Formato: [Keep a Changelog](https://keepachangelog.com/it/1.1.0/);
versioni: [Semantic Versioning](https://semver.org/lang/it/). Fino alla 0.3.0 il plugin era distribuito
con il gestionale (cartella `integrazioni/wordpress`, versione del gestionale tra parentesi).

## [Non rilasciato]

## [1.3.1] - 2026-12-23

### Corretto

- L'articolo di presentazione ha la stessa immagine in evidenza della pagina dell'evento: la locandina
  o, se il redattore ne ha scelta un'altra per la pagina, quella. Un articolo già creato senza immagine
  la prende al prossimo aggiornamento. L'immagine in evidenza si legge dal post e non più con
  `get_post_thumbnail_id()`, che temi e snippet filtrano per mostrare un'immagine predefinita (che
  veniva scambiata per una scelta del redattore).

## [1.3.0] - 2026-12-23

### Aggiunto

- **Articolo di presentazione dell'evento** (modalità calendario): un articolo del blog che pubblicizza
  l'evento, con la locandina in evidenza (allineata alla locandina del gestionale), il testo dell'evento
  e il riquadro `[ga_link_evento uuid="…"]` con data, luogo, stato (anche «annullato») e pulsante verso la
  pagina dell'evento, sempre aggiornati; la pagina dell'evento rimanda all'articolo quando è pubblicato.
  Si crea a richiesta (azione «Crea articolo di presentazione» nell'elenco Eventi e riquadro nella pagina
  dell'evento) o da solo per ogni nuovo evento (opzione `promo_auto` nella scheda Collegamento); stato,
  categoria e autore come gli articoli degli eventi. Mai ricreato se il redattore lo cancella (registro
  `ga_promo_creati`), testo mai toccato dopo la creazione. Etichetta «Presentazione evento» negli elenchi.
  Agganci `ga_promo_creato` e `ga_titolo_promo`.

### Modificato

- **Titoli univoci**: la pagina di un evento con lo stesso titolo di un altro evento o articolo prende
  la data («Titolo – 7 gennaio 2027», poi un numero); l'articolo di presentazione ha sempre la data e, se
  occupato, «– presentazione». Vale anche per gli articoli della modalità «Articoli».

## [1.2.2] - 2026-12-23

### Corretto

- La **locandina spariva** dalla pagina dell'evento con i temi che non mostrano l'immagine in evidenza
  dei tipi personalizzati (es. Blocksy): ora la mostra sempre il plugin, limitata in larghezza, e
  nella pagina dell'evento l'immagine in evidenza del tema si toglie (filtro `post_thumbnail_html`)
  per non ripeterla; resta per gli elenchi del blog e le anteprime nei social.

### Aggiunto

- **Anteprima** della locandina nell'elenco del calendario (`/eventi/`, classe `.ga-cal-anteprima`).

## [1.2.1] - 2026-12-23

### Modificato

- **Locandina mai troppo grande**: larghezza massima regolabile in *Personalizza → Aspetto*
  (`aspetto.locandina`, 400 px di base, 150–1200; negli elenchi `[ga_eventi]` la metà; sui telefoni si
  adatta allo schermo), applicata anche all'immagine in evidenza (classe `ga-locandina-evidenza` data
  dal filtro `wp_get_attachment_image_attributes` alle sole locandine del gestionale). Cliccandola si
  apre intera.

## [1.2.0] - 2026-12-23

### Aggiunto

- **Locandina e documenti degli eventi** (con il gestionale 1.21): il sito copia in
  `uploads/gestione-associazione/eventi/` la locandina (JPEG) e i PDF dell'evento (campo `materiali`,
  file da `/eventi/materiali/{id}`, al massimo 20 nuovi per giro) e toglie quelli non più pubblicati.
  La pagina dell'evento (calendario) e `[ga_eventi]` mostrano la locandina e l'elenco «Programma e
  documenti»; la locandina diventa l'**immagine in evidenza** della pagina o dell'articolo (copiata nella
  libreria dei media, segnata `_ga_materiale`) e segue i cambi del gestionale, ma un'immagine scelta dal
  redattore non si tocca. Nella pagina non si ripete se il tema la mostra già in evidenza. Classi CSS
  `.ga-locandina`, `.ga-documenti`. Con un gestionale più vecchio non cambia nulla.

## [1.1.3] - 2026-12-23

### Modificato

- Limite di invii dei moduli **regolabile** in *Personalizza → Protezione dallo spam* (opzione
  `ga_personalizza['protezione']`): invii in 24 ore per ogni email (`invii_al_giorno`, 5 di base, 1 = un
  messaggio al giorno, 0 = nessun limite) e dallo stesso indirizzo IP (`invii_ip_al_giorno`, 0 = automatico:
  5 volte tanto, almeno 5; mai meno di quello per email). Prima: 5 all'ora solo per IP. Il conto per email
  ferma chi cambia rete; quello per IP, più largo, le raffiche senza bloccare famiglie e operatori mobili
  che condividono l'indirizzo. Per le adesioni il conto è per evento. Contatori come impronte (transient).
  Il filtro `ga_limite_invii` riceve ora il limite giornaliero per email.

## [1.1.2] - 2026-12-23

### Aggiunto

- Moduli **contatti** e **adesione**: casella «Ho letto l'informativa sulla privacy» (campo `ga_privacy`),
  obbligatoria di base e controllata anche dal server; non va al gestionale. Collegata alla pagina privacy
  di WordPress (*Impostazioni → Privacy*) o all'indirizzo scelto in *Personalizza → Privacy*; in Personalizza
  si può solo nascondere (stati ammessi per campo: `GA_Personalizza::stati_ammessi`).
- Domanda di iscrizione: senza `informativa="…"` nello shortcode collega la stessa informativa.

## [1.1.1] - 2026-12-23

### Corretto

- **Doppioni e spam nei moduli** (contatti, domanda, adesione): ricaricando la pagina dopo un invio
  riuscito il browser rimandava il modulo e il messaggio arrivava due volte. Ora dopo l'invio la pagina si
  ricarica da sola con la conferma (Post/Redirect/Get, `?ga_inviato=`); il gettone del modulo è monouso
  (blocco atomico in `wp_options`, liberato se i dati vanno corretti, ripulito alla scadenza), così lo
  stesso modulo non passa due volte nemmeno se rimandato da un programma; al massimo 5 invii riusciti
  all'ora per modulo da uno stesso indirizzo IP (filtro `ga_limite_invii`, 0 = nessun limite). Il sito
  deve vedere l'IP vero dietro il proxy (`mod_remoteip` o `real_ip` di nginx). Voce nella Guida.

## [1.1.0] - 2026-12-23

### Aggiunto

- **Scheda Personalizza** (opzione `ga_personalizza`, `includes/personalizza.php`): testi dei moduli
  contatti, domanda e adesione (introduzione, nota, pulsante, messaggio dopo l'invio); campi facoltativi
  resi obbligatori o nascosti, controllati anche dal server (il consenso alle immagini non può essere
  obbligatorio); colore principale, larghezza dei campi e riquadro (CSS in linea sul foglio del plugin);
  avvisi email alla segreteria e ricevuta a chi scrive, **senza i dati inviati**; organi da non mostrare e
  formato dell'organigramma. «Torna alle impostazioni predefinite» toglie tutto.
- **Scheda Guida** (`includes/guida.php`): stato del plugin (collegamento, ultimo aggiornamento, cron,
  coda), primi passi, tabella dei moduli con esempi da copiare e ambiti richiesti, pagine che usano già il
  plugin, eventi, riservatezza, problemi frequenti, agganci per il codice.
- Shortcode e blocchi: `[ga_eventi adesione="no" descrizione="no"]`,
  `[ga_organigramma organi="…" formato="elenco|tabella"]`.
- Agganci: filtri `ga_html` e `ga_html_<nome>` (shortcode e blocchi), `ga_testo`, `ga_campo`; azione
  `ga_invio_riuscito`.
- Collegamenti «Impostazioni» e «Guida» nell'elenco dei plugin; prova `tests/personalizza.php`.

### Modificato

- Impostazioni in tre schede (Collegamento, Personalizza, Guida); l'elenco degli shortcode passa alla Guida.
- Modulo contatti: l'etichetta «Telefono (facoltativo)» diventa «Telefono» (l'asterisco indica i campi
  obbligatori); le note in fondo ai moduli sono paragrafi in un `div.ga-nota`.

## [1.0.0] - 2026-12-22

### Modificato

- Progetto a sé stante: repository `ga-connettore-wp` (GitHub e GitLab), versioni, registro delle
  modifiche e release proprie, licenza nel repository. Nessuna modifica di funzionamento rispetto alla
  0.3.0: aggiornando dalla 0.x impostazioni, chiavi e abbinamento restano.

## [0.3.0] - 2026-12-15 (gestionale 1.20.0)

### Aggiunto

- Catalogo dei cimeli (ambito `cimeli:lettura`): `[ga_cimeli categoria="…"]` (elenco e scheda) e
  `[ga_cimelio id="…"]`, anche come blocchi; le foto pubblicate si copiano in
  `wp-content/uploads/gestione-associazione/cimeli` e si tolgono quando non sono più pubblicate.
- `[ga_foto_cimelio id="c-…"]` e blocco «Foto di un cimelio» per una foto precisa, con didascalia,
  allineamento e collegamento; elenco delle foto con lo shortcode nelle impostazioni.

## [0.2.0] - 2026-11-25 (gestionale 1.0.98)

### Aggiunto

- Calendario degli eventi proprio: tipo di contenuto «Evento», viste elenco, mese e giorno, pagina
  dell'evento con luogo, mappa, posti e adesione, iCal, Google Calendar, schema.org/Event, blocchi
  «Calendario degli eventi» e «Prossimi eventi»; modalità calendario, articoli o nessuno.

## [0.1.2] - 2026-11-24 (gestionale 1.0.92)

### Corretto

- Aggiornando il titolo degli articoli degli eventi non si toglie più l'HTML del redattore.

## [0.1.1] - 2026-11-24 (gestionale 1.0.91)

### Corretto

- Coda degli invii senza perdite (una voce per invio), attesa crescente, voci non consegnate mai
  scartate; adesioni senza doppioni; articoli cestinati non ricreati; gettone anti-spam rinnovato al
  caricamento della pagina.

## [0.1.0] - 2026-11-24 (gestionale 1.0.90)

### Aggiunto

- Prima versione: abbinamento, domanda di iscrizione, contatti, eventi e adesioni, articoli degli
  eventi, organigramma, verifica della tessera, coda cifrata.
