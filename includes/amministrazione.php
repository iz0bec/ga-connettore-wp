<?php
/**
 * Progetto:    Gestione Associazione - connettore WordPress
 * Autore:      Bartolomeo Santoro aka IZ0BEC
 * Email:       info@iz0bec.info
 * Descrizione: Impostazioni → Gestione Associazione, in tre schede. Collegamento: abbinamento con
 *              l'invito del gestionale, impronta, prova, eventi sul sito, coda degli invii.
 *              Personalizza: testi e campi dei moduli, aspetto, avvisi email, organigramma.
 *              Guida: come usare il plugin (includes/guida.php).
 * Licenza:     CC0 1.0 Universal (pubblico dominio)
 * SPDX-License-Identifier: CC0-1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GA_Amministrazione {

	const PAGINA = 'gestione-associazione';

	public static function avvia(): void {
		add_action( 'admin_menu', function () {
			add_options_page( __( 'Gestione Associazione', 'gestione-associazione' ), __( 'Gestione Associazione', 'gestione-associazione' ),
				'manage_options', self::PAGINA, array( __CLASS__, 'pagina' ) );
		} );
		add_action( 'admin_post_ga_azione', array( __CLASS__, 'azione' ) );
	}

	private static function torna( string $tipo, string $messaggio, string $scheda = '' ): void {
		set_transient( 'ga_avviso_' . get_current_user_id(), array( $tipo, $messaggio ), 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGINA . ( '' !== $scheda ? '&scheda=' . $scheda : '' ) ) );
		exit;
	}

	public static function schede(): array {
		return array(
			'collegamento' => __( 'Collegamento', 'gestione-associazione' ),
			'personalizza' => __( 'Personalizza', 'gestione-associazione' ),
			'guida'        => __( 'Guida', 'gestione-associazione' ),
		);
	}

	public static function azione(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permesso negato.', 'gestione-associazione' ), 403 );
		}
		check_admin_referer( 'ga_azione' );
		$azione = sanitize_key( wp_unslash( $_POST['azione'] ?? '' ) );
		try {
			switch ( $azione ) {
				case 'abbina':
					$esito = GA_Connettore::abbina(
						sanitize_text_field( wp_unslash( $_POST['indirizzo'] ?? '' ) ),
						sanitize_text_field( wp_unslash( $_POST['invito'] ?? '' ) ),
						sanitize_text_field( wp_unslash( $_POST['nome'] ?? get_bloginfo( 'name' ) ) )
					);
					self::torna( 'success', sprintf( __( 'Abbinamento registrato. Comunicate all\'amministratore del gestionale l\'impronta %s: la confronta con la sua e attiva il collegamento.', 'gestione-associazione' ), $esito['impronta'] ?? GA_Connettore::impronta() ) );
					break;
				case 'prova':
					$d = GA_Connettore::prova();
					self::torna( 'info', sprintf( __( 'Firma %1$s; scarto dell\'orologio %2$d secondi; collegamento %3$s; ambiti: %4$s.', 'gestione-associazione' ),
						$d['firma'] ?? '?', (int) ( $d['orologio']['scarto_secondi'] ?? 0 ), $d['controparte']['stato'] ?? '?',
						implode( ', ', $d['controparte']['ambiti'] ?? array() ) ?: '-' ) );
					break;
				case 'aggiorna':
					$eventi = GA_Eventi::aggiorna_cache();
					list( $creati, $aggiornati ) = GA_Eventi::sincronizza_articoli();
					$inviati = GA_Connettore::svuota_coda();
					self::torna( 'success', sprintf( __( '%1$d eventi letti; eventi del sito: %2$d creati, %3$d aggiornati; invii in coda consegnati: %4$d.', 'gestione-associazione' ), count( $eventi ), $creati, $aggiornati, $inviati ) );
					break;
				case 'articoli':
					$prima = GA_Eventi::impostazioni();
					$modo  = sanitize_key( wp_unslash( $_POST['modo'] ?? 'calendario' ) );
					$nuove = array(
						'modo'          => in_array( $modo, array( 'calendario', 'articoli', 'nessuno' ), true ) ? $modo : 'calendario',
						'attivi'        => 'nessuno' !== $modo,
						'stato'         => 'publish' === ( $_POST['stato'] ?? '' ) ? 'publish' : 'draft',
						'categoria'     => sanitize_text_field( wp_unslash( $_POST['categoria'] ?? '' ) ),
						'autore'        => (int) ( $_POST['autore'] ?? 0 ),
						'slug_archivio' => sanitize_title( wp_unslash( $_POST['slug_archivio'] ?? '' ) ) ?: $prima['slug_archivio'],
						'slug_evento'   => sanitize_title( wp_unslash( $_POST['slug_evento'] ?? '' ) ) ?: $prima['slug_evento'],
						'promo_auto'    => ! empty( $_POST['promo_auto'] ),
					);
					foreach ( array( 'modo', 'slug_archivio', 'slug_evento' ) as $chiave ) {
						if ( $nuove[ $chiave ] !== $prima[ $chiave ] ) {
							update_option( 'ga_calendario_flush', 1, false );  // nuove regole degli indirizzi
						}
					}
					update_option( 'ga_articoli', $nuove, false );
					self::torna( 'success', __( 'Impostazioni degli eventi salvate.', 'gestione-associazione' ) );
					break;
				case 'riprova_coda':
					$n = GA_Connettore::riprova_coda();
					$inviati = GA_Connettore::abbinato() ? GA_Connettore::svuota_coda() : 0;
					self::torna( 'success', sprintf( __( 'Invii rimessi in coda: %1$d; consegnati ora: %2$d.', 'gestione-associazione' ), $n, $inviati ) );
					break;
				case 'elimina_voce':
					$tolta = GA_Connettore::elimina_voce( sanitize_text_field( wp_unslash( $_POST['chiave'] ?? '' ) ) );
					self::torna( $tolta ? 'warning' : 'error', $tolta
						? __( 'Invio eliminato: quei dati non arriveranno al gestionale.', 'gestione-associazione' )
						: __( 'Invio non trovato.', 'gestione-associazione' ) );
					break;
				case 'personalizza':
					GA_Personalizza::salva( $_POST );  // ripulito campo per campo in salva()
					self::torna( 'success', __( 'Personalizzazioni salvate.', 'gestione-associazione' ), 'personalizza' );
					break;
				case 'personalizza_azzera':
					delete_option( GA_Personalizza::OPZIONE );
					self::torna( 'warning', __( 'Personalizzazioni tolte: moduli e pagine tornano come all\'installazione.', 'gestione-associazione' ), 'personalizza' );
					break;
				case 'scollega':
					GA_Connettore::scollega();
					self::torna( 'warning', __( 'Collegamento tolto da questo sito. Revocate anche la controparte nel gestionale.', 'gestione-associazione' ) );
					break;
			}
		} catch ( GA_Errore_Connettore $e ) {
			self::torna( 'error', $e->getMessage() );
		}
		self::torna( 'error', __( 'Azione sconosciuta.', 'gestione-associazione' ) );
	}

	private static function modulo( string $azione, string $contenuto, string $pulsante, string $classe = 'button-primary' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. wp_nonce_field( 'ga_azione', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="ga_azione"><input type="hidden" name="azione" value="' . esc_attr( $azione ) . '">'
			. $contenuto . '<p><button type="submit" class="button ' . esc_attr( $classe ) . '">' . esc_html( $pulsante ) . '</button></p></form>';
	}

	public static function pagina(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$avviso = get_transient( 'ga_avviso_' . get_current_user_id() );
		delete_transient( 'ga_avviso_' . get_current_user_id() );
		$s = GA_Connettore::stato();
		$scheda = sanitize_key( wp_unslash( $_GET['scheda'] ?? 'collegamento' ) );
		$scheda = array_key_exists( $scheda, self::schede() ) ? $scheda : 'collegamento';
		echo '<div class="wrap"><h1>' . esc_html__( 'Gestione Associazione', 'gestione-associazione' ) . '</h1>';
		if ( $avviso ) {
			echo '<div class="notice notice-' . esc_attr( $avviso[0] ) . '"><p>' . esc_html( $avviso[1] ) . '</p></div>';
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( self::schede() as $chiave => $etichetta ) {
			echo '<a class="nav-tab' . ( $scheda === $chiave ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGINA . '&scheda=' . $chiave ) ) . '">' . esc_html( $etichetta ) . '</a>';
		}
		echo '</nav>';
		if ( 'personalizza' === $scheda ) {
			self::pagina_personalizza();
			echo '</div>';
			return;
		}
		if ( 'guida' === $scheda ) {
			GA_Guida::mostra();
			echo '</div>';
			return;
		}
		if ( ! GA_Connettore::abbinato() ) {
			echo '<div class="notice notice-info inline"><p>' . wp_kses( sprintf( __( 'Prima volta? La <a href="%s">Guida</a> spiega passo per passo come collegare il sito e mettere i moduli nelle pagine.', 'gestione-associazione' ), esc_url( admin_url( 'options-general.php?page=' . self::PAGINA . '&scheda=guida' ) ) ), array( 'a' => array( 'href' => array() ) ) ) . '</p></div>';
		}
		$errore = get_option( 'ga_ultimo_errore' );
		if ( $errore ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'Ultimo aggiornamento non riuscito (%1$s): %2$s', 'gestione-associazione' ), wp_date( 'd/m/Y H:i', $errore['quando'] ), $errore['errore'] ) ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( 'Collegamento al gestionale', 'gestione-associazione' ) . '</h2>';
		if ( GA_Connettore::abbinato() ) {
			echo '<table class="form-table"><tr><th>' . esc_html__( 'Gestionale', 'gestione-associazione' ) . '</th><td>' . esc_html( ( $s['nome_istanza'] ?? '' ) . ' – ' . $s['indirizzo'] ) . '</td></tr>';
			echo '<tr><th>' . esc_html__( 'Impronta', 'gestione-associazione' ) . '</th><td><code>' . esc_html( GA_Connettore::impronta() ) . '</code><p class="description">' . esc_html__( 'Deve coincidere con quella mostrata dal gestionale (Sistema → Collegamenti), da confrontare per telefono o di persona prima di attivare il collegamento.', 'gestione-associazione' ) . '</p></td></tr>';
			echo '<tr><th>' . esc_html__( 'Abbinato il', 'gestione-associazione' ) . '</th><td>' . esc_html( wp_date( 'd/m/Y H:i', (int) $s['abbinato_il'] ) ) . '</td></tr></table>';
			echo self::modulo( 'prova', '', __( 'Prova il collegamento', 'gestione-associazione' ), 'button-secondary' );
			echo self::modulo( 'aggiorna', '', __( 'Aggiorna ora eventi, organigramma e cimeli', 'gestione-associazione' ), 'button-secondary' );
		} else {
			echo '<p>' . esc_html__( 'Nel gestionale, in Sistema → Collegamenti, l\'amministratore crea un invito per un\'«integrazione esterna» con gli ambiti necessari (domande, contatti, eventi e adesioni, organigramma, verifica tessere, cimeli) e vi comunica l\'indirizzo e il codice, valido 24 ore.', 'gestione-associazione' ) . '</p>';
			echo self::modulo( 'abbina',
				'<table class="form-table"><tr><th><label for="ga-indirizzo">' . esc_html__( 'Indirizzo del gestionale', 'gestione-associazione' ) . '</label></th><td><input id="ga-indirizzo" class="regular-text" type="url" name="indirizzo" placeholder="https://gestionale.example.org" required></td></tr>'
				. '<tr><th><label for="ga-invito">' . esc_html__( 'Codice d\'invito', 'gestione-associazione' ) . '</label></th><td><input id="ga-invito" class="regular-text" name="invito" required autocomplete="off"></td></tr>'
				. '<tr><th><label for="ga-nome">' . esc_html__( 'Nome di questo sito', 'gestione-associazione' ) . '</label></th><td><input id="ga-nome" class="regular-text" name="nome" value="' . esc_attr( get_bloginfo( 'name' ) ) . '"></td></tr></table>',
				__( 'Abbina', 'gestione-associazione' ) );
		}

		$opz = GA_Eventi::impostazioni();
		echo '<h2>' . esc_html__( 'Eventi sul sito', 'gestione-associazione' ) . '</h2>';
		echo '<p>' . esc_html__( 'Gli eventi segnati nel gestionale «pubblica sui siti collegati» diventano eventi del calendario del sito (consigliato) o articoli. Data, luogo, posti e adesione restano sempre quelli del gestionale; il testo e le foto che aggiungete non vengono toccati.', 'gestione-associazione' ) . '</p>';
		if ( class_exists( 'Tribe__Events__Main' ) && 'calendario' === $opz['modo'] && 'eventi' === $opz['slug_archivio'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The Events Calendar è attivo e usa già l\'indirizzo /eventi/: scegliete un altro indirizzo per il calendario (es. «calendario») oppure disattivate The Events Calendar.', 'gestione-associazione' ) . '</p></div>';
		}
		$autori = wp_dropdown_users( array( 'name' => 'autore', 'selected' => (int) $opz['autore'], 'echo' => false, 'capability' => 'edit_posts', 'show_option_none' => __( '— nessuno —', 'gestione-associazione' ), 'option_none_value' => 0 ) );
		echo self::modulo( 'articoli',
			'<table class="form-table"><tr><th>' . esc_html__( 'Modalità', 'gestione-associazione' ) . '</th><td><select name="modo">'
			. '<option value="calendario"' . selected( $opz['modo'], 'calendario', false ) . '>' . esc_html__( 'Calendario degli eventi del sito (consigliato)', 'gestione-associazione' ) . '</option>'
			. '<option value="articoli"' . selected( $opz['modo'], 'articoli', false ) . '>' . esc_html__( 'Articoli del blog', 'gestione-associazione' ) . '</option>'
			. '<option value="nessuno"' . selected( $opz['modo'], 'nessuno', false ) . '>' . esc_html__( 'Nessuno (solo shortcode e blocchi)', 'gestione-associazione' ) . '</option></select></td></tr>'
			. '<tr><th>' . esc_html__( 'Indirizzi del calendario', 'gestione-associazione' ) . '</th><td>' . esc_html( home_url( '/' ) ) . '<input name="slug_archivio" value="' . esc_attr( $opz['slug_archivio'] ) . '" class="small-text">/ · ' . esc_html( home_url( '/' ) ) . '<input name="slug_evento" value="' . esc_attr( $opz['slug_evento'] ) . '" class="small-text">/…'
			. ( 'calendario' === $opz['modo'] && get_post_type_archive_link( GA_Calendario::TIPO ) ? '<p class="description"><a href="' . esc_url( get_post_type_archive_link( GA_Calendario::TIPO ) ) . '">' . esc_html__( 'Apri il calendario', 'gestione-associazione' ) . '</a></p>' : '' ) . '</td></tr>'
			. '<tr><th>' . esc_html__( 'Articolo di presentazione', 'gestione-associazione' ) . '</th><td><label><input type="checkbox" name="promo_auto" value="1"' . checked( ! empty( $opz['promo_auto'] ), true, false ) . '> ' . esc_html__( 'Per ogni nuovo evento del calendario crea anche un articolo del blog che lo pubblicizza', 'gestione-associazione' ) . '</label><p class="description">' . esc_html__( 'Solo con il calendario. L\'articolo ha la locandina in evidenza, il testo dell\'evento e un riquadro con data, luogo e pulsante verso la pagina dell\'evento (sempre aggiornati); la pagina dell\'evento rimanda all\'articolo. Senza la spunta si crea a richiesta: Eventi → «Crea articolo di presentazione». Stato, categoria e autore sono quelli qui sotto.', 'gestione-associazione' ) . '</p></td></tr>'
			. '<tr><th>' . esc_html__( 'Stato', 'gestione-associazione' ) . '</th><td><select name="stato"><option value="draft"' . selected( $opz['stato'], 'draft', false ) . '>' . esc_html__( 'Bozza, da rivedere e pubblicare (consigliato)', 'gestione-associazione' ) . '</option><option value="publish"' . selected( $opz['stato'], 'publish', false ) . '>' . esc_html__( 'Pubblicato subito', 'gestione-associazione' ) . '</option></select></td></tr>'
			. '<tr><th>' . esc_html__( 'Categoria', 'gestione-associazione' ) . '</th><td><input name="categoria" value="' . esc_attr( $opz['categoria'] ) . '" class="regular-text"></td></tr>'
			. '<tr><th>' . esc_html__( 'Autore', 'gestione-associazione' ) . '</th><td>' . $autori . '</td></tr></table>',
			__( 'Salva', 'gestione-associazione' ), 'button-secondary' );

		$coda     = GA_Connettore::coda();
		$sospese  = array_filter( $coda, fn( $v ) => ! empty( $v['sospeso'] ) );
		$in_corso = count( $coda ) - count( $sospese );
		echo '<h2>' . esc_html__( 'Invii in coda', 'gestione-associazione' ) . '</h2>';
		if ( ! $coda ) {
			echo '<p>' . esc_html__( 'Nessun invio in attesa.', 'gestione-associazione' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'I dati in coda sono cifrati per il gestionale: il sito non li può leggere.', 'gestione-associazione' ) . '</p>';
			if ( $in_corso ) {
				echo '<p>' . esc_html( sprintf( _n( '%d invio in attesa: si riprova da solo, a intervalli crescenti (fino a 6 ore) per 7 giorni.', '%d invii in attesa: si riprova da soli, a intervalli crescenti (fino a 6 ore) per 7 giorni.', $in_corso, 'gestione-associazione' ), $in_corso ) ) . '</p>';
			}
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Dal', 'gestione-associazione' ) . '</th><th>' . esc_html__( 'Tipo', 'gestione-associazione' ) . '</th><th>' . esc_html__( 'Tentativi', 'gestione-associazione' ) . '</th><th>' . esc_html__( 'Stato e ultimo errore', 'gestione-associazione' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $coda as $voce ) {
				$stato = ! empty( $voce['sospeso'] )
					? __( 'Non consegnato', 'gestione-associazione' )
					: sprintf( __( 'Prossimo tentativo: %s', 'gestione-associazione' ), wp_date( 'd/m/Y H:i', max( (int) ( $voce['prossimo'] ?? 0 ), time() ) ) );
				echo '<tr><td>' . esc_html( wp_date( 'd/m/Y H:i', (int) $voce['dal'] ) ) . '</td><td><code>' . esc_html( $voce['percorso'] ) . '</code></td><td>' . (int) $voce['tentativi'] . '</td>'
					. '<td>' . esc_html( $stato ) . '<br><small>' . esc_html( $voce['errore'] ?? '' ) . '</small></td><td>'
					. self::modulo( 'elimina_voce', '<input type="hidden" name="chiave" value="' . esc_attr( $voce['chiave'] ) . '">', __( 'Elimina', 'gestione-associazione' ), 'button-link-delete' )
					. '</td></tr>';
			}
			echo '</tbody></table>';
			if ( $sospese ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( _n( '%d invio non consegnato: il gestionale lo ha rifiutato o non ha risposto per 7 giorni. Risolto il problema (collegamento attivo, orologio, dati), rimettetelo in coda; altrimenti eliminatelo.', '%d invii non consegnati: il gestionale li ha rifiutati o non ha risposto per 7 giorni. Risolto il problema (collegamento attivo, orologio, dati), rimetteteli in coda; altrimenti eliminateli.', count( $sospese ), 'gestione-associazione' ), count( $sospese ) ) ) . '</p></div>';
			}
			echo self::modulo( 'riprova_coda', '', __( 'Riprova ora tutti gli invii', 'gestione-associazione' ), 'button-secondary' );
		}

		$cache = get_option( GA_Eventi::CACHE, array() );
		echo '<h2>' . esc_html__( 'Sul sito', 'gestione-associazione' ) . '</h2><p>' . esc_html( sprintf( __( 'Eventi in cache: %1$d (letti il %2$s). Shortcode e blocchi da mettere nelle pagine: vedi la scheda Guida.', 'gestione-associazione' ),
			count( $cache['eventi'] ?? array() ), isset( $cache['letto_il'] ) ? wp_date( 'd/m/Y H:i', $cache['letto_il'] ) : '-' ) ) . '</p>';

		$foto = GA_Cimeli::foto_disponibili();
		if ( $foto ) {
			echo '<h2>' . esc_html__( 'Foto dei cimeli', 'gestione-associazione' ) . '</h2><p>' . esc_html__( 'Per mettere una foto in una pagina copiate il suo shortcode (o usate il blocco «Foto di un cimelio» con il codice).', 'gestione-associazione' ) . '</p><div class="ga-foto-admin">';
			foreach ( $foto as $id => list( $nome, $didascalia, $url ) ) {
				echo '<figure><img src="' . esc_url( $url ) . '" alt="" loading="lazy"><figcaption><strong>' . esc_html( $nome ) . '</strong>' . ( '' !== $didascalia ? ' · ' . esc_html( $didascalia ) : '' ) . '<br><code>[ga_foto_cimelio id="' . esc_html( $id ) . '"]</code></figcaption></figure>';
			}
			echo '</div><style>.ga-foto-admin{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px}.ga-foto-admin img{width:100%;aspect-ratio:4/3;object-fit:cover}.ga-foto-admin code{font-size:11px;user-select:all}</style>';
		}

		if ( GA_Connettore::abbinato() ) {
			echo self::modulo( 'scollega', '', __( 'Togli il collegamento', 'gestione-associazione' ), 'button-link-delete' );
		}
		echo '</div>';
	}

	// --- scheda Personalizza -----------------------------------------------------------------------

	private static function area( string $nome, string $valore, string $segnaposto, int $righe = 2 ): string {
		return '<textarea class="large-text" rows="' . $righe . '" name="' . esc_attr( $nome ) . '" placeholder="' . esc_attr( $segnaposto ) . '">' . esc_textarea( $valore ) . '</textarea>';
	}

	private static function pagina_personalizza(): void {
		$o = GA_Personalizza::opzioni();
		$h = '<p>' . esc_html__( 'Lasciate vuoto un testo per usare quello predefinito (mostrato in grigio). Le modifiche valgono per tutti i moduli del sito, shortcode e blocchi. Nei testi lunghi si possono usare grassetto, corsivo e collegamenti (HTML semplice).', 'gestione-associazione' ) . '</p>';

		$h .= '<h2>' . esc_html__( 'Testi e campi dei moduli', 'gestione-associazione' ) . '</h2>';
		$campi_reg = GA_Personalizza::campi_regolabili();
		$stati     = array(
			'facoltativo'  => __( 'Facoltativo', 'gestione-associazione' ),
			'obbligatorio' => __( 'Obbligatorio', 'gestione-associazione' ),
			'nascosto'     => __( 'Nascosto', 'gestione-associazione' ),
		);
		foreach ( GA_Personalizza::nomi_moduli() as $modulo => $nome ) {
			$h .= '<h3>' . esc_html( $nome ) . '</h3><table class="form-table">';
			foreach ( GA_Personalizza::testi_regolabili() as $chiave => $etichetta ) {
				if ( 'adesione' === $modulo && 'nota' === $chiave ) {
					continue;
				}
				$valore = (string) ( $o['testi'][ $modulo ][ $chiave ] ?? '' );
				$pred   = GA_Personalizza::predefinito( $modulo, $chiave );
				$campo  = 'pulsante' === $chiave
					? '<input class="regular-text" name="testi[' . esc_attr( $modulo ) . '][pulsante]" value="' . esc_attr( $valore ) . '" placeholder="' . esc_attr( $pred ) . '">'
					: self::area( 'testi[' . $modulo . '][' . $chiave . ']', $valore, '' !== $pred ? $pred : __( '(nessun testo)', 'gestione-associazione' ) );
				$h .= '<tr><th>' . esc_html( $etichetta ) . '</th><td>' . $campo . '</td></tr>';
			}
			$righe = '';
			foreach ( $campi_reg[ $modulo ] as $campo => $etichetta ) {
				$attuale = GA_Personalizza::stato_campo( $modulo, $campo );
				$righe  .= '<label class="ga-campo-stato">' . esc_html( $etichetta ) . ' <select name="campi[' . esc_attr( $modulo ) . '][' . esc_attr( $campo ) . ']">';
				foreach ( $stati as $stato => $nome_stato ) {
					if ( ! in_array( $stato, GA_Personalizza::stati_ammessi( $campo ), true ) ) {
						continue;
					}
					$righe .= '<option value="' . esc_attr( $stato ) . '"' . selected( $attuale, $stato, false ) . '>' . esc_html( $nome_stato ) . '</option>';
				}
				$righe .= '</select></label> ';
			}
			$fissi = array(
				'contatti' => __( 'Sempre obbligatori: nome, email, messaggio.', 'gestione-associazione' ),
				'domanda'  => __( 'Sempre obbligatori (li richiede il gestionale): cognome, nome, codice fiscale, nascita, residenza, statuto e consenso al trattamento.', 'gestione-associazione' ),
				'adesione' => __( 'Sempre obbligatorio: cognome. Gli accompagnatori compaiono se l\'evento li prevede.', 'gestione-associazione' ),
			);
			$h .= '<tr><th>' . esc_html__( 'Campi', 'gestione-associazione' ) . '</th><td>' . $righe . '<p class="description">' . esc_html( $fissi[ $modulo ] ) . '</p></td></tr></table>';
		}

		$a  = $o['aspetto'];
		$h .= '<h2>' . esc_html__( 'Aspetto', 'gestione-associazione' ) . '</h2><p>' . esc_html__( 'Il plugin usa i caratteri e i colori del tema. Qui potete dare un colore ai pulsanti e ai bordi e incorniciare i moduli; per altro usate Aspetto → Personalizza → CSS aggiuntivo (le classi sono elencate nella Guida).', 'gestione-associazione' ) . '</p><table class="form-table">';
		$h .= '<tr><th><label for="ga-colore">' . esc_html__( 'Colore principale', 'gestione-associazione' ) . '</label></th><td><input id="ga-colore" name="colore" value="' . esc_attr( $a['colore'] ) . '" placeholder="#1e5aa8" pattern="#[0-9A-Fa-f]{3}([0-9A-Fa-f]{3})?" class="small-text"> <span class="description">' . esc_html__( 'Codice esadecimale (es. #1e5aa8); vuoto = quello del tema. Il testo dei pulsanti diventa bianco: scegliete un colore scuro.', 'gestione-associazione' ) . '</span></td></tr>';
		$h .= '<tr><th><label for="ga-larghezza">' . esc_html__( 'Larghezza dei campi', 'gestione-associazione' ) . '</label></th><td><input id="ga-larghezza" type="number" min="20" max="80" name="larghezza" value="' . (int) $a['larghezza'] . '" class="small-text"> em</td></tr>';
		$h .= '<tr><th><label for="ga-locandina">' . esc_html__( 'Larghezza massima della locandina', 'gestione-associazione' ) . '</label></th><td><input id="ga-locandina" type="number" min="150" max="1200" step="10" name="locandina" value="' . GA_Personalizza::larghezza_locandina() . '" class="small-text"> px<p class="description">' . esc_html__( 'La locandina degli eventi non supera mai questa larghezza, qualunque sia la dimensione dell\'immagine caricata (negli elenchi degli eventi la metà; sui telefoni si adatta allo schermo). Vale anche quando è l\'immagine in evidenza della pagina; cliccandola si apre intera.', 'gestione-associazione' ) . '</p></td></tr>';
		$h .= '<tr><th>' . esc_html__( 'Riquadro', 'gestione-associazione' ) . '</th><td><label><input type="checkbox" name="riquadro" value="1"' . checked( ! empty( $a['riquadro'] ), true, false ) . '> ' . esc_html__( 'Incornicia i moduli con un bordo leggero', 'gestione-associazione' ) . '</label></td></tr></table>';

		$h .= '<h2>' . esc_html__( 'Protezione dallo spam', 'gestione-associazione' ) . '</h2><table class="form-table"><tr><th><label for="ga-invii">' . esc_html__( 'Invii al giorno', 'gestione-associazione' ) . '</label></th><td><input id="ga-invii" type="number" min="0" max="100" class="small-text" name="invii_al_giorno" value="' . (int) $o['protezione']['invii_al_giorno'] . '"> ' . esc_html__( 'per ogni email', 'gestione-associazione' ) . '<p class="description">' . esc_html__( 'Quanti invii accetta ogni modulo (contatti, domanda, adesione) in 24 ore da una stessa email; per le adesioni il conto è per evento. 1 = un messaggio al giorno; 0 = nessun limite. Ogni modulo aperto si invia comunque una volta sola.', 'gestione-associazione' ) . '</p></td></tr>'
			. '<tr><th><label for="ga-invii-ip">' . esc_html__( 'Invii al giorno dallo stesso indirizzo IP', 'gestione-associazione' ) . '</label></th><td><input id="ga-invii-ip" type="number" min="0" max="500" class="small-text" name="invii_ip_al_giorno" value="' . (int) $o['protezione']['invii_ip_al_giorno'] . '"> ' . esc_html( sprintf( __( '(ora vale %d)', 'gestione-associazione' ), GA_Personalizza::invii_ip_al_giorno() ) ) . '<p class="description">' . esc_html__( 'Ferma le raffiche di chi cambia email a ogni invio. Lo stesso indirizzo IP è condiviso da famiglie, uffici e operatori mobili: non metteteci un numero troppo basso. 0 = automatico (5 volte il numero per email, almeno 5); mai meno del numero per email.', 'gestione-associazione' ) . '</p></td></tr></table>';
		$h .= '<h2>' . esc_html__( 'Privacy', 'gestione-associazione' ) . '</h2><table class="form-table"><tr><th><label for="ga-informativa">' . esc_html__( 'Indirizzo dell\'informativa', 'gestione-associazione' ) . '</label></th><td><input id="ga-informativa" type="url" class="large-text" name="informativa" value="' . esc_attr( $o['privacy']['informativa'] ) . '" placeholder="' . esc_attr( (string) get_privacy_policy_url() ) . '"><p class="description">' . esc_html__( 'Collegata alla casella «Ho letto l\'informativa sulla privacy» dei moduli contatti e adesione e alla domanda di iscrizione (se lo shortcode non ne indica un\'altra). Vuoto = la pagina privacy di WordPress (Impostazioni → Privacy).', 'gestione-associazione' ) . '</p></td></tr></table>';

		$av = $o['avvisi'];
		$h .= '<h2>' . esc_html__( 'Avvisi via email', 'gestione-associazione' ) . '</h2><p>' . esc_html__( 'Le email partono dal sito (come quelle di WordPress) e non contengono i dati inviati: quelli restano solo nel gestionale, per riservatezza.', 'gestione-associazione' ) . '</p><table class="form-table">';
		$h .= '<tr><th><label for="ga-destinatari">' . esc_html__( 'Avvisare', 'gestione-associazione' ) . '</label></th><td><input id="ga-destinatari" class="large-text" name="destinatari" value="' . esc_attr( $av['destinatari'] ) . '" placeholder="segreteria@example.org, presidente@example.org"><p>';
		foreach ( GA_Personalizza::nomi_moduli() as $modulo => $nome ) {
			$h .= '<label><input type="checkbox" name="avvisi_moduli[]" value="' . esc_attr( $modulo ) . '"' . checked( in_array( $modulo, (array) $av['moduli'], true ), true, false ) . '> ' . esc_html( $nome ) . '</label> &nbsp; ';
		}
		$h .= '</p><p class="description">' . esc_html__( 'A ogni invio dai moduli scelti arriva un avviso a questi indirizzi.', 'gestione-associazione' ) . '</p></td></tr>';
		$h .= '<tr><th>' . esc_html__( 'Ricevuta a chi scrive', 'gestione-associazione' ) . '</th><td><label><input type="checkbox" name="ricevuta" value="1"' . checked( ! empty( $av['ricevuta'] ), true, false ) . '> ' . esc_html__( 'Manda una conferma all\'email indicata nel modulo', 'gestione-associazione' ) . '</label>'
			. self::area( 'testo_ricevuta', (string) $av['testo_ricevuta'], __( 'Buongiorno, abbiamo ricevuto il vostro invio. Vi risponderemo appena possibile.', 'gestione-associazione' ), 4 ) . '</td></tr></table>';

		$og     = $o['organigramma'];
		$organi = array_unique( array_filter( array_map( fn( $x ) => (string) ( $x['organo'] ?? '' ), GA_Eventi::organigramma() ) ) );
		$h .= '<h2>' . esc_html__( 'Organigramma', 'gestione-associazione' ) . '</h2><table class="form-table"><tr><th>' . esc_html__( 'Organi da non mostrare', 'gestione-associazione' ) . '</th><td>';
		if ( $organi ) {
			foreach ( $organi as $organo ) {
				$h .= '<label><input type="checkbox" name="organi_nascosti[]" value="' . esc_attr( $organo ) . '"' . checked( in_array( $organo, (array) $og['nascosti'], true ), true, false ) . '> ' . esc_html( $organo ) . '</label><br>';
			}
		} else {
			$h .= '<p class="description">' . esc_html__( 'L\'organigramma non è ancora stato letto dal gestionale.', 'gestione-associazione' ) . '</p>';
		}
		$h .= '</td></tr><tr><th>' . esc_html__( 'Formato', 'gestione-associazione' ) . '</th><td><select name="organi_formato"><option value="elenco"' . selected( $og['formato'], 'elenco', false ) . '>' . esc_html__( 'Elenco', 'gestione-associazione' ) . '</option><option value="tabella"' . selected( $og['formato'], 'tabella', false ) . '>' . esc_html__( 'Tabella', 'gestione-associazione' ) . '</option></select></td></tr></table>';

		echo self::modulo( 'personalizza', $h, __( 'Salva le personalizzazioni', 'gestione-associazione' ) );  // phpcs:ignore WordPress.Security.EscapeOutput -- costruito con esc_*
		echo self::modulo( 'personalizza_azzera', '', __( 'Torna alle impostazioni predefinite', 'gestione-associazione' ), 'button-link-delete' );  // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<style>.ga-campo-stato{display:inline-block;margin:0 1.5em .5em 0}</style>';
	}
}
