=== Gestione Associazione ===
Contributors: iz0bec
Tags: associazione, iscrizione, eventi, terzo settore, calendario
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.3.1
License: CC0-1.0
License URI: https://creativecommons.org/publicdomain/zero/1.0/

Collega il sito al gestionale Gestione Associazione: domanda di iscrizione, contatti, eventi con adesione e articoli, organigramma, verifica della tessera.

== Description ==

Il connettore parla con il gestionale tramite le API v1 di Gestione Associazione: ogni richiesta è firmata (RFC 9421, Ed25519) e i dati personali viaggiano cifrati per il gestionale (JWE, X25519 + AES-GCM). Il sito non conserva i dati personali: se il gestionale non risponde, l'invio resta in coda già cifrato e riparte da solo.

Sul sito (shortcode e blocchi):

* `[ga_domanda sezione="codice" statuto="url" informativa="url"]` - domanda di iscrizione, che il consiglio direttivo esamina nel gestionale;
* `[ga_contatti]` - il messaggio arriva fra la posta da protocollare;
* `[ga_eventi]` - eventi pubblici con il modulo di adesione e i posti liberi;
* `[ga_organigramma sezione="codice"]` - cariche in corso (solo ruolo e nome);
* `[ga_verifica_tessera]` - verifica di una tessera dal codice della tessera digitale;
* `[ga_cimeli categoria="…"]`, `[ga_cimelio id="…"]` e `[ga_foto_cimelio id="…"]` - catalogo dei cimeli pubblicati (modulo Cimeli del gestionale).

Gli eventi segnati «pubblica sui siti collegati» diventano eventi del calendario del sito, senza plugin di calendario esterni: archivio con le viste elenco, mese e giorno, pagina dell'evento con data, luogo e mappa, posti e modulo di adesione dal gestionale, iCal e Google Calendar, dati strutturati schema.org. In alternativa possono diventare articoli del blog.

* `[ga_calendario vista="lista|mese|giorno"]` - il calendario degli eventi;
* `[ga_prossimi_eventi quanti="5"]` - i prossimi eventi.

Personalizzazione (Impostazioni → Gestione Associazione → Personalizza): testi dei moduli (introduzione, nota, pulsante, messaggio dopo l'invio), campi facoltativi da rendere obbligatori o da nascondere, colore principale, larghezza dei campi e riquadro, avvisi via email alla segreteria e ricevuta a chi scrive (senza i dati inviati), organi da non mostrare e formato dell'organigramma. Negli shortcode: `[ga_eventi adesione="no" descrizione="no"]`, `[ga_organigramma organi="Consiglio direttivo" formato="tabella"]`. Per il codice del tema: filtri `ga_html`, `ga_html_<nome>`, `ga_testo`, `ga_campo` e azione `ga_invio_riuscito`.

La scheda **Guida** spiega passo per passo collegamento, moduli (con esempi da copiare), eventi, riservatezza e problemi frequenti, mostra lo stato del plugin e le pagine che già usano i moduli.

Richiede le estensioni PHP sodium e openssl (presenti nelle installazioni comuni) e un gestionale Gestione Associazione 1.0.90 o successivo (1.20.0 per il catalogo dei cimeli).

Codice sorgente: https://github.com/iz0bec/ga-connettore-wp (copia su https://mygitlab.iz0bec.info/sbart64/ga-connettore-wp). Gestionale: https://github.com/iz0bec/gestione_associazione

== Installation ==

1. Caricate la cartella `gestione-associazione` in `wp-content/plugins` e attivate il plugin.
2. Nel gestionale, *Sistema → Collegamenti*, create un invito per un'«integrazione esterna» con gli ambiti necessari.
3. In WordPress, *Impostazioni → Gestione Associazione*, inserite indirizzo del gestionale e codice d'invito.
4. Confrontate l'impronta mostrata dalle due parti e attivate il collegamento nel gestionale.

== Upgrade Notice ==

= 1.3.1 =
L'articolo di presentazione prende la stessa immagine in evidenza dell'evento.

= 1.3.0 =
Articolo di presentazione degli eventi e titoli univoci.

= 1.2.2 =
La locandina torna visibile con i temi che non mostrano l'immagine in evidenza; anteprima nell'elenco degli eventi.

= 1.2.1 =
La locandina degli eventi non supera mai la larghezza scelta (400 px di base).

= 1.2.0 =
Locandina e documenti degli eventi dal gestionale (serve il gestionale 1.21).

= 1.1.3 =
Limite di invii al giorno regolabile in Personalizza (per email e per indirizzo IP).

= 1.1.2 =
Moduli contatti e adesione: casella obbligatoria «Ho letto l'informativa sulla privacy».

= 1.1.1 =
Protezione dai doppioni e dallo spam nei moduli: consigliato a tutti.

= 1.1.0 =
Nuove schede Personalizza e Guida. Si aggiorna sopra senza rifare l'abbinamento; senza personalizzazioni i moduli restano come prima (cambia solo l'etichetta «Telefono (facoltativo)» del modulo contatti, ora «Telefono»).

= 1.0.0 =
Stesso funzionamento della 0.3.0, ora con versioni proprie: si aggiorna sopra senza rifare l'abbinamento.

== Changelog ==

= 1.3.1 =
* L'articolo di presentazione ha la stessa immagine in evidenza della pagina dell'evento (anche con temi che mostrano un'immagine predefinita).

= 1.3.0 =
* Articolo di presentazione dell'evento (calendario): a richiesta o automatico, con locandina, testo e riquadro sempre aggiornato verso la pagina dell'evento, che rimanda all'articolo.
* Titoli univoci per pagine degli eventi e articoli (data, poi «presentazione» o un numero).

= 1.2.2 =
* La locandina si vede sempre nella pagina dell'evento (con alcuni temi, es. Blocksy, spariva); l'immagine in evidenza del tema non la ripete.
* Anteprima della locandina nell'elenco del calendario (/eventi/).

= 1.2.1 =
* Locandina degli eventi con larghezza massima regolabile in Personalizza → Aspetto (400 px di base, 150–1200; negli elenchi la metà), anche quando è l'immagine in evidenza: non è mai più grande, qualunque sia la dimensione dell'immagine.

= 1.2.0 =
* Locandina e documenti PDF degli eventi (gestionale 1.21): copiati sul sito, mostrati nella pagina dell'evento e in [ga_eventi] («Programma e documenti»); la locandina diventa l'immagine in evidenza, senza toccare quella scelta dal redattore.

= 1.1.3 =
* Protezione dallo spam regolabile in Personalizza: invii al giorno per ogni email (5 di base; 1 = un messaggio al giorno; 0 = nessun limite; per le adesioni il conto è per evento) e dallo stesso indirizzo IP (automatico: 5 volte tanto, almeno 5). Conteggio sulle 24 ore e anche per email, così chi cambia rete non aggira il limite; sul sito restano solo impronte, mai IP o email in chiaro.

= 1.1.2 =
* Moduli contatti e adesione: casella «Ho letto l'informativa sulla privacy», obbligatoria e controllata anche dal server, collegata alla pagina privacy di WordPress o all'indirizzo scelto in Personalizza → Privacy; si può nascondere (mai renderla facoltativa). La domanda di iscrizione usa la stessa informativa se lo shortcode non ne indica un'altra.

= 1.1.1 =
* Moduli (contatti, domanda, adesione): ricaricando la pagina dopo un invio non si rimanda più il messaggio (la pagina si ricarica da sola con la conferma, Post/Redirect/Get); ogni modulo aperto si invia una volta sola (gettone monouso, anche contro i programmi che rimandano lo stesso modulo); al massimo 5 invii all'ora per modulo da uno stesso indirizzo IP (filtro ga_limite_invii). Spiegato nella Guida.

= 1.1.0 =
* Scheda Personalizza: testi dei moduli contatti, domanda e adesione (introduzione, nota, pulsante, messaggio dopo l'invio); campi facoltativi facoltativi, obbligatori o nascosti (controllati anche dal server); colore principale, larghezza dei campi, riquadro; avvisi email alla segreteria e ricevuta a chi scrive, senza i dati inviati; organi da non mostrare e formato dell'organigramma (elenco o tabella).
* Scheda Guida: stato del plugin (collegamento, aggiornamenti, cron, coda), primi passi, tabella dei moduli con esempi da copiare e permessi richiesti, pagine che usano il plugin, eventi, riservatezza, problemi frequenti, agganci per il codice.
* Shortcode e blocchi: [ga_eventi adesione="no" descrizione="no"], [ga_organigramma organi="…" formato="elenco|tabella"].
* Per gli sviluppatori: filtri ga_html e ga_html_<nome> (anche sui blocchi), ga_testo, ga_campo; azione ga_invio_riuscito.
* Elenco dei plugin: collegamenti «Impostazioni» e «Guida».

= 1.0.0 =
* Progetto a sé stante (repository ga-connettore-wp, versioni proprie): nessuna modifica di funzionamento rispetto alla 0.3.0; aggiornando dalla 0.x impostazioni, chiavi e abbinamento restano.

= 0.3.0 =
* Foto di un cimelio: [ga_foto_cimelio id="c-…" didascalia="si|no|testo" allinea="sinistra|centro|destra" collegamento="foto|nessuno|indirizzo"] e blocco «Foto di un cimelio» per mettere in una pagina proprio quella foto; nelle impostazioni l'elenco delle foto disponibili con lo shortcode da copiare.
* Catalogo dei cimeli (ambito «cimeli:lettura», modulo Cimeli del gestionale): shortcode e blocchi [ga_cimeli categoria="…"] (elenco per categoria; con ?cimelio=… la scheda) e [ga_cimelio id="…"] (una scheda in una pagina). Solo i dati pubblicati; le foto si copiano in wp-content/uploads/gestione-associazione/cimeli e si tolgono quando non sono più pubblicate.

= 0.2.0 =
* Calendario degli eventi proprio: tipo di contenuto «Evento», archivio con viste elenco, mese e giorno, pagina dell'evento con data, luogo, mappa, posti e adesione, iCal (feed e singolo evento), Google Calendar, schema.org/Event, blocchi «Calendario degli eventi» e «Prossimi eventi», aggancio ga_evento_sincronizzato. Modalità scelta nelle impostazioni (calendario, articoli o nessuno).

= 0.1.2 =
* Articoli degli eventi: aggiornando il titolo dal cron non si tolgono più dal testo del redattore video incorporati, iframe e altro HTML consentito solo agli amministratori.

= 0.1.1 =
* Coda degli invii: una voce per invio (prima un invio arrivato mentre il cron svuotava la coda poteva andare perso); attesa crescente fino a 6 ore per 7 giorni; gli errori transitori (collegamento sospeso, orologio, richiesta gemella in corso, risposte non verificabili del proxy) si ritentano; ciò che non si consegna resta «non consegnato» nelle impostazioni, da rimettere in coda o eliminare, mai scartato in silenzio.
* Adesione agli eventi: dopo un invio riuscito o messo in coda non compare più un errore (che portava a rimandarla e a doppioni).
* Articoli degli eventi: un articolo cestinato o eliminato dal redattore non viene ricreato; titolo come testo semplice; niente doppioni se cron e «Aggiorna ora» lavorano insieme.
* Anti-spam: il gettone del modulo si rinnova al caricamento della pagina, così i moduli funzionano anche con la cache di pagina.

= 0.1.0 =
* Prima versione: abbinamento, domanda, contatti, eventi e adesioni, articoli degli eventi, organigramma, verifica della tessera, coda cifrata.
