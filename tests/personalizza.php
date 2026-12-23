<?php
/**
 * Progetto:    Gestione Associazione - connettore WordPress
 * Autore:      Bartolomeo Santoro aka IZ0BEC
 * Email:       info@iz0bec.info
 * Descrizione: Prova delle personalizzazioni senza WordPress (funzioni minime simulate): pulizia
 *              di ciò che salva l'amministratore, testi predefiniti, stati dei campi, CSS, indirizzi
 *              degli avvisi. Uso: php tests/personalizza.php
 * Licenza:     CC0 1.0 Universal (pubblico dominio)
 * SPDX-License-Identifier: CC0-1.0
 */

define( 'ABSPATH', __DIR__ );
$GLOBALS['opzioni'] = array();
$GLOBALS['filtri']  = array();

function get_option( $n, $d = false ) { return $GLOBALS['opzioni'][ $n ] ?? $d; }
function update_option( $n, $v, $a = null ) { $GLOBALS['opzioni'][ $n ] = $v; return true; }
function __( $s, $d = '' ) { return $s; }
function wp_parse_args( $a, $d ) { return array_merge( $d, (array) $a ); }
function wp_unslash( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return (bool) filter_var( $s, FILTER_VALIDATE_EMAIL ); }
function sanitize_hex_color( $s ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $s ) ? $s : null; }
function wp_kses_post( $s ) { return preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', '', (string) $s ); }
function esc_url_raw( $s, $p = null ) { return preg_match( '#^https?://#', (string) $s ) ? $s : ''; }
function get_privacy_policy_url() { return 'https://sito.example/privacy-policy/'; }
function apply_filters( $n, $v, ...$a ) { foreach ( $GLOBALS['filtri'][ $n ] ?? array() as $f ) { $v = $f( $v, ...$a ); } return $v; }

require __DIR__ . '/../includes/personalizza.php';

$falliti = 0;
function controlla( string $nome, bool $esito ): void {
	global $falliti;
	if ( ! $esito ) {
		$falliti++;
		fwrite( STDERR, "FALLITO: $nome\n" );
	}
}

// senza nulla salvato: predefiniti
controlla( 'pulsante predefinito', GA_Personalizza::testo( 'contatti', 'pulsante' ) === 'Invia' );
controlla( 'campo facoltativo di base', GA_Personalizza::stato_campo( 'domanda', 'email' ) === 'facoltativo' );
controlla( 'informativa obbligatoria di base', GA_Personalizza::stato_campo( 'contatti', 'privacy' ) === 'obbligatorio' );
controlla( 'informativa: pagina privacy di WordPress', GA_Personalizza::informativa() === 'https://sito.example/privacy-policy/' );
controlla( 'invii al giorno: 5 di base', 5 === GA_Personalizza::invii_al_giorno() );
controlla( 'CSS senza colore', ! str_contains( GA_Personalizza::css(), 'background' ) );

GA_Personalizza::salva( array(
	'testi'           => array( 'contatti' => array( 'intro' => 'Ciao <script>alert(1)</script><b>a</b>', 'pulsante' => '<i>Manda</i>', 'conferma' => '   ' ), 'inventato' => array( 'intro' => 'x' ) ),
	'campi'           => array( 'contatti' => array( 'telefono' => 'obbligatorio', 'oggetto' => 'strano' ), 'domanda' => array( 'consenso_immagini' => 'obbligatorio' ) ),
	'colore'          => 'red; } body { display:none',
	'larghezza'       => '5',
	'destinatari'     => "a@example.org\nnon-valido, a@example.org; b@example.org",
	'avvisi_moduli'   => array( 'domanda', 'falso' ),
	'organi_nascosti' => array( 'Collegio <b>dei</b> revisori', '' ),
	'organi_formato'  => 'griglia',
	'informativa'     => 'javascript:alert(1)',
	'invii_al_giorno' => '500',
) );
$o = GA_Personalizza::opzioni();
controlla( 'niente script nei testi', ! str_contains( $o['testi']['contatti']['intro'], 'script' ) && str_contains( $o['testi']['contatti']['intro'], '<b>a</b>' ) );
controlla( 'pulsante senza HTML', $o['testi']['contatti']['pulsante'] === 'Manda' );
controlla( 'testo vuoto non salvato', ! isset( $o['testi']['contatti']['conferma'] ) );
controlla( 'modulo inventato ignorato', ! isset( $o['testi']['inventato'] ) );
controlla( 'stato sconosciuto → facoltativo', $o['campi']['contatti']['oggetto'] === 'facoltativo' );
controlla( 'consenso mai obbligatorio', $o['campi']['domanda']['consenso_immagini'] === 'facoltativo' );
controlla( 'colore non valido scartato', '' === $o['aspetto']['colore'] && ! str_contains( GA_Personalizza::css(), 'display:none' ) );
controlla( 'larghezza minima 20', 20 === $o['aspetto']['larghezza'] );
controlla( 'indirizzi validi e unici', $o['avvisi']['destinatari'] === 'a@example.org, b@example.org' );
controlla( 'solo moduli veri', $o['avvisi']['moduli'] === array( 'domanda' ) );
controlla( 'organi ripuliti', $o['organigramma']['nascosti'] === array( 'Collegio dei revisori' ) );
controlla( 'formato sconosciuto → elenco', 'elenco' === $o['organigramma']['formato'] );
controlla( 'invii al giorno al massimo 100', 100 === GA_Personalizza::invii_al_giorno() );
controlla( 'informativa non valida scartata', GA_Personalizza::informativa() === 'https://sito.example/privacy-policy/' );
controlla( 'informativa non salvata nel form → resta obbligatoria', GA_Personalizza::stato_campo( 'adesione', 'privacy' ) === 'obbligatorio' );
controlla( 'testo scelto usato', GA_Personalizza::testo( 'contatti', 'pulsante' ) === 'Manda' );
controlla( 'conferma vuota → predefinita', GA_Personalizza::testo( 'contatti', 'conferma' ) === 'Messaggio inviato. Grazie!' );
controlla( 'telefono obbligatorio', GA_Personalizza::stato_campo( 'contatti', 'telefono' ) === 'obbligatorio' );

// filtri per il codice
$GLOBALS['filtri']['ga_campo'][] = fn( $s, $m, $c ) => 'oggetto' === $c ? 'nascosto' : $s;
$GLOBALS['filtri']['ga_testo'][] = fn( $t, $m, $k ) => 'pulsante' === $k ? strtoupper( $t ) : $t;
controlla( 'filtro ga_campo', GA_Personalizza::stato_campo( 'contatti', 'oggetto' ) === 'nascosto' );
controlla( 'filtro ga_testo', GA_Personalizza::testo( 'contatti', 'pulsante' ) === 'MANDA' );
$GLOBALS['filtri']['ga_campo'][] = fn() => 'inventato';
controlla( 'stato dal filtro controllato', GA_Personalizza::stato_campo( 'contatti', 'telefono' ) === 'facoltativo' );

$GLOBALS["filtri"] = array();
// informativa: mai «facoltativa», si può nascondere; indirizzo scelto
GA_Personalizza::salva( array( 'campi' => array( 'contatti' => array( 'privacy' => 'facoltativo' ), 'adesione' => array( 'privacy' => 'nascosto' ) ), 'informativa' => 'https://altro.example/privacy' ) );
controlla( 'informativa facoltativa → obbligatoria', GA_Personalizza::stato_campo( 'contatti', 'privacy' ) === 'obbligatorio' );
controlla( 'informativa nascosta', GA_Personalizza::stato_campo( 'adesione', 'privacy' ) === 'nascosto' );
controlla( 'invii al giorno non inviati → 5', 5 === GA_Personalizza::invii_al_giorno() );
GA_Personalizza::salva( array( 'invii_al_giorno' => '1' ) );
controlla( 'un invio al giorno', 1 === GA_Personalizza::invii_al_giorno() );
controlla( 'locandina: 400 px di base', 400 === GA_Personalizza::larghezza_locandina() && str_contains( GA_Personalizza::css(), 'min(100%,400px)' ) );
GA_Personalizza::salva( array( 'locandina' => '5000' ) );
controlla( 'locandina: al massimo 1200', 1200 === GA_Personalizza::larghezza_locandina() );
GA_Personalizza::salva( array( 'locandina' => '300', 'invii_al_giorno' => '1' ) );
controlla( 'locandina scelta, elenchi a metà', str_contains( GA_Personalizza::css(), 'min(100%,300px)' ) && str_contains( GA_Personalizza::css(), 'min(100%,150px)' ) );
controlla( 'IP automatico: almeno 5', 5 === GA_Personalizza::invii_ip_al_giorno() );
GA_Personalizza::salva( array( 'invii_al_giorno' => '3', 'invii_ip_al_giorno' => '2' ) );
controlla( 'IP mai meno che per email', 3 === GA_Personalizza::invii_ip_al_giorno() );
GA_Personalizza::salva( array( 'invii_al_giorno' => '1', 'invii_ip_al_giorno' => '20' ) );
controlla( 'IP scelto', 20 === GA_Personalizza::invii_ip_al_giorno() );
GA_Personalizza::salva( array( 'invii_al_giorno' => '0', 'invii_ip_al_giorno' => '20' ) );
controlla( 'nessun limite vale anche per IP', 0 === GA_Personalizza::invii_ip_al_giorno() );
GA_Personalizza::salva( array( 'campi' => array( 'adesione' => array( 'privacy' => 'nascosto' ) ), 'informativa' => 'https://altro.example/privacy' ) );
controlla( 'informativa scelta', GA_Personalizza::informativa() === 'https://altro.example/privacy' );

// colore valido nel CSS
GA_Personalizza::salva( array( 'colore' => '#1e5aa8', 'larghezza' => '40', 'riquadro' => '1' ) );
$css = GA_Personalizza::css();
controlla( 'CSS con colore e riquadro', str_contains( $css, '#1e5aa8' ) && str_contains( $css, 'max-width:40em' ) && str_contains( $css, 'border-radius' ) );

echo $falliti ? "Falliti: $falliti\n" : "Tutto bene\n";
exit( $falliti ? 1 : 0 );
