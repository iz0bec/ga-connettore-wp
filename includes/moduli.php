<?php
/**
 * Progetto:    Gestione Associazione - connettore WordPress
 * Autore:      Bartolomeo Santoro aka IZ0BEC
 * Email:       info@iz0bec.info
 * Descrizione: Moduli sul sito (shortcode e blocchi): domanda di iscrizione, modulo contatti,
 *              eventi con adesione, organigramma, verifica della tessera. I dati personali
 *              partono subito cifrati verso il gestionale e non restano nel sito; anti-spam con
 *              campo nascosto e tempo minimo di compilazione, senza servizi esterni; il gettone
 *              col tempo si rinnova al caricamento della pagina (REST), così regge la cache di pagina.
 *              Contro i doppioni: ogni modulo aperto si invia una volta sola (gettone monouso), dopo
 *              l'invio la pagina si ricarica (Post/Redirect/Get) e c'è un limite di invii per IP.
 * Licenza:     CC0 1.0 Universal (pubblico dominio)
 * SPDX-License-Identifier: CC0-1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GA_Moduli {

	const SECONDI_MINIMI = 4;
	const ORE_MASSIME    = 3;
	const MODULI         = array( 'domanda', 'contatti', 'adesione' );

	/** Esito dell'invio in corso (stessa richiesta: i campi restano compilati se c'è un errore). */
	private static $esito = array();

	public static function avvia(): void {
		foreach ( array( 'domanda', 'contatti', 'eventi', 'organigramma', 'verifica_tessera' ) as $nome ) {
			add_shortcode( 'ga_' . $nome, array( __CLASS__, 'mostra_' . $nome ) );
		}
		add_action( 'init', array( __CLASS__, 'ricevi' ) );
		add_action( 'init', array( __CLASS__, 'dopo_invio' ) );
		add_action( 'wp_enqueue_scripts', function () {
			wp_register_style( 'gestione-associazione', GA_URL . 'assets/stile.css', array(), GA_VERSIONE );
			wp_add_inline_style( 'gestione-associazione', GA_Personalizza::css() );
			wp_register_script( 'gestione-associazione-moduli', GA_URL . 'assets/moduli.js', array(), GA_VERSIONE, true );
		} );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'gestione-associazione/v1', '/gettone', array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array( 'modulo' => array( 'required' => true, 'type' => 'string', 'enum' => self::MODULI ) ),
				'callback'            => function ( WP_REST_Request $richiesta ) {
					$risposta = new WP_REST_Response( array( 't' => self::gettone( $richiesta['modulo'] ) ) );
					$risposta->header( 'Cache-Control', 'no-store, max-age=0' );
					return $risposta;
				},
			) );
		} );
	}

	// --- anti-spam -----------------------------------------------------------------------------

	/** Ora di presentazione del modulo, firmata: «ora|firma». */
	private static function gettone( string $modulo ): string {
		$t = time();
		return $t . '|' . wp_hash( $modulo . '|' . $t, 'nonce' );
	}

	private static function campi_controllo( string $modulo ): string {
		return '<input type="hidden" name="ga_modulo" value="' . esc_attr( $modulo ) . '">'
			. '<input type="hidden" name="ga_t" value="' . esc_attr( self::gettone( $modulo ) ) . '">'
			. '<p class="ga-nascosto" aria-hidden="true"><label>' . esc_html__( 'Lasciare vuoto', 'gestione-associazione' )
			. ' <input type="text" name="ga_sito_web" value="" tabindex="-1" autocomplete="off"></label></p>';
	}

	private static function controlla_spam( string $modulo ): ?string {
		if ( ! empty( $_POST['ga_sito_web'] ) ) {
			return __( 'Invio non accettato.', 'gestione-associazione' );
		}
		$parti = explode( '|', sanitize_text_field( wp_unslash( $_POST['ga_t'] ?? '' ) ) );
		if ( count( $parti ) !== 2 || ! hash_equals( wp_hash( $modulo . '|' . $parti[0], 'nonce' ), $parti[1] ) ) {
			return __( 'Modulo scaduto: ricaricare la pagina e riprovare.', 'gestione-associazione' );
		}
		$trascorsi = time() - (int) $parti[0];
		if ( $trascorsi < self::SECONDI_MINIMI ) {
			return __( 'Invio troppo rapido: controllare i dati e riprovare.', 'gestione-associazione' );
		}
		if ( $trascorsi > self::ORE_MASSIME * HOUR_IN_SECONDS ) {
			return __( 'Modulo scaduto: ricaricare la pagina e riprovare.', 'gestione-associazione' );
		}
		return null;
	}

	private static function campo( string $nome, int $massimo = 200 ): string {
		$valore = sanitize_textarea_field( wp_unslash( $_POST[ $nome ] ?? '' ) );
		return mb_substr( trim( $valore ), 0, $massimo );
	}

	/** Campo regolabile: vuoto se nascosto; errore se obbligatorio e mancante (null = tutto bene). */
	private static function regolabile( string $modulo, string $campo, string $valore ): array {
		$stato = GA_Personalizza::stato_campo( $modulo, $campo );
		if ( 'nascosto' === $stato ) {
			return array( '', null );
		}
		if ( 'obbligatorio' === $stato && '' === trim( $valore ) ) {
			$etichetta = GA_Personalizza::campi_regolabili()[ $modulo ][ $campo ] ?? $campo;
			return array( '', sprintf( __( 'Il campo «%s» è obbligatorio.', 'gestione-associazione' ), $etichetta ) );
		}
		return array( $valore, null );
	}

	/** Applica gli stati dei campi regolabili ai dati: toglie i nascosti, controlla gli obbligatori. */
	private static function applica_campi( string $modulo, array $dati ): ?string {
		foreach ( array_keys( GA_Personalizza::campi_regolabili()[ $modulo ] ?? array() ) as $campo ) {
			if ( 'consenso_immagini' === $campo || 'privacy' === $campo ) {
				continue;
			}
			list( $valore, $errore ) = self::regolabile( $modulo, $campo, (string) ( $dati[ $campo ] ?? '' ) );
			if ( $errore ) {
				return $errore;
			}
			$dati[ $campo ] = $valore;
		}
		return null;
	}

	/** Presa visione dell'informativa (contatti, adesione): solo controllata qui, non va al gestionale. */
	private static function controlla_privacy( string $modulo ): ?string {
		if ( 'obbligatorio' === GA_Personalizza::stato_campo( $modulo, 'privacy' ) && empty( $_POST['ga_privacy'] ) ) {
			return __( 'Per inviare occorre dichiarare di aver letto l\'informativa sulla privacy.', 'gestione-associazione' );
		}
		return null;
	}

	/** Casella dell'informativa, con il collegamento alla pagina (se c'è). */
	private static function casella_privacy( string $modulo ): string {
		if ( 'nascosto' === GA_Personalizza::stato_campo( $modulo, 'privacy' ) ) {
			return '';
		}
		$url   = GA_Personalizza::informativa();
		$testo = esc_html__( 'l\'informativa sulla privacy', 'gestione-associazione' );
		$testo = '' !== $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $testo . '</a>' : $testo;
		return '<p class="ga-privacy"><label><input type="checkbox" name="ga_privacy" value="1" required' . checked( ! empty( $_POST['ga_privacy'] ), true, false ) . '> '
			. sprintf( esc_html__( 'Ho letto %s *', 'gestione-associazione' ), $testo ) . '</label></p>';
	}

	private static function valore( string $nome ): string {
		return esc_attr( isset( $_POST[ $nome ] ) ? sanitize_text_field( wp_unslash( $_POST[ $nome ] ) ) : '' );
	}

	// --- ricezione degli invii ------------------------------------------------------------------

	public static function ricevi(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['ga_modulo'] ) ) {
			return;
		}
		$modulo = sanitize_key( wp_unslash( $_POST['ga_modulo'] ) );
		if ( ! in_array( $modulo, self::MODULI, true ) ) {
			return;
		}
		$errore = self::controlla_spam( $modulo ) ?? self::controlla_limite( $modulo );
		if ( $errore ) {
			self::$esito[ $modulo ] = array( 'errore' => $errore );
			return;
		}
		// gettone monouso: lo stesso modulo (anche rimandato dal browser o da un programma) passa una volta sola
		$gettone = 'gettone_' . md5( sanitize_text_field( wp_unslash( $_POST['ga_t'] ?? '' ) ) );
		if ( ! GA_Connettore::blocca( $gettone, self::ORE_MASSIME * HOUR_IN_SECONDS + MINUTE_IN_SECONDS ) ) {
			self::$esito[ $modulo ] = array( 'errore' => __( 'Questo modulo è già stato inviato. Per un nuovo messaggio ricaricate la pagina.', 'gestione-associazione' ) );
			return;
		}
		try {
			switch ( $modulo ) {
				case 'domanda':
					$esito = self::invia_domanda();
					break;
				case 'contatti':
					$esito = self::invia_contatto();
					break;
				case 'adesione':
					$esito = self::invia_adesione();
					break;
				default:
					return;
			}
		} catch ( GA_Errore_Connettore $e ) {
			$esito = array( 'errore' => $e->getMessage() );
		} catch ( Throwable $e ) {
			$esito = array( 'errore' => __( 'Invio non riuscito: riprovare più tardi.', 'gestione-associazione' ) );
		}
		if ( ! isset( $esito['ok'] ) ) {
			GA_Connettore::sblocca( $gettone );  // dati da correggere: lo stesso modulo si può rimandare
			self::$esito[ $modulo ] = $esito;
			return;
		}
		self::conta_invio( $modulo );
		self::pulisci_gettoni();
		// Post/Redirect/Get: ricaricare la pagina non rimanda il modulo
		$indirizzo = remove_query_arg( array( 'ga_inviato', 'ga_coda', 'ga_evento' ), wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) );
		$extra     = array( 'ga_inviato' => $modulo );
		if ( ! empty( $esito['coda'] ) ) {
			$extra['ga_coda'] = 1;
		}
		if ( ! empty( $esito['evento'] ) ) {
			$extra['ga_evento'] = $esito['evento'];
		}
		$ancora = 'adesione' === $modulo && ! empty( $esito['evento'] ) ? '#ga-evento-' . $esito['evento'] : '#ga-esito-' . $modulo;
		if ( wp_safe_redirect( add_query_arg( $extra, $indirizzo ) . $ancora, 303 ) ) {
			exit;
		}
		self::$esito[ $modulo ] = $esito;
	}

	/** Dopo il reindirizzamento: il messaggio di conferma al posto del modulo. */
	public static function dopo_invio(): void {
		$modulo = sanitize_key( wp_unslash( $_GET['ga_inviato'] ?? '' ) );
		if ( '' === $modulo || ! in_array( $modulo, self::MODULI, true ) || 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$esito = array( 'ok' => ! empty( $_GET['ga_coda'] ) ? self::testo_coda() : GA_Personalizza::testo( $modulo, 'conferma' ) );
		$evento = sanitize_text_field( wp_unslash( $_GET['ga_evento'] ?? '' ) );
		if ( preg_match( '/^[0-9a-f-]{36}$/', $evento ) ) {
			$esito['evento'] = $evento;
		}
		self::$esito[ $modulo ] = $esito;
	}

	private static function testo_coda(): string {
		return __( 'Ricevuto. Il gestionale ora non può riceverlo: il messaggio è conservato cifrato e verrà consegnato appena possibile.', 'gestione-associazione' );
	}

	// --- limite di invii per indirizzo -----------------------------------------------------------

	/**
	 * Contatori degli invii riusciti nelle ultime 24 ore, per email (chi cambia rete non aggira il
	 * limite) e per indirizzo IP (limite più largo, per chi non scrive l'email o la cambia ogni volta).
	 * Solo impronte: né IP né email restano leggibili sul sito.
	 */
	private static function chiavi_limite( string $modulo ): array {
		if ( 'adesione' === $modulo ) {  // il limite vale per ciascun evento: ci si può iscrivere a più eventi
			$modulo .= '|' . sanitize_text_field( wp_unslash( $_POST['ga_evento'] ?? '' ) );
		}
		// [chiave => moltiplicatore del limite]: l'IP è condiviso da famiglie, uffici e operatori mobili,
		// quindi per l'IP vale un limite più largo (Personalizza; di base 5 volte, almeno 5) che ferma solo le raffiche
		$chiavi = array( 'ga_invii_' . md5( $modulo . '|ip|' . sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ) ) => 'ip' );
		$email  = strtolower( sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ) );
		if ( '' !== $email ) {
			$chiavi[ 'ga_invii_' . md5( $modulo . '|email|' . wp_hash( $email ) ) ] = 'email';
		}
		return $chiavi;
	}

	private static function controlla_limite( string $modulo ): ?string {
		$limite = (int) apply_filters( 'ga_limite_invii', GA_Personalizza::invii_al_giorno(), $modulo );
		if ( $limite <= 0 ) {
			return null;
		}
		foreach ( self::chiavi_limite( $modulo ) as $chiave => $tipo ) {
			if ( (int) get_transient( $chiave ) >= ( 'ip' === $tipo ? max( $limite, GA_Personalizza::invii_ip_al_giorno() ) : $limite ) ) {
				return 1 === $limite
					? __( 'Avete già inviato un messaggio con questo modulo nelle ultime 24 ore: vi risponderemo al più presto. Per altro scriveteci per email.', 'gestione-associazione' )
					: sprintf( __( 'Avete raggiunto il limite di %d invii al giorno con questo modulo: riprovate domani o scriveteci per email.', 'gestione-associazione' ), $limite );
			}
		}
		return null;
	}

	private static function conta_invio( string $modulo ): void {
		foreach ( array_keys( self::chiavi_limite( $modulo ) ) as $chiave ) {
			set_transient( $chiave, (int) get_transient( $chiave ) + 1, DAY_IN_SECONDS );
		}
	}

	/** Toglie i gettoni monouso scaduti (una riga per invio in wp_options). */
	private static function pulisci_gettoni(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
			$wpdb->esc_like( GA_Connettore::PREFISSO_BLOCCO . 'gettone_' ) . '%', time()
		) );
	}

	private static function esito_invio( array $risultato, string $ok, string $modulo = '', string $email = '' ): array {
		$in_coda = 0 === $risultato[0];
		if ( '' !== $modulo ) {
			try {
				GA_Personalizza::avvisa( $modulo, $email, $in_coda );
			} catch ( Throwable $e ) {
				// un avviso email non riuscito non deve far credere che l'invio sia fallito
			}
			do_action( 'ga_invio_riuscito', $modulo, $in_coda );
		}
		if ( $in_coda ) {
			return array( 'ok' => self::testo_coda(), 'coda' => true );
		}
		return array( 'ok' => '' !== $modulo ? GA_Personalizza::testo( $modulo, 'conferma', $ok ) : $ok );
	}

	private static function invia_domanda(): array {
		if ( empty( $_POST['accetta_statuto'] ) || empty( $_POST['consenso_trattamento'] ) ) {
			return array( 'errore' => __( 'Per inviare la domanda servono l\'accettazione dello statuto e il consenso al trattamento dei dati.', 'gestione-associazione' ) );
		}
		$dati = array(
			'cognome'              => self::campo( 'cognome', 100 ),
			'nome'                 => self::campo( 'nome', 100 ),
			'codice_fiscale'       => strtoupper( self::campo( 'codice_fiscale', 16 ) ),
			'data_nascita'         => self::campo( 'data_nascita', 10 ),
			'luogo_nascita'        => self::campo( 'luogo_nascita', 100 ),
			'email'                => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'telefono'             => self::campo( 'telefono', 30 ),
			'cellulare'            => self::campo( 'cellulare', 30 ),
			'indirizzo'            => self::campo( 'indirizzo', 255 ),
			'cap'                  => self::campo( 'cap', 5 ),
			'comune'               => self::campo( 'comune', 100 ),
			'provincia'            => strtoupper( self::campo( 'provincia', 2 ) ),
			'motivazione'          => self::campo( 'motivazione', 2000 ),
			'accetta_statuto'      => true,
			'consenso_trattamento' => true,
			'consenso_immagini'    => 'nascosto' !== GA_Personalizza::stato_campo( 'domanda', 'consenso_immagini' ) && ! empty( $_POST['consenso_immagini'] ),
			'prestato_il'          => gmdate( 'Y-m-d\TH:i:s\Z' ),
		);
		foreach ( array( 'sezione', 'tipologia' ) as $facoltativo ) {
			$valore = self::campo( 'ga_' . $facoltativo, 100 );
			if ( '' !== $valore ) {
				$dati[ $facoltativo ] = $valore;
			}
		}
		$errore = self::applica_campi( 'domanda', $dati );
		if ( $errore ) {
			return array( 'errore' => $errore );
		}
		foreach ( array_keys( GA_Personalizza::campi_regolabili()['domanda'] ) as $campo ) {
			if ( 'consenso_immagini' !== $campo && 'nascosto' === GA_Personalizza::stato_campo( 'domanda', $campo ) ) {
				unset( $dati[ $campo ] );
			}
		}
		$dati = array_filter( $dati, fn( $v ) => '' !== $v );
		return self::esito_invio( GA_Connettore::invia( '/domande', $dati ), GA_Personalizza::predefinito( 'domanda', 'conferma' ),
			'domanda', (string) ( $dati['email'] ?? '' ) );
	}

	private static function invia_contatto(): array {
		$dati = array(
			'nome'     => self::campo( 'nome', 200 ),
			'email'    => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'telefono' => self::campo( 'telefono', 30 ),
			'oggetto'  => self::campo( 'oggetto', 200 ),
			'testo'    => self::campo( 'testo', 10000 ),
		);
		if ( '' === $dati['nome'] || '' === $dati['email'] || '' === $dati['testo'] ) {
			return array( 'errore' => __( 'Nome, email e messaggio sono obbligatori.', 'gestione-associazione' ) );
		}
		$errore = self::applica_campi( 'contatti', $dati ) ?? self::controlla_privacy( 'contatti' );
		if ( $errore ) {
			return array( 'errore' => $errore );
		}
		foreach ( array( 'telefono', 'oggetto' ) as $campo ) {
			if ( 'nascosto' === GA_Personalizza::stato_campo( 'contatti', $campo ) ) {
				unset( $dati[ $campo ] );
			}
		}
		$dati = array_filter( $dati, fn( $v ) => '' !== $v );
		return self::esito_invio( GA_Connettore::invia( '/contatti', $dati ), GA_Personalizza::predefinito( 'contatti', 'conferma' ), 'contatti', $dati['email'] );
	}

	private static function invia_adesione(): array {
		$evento = sanitize_text_field( wp_unslash( $_POST['ga_evento'] ?? '' ) );
		if ( ! preg_match( '/^[0-9a-f-]{36}$/', $evento ) ) {
			return array( 'errore' => __( 'Evento non valido.', 'gestione-associazione' ) );
		}
		$dati = array_filter( array(
			'cognome'        => self::campo( 'cognome', 100 ),
			'nome'           => self::campo( 'nome', 100 ),
			'email'          => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ),
			'telefono'       => self::campo( 'telefono', 30 ),
			'accompagnatori' => max( 0, (int) ( $_POST['accompagnatori'] ?? 0 ) ),
			'note'           => self::campo( 'note', 255 ),
		), fn( $v ) => '' !== $v );
		if ( empty( $dati['cognome'] ) ) {
			return array( 'errore' => __( 'Il cognome è obbligatorio.', 'gestione-associazione' ), 'evento' => $evento );
		}
		$errore = self::applica_campi( 'adesione', $dati ) ?? self::controlla_privacy( 'adesione' );
		if ( $errore ) {
			return array( 'errore' => $errore, 'evento' => $evento );
		}
		foreach ( array_keys( GA_Personalizza::campi_regolabili()['adesione'] ) as $campo ) {
			if ( 'privacy' !== $campo && 'nascosto' === GA_Personalizza::stato_campo( 'adesione', $campo ) ) {
				unset( $dati[ $campo ] );
			}
		}
		$risultato = GA_Connettore::invia( '/eventi/' . $evento . '/adesioni', $dati );
		$esito     = self::esito_invio( $risultato, GA_Personalizza::predefinito( 'adesione', 'conferma' ), 'adesione', (string) ( $dati['email'] ?? '' ) );
		if ( 0 !== $risultato[0] ) {
			try {
				GA_Eventi::aggiorna_cache();  // posti liberi aggiornati
			} catch ( Throwable $e ) {
				// l'adesione è registrata: i posti si aggiornano al prossimo giro del cron
			}
		}
		return $esito + array( 'evento' => $evento );
	}

	// --- presentazione --------------------------------------------------------------------------

	private static function avviso( string $modulo ): string {
		$e = self::$esito[ $modulo ] ?? array();
		if ( isset( $e['ok'] ) ) {
			return '<div class="ga-avviso ga-ok" id="ga-esito-' . esc_attr( $modulo ) . '" role="status">' . esc_html( $e['ok'] ) . '</div>';
		}
		if ( isset( $e['errore'] ) ) {
			return '<div class="ga-avviso ga-errore" id="ga-esito-' . esc_attr( $modulo ) . '" role="alert">' . esc_html( $e['errore'] ) . '</div>';
		}
		return '';
	}

	private static function non_collegato(): string {
		return current_user_can( 'manage_options' )
			? '<div class="ga-avviso ga-errore">' . esc_html__( 'Gestione Associazione: il sito non è collegato al gestionale (Impostazioni → Gestione Associazione).', 'gestione-associazione' ) . '</div>'
			: '';
	}

	private static function input( string $nome, string $etichetta, string $tipo = 'text', bool $obbligatorio = false, string $extra = '' ): string {
		return '<p><label for="ga-' . esc_attr( $nome ) . '">' . esc_html( $etichetta ) . ( $obbligatorio ? ' *' : '' ) . '</label>'
			. '<input id="ga-' . esc_attr( $nome ) . '" type="' . esc_attr( $tipo ) . '" name="' . esc_attr( $nome ) . '" value="' . self::valore( $nome ) . '"'
			. ( $obbligatorio ? ' required' : '' ) . ' ' . $extra . '></p>';
	}

	/** Campo regolabile dall'amministratore: nascosto, facoltativo o obbligatorio. */
	private static function input_regolabile( string $modulo, string $nome, string $etichetta, string $tipo = 'text', string $extra = '' ): string {
		$stato = GA_Personalizza::stato_campo( $modulo, $nome );
		return 'nascosto' === $stato ? '' : self::input( $nome, $etichetta, $tipo, 'obbligatorio' === $stato, $extra );
	}

	/** Introduzione, nota e pulsante del modulo, con i testi scelti dall'amministratore. */
	private static function intro( string $modulo ): string {
		return GA_Personalizza::paragrafi( GA_Personalizza::testo( $modulo, 'intro', '' ), 'ga-intro' );
	}

	private static function fine_modulo( string $modulo ): string {
		$nota = GA_Personalizza::testo( $modulo, 'nota' );
		return ( '' !== trim( $nota ) ? '<div class="ga-nota">' . wpautop( wp_kses_post( $nota ) ) . '</div>' : '' )
			. '<p><button type="submit">' . esc_html( GA_Personalizza::testo( $modulo, 'pulsante' ) ) . '</button></p></form>';
	}

	private static function inizio_modulo( string $modulo, string $classe ): string {
		wp_enqueue_style( 'gestione-associazione' );
		wp_enqueue_script( 'gestione-associazione-moduli' );
		return '<form class="ga-modulo ' . esc_attr( $classe ) . '" method="post" action="" data-ga-gettone="'
			. esc_url( rest_url( 'gestione-associazione/v1/gettone' ) ) . '">' . self::campi_controllo( $modulo );
	}

	public static function mostra_domanda( $attributi = array() ): string {
		if ( ! GA_Connettore::abbinato() ) {
			return self::non_collegato();
		}
		$a = shortcode_atts( array( 'sezione' => '', 'tipologia' => '', 'statuto' => '', 'informativa' => '' ), $attributi );
		if ( isset( self::$esito['domanda']['ok'] ) ) {
			return self::avviso( 'domanda' );
		}
		$statuto     = $a['statuto'] ? '<a href="' . esc_url( $a['statuto'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'lo statuto', 'gestione-associazione' ) . '</a>' : esc_html__( 'lo statuto', 'gestione-associazione' );
		$a['informativa'] = '' !== $a['informativa'] ? $a['informativa'] : GA_Personalizza::informativa();  // pagina privacy del sito se non indicata
		$informativa = $a['informativa'] ? '<a href="' . esc_url( $a['informativa'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'l\'informativa', 'gestione-associazione' ) . '</a>' : esc_html__( 'l\'informativa', 'gestione-associazione' );
		$h  = self::avviso( 'domanda' ) . self::intro( 'domanda' ) . self::inizio_modulo( 'domanda', 'ga-domanda' );
		$h .= '<input type="hidden" name="ga_sezione" value="' . esc_attr( $a['sezione'] ) . '"><input type="hidden" name="ga_tipologia" value="' . esc_attr( $a['tipologia'] ) . '">';
		$h .= '<fieldset><legend>' . esc_html__( 'Dati anagrafici', 'gestione-associazione' ) . '</legend>';
		$h .= self::input( 'cognome', __( 'Cognome', 'gestione-associazione' ), 'text', true, 'maxlength="100" autocomplete="family-name"' );
		$h .= self::input( 'nome', __( 'Nome', 'gestione-associazione' ), 'text', true, 'maxlength="100" autocomplete="given-name"' );
		$h .= self::input( 'codice_fiscale', __( 'Codice fiscale', 'gestione-associazione' ), 'text', true, 'maxlength="16" minlength="16" pattern="[A-Za-z0-9]{16}"' );
		$h .= self::input( 'data_nascita', __( 'Data di nascita', 'gestione-associazione' ), 'date', true );
		$h .= self::input( 'luogo_nascita', __( 'Luogo di nascita', 'gestione-associazione' ), 'text', true, 'maxlength="100"' );
		$h .= '</fieldset><fieldset><legend>' . esc_html__( 'Residenza e recapiti', 'gestione-associazione' ) . '</legend>';
		$h .= self::input( 'indirizzo', __( 'Indirizzo', 'gestione-associazione' ), 'text', true, 'maxlength="255" autocomplete="street-address"' );
		$h .= self::input( 'cap', __( 'CAP', 'gestione-associazione' ), 'text', true, 'maxlength="5" pattern="[0-9]{5}" autocomplete="postal-code"' );
		$h .= self::input( 'comune', __( 'Comune', 'gestione-associazione' ), 'text', true, 'maxlength="100" autocomplete="address-level2"' );
		$h .= self::input( 'provincia', __( 'Provincia (sigla)', 'gestione-associazione' ), 'text', true, 'maxlength="2" pattern="[A-Za-z]{2}"' );
		$h .= self::input_regolabile( 'domanda', 'email', __( 'Email', 'gestione-associazione' ), 'email', 'autocomplete="email"' );
		$h .= self::input_regolabile( 'domanda', 'cellulare', __( 'Cellulare', 'gestione-associazione' ), 'tel', 'maxlength="30" autocomplete="tel"' );
		$h .= self::input_regolabile( 'domanda', 'telefono', __( 'Altro telefono', 'gestione-associazione' ), 'tel', 'maxlength="30"' );
		$h .= '</fieldset>';
		$motivazione = GA_Personalizza::stato_campo( 'domanda', 'motivazione' );
		if ( 'nascosto' !== $motivazione ) {
			$obbl = 'obbligatorio' === $motivazione;
			$h   .= '<p><label for="ga-motivazione">' . esc_html( $obbl ? __( 'Perché chiedete di iscrivervi', 'gestione-associazione' ) . ' *' : __( 'Perché chiedete di iscrivervi (facoltativo)', 'gestione-associazione' ) ) . '</label><textarea id="ga-motivazione" name="motivazione" rows="3" maxlength="2000"' . ( $obbl ? ' required' : '' ) . '>' . esc_textarea( self::campo( 'motivazione', 2000 ) ) . '</textarea></p>';
		}
		$h .= '<p><label><input type="checkbox" name="accetta_statuto" value="1" required> ' . sprintf( esc_html__( 'Dichiaro di accettare %s *', 'gestione-associazione' ), $statuto ) . '</label></p>';
		$h .= '<p><label><input type="checkbox" name="consenso_trattamento" value="1" required> ' . sprintf( esc_html__( 'Ho letto %s e acconsento al trattamento dei dati per l\'iscrizione *', 'gestione-associazione' ), $informativa ) . '</label></p>';
		if ( 'nascosto' !== GA_Personalizza::stato_campo( 'domanda', 'consenso_immagini' ) ) {
			$h .= '<p><label><input type="checkbox" name="consenso_immagini" value="1"> ' . esc_html__( 'Acconsento all\'uso di foto e video delle attività (facoltativo)', 'gestione-associazione' ) . '</label></p>';
		}
		return $h . self::fine_modulo( 'domanda' );
	}

	public static function mostra_contatti( $attributi = array() ): string {
		if ( ! GA_Connettore::abbinato() ) {
			return self::non_collegato();
		}
		if ( isset( self::$esito['contatti']['ok'] ) ) {
			return self::avviso( 'contatti' );
		}
		$h  = self::avviso( 'contatti' ) . self::intro( 'contatti' ) . self::inizio_modulo( 'contatti', 'ga-contatti' );
		$h .= self::input( 'nome', __( 'Nome e cognome', 'gestione-associazione' ), 'text', true, 'maxlength="200" autocomplete="name"' );
		$h .= self::input( 'email', __( 'Email', 'gestione-associazione' ), 'email', true, 'autocomplete="email"' );
		$h .= self::input_regolabile( 'contatti', 'telefono', __( 'Telefono', 'gestione-associazione' ), 'tel', 'maxlength="30" autocomplete="tel"' );
		$h .= self::input_regolabile( 'contatti', 'oggetto', __( 'Oggetto', 'gestione-associazione' ), 'text', 'maxlength="200"' );
		$h .= '<p><label for="ga-testo">' . esc_html__( 'Messaggio', 'gestione-associazione' ) . ' *</label><textarea id="ga-testo" name="testo" rows="6" maxlength="10000" required>' . esc_textarea( self::campo( 'testo', 10000 ) ) . '</textarea></p>';
		return $h . self::casella_privacy( 'contatti' ) . self::fine_modulo( 'contatti' );
	}

	private static function data( ?string $iso, string $formato = 'j F Y, H:i' ): string {
		return $iso ? wp_date( $formato, strtotime( $iso ) ) : '';
	}

	public static function mostra_eventi( $attributi = array() ): string {
		$a       = shortcode_atts( array( 'quanti' => 20, 'uuid' => '', 'adesione' => 'si', 'descrizione' => 'si' ), $attributi );
		$adesione    = ! in_array( strtolower( (string) $a['adesione'] ), array( 'no', '0', 'false' ), true );
		$descrizione = ! in_array( strtolower( (string) $a['descrizione'] ), array( 'no', '0', 'false' ), true );
		$eventi  = GA_Eventi::elenco();
		if ( '' !== $a['uuid'] ) {  // un solo evento (es. nell'articolo creato dal connettore)
			$eventi = array_values( array_filter( $eventi, fn( $e ) => $e['uuid'] === $a['uuid'] ) );
		}
		$eventi  = array_slice( $eventi, 0, max( 1, (int) $a['quanti'] ) );
		if ( ! $eventi ) {
			if ( '' !== $a['uuid'] ) {  // articolo di un evento passato o non più pubblico
				return '<p class="ga-vuoto">' . esc_html__( 'L\'evento non è più in programma.', 'gestione-associazione' ) . '</p>';
			}
			return '<p class="ga-vuoto">' . esc_html__( 'Nessun evento in programma.', 'gestione-associazione' ) . '</p>';
		}
		wp_enqueue_style( 'gestione-associazione' );
		$h = '<div class="ga-eventi">';
		foreach ( $eventi as $e ) {
			$h .= '<article class="ga-evento' . ( $e['annullato'] ? ' ga-annullato' : '' ) . '" id="ga-evento-' . esc_attr( $e['uuid'] ) . '">';
			$h .= '<h3>' . ( $e['annullato'] ? esc_html__( 'ANNULLATO – ', 'gestione-associazione' ) : '' ) . esc_html( $e['titolo'] ) . '</h3>';
			$h .= '<p class="ga-quando">' . esc_html( self::data( $e['inizio'] ) ) . ( $e['luogo'] ? ' · ' . esc_html( $e['luogo'] ) : '' ) . '</p>';
			if ( $descrizione && $e['descrizione'] ) {
				$h .= wpautop( esc_html( $e['descrizione'] ) );
			}
			if ( $e['quota'] ) {
				$h .= '<p>' . esc_html__( 'Quota:', 'gestione-associazione' ) . ' ' . esc_html( $e['quota'] ) . '</p>';
			}
			// nell'articolo dell'evento la locandina è già l'immagine in evidenza
			$h .= GA_Eventi::html_materiali( $e, '' === $a['uuid'] || ! GA_Eventi::locandina_in_evidenza( (int) get_the_ID() ) );
			if ( null !== $e['posti_liberi'] ) {
				$h .= '<p class="ga-posti">' . esc_html( sprintf( _n( '%d posto disponibile', '%d posti disponibili', (int) $e['posti_liberi'], 'gestione-associazione' ), (int) $e['posti_liberi'] ) ) . '</p>';
			}
			$h .= $adesione ? self::blocco_adesione( $e ) : '';
			$h .= '</article>';
		}
		return $h . '</div>';
	}

	/**
	 * Modulo di adesione di un evento (dati dalla cache del gestionale): lo usano l'elenco degli
	 * eventi e la pagina dell'evento del calendario. `$aperto`: modulo già espanso.
	 */
	public static function blocco_adesione( array $e, bool $aperto = false ): string {
		$corrente = self::$esito['adesione']['evento'] ?? '';
		$h        = '';
		if ( ! $e['annullato'] && $e['adesioni_aperte'] && ( null === $e['posti_liberi'] || $e['posti_liberi'] > 0 ) ) {
			$h .= ( $corrente === $e['uuid'] ? self::avviso( 'adesione' ) : '' );
			if ( ! ( $corrente === $e['uuid'] && isset( self::$esito['adesione']['ok'] ) ) ) {
				$h .= '<details' . ( $aperto || $corrente === $e['uuid'] ? ' open' : '' ) . ' class="ga-adesione-box"><summary>' . esc_html__( 'Aderisci', 'gestione-associazione' ) . '</summary>';
				$h .= self::intro( 'adesione' ) . self::inizio_modulo( 'adesione', 'ga-adesione' ) . '<input type="hidden" name="ga_evento" value="' . esc_attr( $e['uuid'] ) . '">';
				$h .= self::input( 'cognome', __( 'Cognome', 'gestione-associazione' ), 'text', true, 'maxlength="100"' );
				$h .= self::input_regolabile( 'adesione', 'nome', __( 'Nome', 'gestione-associazione' ), 'text', 'maxlength="100"' );
				$h .= self::input_regolabile( 'adesione', 'email', __( 'Email', 'gestione-associazione' ), 'email' );
				$h .= self::input_regolabile( 'adesione', 'telefono', __( 'Telefono', 'gestione-associazione' ), 'tel', 'maxlength="30"' );
				if ( $e['accompagnatori_max'] > 0 ) {
					$h .= self::input( 'accompagnatori', __( 'Accompagnatori', 'gestione-associazione' ), 'number', false, 'min="0" max="' . (int) $e['accompagnatori_max'] . '"' );
				}
				$h .= self::input_regolabile( 'adesione', 'note', __( 'Note', 'gestione-associazione' ), 'text', 'maxlength="255"' );
				$h .= self::casella_privacy( 'adesione' );
				$h .= self::fine_modulo( 'adesione' ) . '</details>';
			}
		} elseif ( ! $e['annullato'] ) {
			$h .= '<p class="ga-nota">' . esc_html__( 'Adesioni chiuse.', 'gestione-associazione' ) . '</p>';
		}
		return $h;
	}

	public static function mostra_organigramma( $attributi = array() ): string {
		$pers   = GA_Personalizza::opzioni()['organigramma'];
		$a      = shortcode_atts( array( 'sezione' => '', 'organi' => '', 'formato' => $pers['formato'] ), $attributi );
		$scelti = array_filter( array_map( 'trim', explode( ',', (string) $a['organi'] ) ) );
		$organi = GA_Eventi::organigramma();
		$h      = '';
		foreach ( $organi as $o ) {
			if ( (string) ( $o['sezione'] ?? '' ) !== (string) $a['sezione'] || empty( $o['componenti'] ) ) {
				continue;
			}
			// con organi="…" si mostrano solo quelli, altrimenti tutti tranne i nascosti nelle impostazioni
			if ( $scelti ? ! in_array( $o['organo'], $scelti, true ) : in_array( $o['organo'], (array) $pers['nascosti'], true ) ) {
				continue;
			}
			if ( 'tabella' === $a['formato'] ) {
				$h .= '<section class="ga-organo"><h3>' . esc_html( $o['organo'] ) . '</h3><table class="ga-organo-tabella"><tbody>';
				foreach ( $o['componenti'] as $c ) {
					$h .= '<tr><th scope="row">' . esc_html( $c['ruolo_descrizione'] ?? $c['ruolo'] ) . '</th><td>' . esc_html( $c['nome'] ) . '</td></tr>';
				}
				$h .= '</tbody></table></section>';
				continue;
			}
			$h .= '<section class="ga-organo"><h3>' . esc_html( $o['organo'] ) . '</h3><ul>';
			foreach ( $o['componenti'] as $c ) {
				$h .= '<li><span class="ga-ruolo">' . esc_html( $c['ruolo_descrizione'] ?? $c['ruolo'] ) . '</span> ' . esc_html( $c['nome'] ) . '</li>';
			}
			$h .= '</ul></section>';
		}
		if ( '' === $h ) {
			return '<p class="ga-vuoto">' . esc_html__( 'Organigramma non disponibile.', 'gestione-associazione' ) . '</p>';
		}
		wp_enqueue_style( 'gestione-associazione' );
		return '<div class="ga-organigramma">' . $h . '</div>';
	}

	public static function mostra_verifica_tessera( $attributi = array() ): string {
		wp_enqueue_style( 'gestione-associazione' );
		$codice = isset( $_GET['ga_tessera'] ) ? sanitize_text_field( wp_unslash( $_GET['ga_tessera'] ) ) : '';
		$h      = '<form class="ga-modulo ga-verifica" method="get" action=""><p><label for="ga-tessera">' . esc_html__( 'Codice della tessera (dal QR della tessera digitale)', 'gestione-associazione' ) . '</label>'
			. '<input id="ga-tessera" name="ga_tessera" value="' . esc_attr( $codice ) . '" maxlength="64" required> <button type="submit">' . esc_html__( 'Verifica', 'gestione-associazione' ) . '</button></p></form>';
		if ( '' === $codice || ! GA_Connettore::abbinato() ) {
			return $h;
		}
		$ip    = sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? '' );
		$conto = 'ga_verifiche_' . md5( $ip );
		$fatte = (int) get_transient( $conto );
		if ( $fatte >= 10 ) {
			return $h . '<div class="ga-avviso ga-errore">' . esc_html__( 'Troppe verifiche: riprovare fra un minuto.', 'gestione-associazione' ) . '</div>';
		}
		set_transient( $conto, $fatte + 1, MINUTE_IN_SECONDS );
		try {
			$esito = GA_Connettore::leggi( '/tessere/' . rawurlencode( $codice ) );
		} catch ( GA_Errore_Connettore $e ) {
			$esito = 404 === $e->stato ? array( 'valida' => false, 'motivo' => __( 'Tessera non trovata.', 'gestione-associazione' ) ) : null;
		}
		if ( ! is_array( $esito ) ) {
			return $h . '<div class="ga-avviso ga-errore">' . esc_html__( 'Verifica non disponibile in questo momento.', 'gestione-associazione' ) . '</div>';
		}
		$testo = ! empty( $esito['valida'] )
			? sprintf( __( 'Tessera valida per il %1$d%2$s.', 'gestione-associazione' ), (int) ( $esito['anno'] ?? 0 ), ! empty( $esito['sezione'] ) ? ' – ' . $esito['sezione'] : '' )
			: ( $esito['motivo'] ?? __( 'Tessera non valida.', 'gestione-associazione' ) );
		return $h . '<div class="ga-avviso ' . ( ! empty( $esito['valida'] ) ? 'ga-ok' : 'ga-errore' ) . '" role="status">' . esc_html( $testo ) . '</div>';
	}
}
