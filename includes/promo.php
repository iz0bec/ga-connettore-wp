<?php
/**
 * Progetto:    Gestione Associazione - connettore WordPress
 * Autore:      Bartolomeo Santoro aka IZ0BEC
 * Email:       info@iz0bec.info
 * Descrizione: Articolo di presentazione di un evento del calendario: un articolo del blog che
 *              pubblicizza l'evento (locandina in evidenza, testo, pulsante verso la pagina
 *              dell'evento), collegato nei due sensi. Creato a richiesta (azione nell'elenco e
 *              nella pagina dell'evento) o in automatico per gli eventi nuovi. Dopo la creazione
 *              il testo è del redattore; segue l'evento solo l'immagine in evidenza e il riquadro
 *              [ga_link_evento], che mostra sempre data, luogo e stato aggiornati.
 * Licenza:     CC0 1.0 Universal (pubblico dominio)
 * SPDX-License-Identifier: CC0-1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GA_Promo {

	const META    = '_ga_promo_evento';   // sull'articolo: uuid dell'evento
	const CREATI  = 'ga_promo_creati';    // [uuid => ID articolo]: mai ricreati se cancellati

	public static function avvia(): void {
		add_shortcode( 'ga_link_evento', array( __CLASS__, 'mostra_link' ) );
		add_action( 'admin_post_ga_promo', array( __CLASS__, 'azione' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'azione_riga' ), 10, 2 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'riquadro' ) );
		add_action( 'admin_notices', array( __CLASS__, 'avviso' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'stato_elenco' ), 10, 2 );
	}

	public static function attivo_auto(): bool {
		$opz = GA_Eventi::impostazioni();
		return 'calendario' === $opz['modo'] && ! empty( $opz['promo_auto'] );
	}

	/** Articolo di presentazione dell'evento (uuid), anche in bozza o nel cestino. */
	public static function articolo_di( string $uuid ): ?WP_Post {
		if ( '' === $uuid ) {
			return null;
		}
		$trovati = get_posts( array(
			'post_type'   => 'post',
			'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ),
			'meta_key'    => self::META,
			'meta_value'  => $uuid,  // phpcs:ignore WordPress.DB.SlowDBQuery
			'numberposts' => 1,
		) );
		return $trovati ? $trovati[0] : null;
	}

	private static function categoria( string $nome ): int {
		if ( '' === $nome ) {
			return 0;
		}
		$t = term_exists( $nome, 'category' );
		if ( $t ) {
			return (int) $t['term_id'];
		}
		$nuova = wp_insert_term( $nome, 'category' );
		return is_wp_error( $nuova ) ? 0 : (int) $nuova['term_id'];
	}

	/**
	 * Crea l'articolo di presentazione dell'evento del calendario `$evento_id`. Con `$forza` lo
	 * ricrea anche se un redattore l'aveva cancellato. Restituisce l'ID o un WP_Error.
	 */
	public static function crea( int $evento_id, bool $forza = false ) {
		$evento = get_post( $evento_id );
		if ( ! $evento || GA_Calendario::TIPO !== $evento->post_type ) {
			return new WP_Error( 'ga_promo', __( 'Evento non trovato.', 'gestione-associazione' ) );
		}
		$uuid = (string) get_post_meta( $evento_id, GA_Eventi::META, true );
		$c    = self::articolo_di( $uuid );
		if ( $c && 'trash' !== $c->post_status ) {
			return new WP_Error( 'ga_promo', __( 'L\'evento ha già il suo articolo di presentazione.', 'gestione-associazione' ) );
		}
		$registro = get_option( self::CREATI, array() );
		$registro = is_array( $registro ) ? $registro : array();
		if ( ! $forza && isset( $registro[ $uuid ] ) ) {
			return new WP_Error( 'ga_promo', __( 'L\'articolo era stato cancellato.', 'gestione-associazione' ) );
		}
		$opz  = GA_Eventi::impostazioni();
		$e    = GA_Calendario::dati( $evento_id );
		$desc = trim( (string) ( $e['descrizione'] ?? '' ) );
		if ( '' === $desc ) {  // l'evento non è più in cache: il testo della sua pagina
			$desc = trim( wp_strip_all_tags( (string) $evento->post_content ) );
		}
		$testo = "<!-- wp:shortcode -->\n[ga_link_evento uuid=\"" . esc_attr( $uuid ) . "\"]\n<!-- /wp:shortcode -->\n\n";
		foreach ( array_filter( array_map( 'trim', preg_split( '/\n\s*\n/', $desc ) ) ) as $paragrafo ) {
			$testo .= "<!-- wp:paragraph -->\n<p>" . nl2br( esc_html( $paragrafo ) ) . "</p>\n<!-- /wp:paragraph -->\n\n";
		}
		$testo .= "<!-- wp:paragraph -->\n<p><a href=\"" . esc_url( get_permalink( $evento_id ) ) . '">'
			. esc_html__( 'Programma, documenti e adesione nella pagina dell\'evento.', 'gestione-associazione' ) . "</a></p>\n<!-- /wp:paragraph -->";
		$categoria = self::categoria( (string) $opz['categoria'] );
		$id        = wp_insert_post( array(
			'post_type'     => 'post',
			'post_status'   => 'publish' === $opz['stato'] ? 'publish' : 'draft',
			'post_title'    => self::titolo( $evento, $e ),
			'post_excerpt'  => wp_trim_words( $desc, 40 ),
			'post_content'  => $testo,
			'post_author'   => (int) $opz['autore'] ?: (int) $evento->post_author,
			'post_category' => $categoria ? array( $categoria ) : array(),
			'meta_input'    => array( self::META => $uuid ),
		), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$registro[ $uuid ] = (int) $id;
		update_option( self::CREATI, $registro, false );
		self::stessa_immagine( (int) $id, $evento_id, $e );
		do_action( 'ga_promo_creato', (int) $id, $evento_id );
		return (int) $id;
	}

	/**
	 * Titolo dell'articolo, diverso da quello della pagina dell'evento e da ogni altro, per
	 * ritrovarlo: «Titolo dell'evento – 7 gennaio 2027» (poi un numero, se serve).
	 */
	private static function titolo( WP_Post $evento, array $e ): string {
		$base   = wp_strip_all_tags( (string) ( $e['titolo'] ?? '' ) ) ?: wp_strip_all_tags( $evento->post_title );
		$inizio = (string) ( $e['inizio'] ?? get_post_meta( $evento->ID, '_ga_inizio', true ) );
		$titolo = $inizio ? $base . ' – ' . wp_date( 'j F Y', strtotime( $inizio ) ) : $base;
		$scelto = GA_Calendario::univoco( $titolo );
		if ( $scelto !== $titolo ) {  // occupato (es. dalla pagina di un evento omonimo)
			$scelto = GA_Calendario::univoco( $titolo . ' – ' . __( 'presentazione', 'gestione-associazione' ) );
		}
		return (string) apply_filters( 'ga_titolo_promo', $scelto, $evento->ID, $e );
	}

	/**
	 * L'articolo ha la stessa immagine in evidenza della pagina dell'evento: la locandina (una
	 * copia propria, che segue la locandina del gestionale) o l'immagine scelta dal redattore.
	 */
	private static function stessa_immagine( int $articolo_id, int $evento_id, array $e ): void {
		if ( GA_Eventi::miniatura( $articolo_id ) ) {
			return;
		}
		$scelta = GA_Eventi::miniatura( $evento_id );
		if ( $scelta && ! GA_Eventi::locandina_in_evidenza( $evento_id ) ) {
			set_post_thumbnail( $articolo_id, $scelta );  // immagine del redattore: la stessa
			return;
		}
		GA_Eventi::immagine_in_evidenza( $articolo_id, $e );
	}

	/** Negli elenchi dell'amministrazione: quale articolo presenta un evento. */
	public static function stato_elenco( array $stati, WP_Post $post ): array {
		if ( 'post' === $post->post_type && get_post_meta( $post->ID, self::META, true ) ) {
			$stati['ga_promo'] = __( 'Presentazione evento', 'gestione-associazione' );
		}
		return $stati;
	}

	/** Dopo la sincronizzazione: articoli automatici dei nuovi eventi e immagine in evidenza. */
	public static function sincronizza(): int {
		if ( 'calendario' !== GA_Eventi::impostazioni()['modo'] ) {
			return 0;
		}
		$registro = get_option( self::CREATI, array() );
		$registro = is_array( $registro ) ? $registro : array();
		$creati   = 0;
		foreach ( GA_Eventi::elenco() as $e ) {
			if ( empty( $e['sito'] ) ) {
				continue;
			}
			$articolo = self::articolo_di( $e['uuid'] );
			if ( $articolo && 'trash' !== $articolo->post_status ) {
				$evento = GA_Calendario::evento( $e['uuid'] );
				if ( ! GA_Eventi::miniatura( $articolo->ID ) && $evento ) {
					self::stessa_immagine( $articolo->ID, $evento->ID, $e );  // anche se mancava
				} else {
					GA_Eventi::immagine_in_evidenza( $articolo->ID, $e );
				}
				continue;
			}
			if ( ! self::attivo_auto() || isset( $registro[ $e['uuid'] ] ) ) {
				continue;
			}
			$evento = GA_Calendario::evento( $e['uuid'] );
			if ( $evento && 'trash' !== $evento->post_status && ! is_wp_error( self::crea( $evento->ID ) ) ) {
				$creati++;
			}
		}
		return $creati;
	}

	// --- riquadro nell'articolo ---------------------------------------------------------------------

	/** [ga_link_evento uuid="…"]: data, luogo, stato e pulsante verso la pagina dell'evento. */
	public static function mostra_link( $attributi = array() ): string {
		$a      = shortcode_atts( array( 'uuid' => '', 'testo' => '' ), $attributi );
		$evento = GA_Calendario::evento( (string) $a['uuid'] );
		if ( ! $evento || 'publish' !== $evento->post_status ) {
			return '';  // pagina dell'evento non (ancora) pubblicata: nessun collegamento rotto
		}
		wp_enqueue_style( 'gestione-associazione' );
		$e = GA_Calendario::dati( $evento->ID );
		$h = '<div class="ga-link-evento' . ( $e['annullato'] ? ' ga-annullato' : '' ) . '">';
		if ( $e['annullato'] ) {
			$h .= '<p class="ga-avviso ga-errore"><strong>' . esc_html__( 'Evento annullato.', 'gestione-associazione' ) . '</strong></p>';
		}
		$h .= '<p class="ga-quando">' . esc_html( GA_Calendario::quando_testo( $e ) ) . ( $e['luogo'] ? ' · ' . esc_html( $e['luogo'] ) : '' ) . '</p>';
		$etichetta = '' !== $a['testo'] ? (string) $a['testo']
			: ( ! empty( $e['corrente'] ) && ! $e['annullato'] && ! empty( $e['adesioni_aperte'] ) ? __( 'Dettagli e adesione', 'gestione-associazione' ) : __( 'Vai all\'evento', 'gestione-associazione' ) );
		$h .= '<p><a class="ga-pulsante wp-element-button" href="' . esc_url( get_permalink( $evento ) ) . '">' . esc_html( $etichetta ) . '</a></p></div>';
		return $h;
	}

	/** Nella pagina dell'evento: collegamento all'articolo, se pubblicato. */
	public static function link_articolo( string $uuid ): string {
		$articolo = self::articolo_di( $uuid );
		if ( ! $articolo || 'publish' !== $articolo->post_status ) {
			return '';
		}
		return '<p class="ga-link-articolo"><a href="' . esc_url( get_permalink( $articolo ) ) . '">' . esc_html__( 'Leggi l\'articolo di presentazione', 'gestione-associazione' ) . '</a></p>';
	}

	// --- amministrazione -------------------------------------------------------------------------

	private static function url_azione( int $evento_id ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => 'ga_promo', 'evento' => $evento_id ), admin_url( 'admin-post.php' ) ), 'ga_promo_' . $evento_id );
	}

	public static function azione_riga( array $azioni, WP_Post $post ): array {
		if ( GA_Calendario::TIPO !== $post->post_type || ! current_user_can( 'edit_posts' ) ) {
			return $azioni;
		}
		$articolo = self::articolo_di( (string) get_post_meta( $post->ID, GA_Eventi::META, true ) );
		if ( $articolo && 'trash' !== $articolo->post_status ) {
			$azioni['ga_promo'] = '<a href="' . esc_url( get_edit_post_link( $articolo->ID ) ) . '">' . esc_html__( 'Articolo di presentazione', 'gestione-associazione' ) . '</a>';
		} else {
			$azioni['ga_promo'] = '<a href="' . esc_url( self::url_azione( $post->ID ) ) . '">' . esc_html__( 'Crea articolo di presentazione', 'gestione-associazione' ) . '</a>';
		}
		return $azioni;
	}

	public static function riquadro(): void {
		if ( ! GA_Calendario::attivo() ) {
			return;
		}
		add_meta_box( 'ga-promo', __( 'Articolo di presentazione', 'gestione-associazione' ), function ( WP_Post $post ) {
			$articolo = self::articolo_di( (string) get_post_meta( $post->ID, GA_Eventi::META, true ) );
			if ( $articolo && 'trash' !== $articolo->post_status ) {
				$stato = get_post_status_object( $articolo->post_status );
				echo '<p>' . esc_html( sprintf( __( 'Stato: %s.', 'gestione-associazione' ), $stato ? $stato->label : $articolo->post_status ) ) . '</p><p><a class="button" href="' . esc_url( get_edit_post_link( $articolo->ID ) ) . '">' . esc_html__( 'Apri l\'articolo', 'gestione-associazione' ) . '</a></p>';
				return;
			}
			echo '<p>' . esc_html__( 'Un articolo del blog che pubblicizza l\'evento, con la locandina, il testo e un pulsante verso questa pagina. Si crea in bozza (o pubblicato, secondo le impostazioni) e poi si completa come ogni articolo.', 'gestione-associazione' ) . '</p>'
				. '<p><a class="button button-primary" href="' . esc_url( self::url_azione( $post->ID ) ) . '">' . esc_html__( 'Crea articolo di presentazione', 'gestione-associazione' ) . '</a></p>';
		}, GA_Calendario::TIPO, 'side' );
	}

	public static function azione(): void {
		$evento_id = (int) ( $_GET['evento'] ?? 0 );
		check_admin_referer( 'ga_promo_' . $evento_id );
		if ( ! current_user_can( 'edit_post', $evento_id ) || ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Permesso negato.', 'gestione-associazione' ) );
		}
		$id = self::crea( $evento_id, true );
		if ( is_wp_error( $id ) ) {
			set_transient( 'ga_promo_avviso_' . get_current_user_id(), $id->get_error_message(), 60 );
			wp_safe_redirect( wp_get_referer() ?: admin_url( 'edit.php?post_type=' . GA_Calendario::TIPO ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'ga_promo_creato', 1, get_edit_post_link( $id, 'url' ) ) );
		exit;
	}

	public static function avviso(): void {
		$testo = get_transient( 'ga_promo_avviso_' . get_current_user_id() );
		if ( $testo ) {
			delete_transient( 'ga_promo_avviso_' . get_current_user_id() );
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $testo ) . '</p></div>';
		}
		if ( isset( $_GET['ga_promo_creato'] ) ) {  // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Articolo di presentazione creato: completatelo e pubblicatelo. Il riquadro con data, luogo e pulsante verso l\'evento si aggiorna da solo.', 'gestione-associazione' ) . '</p></div>';
		}
	}
}
