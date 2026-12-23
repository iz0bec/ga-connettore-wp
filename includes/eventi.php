<?php
/**
 * Progetto:    Gestione Associazione - connettore WordPress
 * Autore:      Bartolomeo Santoro aka IZ0BEC
 * Email:       info@iz0bec.info
 * Descrizione: Eventi e organigramma dal gestionale (solo dati pubblici, in cache e aggiornati dal
 *              cron) e articoli degli eventi da pubblicare sul sito: uno per evento, riconosciuto
 *              dal suo identificativo, in bozza per default, aggiornato quando l'evento cambia
 *              (titolo; data, luogo e adesioni sono sempre quelli correnti tramite lo shortcode),
 *              «ANNULLATO» nel titolo se l'evento è annullato, mai cancellato. Un articolo che il
 *              redattore ha cestinato o eliminato non si ricrea e non si tocca più; aggiornando il
 *              titolo il testo del redattore resta com'è (niente kses dal cron).
 * Licenza:     CC0 1.0 Universal (pubblico dominio)
 * SPDX-License-Identifier: CC0-1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GA_Eventi {

	const CACHE        = 'ga_eventi';
	const ORGANIGRAMMA = 'ga_organigramma';
	const META         = '_ga_evento';
	const META_VERSIONE = '_ga_evento_versione';
	const CREATI       = 'ga_articoli_creati';  // [uuid evento => ID articolo]: mai ricreati

	public static function elenco(): array {
		$dati = get_option( self::CACHE, array() );
		return is_array( $dati['eventi'] ?? null ) ? $dati['eventi'] : array();
	}

	public static function organigramma(): array {
		$dati = get_option( self::ORGANIGRAMMA, array() );
		return is_array( $dati['organi'] ?? null ) ? $dati['organi'] : array();
	}

	/** Legge dal gestionale gli eventi da oggi in poi (tutte le pagine) e l'organigramma. */
	public static function aggiorna_cache(): array {
		if ( ! GA_Connettore::abbinato() ) {
			return array();
		}
		$eventi = array();
		$query  = array( 'dal' => wp_date( 'Y-m-d' ) );
		for ( $pagine = 0; $pagine < 20; $pagine++ ) {
			$pagina = GA_Connettore::leggi( '/eventi', $query );
			foreach ( $pagina['risultati'] ?? array() as $e ) {
				$eventi[] = array_intersect_key( $e, array_flip( array(
					'uuid', 'versione', 'titolo', 'tipo', 'inizio', 'fine', 'luogo', 'descrizione', 'quota', 'posti',
					'posti_liberi', 'accompagnatori_max', 'adesioni_aperte', 'chiusura_adesioni', 'pubblico', 'sito', 'annullato',
					'materiali',
				) ) ) + array( 'materiali' => array(), 'sito' => false, 'posti_liberi' => null, 'accompagnatori_max' => 0, 'luogo' => '', 'descrizione' => '', 'quota' => '' );
			}
			if ( empty( $pagina['successivo'] ) ) {
				break;
			}
			$query['cursore'] = $pagina['successivo'];
		}
		usort( $eventi, fn( $a, $b ) => strcmp( $a['inizio'], $b['inizio'] ) );
		foreach ( $eventi as $i => $e ) {
			$eventi[ $i ]['materiali'] = self::materiali_validi( $e['materiali'] );
		}
		self::scarica_materiali( $eventi );
		update_option( self::CACHE, array( 'eventi' => $eventi, 'letto_il' => time() ), false );
		try {
			$organi = GA_Connettore::leggi( '/organigramma' );
			update_option( self::ORGANIGRAMMA, array( 'organi' => is_array( $organi ) ? $organi : array(), 'letto_il' => time() ), false );
		} catch ( GA_Errore_Connettore $e ) {
			// organigramma non abilitato per questo collegamento: resta quello di prima
		}
		try {
			GA_Cimeli::aggiorna();
		} catch ( GA_Errore_Connettore $e ) {
			// catalogo dei cimeli non raggiungibile ora: resta quello di prima
		}
		return $eventi;
	}

	// --- locandina e documenti (copiati in uploads/gestione-associazione/eventi) ------------------

	const MATERIALI_PER_GIRO = 20;
	const ID_MATERIALE       = '/^[A-Za-z0-9_-]{8,64}$/';

	private static function materiali_validi( $materiali ): array {
		$validi = array();
		foreach ( is_array( $materiali ) ? $materiali : array() as $m ) {
			if ( is_array( $m ) && preg_match( self::ID_MATERIALE, (string) ( $m['id'] ?? '' ) )
				&& in_array( $m['tipo'] ?? '', array( 'locandina', 'documento' ), true ) ) {
				$validi[] = array(
					'id'        => (string) $m['id'],
					'tipo'      => (string) $m['tipo'],
					'titolo'    => sanitize_text_field( (string) ( $m['titolo'] ?? '' ) ),
					'nome_file' => sanitize_file_name( (string) ( $m['nome_file'] ?? '' ) ),
					'dimensione' => (int) ( $m['dimensione'] ?? 0 ),
				);
			}
		}
		return $validi;
	}

	private static function cartella_materiali(): array {
		$up = wp_upload_dir( null, false );
		return array( trailingslashit( $up['basedir'] ) . 'gestione-associazione/eventi/',
			trailingslashit( $up['baseurl'] ) . 'gestione-associazione/eventi/' );
	}

	private static function file_materiale( array $m ): string {
		return self::cartella_materiali()[0] . $m['id'] . ( 'locandina' === $m['tipo'] ? '.jpg' : '.pdf' );
	}

	/** Indirizzo pubblico del file sul sito, '' se non è ancora stato copiato. */
	public static function url_materiale( array $m ): string {
		list( , $url ) = self::cartella_materiali();
		return file_exists( self::file_materiale( $m ) ) ? $url . rawurlencode( $m['id'] ) . ( 'locandina' === $m['tipo'] ? '.jpg' : '.pdf' ) : '';
	}

	public static function locandina( array $e ): ?array {
		foreach ( (array) ( $e['materiali'] ?? array() ) as $m ) {
			if ( 'locandina' === $m['tipo'] && '' !== self::url_materiale( $m ) ) {
				return $m;
			}
		}
		return null;
	}

	/** Copia i file nuovi (pochi per giro) e toglie quelli non più pubblicati. */
	private static function scarica_materiali( array $eventi ): void {
		list( $dir ) = self::cartella_materiali();
		wp_mkdir_p( $dir );
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php // Silence is golden.\n" );
		}
		$usati = array();
		$nuovi = 0;
		foreach ( $eventi as $e ) {
			foreach ( $e['materiali'] as $m ) {
				$file                     = self::file_materiale( $m );
				$usati[ basename( $file ) ] = true;
				if ( file_exists( $file ) || $nuovi >= self::MATERIALI_PER_GIRO ) {
					continue;
				}
				$nuovi++;
				try {
					$letto = GA_Connettore::leggi( '/eventi/materiali/' . rawurlencode( $m['id'] ) );
				} catch ( GA_Errore_Connettore $err ) {
					continue;  // tolto nel frattempo: al prossimo giro sparisce
				}
				$dati  = base64_decode( (string) ( $letto['dati'] ?? '' ), true );
				$firma = 'locandina' === $m['tipo'] ? "\xFF\xD8" : '%PDF-';
				if ( false !== $dati && str_starts_with( $dati, $firma ) ) {
					file_put_contents( $file, $dati );
				}
			}
		}
		foreach ( array_merge( glob( $dir . '*.jpg' ) ?: array(), glob( $dir . '*.pdf' ) ?: array() ) as $file ) {
			if ( empty( $usati[ basename( $file ) ] ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/** Locandina e documenti per la pagina dell'evento e per [ga_eventi]. */
	public static function html_materiali( array $e, bool $con_locandina = true ): string {
		$h    = '';
		$docs = '';
		foreach ( (array) ( $e['materiali'] ?? array() ) as $m ) {
			$url = self::url_materiale( $m );
			if ( '' === $url ) {
				continue;
			}
			if ( 'locandina' === $m['tipo'] ) {
				if ( $con_locandina ) {
					$h .= '<figure class="ga-locandina"><a href="' . esc_url( $url ) . '"><img src="' . esc_url( $url ) . '" alt="'
						. esc_attr( $m['titolo'] ?: sprintf( __( 'Locandina: %s', 'gestione-associazione' ), wp_strip_all_tags( (string) ( $e['titolo'] ?? '' ) ) ) ) . '" loading="lazy"></a></figure>';
				}
				continue;
			}
			$docs .= '<li><a href="' . esc_url( $url ) . '" download="' . esc_attr( $m['nome_file'] ?: 'documento.pdf' ) . '">'
				. esc_html( $m['titolo'] ?: ( $m['nome_file'] ?: __( 'Documento', 'gestione-associazione' ) ) ) . '</a> <span class="ga-nota">(PDF, '
				. esc_html( size_format( $m['dimensione'] ) ) . ')</span></li>';
		}
		if ( '' !== $docs ) {
			$h .= '<div class="ga-documenti"><strong>' . esc_html__( 'Programma e documenti', 'gestione-associazione' ) . '</strong><ul>' . $docs . '</ul></div>';
		}
		return $h;
	}

	/**
	 * Locandina come immagine in evidenza dell'articolo o della pagina dell'evento (copiata nella
	 * libreria dei media). Un'immagine scelta dal redattore non si tocca; la nostra segue la locandina.
	 */
	public static function immagine_in_evidenza( int $post_id, array $e ): void {
		$attuale = self::miniatura( $post_id );
		$nostra  = $attuale ? (string) get_post_meta( $attuale, '_ga_materiale', true ) : '';
		if ( $attuale && '' === $nostra ) {
			return;  // scelta dal redattore
		}
		$loc = self::locandina( $e );
		if ( '' !== $nostra && null !== $loc && $nostra === $loc['id'] ) {
			return;  // già quella giusta
		}
		if ( '' !== $nostra ) {
			delete_post_thumbnail( $post_id );
			wp_delete_attachment( $attuale, true );
		}
		if ( null === $loc ) {
			return;
		}
		$bits = wp_upload_bits( 'locandina-' . $loc['id'] . '.jpg', null, (string) file_get_contents( self::file_materiale( $loc ) ) );
		if ( ! empty( $bits['error'] ) ) {
			return;
		}
		$att = wp_insert_attachment( array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => sprintf( __( 'Locandina: %s', 'gestione-associazione' ), wp_strip_all_tags( (string) $e['titolo'] ) ),
			'post_status'    => 'inherit',
		), $bits['file'], $post_id, true );
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $bits['file'] );
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $bits['file'] ) );
		update_post_meta( $att, '_wp_attachment_image_alt', get_the_title( $att ) );
		update_post_meta( $att, '_ga_materiale', $loc['id'] );
		set_post_thumbnail( $post_id, $att );
	}

	/** La locandina usata come immagine in evidenza prende la classe che ne limita la larghezza. */
	public static function avvia_locandina(): void {
		add_filter( 'wp_get_attachment_image_attributes', function ( $attr, $allegato ) {
			if ( $allegato && '' !== (string) get_post_meta( $allegato->ID, '_ga_materiale', true ) ) {
				$attr['class'] = trim( ( $attr['class'] ?? '' ) . ' ga-locandina-evidenza' );
				wp_enqueue_style( 'gestione-associazione' );
			}
			return $attr;
		}, 10, 2 );
		add_action( 'wp_enqueue_scripts', function () {
			if ( is_singular() && self::locandina_in_evidenza( (int) get_queried_object_id() ) ) {
				wp_enqueue_style( 'gestione-associazione' );
			}
		}, 20 );
		// nella pagina dell'evento la locandina la mostra già il plugin (limitata in larghezza):
		// l'immagine in evidenza del tema non la ripete; resta per elenchi, blog e condivisioni
		add_filter( 'post_thumbnail_html', function ( $html, $post_id ) {
			if ( is_singular() && (int) $post_id === (int) get_queried_object_id() && self::locandina_in_evidenza( (int) $post_id ) ) {
				return '';
			}
			return $html;
		}, 10, 2 );
	}

	/**
	 * Immagine in evidenza salvata nel post. Non get_post_thumbnail_id(): temi e snippet la
	 * filtrano per mostrare un'immagine predefinita, che non è una scelta del redattore.
	 */
	public static function miniatura( int $post_id ): int {
		return (int) get_post_meta( $post_id, '_thumbnail_id', true );
	}

	/** True se l'immagine in evidenza del post è già la locandina (per non mostrarla due volte). */
	public static function locandina_in_evidenza( int $post_id ): bool {
		$t = self::miniatura( $post_id );
		return $t && '' !== (string) get_post_meta( $t, '_ga_materiale', true );
	}

	// --- articoli degli eventi --------------------------------------------------------------

	public static function impostazioni(): array {
		$tec  = class_exists( 'Tribe__Events__Main' );  // The Events Calendar usa già /eventi/
		$opz  = wp_parse_args( get_option( 'ga_articoli', array() ), array(
			'attivi'        => true,
			'stato'         => 'draft',
			'categoria'     => __( 'Eventi', 'gestione-associazione' ),
			'autore'        => 0,
			'slug_archivio' => $tec ? 'calendario' : 'eventi',
			'slug_evento'   => $tec ? 'appuntamento' : 'evento',
			'promo_auto'    => false,
		) );
		if ( empty( $opz['modo'] ) ) {  // dalla 0.2.0: calendario proprio, articoli o nessuno
			$opz['modo'] = $opz['attivi'] ? 'calendario' : 'nessuno';
		}
		return $opz;
	}

	private static function articolo_di( string $uuid ): ?WP_Post {
		$trovati = get_posts( array(
			'post_type'   => 'post',
			'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ),
			'meta_key'    => self::META,
			'meta_value'  => $uuid,
			'numberposts' => 1,
		) );
		return $trovati ? $trovati[0] : null;
	}

	private static function titolo( array $e, int $escludi = 0 ): string {
		$quando = wp_date( 'j F Y', strtotime( $e['inizio'] ) );
		// testo semplice: con «Aggiorna ora» l'amministratore ha unfiltered_html e kses non filtra
		$titolo = wp_strip_all_tags( (string) $e['titolo'] ) . ' – ' . $quando;
		$titolo = $e['annullato'] ? __( 'ANNULLATO', 'gestione-associazione' ) . ' – ' . $titolo : $titolo;
		return GA_Calendario::univoco( $titolo, $escludi );  // già con la data: poi un numero
	}

	/**
	 * Crea o aggiorna gli articoli degli eventi segnati «pubblica sui siti collegati». Il testo
	 * scritto dal redattore non si tocca: il contenuto generato è solo lo shortcode dell'evento.
	 * Restituisce [creati, aggiornati].
	 */
	public static function sincronizza_articoli(): array {
		$opz = self::impostazioni();
		if ( 'nessuno' === $opz['modo'] ) {
			return array( 0, 0 );
		}
		if ( 'calendario' === $opz['modo'] ) {
			if ( ! GA_Connettore::blocca( 'articoli', 300 ) ) {
				return array( 0, 0 );
			}
			try {
				$esito = GA_Calendario::sincronizza( $opz );
				GA_Promo::sincronizza();  // articoli di presentazione (automatici) e loro immagine
				return $esito;
			} finally {
				GA_Connettore::sblocca( 'articoli' );
			}
		}
		$categoria = $opz['categoria'] ? (int) ( term_exists( $opz['categoria'], 'category' )['term_id'] ?? 0 ) : 0;
		if ( $opz['categoria'] && ! $categoria ) {
			$nuova     = wp_insert_term( $opz['categoria'], 'category' );
			$categoria = is_wp_error( $nuova ) ? 0 : (int) $nuova['term_id'];
		}
		if ( ! GA_Connettore::blocca( 'articoli', 300 ) ) {
			return array( 0, 0 );  // un altro processo li sta già sincronizzando: niente doppioni
		}
		try {
			return self::sincronizza( $opz, $categoria );
		} finally {
			GA_Connettore::sblocca( 'articoli' );
		}
	}

	private static function sincronizza( array $opz, int $categoria ): array {
		$creati_prima = get_option( self::CREATI, array() );
		$creati_prima = is_array( $creati_prima ) ? $creati_prima : array();
		$registro     = $creati_prima;
		$creati       = 0;
		$aggiornati   = 0;
		foreach ( self::elenco() as $e ) {
			if ( empty( $e['sito'] ) ) {
				continue;
			}
			$articolo = self::articolo_di( $e['uuid'] );
			if ( null !== $articolo ) {
				$registro[ $e['uuid'] ] = $articolo->ID;  // anche quelli creati dalla 0.1.0
				if ( 'trash' === $articolo->post_status ) {
					continue;  // cestinato dal redattore: non si ripubblica
				}
			} elseif ( isset( $registro[ $e['uuid'] ] ) ) {
				continue;  // eliminato definitivamente dal redattore: non si ricrea
			}
			if ( null !== $articolo ) {
				self::immagine_in_evidenza( $articolo->ID, $e );
			}
			if ( null === $articolo ) {
				$id = wp_insert_post( array(
					'post_type'    => 'post',
					'post_status'  => in_array( $opz['stato'], array( 'draft', 'publish', 'pending' ), true ) ? $opz['stato'] : 'draft',
					'post_title'   => self::titolo( $e ),
					'post_excerpt' => wp_trim_words( $e['descrizione'], 40 ),
					'post_content' => "<!-- wp:shortcode -->\n[ga_eventi uuid=\"" . $e['uuid'] . "\"]\n<!-- /wp:shortcode -->",
					'post_author'  => (int) $opz['autore'],
					'post_category' => $categoria ? array( $categoria ) : array(),
					'meta_input'   => array( self::META => $e['uuid'], self::META_VERSIONE => (int) $e['versione'] ),
				), true );
				if ( ! is_wp_error( $id ) ) {
					$registro[ $e['uuid'] ] = (int) $id;
					self::immagine_in_evidenza( (int) $id, $e );
					$creati++;
				}
				continue;
			}
			if ( (int) get_post_meta( $articolo->ID, self::META_VERSIONE, true ) >= (int) $e['versione'] ) {
				continue;
			}
			self::aggiorna_titolo( $articolo->ID, self::titolo( $e, $articolo->ID ) );
			update_post_meta( $articolo->ID, self::META_VERSIONE, (int) $e['versione'] );
			$aggiornati++;
		}
		if ( $registro !== $creati_prima ) {
			update_option( self::CREATI, $registro, false );
		}
		return array( $creati, $aggiornati );
	}

	/**
	 * Aggiorna solo il titolo. wp_update_post risalva tutto l'articolo e, dal cron (nessun utente,
	 * quindi kses attivo), toglierebbe dal testo del redattore iframe, video incorporati e altro HTML
	 * consentito solo a chi ha unfiltered_html: kses si sospende per questo salvataggio (il titolo
	 * è già testo semplice) e si rimette com'era.
	 */
	public static function aggiorna_titolo( int $id, string $titolo ): void {
		$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $kses ) {
			kses_remove_filters();
		}
		try {
			wp_update_post( array( 'ID' => $id, 'post_title' => $titolo ) );
		} finally {
			if ( $kses ) {
				kses_init_filters();
			}
		}
	}

	/** Lavoro periodico: coda degli invii, eventi, organigramma, articoli. */
	public static function periodico(): void {
		try {
			GA_Connettore::svuota_coda();
			self::aggiorna_cache();
			self::sincronizza_articoli();
			delete_option( 'ga_ultimo_errore' );
		} catch ( Throwable $e ) {
			update_option( 'ga_ultimo_errore', array( 'quando' => time(), 'errore' => $e->getMessage() ), false );
		}
	}
}
