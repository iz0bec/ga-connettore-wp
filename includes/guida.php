<?php
/**
 * Progetto:    Gestione Associazione - connettore WordPress
 * Autore:      Bartolomeo Santoro aka IZ0BEC
 * Email:       info@iz0bec.info
 * Descrizione: Scheda «Guida» delle impostazioni: stato del plugin (collegamento, aggiornamenti,
 *              coda, cron), primi passi, moduli con shortcode ed esempi da copiare, pagine del
 *              sito che li usano, eventi, riservatezza, problemi frequenti, agganci per il codice.
 * Licenza:     CC0 1.0 Universal (pubblico dominio)
 * SPDX-License-Identifier: CC0-1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GA_Guida {

	private static function scheda( string $nome ): string {
		return esc_url( admin_url( 'options-general.php?page=' . GA_Amministrazione::PAGINA . '&scheda=' . $nome ) );
	}

	private static function riga_stato( bool $ok, string $testo, string $consiglio = '' ): string {
		return '<li><span class="dashicons ' . ( $ok ? 'dashicons-yes-alt ga-ok-i' : 'dashicons-warning ga-no-i' ) . '"></span> ' . esc_html( $testo )
			. ( '' !== $consiglio && ! $ok ? '<br><small>' . esc_html( $consiglio ) . '</small>' : '' ) . '</li>';
	}

	/** Stato attuale, letto senza chiamare il gestionale. */
	private static function stato(): string {
		$h      = '<ul class="ga-stato">';
		$colleg = GA_Connettore::abbinato();
		$h     .= self::riga_stato( $colleg, $colleg ? __( 'Il sito è collegato al gestionale.', 'gestione-associazione' ) : __( 'Il sito non è ancora collegato al gestionale.', 'gestione-associazione' ),
			__( 'Seguite il passo 1 qui sotto.', 'gestione-associazione' ) );
		if ( $colleg ) {
			$cache = get_option( GA_Eventi::CACHE, array() );
			$letto = (int) ( $cache['letto_il'] ?? 0 );
			$h    .= self::riga_stato( $letto > time() - 2 * HOUR_IN_SECONDS,
				$letto ? sprintf( __( 'Eventi e organigramma letti dal gestionale il %s.', 'gestione-associazione' ), wp_date( 'd/m/Y H:i', $letto ) ) : __( 'Eventi e organigramma non ancora letti.', 'gestione-associazione' ),
				__( 'Si aggiornano da soli ogni 15 minuti; nella scheda Collegamento c\'è «Aggiorna ora».', 'gestione-associazione' ) );
			$errore = get_option( 'ga_ultimo_errore' );
			if ( $errore ) {
				$h .= self::riga_stato( false, sprintf( __( 'Ultimo aggiornamento non riuscito: %s', 'gestione-associazione' ), $errore['errore'] ?? '' ),
					__( 'Usate «Prova il collegamento» nella scheda Collegamento: dice se il problema è la firma, l\'orologio o il collegamento revocato.', 'gestione-associazione' ) );
			}
		}
		$prossimo = wp_next_scheduled( 'ga_periodico' );
		$h       .= self::riga_stato( $prossimo && $prossimo > time() - HOUR_IN_SECONDS,
			$prossimo ? sprintf( __( 'Lavori periodici programmati (prossimo: %s).', 'gestione-associazione' ), wp_date( 'd/m/Y H:i', $prossimo ) ) : __( 'Lavori periodici non programmati.', 'gestione-associazione' ),
			__( 'Il cron di WordPress non sta girando: parte solo con le visite al sito o con un cron di sistema (vedi «Problemi frequenti»). Disattivare e riattivare il plugin lo riprogramma.', 'gestione-associazione' ) );
		$coda     = GA_Connettore::coda();
		$sospesi  = count( array_filter( $coda, fn( $v ) => ! empty( $v['sospeso'] ) ) );
		$h       .= self::riga_stato( 0 === $sospesi,
			$coda ? sprintf( _n( '%d invio in coda.', '%d invii in coda.', count( $coda ), 'gestione-associazione' ), count( $coda ) ) : __( 'Nessun invio in coda.', 'gestione-associazione' ),
			__( 'Alcuni invii non sono stati consegnati: guardate «Invii in coda» nella scheda Collegamento.', 'gestione-associazione' ) );
		return $h . '</ul>';
	}

	/** Pagine e articoli che contengono shortcode o blocchi del plugin. */
	private static function pagine(): string {
		global $wpdb;
		$righe = $wpdb->get_results( $wpdb->prepare(
			"SELECT ID, post_title, post_type, post_status FROM {$wpdb->posts} WHERE post_status IN ('publish','draft','pending','private','future') AND post_type NOT IN ('revision', %s) AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY post_type, post_title LIMIT 50",
			GA_Calendario::TIPO, '%' . $wpdb->esc_like( '[ga_' ) . '%', '%' . $wpdb->esc_like( 'wp:gestione-associazione/' ) . '%'
		) );
		if ( ! $righe ) {
			return '<p>' . esc_html__( 'Nessuna pagina usa ancora i moduli del plugin.', 'gestione-associazione' ) . '</p>';
		}
		$h = '<ul class="ul-disc">';
		foreach ( $righe as $r ) {
			$tipo = get_post_type_object( $r->post_type );
			$h   .= '<li><a href="' . esc_url( (string) get_edit_post_link( (int) $r->ID ) ) . '">' . esc_html( '' !== $r->post_title ? $r->post_title : '#' . $r->ID ) . '</a> <small>(' . esc_html( ( $tipo ? $tipo->labels->singular_name : $r->post_type ) . ', ' . $r->post_status ) . ')</small>'
				. ( 'publish' === $r->post_status ? ' · <a href="' . esc_url( (string) get_permalink( (int) $r->ID ) ) . '" target="_blank">' . esc_html__( 'vedi', 'gestione-associazione' ) . '</a>' : '' ) . '</li>';
		}
		return $h . '</ul>';
	}

	/** Tabella dei moduli: cosa fa, blocco, shortcode d'esempio, opzioni, permesso richiesto. */
	private static function moduli(): string {
		$elenco = array(
			array( __( 'Modulo contatti', 'gestione-associazione' ), __( 'Il messaggio arriva nel gestionale fra la posta da protocollare.', 'gestione-associazione' ), '[ga_contatti]', '', 'contatti:scrittura' ),
			array( __( 'Domanda di iscrizione', 'gestione-associazione' ), __( 'La domanda arriva nel gestionale e la esamina il consiglio direttivo.', 'gestione-associazione' ), '[ga_domanda statuto="https://…/statuto.pdf" informativa="https://…/privacy/"]', __( 'statuto e informativa: indirizzi dei documenti collegati alle caselle; sezione: codice della sezione a cui va la domanda.', 'gestione-associazione' ), 'domande:scrittura' ),
			array( __( 'Eventi con adesione', 'gestione-associazione' ), __( 'Elenco degli eventi pubblici con il modulo per aderire e i posti liberi.', 'gestione-associazione' ), '[ga_eventi quanti="5"]', __( 'quanti; adesione="no" per non mostrare il modulo; descrizione="no" per un elenco breve.', 'gestione-associazione' ), 'eventi:lettura, adesioni:scrittura' ),
			array( __( 'Calendario', 'gestione-associazione' ), __( 'Calendario degli eventi del sito (solo con la modalità «Calendario»).', 'gestione-associazione' ), '[ga_calendario vista="mese"]', __( 'vista: lista, mese o giorno; quanti.', 'gestione-associazione' ), 'eventi:lettura' ),
			array( __( 'Prossimi eventi', 'gestione-associazione' ), __( 'Pochi eventi in arrivo, adatto a una barra laterale o alla home.', 'gestione-associazione' ), '[ga_prossimi_eventi quanti="3"]', __( 'quanti.', 'gestione-associazione' ), 'eventi:lettura' ),
			array( __( 'Organigramma', 'gestione-associazione' ), __( 'Le cariche in corso (solo ruolo e nome).', 'gestione-associazione' ), '[ga_organigramma formato="tabella"]', __( 'sezione: codice della sezione (vuoto = l\'ente); organi="Consiglio direttivo" per mostrarne solo alcuni; formato: elenco o tabella.', 'gestione-associazione' ), 'organigramma:lettura' ),
			array( __( 'Verifica della tessera', 'gestione-associazione' ), __( 'Chiunque può controllare se una tessera è valida dal codice del QR.', 'gestione-associazione' ), '[ga_verifica_tessera]', '', 'tessere:verifica' ),
			array( __( 'Catalogo dei cimeli', 'gestione-associazione' ), __( 'Schede dei cimeli pubblicati nel gestionale.', 'gestione-associazione' ), '[ga_cimeli]', __( 'categoria; [ga_cimelio id="…"] per una scheda sola; [ga_foto_cimelio id="c-…"] per una foto (i codici sono nella scheda Collegamento).', 'gestione-associazione' ), 'cimeli:lettura' ),
		);
		$h = '<table class="widefat striped ga-guida-moduli"><thead><tr><th>' . esc_html__( 'Modulo', 'gestione-associazione' ) . '</th><th>' . esc_html__( 'Esempio da copiare', 'gestione-associazione' ) . '</th><th>' . esc_html__( 'Opzioni', 'gestione-associazione' ) . '</th><th>' . esc_html__( 'Permesso nel gestionale', 'gestione-associazione' ) . '</th></tr></thead><tbody>';
		foreach ( $elenco as list( $nome, $descr, $esempio, $opzioni, $ambito ) ) {
			$h .= '<tr><td><strong>' . esc_html( $nome ) . '</strong><br><small>' . esc_html( $descr ) . '</small></td><td><code class="ga-copia">' . esc_html( $esempio ) . '</code></td><td><small>' . esc_html( $opzioni ) . '</small></td><td><small><code>' . esc_html( $ambito ) . '</code></small></td></tr>';
		}
		return $h . '</tbody></table>';
	}

	private static function p( string $testo ): string {
		return '<p>' . esc_html( $testo ) . '</p>';
	}

	private static function passi( array $passi ): string {
		return '<ol>' . implode( '', array_map( fn( $p ) => '<li>' . esc_html( $p ) . '</li>', $passi ) ) . '</ol>';
	}

	public static function mostra(): void {
		$h  = '<div class="ga-guida">';
		$h .= '<h2>' . esc_html__( 'Come sta il plugin', 'gestione-associazione' ) . '</h2>' . self::stato();

		$h .= '<h2>' . esc_html__( '1. Collegare il sito al gestionale', 'gestione-associazione' ) . '</h2>';
		$h .= self::passi( array(
			__( 'Nel gestionale, in Sistema → Collegamenti, l\'amministratore crea un invito per un\'«integrazione esterna» e sceglie i permessi (ambiti): solo quelli dei moduli che userete (vedi la tabella al punto 2).', 'gestione-associazione' ),
			__( 'Vi comunica l\'indirizzo del gestionale e il codice d\'invito, valido 24 ore e usabile una volta sola.', 'gestione-associazione' ),
			__( 'Qui, nella scheda Collegamento, scrivete indirizzo e codice e premete «Abbina».', 'gestione-associazione' ),
			__( 'Confrontate l\'impronta mostrata qui con quella del gestionale, per telefono o di persona: se coincidono, l\'amministratore del gestionale attiva il collegamento.', 'gestione-associazione' ),
			__( 'Premete «Prova il collegamento»: deve rispondere «Firma valida» e «collegamento attiva», con i permessi scelti.', 'gestione-associazione' ),
		) );

		$h .= '<h2>' . esc_html__( '2. Mettere i moduli nelle pagine', 'gestione-associazione' ) . '</h2>';
		$h .= self::p( __( 'Con l\'editor a blocchi: aprite la pagina, premete «+» e cercate il nome del modulo (es. «Modulo contatti»): i blocchi del plugin mostrano l\'anteprima e hanno le opzioni nella colonna a destra. Con l\'editor classico, o in un widget «Shortcode», incollate lo shortcode della tabella (un clic lo seleziona tutto).', 'gestione-associazione' ) );
		$h .= self::moduli();
		$h .= self::p( __( 'Un modulo usato senza il permesso corrispondente non riceve dati: il gestionale risponde «permesso negato». Chiedete all\'amministratore del gestionale di aggiungere l\'ambito al collegamento.', 'gestione-associazione' ) );
		$h .= '<h3>' . esc_html__( 'Pagine che usano già il plugin', 'gestione-associazione' ) . '</h3>' . self::pagine();

		$h .= '<h2>' . esc_html__( '3. Personalizzare', 'gestione-associazione' ) . '</h2>';
		$h .= '<p>' . wp_kses( sprintf( __( 'Nella scheda <a href="%s">Personalizza</a> si cambiano i testi dei moduli (introduzione, nota, pulsante, messaggio di conferma), si rendono obbligatori o si nascondono i campi facoltativi, si sceglie un colore, si attivano gli avvisi via email e si decide quali organi mostrare. Le opzioni di una singola pagina (quanti eventi, quali organi, formato) si mettono invece nello shortcode o nel blocco.', 'gestione-associazione' ), self::scheda( 'personalizza' ) ), array( 'a' => array( 'href' => array() ) ) ) . '</p>';

		$h .= '<h2>' . esc_html__( '4. Gli eventi sul sito', 'gestione-associazione' ) . '</h2>';
		$h .= self::p( __( 'Nel gestionale, sull\'evento, spuntate «pubblica sui siti collegati» (serve anche il modulo pubblico dell\'evento). Entro 15 minuti l\'evento arriva sul sito nella modalità scelta nella scheda Collegamento:', 'gestione-associazione' ) );
		$h .= '<ul class="ul-disc"><li>' . esc_html__( 'Calendario: ogni evento ha la sua pagina, con l\'elenco, la vista del mese e del giorno e l\'abbonamento iCal per i telefoni.', 'gestione-associazione' ) . '</li><li>'
			. esc_html__( 'Articoli: ogni evento diventa un articolo del blog (in bozza, se scelto), da completare con testo e foto.', 'gestione-associazione' ) . '</li><li>'
			. esc_html__( 'Nessuno: niente pagine automatiche; gli eventi si mostrano solo dove mettete [ga_eventi] o [ga_prossimi_eventi]. Adatto se il sito usa già un altro calendario.', 'gestione-associazione' ) . '</li></ul>';
		$h .= self::p( __( 'Data, luogo, posti e adesioni restano sempre quelli del gestionale; testo e foto aggiunti sul sito non vengono toccati. Un evento annullato resta visibile con «ANNULLATO» e non viene mai cancellato.', 'gestione-associazione' ) );
		$h .= self::p( __( 'Locandina e documenti: se nel gestionale l\'evento ha una locandina (immagine) o dei PDF (programma, brochure), il sito li copia e li mostra nella pagina dell\'evento, con i PDF da scaricare sotto «Programma e documenti». La locandina diventa anche l\'immagine in evidenza della pagina o dell\'articolo, a meno che non ne abbiate scelta un\'altra voi: quella non viene toccata. Se la locandina cambia o viene tolta nel gestionale, sul sito cambia o sparisce al successivo aggiornamento. Qualunque sia la dimensione dell\'immagine, sul sito non supera la larghezza scelta in Personalizza → Aspetto (400 pixel se non cambiata; negli elenchi la metà). Serve il gestionale dalla versione 1.21.', 'gestione-associazione' ) );

		$h .= '<h2>' . esc_html__( 'Riservatezza', 'gestione-associazione' ) . '</h2>';
		$h .= self::p( __( 'I moduli contatti e adesione chiedono di dichiarare di aver letto l\'informativa sulla privacy (casella obbligatoria, collegata alla pagina privacy di WordPress o all\'indirizzo scelto in Personalizza); la domanda di iscrizione chiede anche il consenso al trattamento. La casella si può nascondere in Personalizza se l\'informativa è già mostrata in altro modo.', 'gestione-associazione' ) );
		$h .= self::p( __( 'I dati scritti nei moduli partono subito cifrati verso il gestionale: il sito non li conserva e non li può leggere. Se il gestionale non risponde, l\'invio resta in coda cifrato e riparte da solo. Gli avvisi via email dicono solo che è arrivato qualcosa, senza i dati. Le pagine mostrano solo ciò che il gestionale rende pubblico (cariche, eventi, cimeli pubblicati).', 'gestione-associazione' ) );

		$h .= '<h2>' . esc_html__( 'Problemi frequenti', 'gestione-associazione' ) . '</h2><dl class="ga-faq">';
		$faq = array(
			__( 'Al posto del modulo compare «il sito non è collegato»', 'gestione-associazione' ) => __( 'Lo vedono solo gli amministratori; i visitatori non vedono nulla. Completate il collegamento (punto 1).', 'gestione-associazione' ),
			__( '«Modulo scaduto» o «Invio troppo rapido»', 'gestione-associazione' ) => __( 'È la protezione dallo spam: il modulo vale da 4 secondi a 3 ore dopo l\'apertura della pagina. Basta ricaricare la pagina.', 'gestione-associazione' ),
			__( 'Gli eventi non compaiono', 'gestione-associazione' ) => __( 'Controllate che l\'evento sia pubblico e segnato «pubblica sui siti collegati», poi premete «Aggiorna ora» nella scheda Collegamento. Se l\'aggiornamento automatico è fermo, vedete la voce sul cron.', 'gestione-associazione' ),
			__( 'Il cron di WordPress non gira', 'gestione-associazione' ) => __( 'WordPress esegue i lavori periodici solo quando qualcuno visita il sito, chiamando sé stesso. Se il server non riesce a raggiungere il proprio indirizzo (proxy, rete interna) o le visite sono poche, chiedete di aggiungere un cron di sistema che ogni 5 minuti richiami wp-cron.php.', 'gestione-associazione' ),
			__( '«Firma non valida» o scarto dell\'orologio', 'gestione-associazione' ) => __( 'Il gestionale rifiuta le richieste se l\'orologio del server del sito è sbagliato di più di qualche minuto: va sincronizzato (NTP) dal fornitore del server.', 'gestione-associazione' ),
			__( '«Questo modulo è già stato inviato» o «limite di invii»', 'gestione-associazione' ) => __( 'Protezione dai doppioni e dallo spam: ogni modulo aperto si invia una volta sola (dopo l\'invio la pagina si ricarica da sola, quindi ricaricarla non rimanda nulla) e da una stessa email si accettano al massimo gli invii al giorno scelti in Personalizza → Protezione dallo spam (5 se non cambiato; per le adesioni il conto è per evento), da uno stesso indirizzo IP il numero scelto lì (di base 5 volte tanto). Per un nuovo messaggio basta ricaricare la pagina, entro il limite.', 'gestione-associazione' ),
			__( '«Controparte revocata»', 'gestione-associazione' ) => __( 'Il collegamento è stato revocato nel gestionale: serve un nuovo invito. Nella scheda Collegamento togliete il collegamento e rifate l\'abbinamento.', 'gestione-associazione' ),
			__( 'Il modulo mostra dati vecchi o non si invia con la cache attiva', 'gestione-associazione' ) => __( 'Il plugin rinnova da solo il codice anti-spam al caricamento della pagina, quindi regge la cache di pagina; se usate un plugin di cache che blocca il JavaScript, escludete le pagine con i moduli.', 'gestione-associazione' ),
		);
		foreach ( $faq as $domanda => $risposta ) {
			$h .= '<dt>' . esc_html( $domanda ) . '</dt><dd>' . esc_html( $risposta ) . '</dd>';
		}
		$h .= '</dl>';

		$h .= '<h2>' . esc_html__( 'Per chi sviluppa il tema', 'gestione-associazione' ) . '</h2>';
		$h .= self::p( __( 'Classi CSS principali: .ga-modulo (tutti i moduli), .ga-contatti, .ga-domanda, .ga-adesione, .ga-intro, .ga-nota, .ga-avviso .ga-ok / .ga-errore, .ga-eventi, .ga-evento, .ga-annullato, .ga-organigramma, .ga-organo, .ga-ruolo, .ga-calendario, .ga-cal-elenco, .ga-scheda-evento, .ga-locandina, .ga-documenti.', 'gestione-associazione' ) );
		$h .= '<table class="widefat striped"><tbody>';
		foreach ( array(
			array( '[ga_link_evento uuid="…" testo="…"]', __( 'Riquadro con data, luogo, stato e pulsante verso la pagina di un evento del calendario (lo mette l\'articolo di presentazione).', 'gestione-associazione' ) ),
			array( "add_filter( 'ga_html', fn( \$html, \$nome, \$attributi ) => \$html, 10, 3 );", __( 'HTML di ogni modulo (anche ga_html_contatti, ga_html_eventi, …): per avvolgerlo, cambiarlo o sostituirlo.', 'gestione-associazione' ) ),
			array( "add_filter( 'ga_testo', fn( \$testo, \$modulo, \$chiave ) => \$testo, 10, 3 );", __( 'Testi dei moduli (intro, nota, pulsante, conferma), dopo quelli della scheda Personalizza.', 'gestione-associazione' ) ),
			array( "add_filter( 'ga_campo', fn( \$stato, \$modulo, \$campo ) => \$stato, 10, 3 );", __( 'Stato di un campo regolabile: facoltativo, obbligatorio o nascosto.', 'gestione-associazione' ) ),
			array( "add_filter( 'ga_limite_invii', fn( \$limite, \$modulo ) => 5, 10, 2 );", __( 'Invii accettati in 24 ore per modulo da una stessa persona (IP o email), dopo la scelta in Personalizza (0 = nessun limite).', 'gestione-associazione' ) ),
			array( "add_action( 'ga_invio_riuscito', fn( \$modulo, \$in_coda ) => null, 10, 2 );", __( 'Dopo ogni invio riuscito (senza i dati, che restano cifrati).', 'gestione-associazione' ) ),
			array( "add_action( 'ga_evento_sincronizzato', fn( \$post_id, \$evento, \$come ) => null, 10, 3 );", __( 'Dopo la creazione o l\'aggiornamento di un evento del calendario.', 'gestione-associazione' ) ),
		) as list( $codice, $descr ) ) {
			$h .= '<tr><td><code class="ga-copia">' . esc_html( $codice ) . '</code></td><td>' . esc_html( $descr ) . '</td></tr>';
		}
		$h .= '</tbody></table>';
		$h .= '<p class="description">' . esc_html( sprintf( __( 'Gestione Associazione %s · codice libero (CC0) su github.com/iz0bec/ga-connettore-wp', 'gestione-associazione' ), GA_VERSIONE ) ) . '</p>';
		$h .= '</div><style>.ga-guida{max-width:72em}.ga-guida h2{margin-top:2em}.ga-stato{list-style:none;margin-left:0}.ga-stato li{margin:.4em 0}.ga-ok-i{color:#2e7d32}.ga-no-i{color:#d63638}.ga-copia{user-select:all;white-space:pre-wrap;word-break:break-word}.ga-guida-moduli td{vertical-align:top}.ga-faq dt{font-weight:600;margin-top:1em}.ga-faq dd{margin-left:1.5em}</style>';
		echo $h;  // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
	}
}
