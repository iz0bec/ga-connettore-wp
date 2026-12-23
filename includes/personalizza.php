<?php
/**
 * Progetto:    Gestione Associazione - connettore WordPress
 * Autore:      Bartolomeo Santoro aka IZ0BEC
 * Email:       info@iz0bec.info
 * Descrizione: Personalizzazione dei moduli e delle pagine (opzione ga_personalizza): testi,
 *              campi facoltativi/obbligatori/nascosti, aspetto (colore, larghezza, riquadro),
 *              avvisi email senza dati personali, organi nascosti; filtri per gli sviluppatori.
 * Licenza:     CC0 1.0 Universal (pubblico dominio)
 * SPDX-License-Identifier: CC0-1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GA_Personalizza {

	const OPZIONE = 'ga_personalizza';

	/** Stati possibili di un campo che non è richiesto dal gestionale. */
	const STATI = array( 'facoltativo', 'obbligatorio', 'nascosto' );

	/** Campi regolabili per modulo: nome => etichetta per l'amministrazione. */
	public static function campi_regolabili(): array {
		return array(
			'contatti' => array(
				'telefono' => __( 'Telefono', 'gestione-associazione' ),
				'oggetto'  => __( 'Oggetto', 'gestione-associazione' ),
				'privacy'  => __( 'Presa visione dell\'informativa', 'gestione-associazione' ),
			),
			'domanda'  => array(
				'email'             => __( 'Email', 'gestione-associazione' ),
				'cellulare'         => __( 'Cellulare', 'gestione-associazione' ),
				'telefono'          => __( 'Altro telefono', 'gestione-associazione' ),
				'motivazione'       => __( 'Perché chiedete di iscrivervi', 'gestione-associazione' ),
				'consenso_immagini' => __( 'Consenso a foto e video', 'gestione-associazione' ),
			),
			'adesione' => array(
				'nome'     => __( 'Nome', 'gestione-associazione' ),
				'email'    => __( 'Email', 'gestione-associazione' ),
				'telefono' => __( 'Telefono', 'gestione-associazione' ),
				'note'     => __( 'Note', 'gestione-associazione' ),
				'privacy'  => __( 'Presa visione dell\'informativa', 'gestione-associazione' ),
			),
		);
	}

	/** Stato di partenza dei campi (se l'amministratore non ha scelto): l'informativa è obbligatoria. */
	public static function stato_predefinito( string $campo ): string {
		return 'privacy' === $campo ? 'obbligatorio' : 'facoltativo';
	}

	/** Stati ammessi per un campo: una casella di consenso o di presa visione non è «facoltativa» o «obbligatoria» a caso. */
	public static function stati_ammessi( string $campo ): array {
		if ( 'consenso_immagini' === $campo ) {
			return array( 'facoltativo', 'nascosto' );  // un consenso non si può imporre
		}
		if ( 'privacy' === $campo ) {
			return array( 'obbligatorio', 'nascosto' );
		}
		return self::STATI;
	}

	/** Invii riusciti accettati in 24 ore, per modulo, da uno stesso indirizzo IP o email (0 = nessun limite). */
	public static function invii_al_giorno(): int {
		return max( 0, min( 100, (int) self::opzioni()['protezione']['invii_al_giorno'] ) );
	}

	/** Invii in 24 ore da uno stesso IP: scelto, oppure (0) automatico = 5 volte quelli per email, almeno 5. */
	public static function invii_ip_al_giorno(): int {
		$scelto = max( 0, min( 500, (int) self::opzioni()['protezione']['invii_ip_al_giorno'] ) );
		$email  = self::invii_al_giorno();
		if ( 0 === $email ) {
			return 0;  // nessun limite
		}
		return $scelto > 0 ? max( $scelto, $email ) : max( 5, 5 * $email );
	}

	/** Indirizzo dell'informativa: quello scelto in Personalizza o la pagina privacy di WordPress. */
	public static function informativa(): string {
		$scelto = (string) ( self::opzioni()['privacy']['informativa'] ?? '' );
		return '' !== $scelto ? $scelto : (string) get_privacy_policy_url();
	}

	/** Testi regolabili: chiave => etichetta per l'amministrazione. Vuoto = testo predefinito. */
	public static function testi_regolabili(): array {
		return array(
			'intro'     => __( 'Introduzione (sopra il modulo)', 'gestione-associazione' ),
			'nota'      => __( 'Nota in fondo', 'gestione-associazione' ),
			'pulsante'  => __( 'Testo del pulsante', 'gestione-associazione' ),
			'conferma'  => __( 'Messaggio dopo l\'invio', 'gestione-associazione' ),
		);
	}

	/** Testi predefiniti dei moduli (quelli usati se l'amministratore lascia vuoto). */
	public static function predefinito( string $modulo, string $chiave ): string {
		$testi = array(
			'contatti' => array(
				'nota'     => __( 'Il messaggio arriva, cifrato, alla segreteria dell\'associazione.', 'gestione-associazione' ),
				'pulsante' => __( 'Invia', 'gestione-associazione' ),
				'conferma' => __( 'Messaggio inviato. Grazie!', 'gestione-associazione' ),
			),
			'domanda'  => array(
				'nota'     => __( 'I dati vanno direttamente, cifrati, al gestionale dell\'associazione: il sito non li conserva. La domanda è esaminata dal consiglio direttivo.', 'gestione-associazione' ),
				'pulsante' => __( 'Invia la domanda', 'gestione-associazione' ),
				'conferma' => __( 'Domanda inviata. La esaminerà il consiglio direttivo; riceverete una risposta all\'indirizzo indicato.', 'gestione-associazione' ),
			),
			'adesione' => array(
				'pulsante' => __( 'Conferma l\'adesione', 'gestione-associazione' ),
				'conferma' => __( 'Adesione registrata. Grazie!', 'gestione-associazione' ),
			),
		);
		return $testi[ $modulo ][ $chiave ] ?? '';
	}

	public static function nomi_moduli(): array {
		return array(
			'contatti' => __( 'Modulo contatti', 'gestione-associazione' ),
			'domanda'  => __( 'Domanda di iscrizione', 'gestione-associazione' ),
			'adesione' => __( 'Adesione a un evento', 'gestione-associazione' ),
		);
	}

	public static function opzioni(): array {
		$o = get_option( self::OPZIONE, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'testi'        => is_array( $o['testi'] ?? null ) ? $o['testi'] : array(),
			'campi'        => is_array( $o['campi'] ?? null ) ? $o['campi'] : array(),
			'aspetto'      => wp_parse_args( is_array( $o['aspetto'] ?? null ) ? $o['aspetto'] : array(), array( 'colore' => '', 'larghezza' => 36, 'riquadro' => false, 'locandina' => 400 ) ),
			'avvisi'       => wp_parse_args( is_array( $o['avvisi'] ?? null ) ? $o['avvisi'] : array(), array( 'destinatari' => '', 'moduli' => array(), 'ricevuta' => false, 'testo_ricevuta' => '' ) ),
			'organigramma' => wp_parse_args( is_array( $o['organigramma'] ?? null ) ? $o['organigramma'] : array(), array( 'nascosti' => array(), 'formato' => 'elenco' ) ),
			'privacy'      => wp_parse_args( is_array( $o['privacy'] ?? null ) ? $o['privacy'] : array(), array( 'informativa' => '' ) ),
			'protezione'   => wp_parse_args( is_array( $o['protezione'] ?? null ) ? $o['protezione'] : array(), array( 'invii_al_giorno' => 5, 'invii_ip_al_giorno' => 0 ) ),
		);
	}

	/** Testo scelto dall'amministratore o quello predefinito; filtro `ga_testo` per il codice. */
	public static function testo( string $modulo, string $chiave, ?string $predefinito = null ): string {
		$predefinito = $predefinito ?? self::predefinito( $modulo, $chiave );
		$scelto = trim( (string) ( self::opzioni()['testi'][ $modulo ][ $chiave ] ?? '' ) );
		return (string) apply_filters( 'ga_testo', '' !== $scelto ? $scelto : $predefinito, $modulo, $chiave );
	}

	/** «facoltativo», «obbligatorio» o «nascosto»; filtro `ga_campo` per il codice. */
	public static function stato_campo( string $modulo, string $campo ): string {
		$stato = (string) ( self::opzioni()['campi'][ $modulo ][ $campo ] ?? self::stato_predefinito( $campo ) );
		$stato = (string) apply_filters( 'ga_campo', $stato, $modulo, $campo );
		return in_array( $stato, self::stati_ammessi( $campo ), true ) ? $stato : self::stato_predefinito( $campo );
	}

	/** Testo libero dell'amministratore: paragrafi con i soli tag ammessi negli articoli. */
	public static function paragrafi( string $testo, string $classe ): string {
		return '' === trim( $testo ) ? '' : '<div class="' . esc_attr( $classe ) . '">' . wpautop( wp_kses_post( $testo ) ) . '</div>';
	}

	/** HTML di uno shortcode o blocco, filtrabile (`ga_html` e `ga_html_<nome>`). */
	public static function html( string $nome, string $html, array $attributi = array() ): string {
		$html = (string) apply_filters( 'ga_html_' . $nome, $html, $attributi );
		return (string) apply_filters( 'ga_html', $html, $nome, $attributi );
	}

	// --- aspetto ---------------------------------------------------------------------------------

	public static function css(): string {
		$a       = self::opzioni()['aspetto'];
		$colore  = sanitize_hex_color( (string) $a['colore'] );
		$largo   = max( 20, min( 80, (int) $a['larghezza'] ) );
		$regole  = '.ga-modulo input[type="text"],.ga-modulo input[type="email"],.ga-modulo input[type="tel"],.ga-modulo input[type="date"],.ga-modulo input[type="number"],.ga-modulo textarea{max-width:' . $largo . 'em}';
		if ( $colore ) {
			$regole .= '.ga-modulo button[type="submit"]{background:' . $colore . ';border-color:' . $colore . ';color:#fff}'
				. '.ga-scheda-evento,.ga-link-evento,.ga-avviso.ga-ok{border-color:' . $colore . '}'
				. '.ga-pulsante{background:' . $colore . ';color:#fff}'
				. '.ga-cal-viste .ga-attiva{text-decoration-color:' . $colore . '}';
		}
		// locandina degli eventi: mai più larga di così, qualunque sia la dimensione dell'immagine;
		// negli elenchi la metà
		$loc     = self::larghezza_locandina();
		$regole .= '.ga-locandina{text-align:center}.ga-locandina img{display:inline-block;max-width:min(100%,' . $loc . 'px);height:auto}'
			. '.ga-eventi .ga-locandina img{max-width:min(100%,' . intdiv( $loc, 2 ) . 'px)}'
			. 'img.ga-locandina-evidenza{display:block;max-width:min(100%,' . $loc . 'px);height:auto;margin-left:auto;margin-right:auto}';
		if ( ! empty( $a['riquadro'] ) ) {
			$regole .= '.ga-modulo:not(.ga-verifica){border:1px solid #ddd;border-radius:6px;padding:1em 1.5em;max-width:' . ( $largo + 4 ) . 'em}';
		}
		return $regole;
	}

	/** Larghezza massima della locandina in pixel (150–1200, 400 di base). */
	public static function larghezza_locandina(): int {
		return max( 150, min( 1200, (int) self::opzioni()['aspetto']['locandina'] ) );
	}

	// --- avvisi email ----------------------------------------------------------------------------

	/** Indirizzi validi fra quelli scritti (virgole o a capo). */
	public static function indirizzi( string $testo ): array {
		$validi = array();
		foreach ( preg_split( '/[\s,;]+/', $testo ) as $indirizzo ) {
			$indirizzo = sanitize_email( $indirizzo );
			if ( is_email( $indirizzo ) ) {
				$validi[] = $indirizzo;
			}
		}
		return array_values( array_unique( $validi ) );
	}

	/**
	 * Dopo un invio riuscito: avviso alla segreteria (senza dati personali, che restano solo nel
	 * gestionale) e, se scelto, ricevuta a chi ha scritto (senza ripetere ciò che ha scritto).
	 */
	public static function avvisa( string $modulo, string $email_mittente, bool $in_coda ): void {
		$av = self::opzioni()['avvisi'];
		$nomi = self::nomi_moduli();
		if ( in_array( $modulo, (array) $av['moduli'], true ) ) {
			$a = self::indirizzi( (string) $av['destinatari'] );
			if ( $a ) {
				$oggetto = sprintf( __( '[%1$s] Nuovo invio: %2$s', 'gestione-associazione' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $nomi[ $modulo ] ?? $modulo );
				$testo   = sprintf( __( 'Dal sito %1$s è arrivato un invio dal modulo «%2$s» il %3$s.', 'gestione-associazione' ), home_url( '/' ), $nomi[ $modulo ] ?? $modulo, wp_date( 'd/m/Y H:i' ) ) . "\n\n"
					. ( $in_coda
						? __( 'Il gestionale in questo momento non risponde: l\'invio è conservato cifrato sul sito e verrà consegnato appena possibile (Impostazioni → Gestione Associazione → Invii in coda).', 'gestione-associazione' )
						: __( 'I dati sono già nel gestionale: per riservatezza non sono ripetuti in questa email.', 'gestione-associazione' ) );
				wp_mail( $a, $oggetto, $testo );
			}
		}
		if ( ! empty( $av['ricevuta'] ) && is_email( $email_mittente ) ) {
			$predefinito = __( 'Buongiorno,\n\nabbiamo ricevuto il vostro invio dal modulo «%s». Vi risponderemo appena possibile.\n\nQuesto è un messaggio automatico.', 'gestione-associazione' );
			$testo       = trim( (string) $av['testo_ricevuta'] );
			$testo       = '' !== $testo ? $testo : str_replace( '\n', "\n", sprintf( $predefinito, $nomi[ $modulo ] ?? $modulo ) );
			wp_mail( $email_mittente, sprintf( __( '[%s] Abbiamo ricevuto il vostro invio', 'gestione-associazione' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ), wp_strip_all_tags( $testo ) );
		}
	}

	// --- salvataggio -----------------------------------------------------------------------------

	/** Ripulisce i dati del modulo di Personalizza (già controllati nonce e permessi). */
	public static function salva( array $post ): void {
		$testi = array();
		foreach ( array_keys( self::nomi_moduli() ) as $modulo ) {
			foreach ( array_keys( self::testi_regolabili() ) as $chiave ) {
				$valore = (string) wp_unslash( $post['testi'][ $modulo ][ $chiave ] ?? '' );
				$valore = 'pulsante' === $chiave ? sanitize_text_field( $valore ) : wp_kses_post( $valore );
				if ( '' !== trim( $valore ) ) {
					$testi[ $modulo ][ $chiave ] = mb_substr( $valore, 0, 2000 );
				}
			}
		}
		$campi = array();
		foreach ( self::campi_regolabili() as $modulo => $elenco ) {
			foreach ( array_keys( $elenco ) as $campo ) {
				$stato = sanitize_key( wp_unslash( $post['campi'][ $modulo ][ $campo ] ?? self::stato_predefinito( $campo ) ) );
				$campi[ $modulo ][ $campo ] = in_array( $stato, self::stati_ammessi( $campo ), true ) ? $stato : self::stato_predefinito( $campo );
			}
		}
		$moduli = array_values( array_intersect( array_keys( self::nomi_moduli() ), array_map( 'sanitize_key', (array) wp_unslash( $post['avvisi_moduli'] ?? array() ) ) ) );
		$nascosti = array_values( array_filter( array_map( 'sanitize_text_field', (array) wp_unslash( $post['organi_nascosti'] ?? array() ) ) ) );
		$formato  = sanitize_key( wp_unslash( $post['organi_formato'] ?? 'elenco' ) );
		update_option( self::OPZIONE, array(
			'testi'        => $testi,
			'campi'        => $campi,
			'aspetto'      => array(
				'colore'    => (string) sanitize_hex_color( wp_unslash( $post['colore'] ?? '' ) ),
				'larghezza' => max( 20, min( 80, (int) ( $post['larghezza'] ?? 36 ) ) ),
				'riquadro'  => ! empty( $post['riquadro'] ),
				'locandina' => max( 150, min( 1200, (int) ( $post['locandina'] ?? 400 ) ) ),
			),
			'avvisi'       => array(
				'destinatari'    => implode( ', ', self::indirizzi( (string) wp_unslash( $post['destinatari'] ?? '' ) ) ),
				'moduli'         => $moduli,
				'ricevuta'       => ! empty( $post['ricevuta'] ),
				'testo_ricevuta' => mb_substr( sanitize_textarea_field( wp_unslash( $post['testo_ricevuta'] ?? '' ) ), 0, 2000 ),
			),
			'protezione'   => array(
				'invii_al_giorno'    => max( 0, min( 100, (int) ( $post['invii_al_giorno'] ?? 5 ) ) ),
				'invii_ip_al_giorno' => max( 0, min( 500, (int) ( $post['invii_ip_al_giorno'] ?? 0 ) ) ),
			),
			'privacy'      => array(
				'informativa' => esc_url_raw( trim( (string) wp_unslash( $post['informativa'] ?? '' ) ), array( 'http', 'https' ) ),
			),
			'organigramma' => array(
				'nascosti' => $nascosti,
				'formato'  => in_array( $formato, array( 'elenco', 'tabella' ), true ) ? $formato : 'elenco',
			),
		), false );
	}
}
