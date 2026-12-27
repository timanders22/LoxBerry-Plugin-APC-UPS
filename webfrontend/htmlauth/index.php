<?php
/**
 * APC-UPS NG - Admin-Oberflaeche
 * Reiter: Einstellungen | MQTT | Einbindung in Loxone | Test | Logdateien
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 *
 * ==== Was sich mit 1.2.0 geaendert hat ====
 *
 * 1. **Der Reiter MQTT fehlte.** Der Haken lag in Einstellungen, das
 *    Themenpraefix ebenfalls, die Themen-Tabelle in "Einbindung in Loxone",
 *    der Broker-Zustand auch dort. Der Schluessel REITER.MQTT stand seit
 *    jeher in beiden Sprachdateien und wurde nirgends benutzt.
 * 2. **Das einzutragende Abo stand nirgends.** Eine Suche ueber das ganze
 *    Plugin nach dem Thema mit Platzhalter ergab null Treffer. Ohne diesen
 *    Eintrag im MQTT-Gateway kommt am Miniserver nichts an - das ist die
 *    haeufigste Fehlerursache ueberhaupt.
 * 3. **Die Baustein-Liste fehlte.** Der Reiter sagte, welche Themen
 *    ankommen, aber nicht, was man in Loxone daraus baut.
 * 4. **Die Reiter wurden nur vom JavaScript geschaltet.** sm-active kam an
 *    keiner der acht Stellen vom Server, und Links gab es nicht. Fiel das
 *    Skript aus, war die Seite leer - alle Bereiche stehen auf display:none.
 * 5. **Eine CSS-Eigenschaft steckte in einem Sprachschluessel.** Der erste
 *    Wortteil der Eigenschaft text-shadow war als uebersetzbarer Wert
 *    abgelegt und wurde im Stilblock wieder davorgesetzt. Wer ihn
 *    uebersetzt, schaltet den Schattenschutz des Hausstandards ab.
 *    Der Schluesselname steht hier bewusst NICHT: ein Kommentar, der die
 *    gesuchte Form woertlich enthaelt, macht jede Suche danach blind.
 * 6. **Zwei Sprachwerte begannen mit "> ".** Das war das schliessende
 *    Zeichen des <input>-Tags. Wer es beim Uebersetzen wegnimmt - und das
 *    tut jeder, der den Wert fuer einen Satz haelt -, erzeugt unschliessbares
 *    HTML.
 * 7. **Der Speichern-Knopf war gruen** und trug gar keine Farbklasse.
 *    Speichern veraendert etwas und ist deshalb orange.
 * 8. **Die Beanstandung zur E-Mail-Adresse erreichte den Anwender nie.**
 *    Sie stand in $ap_hinweis, und derselbe Name wurde beim erfolgreichen
 *    Speichern unbedingt ueberschrieben. Beanstandungen werden jetzt
 *    gesammelt.
 * 9. **data_valid wurde nicht angezeigt.** Bei abgezogenem USB-Kabel
 *    lieferte apcaccess einen vollstaendig aussehenden Datensatz mit
 *    Nullen, und die Oberflaeche zeigte ihn ohne Vorbehalt.
 * 10. **Der Downloadname trug keine Anfuehrungszeichen** und kein VI_.
 * 11. **Die Ueberschrift im Reiter Logdateien hiess "Protokoll"**,
 *    englisch "Log". Der Beschluss vom 14.08.2026 sagt "Logdateien" bzw.
 *    "Log files".
 * 12. **Die Formulare trugen kein Merkmal gegen fremde Absender.** Eine
 *    fremde Seite konnte im angemeldeten Browser "Dienst anhalten"
 *    ausloesen.
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1, 'tts_ziel_loeschen' => 1,
    'tts_ziel_sprache' => 1, 'tts_ziel_wo' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require_once __DIR__ . '/ap_lib.php';

$ap_p = ap_paths();
if ($ap_p['home']) {
    $ap_sdk = $ap_p['home'] . '/libs/phplib/loxberry_system.php';
    if (file_exists($ap_sdk)) {
        require_once $ap_sdk;
        require_once $ap_p['home'] . '/libs/phplib/loxberry_web.php';
        // loxberry_system.php ueberschreibt beim Einbinden Globale des
        // Aufrufers. Deshalb heisst hier alles ap_... und die Pfade werden
        // danach neu geholt.
        $ap_p = ap_paths();
    }
}

/* ================= Reiter =================
 *
 * Die Namen stehen an drei Stellen: hier als Positivliste, unten als Leiste
 * und als id am Bereich. Alle drei sind AUSGESCHRIEBEN - und das ist eine
 * bewusste Entscheidung gegen eine erzeugte Liste:
 *
 *   hausstandard_pruefen.py sucht die Positivliste als Literal (entweder
 *   ^tab-(a|b|c) oder array('tab-a', ...)) und die Leiste als
 *   data-ziel="tab-…". Wird eines davon erzeugt, findet das Werkzeug es
 *   nicht, meldet die Spalte als "trifft nicht zu" - und das sieht aus wie
 *   in Ordnung. Dieser Fehler steht in REGELN_1 dreimal.
 *
 * Der Preis dafuer ist, dass die drei Stellen auseinanderlaufen koennen.
 * Dagegen steht keine Hoffnung, sondern eine Pruefzeile: der Reiter Test
 * haelt Positivliste, Leiste und Bereichs-ids gegeneinander und wird rot,
 * sobald eine der drei abweicht. */
$ap_reiter = array('tab-settings', 'tab-schaubild', 'tab-mqtt', 'tab-loxone', 'tab-test', 'tab-log');

$tab = 'tab-settings';
if (isset($_POST['activetab']) && in_array((string) $_POST['activetab'], $ap_reiter, true)) {
    $tab = (string) $_POST['activetab'];
} elseif (isset($_GET['form'])
          && in_array('tab-' . (string) $_GET['form'], $ap_reiter, true)) {
    $tab = 'tab-' . (string) $_GET['form'];
}

/** ' sm-active', wenn dieser Bereich der offene ist. */
function ap_aktiv($id)
{
    global $tab;
    return $tab === $id ? ' sm-active' : '';
}

/** X-2: der Wert eines Feldes - nach einer Beanstandung DIESES Formulars der
 *  eingetippte, sonst der gespeicherte. */
function ap_fwert($formular, $k, $gespeichert)
{
    global $ap_eingaben;
    if (is_array($ap_eingaben) && $ap_eingaben['formular'] === $formular
        && array_key_exists($k, $ap_eingaben['werte'])) {
        return $ap_eingaben['werte'][$k];
    }
    return (string) $gespeichert;
}

/** X-2: Merkmal eines beanstandeten Feldes (roter Rahmen, aria-invalid).
 *  Klasse sm-beanstandet wie im uebrigen Bestand (bis 1.2.16 sm-falsch). */
function ap_fmark($formular, $k)
{
    global $ap_eingaben;
    if (is_array($ap_eingaben) && $ap_eingaben['formular'] === $formular
        && in_array($k, $ap_eingaben['falsch'], true)) {
        return ' class="sm-beanstandet" aria-invalid="true"';
    }
    return '';
}

$ap_saved     = false;
$ap_fehler    = array();   // harte Beanstandungen
$ap_hinweise  = array();   // Meldungen, die das Speichern nicht verhindern
// Meldungen MIT Auszeichnung, schon maskiert zusammengesetzt (U2): bis 1.2.13
// lief "Die Datei wurde <b>nicht</b> uebernommen" durch ap_e() und stand mit
// sichtbaren Tags auf der Seite.
$ap_fehler_html = array();
// X-2: die Eingaben eines beanstandeten Formulars (null = keine).
$ap_eingaben = null;

$ap_heil = ap_config_heilen();
if ($ap_heil === 'geheilt') {
    $ap_hinweise[] = sprintf(ap_t('TEXT.KONFIG_GEHEILT'), $ap_p['config']);
} elseif ($ap_heil === 'fehler') {
    $ap_fehler[] = sprintf(ap_t('TEXT.KONFIG_NICHT_GEHEILT'), $ap_p['config']);
}
list($ap_cfg, $ap_altformat) = ap_config_read();

/* ============ Merkmal gegen fremde Absender ============
 *
 * Jedes Formular fuehrt es mit, und EINE Pruefung steht vor allen Handlern.
 * Ohne das konnte eine fremde Seite im angemeldeten Browser des Anwenders
 * "Dienst anhalten" ausloesen - der Browser schickt die LoxBerry-Anmeldung
 * mit. Bei einem USV-Plugin heisst das: die Netzausfallmeldung hoert auf,
 * ohne dass es jemand merkt.
 *
 * Das Merkmal entsteht beim ersten Aufruf der Oberflaeche und ueberlebt
 * jedes Speichern, weil der Speicher-Handler den Bestand uebernimmt statt
 * die Konfiguration neu zu bauen.
 */
if (ap_roh($ap_cfg, 'formtoken') === '' && ap_config_verloren() === null) {
    $neu = $ap_cfg;
    $neu['formtoken'] = bin2hex(function_exists('random_bytes')
        ? random_bytes(16) : pack('N4', mt_rand(), mt_rand(), mt_rand(), mt_rand()));
    if (ap_config_write($neu)) {
        list($ap_cfg, $ap_altformat) = ap_config_read();
    }
}
$ap_formtoken = ap_roh($ap_cfg, 'formtoken');

/* Mit isset: unter der Kommandozeile gibt es REQUEST_METHOD nicht. Auf der
 * Anlage setzt die SAPI ihn immer, ein Prueflauf ueber die Kommandozeile aber
 * nicht - dort meldete diese Zeile unter 7.4 einen Hinweis und unter 8.4 eine
 * Warnung. Form wie im uebrigen Bestand (13.09.2026). */
$ap_ist_post = (isset($_SERVER['REQUEST_METHOD'])
                && $_SERVER['REQUEST_METHOD'] === 'POST');
// Auch ein abgewiesener POST endet mit der Umleitung (U1).
$ap_war_post = $ap_ist_post;
if ($ap_ist_post) {
    $mit = isset($_POST['ap_form']) ? (string) $_POST['ap_form'] : '';
    if ($ap_formtoken === '' || !hash_equals($ap_formtoken, $mit)) {
        // Abweisen, nicht zurechtbiegen. Und sagen, was zu tun ist - ein
        // abgelaufenes Merkmal nach einem Neustart sieht sonst aus wie ein
        // Fehler des Plugins.
        $ap_ist_post = false;
        $ap_fehler[] = ap_t('TEXT.FORMULAR_ABGEWIESEN');
    }
}

/* ==================================================================
 * DIE HANDLER STEHEN VOR lbheader() - DAS IST BAUVORSCHRIFT
 * ==================================================================
 *
 * Stand der Kopf davor, war er beim Aufruf von header() schon
 * geschrieben - "Cannot modify header information", und der Knopf
 * "Einstellungen sichern" lieferte eine Seite mit angehaengtem JSON
 * statt einer Datei.
 *
 * Am PHP-CLI ist das unsichtbar: header() ist dort wirkungslos und
 * headers_sent() immer falsch. Und wer OHNE gueltiges Formularmerkmal
 * misst, wird vom Wachposten abgewiesen, bevor der Handler anlaeuft.
 * Beides hat den Fehler lange verdeckt.
 *
 * Reihenfolge: Bibliothek, Konfiguration, Wachposten, Reiterwahl,
 * ALLE Handler samt Downloads, dann erst lbheader(), dann HTML.
 * ================================================================== */
$ap_bild = require __DIR__ . '/schaubild_linie.php';
$ap_bild_felder = '<input data-role="none" type="hidden" name="activetab" value="tab-schaubild">'
    . '<input data-role="none" type="hidden" name="ap_form" value="' . ap_e($ap_formtoken) . '">';
if (!$ap_war_post) { schaubild_abruf($ap_bild, $ap_bild_felder); }
if ($ap_ist_post && isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($ap_bild_ok, $ap_bild_satz) = schaubild_absenden($ap_bild, $_POST);
    if ($ap_bild_ok) { $ap_hinweise[] = $ap_bild_satz; } else { $ap_fehler[] = $ap_bild_satz; }
    $tab = 'tab-schaubild';
    list($ap_cfg, $ap_altformat) = ap_config_read();
}

/* ============ Loxone-Vorlage herunterladen ============ */
if ($ap_ist_post && isset($_POST['download'])) {
    $art = (string) $_POST['download'];
    if ($art !== 'xml_in') {
        /* E6 (1.2.23): die VirtualInHttp-Vorlage des MQTT-Wegs gibt es nicht mehr - statt still die
         * XML-Vorlage zu liefern, sagt die Seite es und verweist auf die Namenstabelle. */
        $ap_fehler[] = ap_t('LOXONE.VORLAGE_ENTFALLEN');
        $tab = 'tab-loxone';
    }
}
if ($ap_ist_post && isset($_POST['download']) && (string) $_POST['download'] === 'xml_in') {
    list($name, $inhalt) = ap_vorlage($ap_cfg, 'xml_in');
    /* A1 (1.2.23): eine Warnung im Ausgabepuffer stuende sonst am Anfang der Datei, und
     * Content-Length schnitte sie ab. display_errors bleibt (keine Hausregel, Entscheidung 1). */
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: application/x-download');
    // Die Anfuehrungszeichen um den Dateinamen sind Pflicht: ohne sie
    // bricht jeder Name, der ein Leerzeichen enthaelt.
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . strlen($inhalt));
    echo $inhalt;
    exit;
}

/* ============ Test-Aktionen ============ */
$ap_test_titel = '';
$ap_test_text = '';

/* Die Einmalmeldung des vorigen POST (U1) - NUR beim GET, gelesen und sofort
 * geloescht: ein Neuladen zeigt sie nicht noch einmal und schickt nichts
 * erneut. */
if (!$ap_war_post) {
    $ap_einmal = ap_meldung_abholen();
    if ($ap_einmal !== null) {
        $ap_saved       = $ap_einmal['saved'];
        $ap_fehler      = array_merge($ap_fehler, $ap_einmal['fehler']);
        $ap_fehler_html = $ap_einmal['fehler_html'];
        $ap_hinweise    = array_merge($ap_hinweise, $ap_einmal['hinweise']);
        $ap_test_titel  = $ap_einmal['test_titel'];
        $ap_test_text   = $ap_einmal['test_text'];
        // X-2: nur nach einer Beanstandung - nach erfolgreichem Speichern
        // zeigt der GET die gespeicherten Werte.
        $ap_eingaben    = $ap_einmal['eingaben'];
        if ($ap_eingaben !== null) {
            $ap_hinweise[] = ap_t('EINST.EINGABEN_ZURUECK');
        }
    }
}
if ($ap_ist_post && isset($_POST['test'])) {
    require_once __DIR__ . '/ap_test.php';
    list($ap_test_titel, $ap_test_text) = ap_test_ausfuehren((string) $_POST['test']);
    $tab = 'tab-test';
}

/* ============ Testansage (V1, seit 1.2.23) ============
 * Spricht den Testtext des Moduls ueber die gespeicherte Ausgabeart; Rueckmeldung ohne Text und
 * Token (ansage_kennung_text). Orange (Regeln/04: Testansagen loesen etwas aus). */
/* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): die Knoepfe "Testansage an Ziel n" schicken ansage_test_ziel=n - es spricht
 * nur dieses Ziel; der bisherige Knopf spricht an alle Ziele gleichzeitig. Eine unbrauchbare Nummer spricht nichts. */
/* 1.2.36: Testmeldung an SignalBot (Knopf unter den Ansage-Regeln). */
if ($ap_ist_post && isset($_POST['meld_test'])) {
    list($meld_ok, $meld_satz) = ap_meld_test();
    if ($meld_ok) { $ap_hinweise[] = $meld_satz; } else { $ap_fehler[] = $meld_satz; }
}
if ($ap_ist_post && (isset($_POST['ansage_test']) || isset($_POST['ansage_test_ziel']))) {
    $ap_tk = ap_ansage_k();
    $ap_tnur = (isset($_POST['ansage_test_ziel']) && ap_mit_zielen()) ? ansage_test_ziel($_POST) : 0;
    if (isset($_POST['ansage_test_ziel']) && $ap_tnur === 0) {
        $ap_tr = array('stand' => 0, 'kennung' => 'ZIEL_UNBEKANNT|-', 'art' => '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    } elseif ($ap_tnur >= 1) {
        $ap_tr = ansage_testansage(ap_ansage_vor_ort(), $ap_tk, $ap_tnur);
    } else {
        $ap_tr = ansage_testansage(ap_ansage_vor_ort(), $ap_tk);
    }
    ap_log('Testansage' . ($ap_tnur >= 1 ? ' an Ziel ' . $ap_tnur : '') . ': ' . ansage_kurz($ap_tr));
    if ($ap_tr['stand'] === 1) {
        $ap_hinweise[] = ap_t('EINST.ANSAGE_TEST_OK');
    } elseif ($ap_tr['stand'] === -1) {
        $ap_hinweise[] = sprintf(ap_t('EINST.ANSAGE_TEST_NICHTS'), ansage_kennung_text($ap_tr['kennung'], $ap_tk));
    } else {
        $ap_fehler[] = sprintf(ap_t('EINST.ANSAGE_TEST_FEHL'), ansage_kennung_text($ap_tr['kennung'], $ap_tk));
    }
}

/* ============ Speichern: HTTP-Endpunkt (E5, seit 1.2.23) ============ */
if ($ap_ist_post && isset($_POST['save_endpunkt'])) {
    $eingabe = array('endpunkt_ein' => isset($_POST['endpunkt_ein']) ? '1' : '0');
    list($ap_gut, $ap_mangel, $ap_falsch) = ap_werte_pruefen($eingabe);
    if ($ap_mangel) {
        $ap_fehler[] = ap_t('EINST.NICHT_GESPEICHERT');
        $ap_fehler = array_merge($ap_fehler, $ap_mangel);
        $ap_eingaben = ap_eingaben_merken('endpunkt', $eingabe, $ap_falsch);
    } elseif (ap_config_write(array_merge($ap_cfg, $ap_gut))) {
        $ap_saved = true;
        $ap_hinweise[] = ap_t($ap_gut['endpunkt_ein'] === '1' ? 'LOXONE.ENDPUNKT_AN' : 'LOXONE.ENDPUNKT_AUS');
        list($ap_cfg, $ap_altformat) = ap_config_read();
    } else {
        $ap_fehler[] = ap_t('TEXT.SCHREIBFEHLER') . ' ' . $ap_p['config'];
    }
}

/* ============ Speichern: Einstellungen ============ */
if ($ap_ist_post && isset($_POST['save'])) {
    /* C7 (1.2.14): beanstanden statt zurechtbiegen. Bis 1.2.13 entfernte der
     * Handler Anfuehrungszeichen still, kuerzte 100.4 auf 100, setzte einen
     * Wert ausserhalb der Grenzen auf die VORGABE, und ein Tippfehler im Host
     * loeschte den gespeicherten Host (Befund B8, gemessen 29.09.2026). Jetzt
     * laeuft jedes Feld durch ap_wert_pruefen() - dieselbe Pruefung wie beim
     * Zurueckspielen -, und bei EINER Beanstandung wird nichts gespeichert.
     * Abgeschnitten wird nur Leerraum am Rand. */
    $eingabe = array(
        'enabled'          => isset($_POST['enabled']) ? '1' : '0',
        'benachrichtigung' => isset($_POST['benachrichtigung']) ? '1' : '0',
        'email'            => isset($_POST['email']) ? '1' : '0',
    );
    // 1.2.23: Haken haus_usv_ein (V2) und die Anlass-Haken der Sprachausgabe (V1).
    foreach (array('haus_usv_ein', 'ansage_ausfall', 'ansage_rueckkehr', 'ansage_vorwarnung',
                   'ansage_abschaltung') as $ap_k) {
        $eingabe[$ap_k] = isset($_POST[$ap_k]) ? '1' : '0';
    }
    foreach (array('intervall', 'aktualisierung', 'host', 'vorwarn_min',
                   'vorwarn_prozent', 'log_kb', 'email_an') as $ap_k) {
        $ap_v = isset($_POST[$ap_k]) ? $_POST[$ap_k] : '';
        $eingabe[$ap_k] = is_string($ap_v) ? trim($ap_v) : $ap_v;
    }
    list($ap_gut, $ap_mangel, $ap_falsch) = ap_werte_pruefen($eingabe);
    /* V1 (1.2.23): der Block tts ueber ansage_formular_lesen() der Stammfassung - jede Beanstandung
     * verhindert das Speichern (Nr. 16); ein leeres Tokenfeld heisst "behalten", kein Token steht in
     * einer Meldung. */
    $ap_tm = array();
    $ap_tb = array();
    $ap_thinw = array();     // Welle Mehrfach-Ziele (Sprachmodul 1.2.1): Hinweise des Moduls, die das Speichern nicht verhindern
    $ap_tts_neu = ansage_formular_lesen($_POST, ap_tts($ap_cfg), $ap_tm, $ap_tb,
        array('modi' => ap_ansage_modi(), 'ziele' => ap_mit_zielen(), 'token_vor_ort' => true, 'aus_gewinnt' => true), ap_ansage_k(), $ap_thinw);
    list($ap_rneu) = ansage_regeln_formular($_POST, ap_ansage_regeln($ap_cfg), array(), $ap_tm, $ap_tb, ap_ansage_k());     // 1.2.25: Wann gesprochen wird (Stamm)
    // 1.2.36: der Block 'Meldungen an SignalBot' (eine Beanstandung haelt das Speichern an, wie die Ansage)
    $ap_meld = meld_formular_lesen($_POST, ap_meld_aus_cfg($ap_cfg), ap_meld_anlaesse(), $ap_tm, $ap_tb, ap_meld_k(), ap_meld_haken_vorgabe());
    foreach ($ap_tm as $ap_x) { $ap_mangel[] = $ap_x['text']; }
    foreach ($ap_tb as $ap_x) { $ap_falsch[] = ap_ziele_x2_name($ap_x); }     // 1.2.24: name[N] der Tabelle -> name.N
    if ($ap_mangel) {
        $ap_fehler[] = ap_t('EINST.NICHT_GESPEICHERT');
        foreach ($ap_mangel as $ap_m) {
            $ap_fehler[] = $ap_m;
        }
        // X-2: die eingetippten Werte reisen mit der Einmalmeldung zurueck (ohne Token).
        $ap_zurueck = $eingabe;
        foreach (ansage_x2_felder(ap_ansage_opt()) as $ap_k) {
            if (isset($_POST[$ap_k]) && is_string($_POST[$ap_k])) { $ap_zurueck[$ap_k] = $_POST[$ap_k]; }
        }
        foreach (array_merge(ansage_regeln_x2_felder(), array('ansage_tafel_ein', 'ansage_tafel_namen', 'ansage_homepod_ein', 'ansage_homepod_geraet')) as $ap_k) {     // 1.2.25; 1.2.28: Tafel und HomePod dazu
            if (in_array($ap_k, array('ansage_ruhe_ein', 'ansage_tafel_ein', 'ansage_homepod_ein'), true)) { $ap_zurueck[$ap_k] = isset($_POST[$ap_k]) ? '1' : '0'; }
            elseif (isset($_POST[$ap_k]) && is_string($_POST[$ap_k])) { $ap_zurueck[$ap_k] = $_POST[$ap_k]; }
        }
        // Welle Mehrfach-Ziele (1.2.24): die Tabelle reist flach als name.N (ap_ziele_x2_felder(), ap_ziele_x2_post()).
        foreach (ap_ziele_x2_felder() as $ap_k) {
            $ap_zt = explode('.', $ap_k);
            if (isset($_POST[$ap_zt[0]][$ap_zt[1]]) && is_array($_POST[$ap_zt[0]]) && is_string($_POST[$ap_zt[0]][$ap_zt[1]])) {
                $ap_zurueck[$ap_k] = $_POST[$ap_zt[0]][$ap_zt[1]];
            }
        }
        $ap_eingaben = ap_eingaben_merken('settings', $ap_zurueck, $ap_falsch);
    } elseif (ap_config_write(array_merge($ap_cfg, $ap_gut, ap_meld_in_cfg($ap_meld), ap_tts_cfg($ap_tts_neu), array('ansage_token_herkunft' => (string) json_encode(ansage_token_herkunft_formular($_POST, ap_ansage_her($ap_cfg))), /* 1.2.28: von Hand eingetragen = kein Nachbar-Token mehr */ 'ansage_tafel_ein' => !empty($ap_rneu['tafel']) ? '1' : '0', 'ansage_tafel_namen' => (string) $ap_rneu['tafel_namen'], 'ansage_homepod_ein' => !empty($ap_rneu['homepod']) ? '1' : '0', 'ansage_homepod_geraet' => (string) $ap_rneu['homepod_geraet'], 'ansage_ruhe_ein' => !empty($ap_rneu['nachtruhe']) ? '1' : '0', 'ansage_ruhe_von' => (string) $ap_rneu['von'], 'ansage_ruhe_bis' => (string) $ap_rneu['bis'], 'ansage_ruhe_bis_frei' => isset($ap_rneu['bis_frei']) ? (string) $ap_rneu['bis_frei'] : '', 'ansage_sperre_min' => (string) (int) $ap_rneu['sperre_min'])))) {
        $ap_saved = true;
        foreach ($ap_thinw as $ap_th) { $ap_hinweise[] = $ap_th['text']; }     // Welle Mehrfach-Ziele: erst nach dem Speichern
        if (isset($GLOBALS['ap_zweitschrift_ok']) && $GLOBALS['ap_zweitschrift_ok'] === false) {
            $ap_hinweise[] = ap_t('EINST.ZWEITSCHRIFT_FEHLT');
        }
        // 'uebernehmen': neu starten, damit die Einstellungen gelten - einen
        // mit "Dienst anhalten" angehaltenen Dienst aber nicht (bis 1.2.12
        // startete jedes Speichern ihn wieder; Pruefung-APC-UPS-1.2.13, S4).
        ap_dienst('uebernehmen');
        if (ap_angehalten()) {
            $ap_hinweise[] = ap_t('TEXT.DIENST_ANGEHALTEN');
        } else {
            $ap_hinweise[] = ap_dienst_sperre() ?: (ap_dienst_pid()
                ? ap_t('TEXT.DIENST_NEU_GESTARTET')
                : ap_t('TEXT.DIENST_LAEUFT_NICHT'));
        }
        list($ap_cfg, $ap_altformat) = ap_config_read();
    } else {
        $ap_fehler[] = ap_t('TEXT.SCHREIBFEHLER') . ' ' . $ap_p['config'];
    }
}

/* ============ Speichern: MQTT ============
 * Eigenes Formular, eigener Handler - die MQTT-Belange wohnen vollstaendig
 * im Reiter MQTT. Zwei Formulare mit demselben Knopfnamen brauchen ein
 * Formularkennzeichen; deshalb heisst dieser Knopf save_mqtt. */
if ($ap_ist_post && isset($_POST['save_mqtt'])) {
    $eingabe = array('mqtt' => isset($_POST['mqtt']) ? '1' : '0');

    /* M5 (1.2.14): das Praefix wird abgewiesen, nicht gesaeubert. Bis 1.2.13
     * wurden unzulaessige Zeichen still entfernt, und "apcups/" oder "/apcups"
     * gingen durch - der Dienst sendete dann unter apcups//..., und die
     * Deinstallation fand nichts (Befund M5). Regel: ap_praefix_gueltig(). */
    $ap_v = isset($_POST['themenpraefix']) ? $_POST['themenpraefix'] : '';
    $eingabe['themenpraefix'] = is_string($ap_v) ? trim($ap_v) : $ap_v;

    /* Nr. 19 (01.10.2026): Rohfelder beanstanden statt still verwerfen. Bis
     * 1.2.16 wurde ein unzulaessiges Stueck weggelassen, ein doppelter Name
     * still gestrichen und der Rest gespeichert - mit einem gelben Hinweis,
     * und nach der Umleitung stand im Feld schon der gesaeuberte Stand. Eine
     * Liste (rohfelder[]=x) wurde zur Zeichenfolge "Array" und als Feld ARRAY
     * gespeichert. Jetzt verhindert jedes solche Stueck das Speichern, auch
     * der uebrigen Felder (Nr. 16); das Feld ist markiert, und die Eingabe
     * kommt so zurueck, wie sie getippt war (X-2). Still bleiben nur Leerraum
     * am Rand, die Grossschreibung (apcaccess-Namen sind immer gross - das
     * Gegenstueck zu "Themen kleinschreiben") und die Trenner. Regel:
     * ap_rohfelder_lesen(). */
    $rf_post = isset($_POST['rohfelder']) ? $_POST['rohfelder'] : '';
    $rf_roh = is_string($rf_post) ? trim($rf_post) : $rf_post;
    list($rf_ok, $rf_wert, $rf_text) = ap_rohfelder_lesen($rf_roh);
    $eingabe['rohfelder'] = $rf_ok ? $rf_wert : '';

    list($ap_gut, $ap_mangel, $ap_falsch) = ap_werte_pruefen($eingabe);
    /* 1.2.36 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix auf einem
     * gemeinsamen Bereich unter haus/ - nur hier und beim Zurueckspielen, nicht in der Pruefung beim Lesen der
     * Konfiguration: ein schon gespeichertes bleibt in Betrieb, der Reiter Test meldet es. */
    if (isset($ap_gut['themenpraefix']) && hb_bereich($ap_gut['themenpraefix']) !== ''
        && $ap_gut['themenpraefix'] !== (string) ap_cfg($ap_cfg, 'themenpraefix', '')) {   // nur NEUE Eingaben: ein schon gespeichertes Praefix sperrt das Speichern
        // des Reiters nicht (Regeln/07; Bauart Einspeisebremse 0.9.25)
        $ap_mangel[] = sprintf(ap_t('HAUSBEREICH.FEHLER'), $ap_gut['themenpraefix'], hb_bereich($ap_gut['themenpraefix']));
        $ap_falsch[] = 'themenpraefix';
        unset($ap_gut['themenpraefix']);
    }
    if (!$rf_ok) {
        unset($ap_gut['rohfelder']);
        $ap_mangel[] = $rf_text;
        $ap_falsch[] = 'rohfelder';
    }
    if ($ap_mangel) {
        $ap_fehler[] = ap_t('EINST.NICHT_GESPEICHERT');
        foreach ($ap_mangel as $ap_m) {
            $ap_fehler[] = $ap_m;
        }
        // X-2: zurueck geht, was getippt war - die Rohfelder so, wie sie im
        // Feld standen, nicht in der gesaeuberten Form.
        $ap_zurueck = $eingabe;
        $ap_zurueck['rohfelder'] = $rf_roh;
        $ap_eingaben = ap_eingaben_merken('mqtt', $ap_zurueck, $ap_falsch);
    } else {
        $neu = array_merge($ap_cfg, $ap_gut);
        if (ap_config_write($neu)) {
            $ap_saved = true;
            // M9: die Abo-Datei des Gateways folgt dem Praefix.
            ap_abo_datei(ap_praefix($neu), true);
            // M4: unter dem bisherigen Praefix raeumt der Dienst ab.
            $ap_h = ap_praefix_wechsel_hinweis($ap_cfg, $neu);
            if ($ap_h !== '') {
                $ap_hinweise[] = $ap_h;
            }
            // 'uebernehmen': neu starten, damit die Einstellungen gelten - einen
            // mit "Dienst anhalten" angehaltenen Dienst aber nicht (bis 1.2.12
            // startete jedes Speichern ihn wieder; Pruefung-APC-UPS-1.2.13, S4).
            ap_dienst('uebernehmen');
            if (ap_angehalten()) {
                $ap_hinweise[] = ap_t('TEXT.DIENST_ANGEHALTEN');
            } else {
                $ap_hinweise[] = ap_dienst_sperre() ?: (ap_dienst_pid()
                    ? ap_t('TEXT.DIENST_NEU_GESTARTET')
                    : ap_t('TEXT.DIENST_LAEUFT_NICHT'));
            }
            list($ap_cfg, $ap_altformat) = ap_config_read();
        } else {
            $ap_fehler[] = ap_t('TEXT.SCHREIBFEHLER') . ' ' . $ap_p['config'];
        }
    }
}

// Aus EINER Stelle wie Dienst und Leeren (M5).
$ap_praefix = ap_praefix($ap_cfg);
$ap_pid     = ap_dienst_pid();
$ap_status  = ap_status();
$ap_alter   = ap_status_alter();
$ap_broker  = ap_mqtt_broker();
$ap_autost  = ap_gateway_autostart();
$ap_log     = ap_log_file();
$ap_zeilen  = ap_log_tail($ap_log);
$ap_w       = ($ap_status && !empty($ap_status['werte'])) ? $ap_status['werte'] : null;
$ap_themen  = ap_themen();

/** Kurzform fuer "der Wert ist da". */
function ap_hat($w, $k)
{
    return is_array($w) && isset($w[$k]) && $w[$k] !== null && $w[$k] !== '';
}

/** Zahl oder Gedankenstrich. */
function ap_zahl($w, $k, $einheit = '')
{
    if (!ap_hat($w, $k)) {
        return '&ndash;';
    }
    return ap_e($w[$k]) . ($einheit !== '' ? '&nbsp;' . ap_e($einheit) : '');
}

$ap_frame = class_exists('LBWeb', false);

/* ---------------- Einstellungen sichern ----------------
 *
 * C2 (1.2.14): gebaut aus ap_config_read(), OHNE formtoken und mit einem
 * lesbaren _-Kopf (ap_sicherung_json; seit 1.2.32 ueber das gemeinsame
 * Sicherungsmodul, Kennzeichen LoxBerry-Plugin-APC-UPS). Bis 1.2.13 stand hier apc_konfig() -
 * eine Funktion, die es nur im Endpunkt gibt (webfrontend/html/index.php) und
 * die nur host liefert: jeder Klick endete mit "Call to undefined function"
 * (gemessen unter 7.4, 8.4 und 8.5, Befund B2). Zugangsdaten kennt diese
 * Konfiguration nicht - der Broker steht in general.json -, und das
 * Formularmerkmal gehoert nicht in die Sicherung (Hausregeln 9). */
if ($ap_ist_post && isset($_POST['ap_sichern'])) {
    $ap_js = ap_sicherung_json($ap_cfg);
    if ($ap_js !== false) {
        // A1 (1.2.23): Ausgabepuffer leeren, bevor die Datei beginnt.
        while (ob_get_level() > 0) { ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="apc_einstellungen_'
               . date('Ymd_His') . '.json"');
        header('Content-Length: ' . strlen($ap_js));
        echo $ap_js;
        exit;
    }
    $ap_fehler[] = ap_t('EINST.SICH_SCHREIBFEHLER');
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * 1.2.32: den Eingang prueft das gemeinsame Sicherungsmodul (sicherung_eingang()) - in jeder Linie gleich: zuerst
 * der Haken zurueck_ok (ohne ihn wird nichts gelesen und nichts geaendert), dann is_uploaded_file() und die
 * Groessengrenze des Moduls; erst danach wird die Datei gelesen. Lesen, Pruefen, Speichern, Zweitschrift messen und
 * Protokollzeile macht sicherung_zurueckspielen(): Unbekanntes wird verworfen und mit Namen genannt, ein leerer Wert
 * laesst den bisherigen stehen, eine halb gueltige Datei aendert GAR NICHTS (alle Beanstandungen gesammelt).
 * Gespeichert wird genau der Stand, den das Modul liefert (ap_config_write(), zieht die Zweitschrift mit). Bis 1.2.31
 * stand hier eine eigene Lesefunktion mit 64 kB Grenze und ohne Haken. */
if ($ap_ist_post && isset($_POST['ap_zurueck'])) {
    $ap_sb = ap_sicherung_beschreibung();
    list($ap_sroh, $ap_sab) = sicherung_eingang($ap_sb, $_POST, $_FILES, 'ap_sicherung');
    /* Die Meldungen als Klartext: diese Seite maskiert jede Meldung bei der Ausgabe (ap_e()). */
    $ap_klar = array('e' => function ($s) { return $s; });
    if ($ap_sab !== null) {
        $ap_sm = sicherung_meldungen($ap_klar + $ap_sb, $ap_sab);
        foreach ($ap_sm['fehler'] as $ap_x) { $ap_fehler[] = $ap_x; }
    } else {
        $ap_sb['speichern'] = function ($neu) { return ap_config_write($neu); };
        $ap_sp = ap_paths();
        if ($ap_sp['home'] !== '') {
            // A4 (1.2.23): die Zweitschrift neben dem Konfigordner (ap_zweitschrift_schreiben()).
            $ap_sb['zweitschrift'] = function () use ($ap_sp) {
                return array($ap_sp['config'], $ap_sp['home'] . '/config/plugins/' . $ap_sp['plugin'] . '.backup.apc_ups_ng.cfg');
            };
        }
        /* Den Dienst nachziehen UND sagen, was mit ihm geschah (Regeln/05) - dieselben Schritte wie bis 1.2.31. */
        $ap_sb['nachziehen'] = function ($neu, $vorher) {
            $h = array();
            ap_abo_datei(ap_praefix($neu), true);
            $ph = ap_praefix_wechsel_hinweis($vorher, $neu);
            if ($ph !== '') {
                $h[] = $ph;
            }
            if (ap_angehalten()) {
                $h[] = ap_t('TEXT.DIENST_ANGEHALTEN');
            } elseif (ap_dienst_pid() > 0) {
                ap_dienst('uebernehmen');
                $h[] = ap_dienst_sperre() ?: (ap_dienst_pid() ? ap_t('TEXT.DIENST_NEU_GESTARTET') : ap_t('TEXT.DIENST_LAEUFT_NICHT'));
            } else {
                $h[] = ap_t('EINST.SICH_DIENST_NICHT');
            }
            return $h;
        };
        $ap_sb['log'] = function ($z) { ap_log($z, 'Sicherung'); };
        $ap_sr = sicherung_zurueckspielen($ap_sb, $ap_sroh);
        $ap_sm = sicherung_meldungen($ap_klar + $ap_sb, $ap_sr);
        foreach ($ap_sm['fehler'] as $ap_x) { $ap_fehler[] = $ap_x; }
        foreach ($ap_sm['hinweise'] as $ap_x) { $ap_hinweise[] = $ap_x; }
        if ($ap_sr['gespeichert']) {
            list($ap_cfg, $ap_altformat) = ap_config_read();
            $ap_praefix = ap_praefix($ap_cfg);
        }
    }
}

/* ---------------- Nach dem POST: umleiten (U1) ----------------
 * Regeln/04: jeder POST-Handler endet mit einer Umleitung. Bis 1.2.13 wurde
 * die Seite direkt nach dem POST gerendert (0 von 18 Antworten mit 303,
 * Befund B7): ein Neuladen wiederholte Speichern, Neustart und "Dienst
 * anhalten" samt Merker. Das Ergebnis reist als Einmalmeldung; das
 * Formularmerkmal steht darin nur als ***. Die Downloads (Vorlage, Sicherung)
 * sind oben schon mit exit beendet. Auch ein abgewiesener POST (falsches
 * Merkmal) leitet um. Laesst sich die Einmalmeldung nicht ablegen, wird wie
 * bisher direkt gerendert - sonst ginge die Meldung verloren. */
if ($ap_war_post) {
    if (ap_meldung_ablegen(array(
            'saved'       => $ap_saved,
            'fehler'      => $ap_fehler,
            'fehler_html' => $ap_fehler_html,
            'hinweise'    => $ap_hinweise,
            'test_titel'  => $ap_test_titel,
            'test_text'   => $ap_test_text,
            'eingaben'    => $ap_eingaben), $ap_formtoken)) {
        header('Location: index.php?form=' . rawurlencode(substr($tab, 4)), true, 303);
        exit;
    }
}


if ($ap_frame) {
    // Der Verweis zeigt auf DIESES Repository, nicht auf die Wiki-Seite des
    // Originalplugins: die beschreibt eine andere Fassung mit anderer
    // Bedienung, und Rueckfragen dazu gehoeren nicht zum Originalautor.
    require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
    LBWeb::lbheader(plugin_kopftitel('APC-UPS NG', __DIR__), 'https://github.com/timanders22/LoxBerry-Plugin-APC-UPS', 'help.html');
}

?>
<style>
/* Hausstandard: eigener Behaelter, kein Schattenwurf, Reiter im Fluss.
   Wortgetreu aus VORLAGE_hausstandard.css.html uebernommen. */
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap *, .sm-tabs, .sm-tabs * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0;
          padding: 9px 18px; font-size: 0.95em; color: #444 !important; text-decoration: none; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-feld { margin: 14px 0; }
.sm-feld > label { display: block; font-weight: 600; font-size: 0.9em; color: #555; margin: 0 0 4px; }
.sm-feld .ui-input-text, .sm-feld .ui-select, .sm-feld .ui-textinput { max-width: 520px; }
.sm-feld .ui-input-text input, .sm-feld .ui-input-text textarea { font-size: 0.95em; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-step { border: 1px solid #ddd; border-left: 4px solid #6dac20; background: #fafafa;
    border-radius: 6px; padding: 12px 14px; margin: 12px 0; font-size: 0.92em; line-height: 1.5; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 0.9em; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
.sm-tbl th { background: #eef3e6; font-weight: 600; }
.sm-mono { font-family: Consolas, "Courier New", monospace; background: #f0f0f0;
    padding: 1px 4px; border-radius: 3px; font-size: 0.94em; word-break: break-all; }
.sm-pre { background: #f4f4f4; border: 1px solid #ccc; padding: 10px; font-size: 0.85em;
    overflow: auto; margin: 8px 0; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
.sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn {
    flex: 0 0 auto; min-width: 250px; text-align: center; display: inline-flex;
    align-items: center; justify-content: center; line-height: 1.25;
    padding: 10px 14px !important; border-radius: 6px !important;
    color: #fff !important; text-decoration: none !important; font-size: 0.92em;
    border: 0 !important; cursor: pointer; font-weight: 600 !important;
    text-shadow: none !important; box-shadow: none !important;
    opacity: 1 !important; margin: 0 !important; width: auto !important; }
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }
.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
.sm-wrap .sm-btn.sm-b-lesen:hover,   .sm-wrap .sm-btn.sm-b-lesen:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-technik:hover, .sm-wrap .sm-btn.sm-b-technik:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-aktion:hover,  .sm-wrap .sm-btn.sm-b-aktion:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
.sm-seite { display: none; padding-top: 4px; }
.sm-seite.sm-active { display: block; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-an  { color: #1a7f1a; font-weight: 700; }
.sm-aus { color: #b00000; font-weight: 700; }
/* Tabelle mit vielen Spalten in einen Rollbehaelter - sonst steht die
   letzte Spalte auf schmalem Bildschirm ausserhalb und ist unerreichbar. */
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
/* Ein Auswahlfeld muss man als Auswahlfeld erkennen - die Rahmen-CSS des
   LoxBerry nimmt den Pfeil weg. Die Raute im SVG wird als %23 geschrieben:
   eine rohe Raute beendet in einer CSS-Adresse den Wert. */
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
/* Nur fuer dieses Plugin: Ladebalken, grosse Zustandszeile, Protokollkasten. */
.sm-akku { height: 16px; background: #eceff1; border-radius: 4px; overflow: hidden; margin: 6px 0 2px; }
.sm-akku i { display: block; height: 100%; background: #6dac20; }
.sm-akku.sm-voll i { background: #e0620d; }
.sm-gross { font-size: 1.6em; font-weight: 700; color: #4f7d17; }
.sm-log { background: #1e1e1e; color: #d4d4d4; font-family: Consolas, "Courier New", monospace;
    font-size: 0.82em; padding: 12px; border-radius: 8px; max-height: 480px; overflow: auto;
    white-space: pre-wrap; }
.sm-zeile { display: flex; gap: 12px; flex-wrap: wrap; }
.sm-zeile > div { flex: 1; min-width: 190px; }
/* Ergaenzung (X-2): ein beanstandetes Feld nach der Umleitung. */
.sm-wrap input.sm-beanstandet { border: 2px solid #b00000 !important; background: #fff4f4; }
/* Ergaenzung (Welle Bild, Entscheidung 45): Bild der Bausteine aus dem gemeinsamen Musterprojekt. */
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
/* Welle Bild 12 VOLL (1.2.20): Abschnitte, Schritte und Hinweise je Baustein-Liste. */
.sm-wrap h4.sm-h4 { color: #4f7d17; font-size: 0.98em; font-weight: 700; margin: 22px 0 4px;
    padding-top: 10px; border-top: 1px solid #e0e0e0; }
.sm-schritte { margin: 6px 0 0 18px; padding: 0; }
.sm-schritte li { margin: 3px 0; }
</style>
<div class="sm-wrap">

<?php if ($ap_saved) { ?>
<div class="sm-hinweis"><b><?php echo ap_e(ap_t('TEXT.GESPEICHERT')); ?></b></div>
<?php } ?>

<?php foreach ($ap_fehler as $f) { ?>
<div class="sm-warnung"><b><?php echo ap_e(ap_t('TEXT.HINWEIS')); ?></b> <?php echo ap_e($f); ?></div>
<?php } ?>
<?php foreach ($ap_fehler_html as $f) { ?>
<div class="sm-warnung"><b><?php echo ap_e(ap_t('TEXT.HINWEIS')); ?></b> <?php echo $f; ?></div>
<?php } ?>
<?php foreach ($ap_hinweise as $h) { ?>
<div class="sm-hinweis"><?php echo ap_e($h); ?></div>
<?php } ?>

<?php if ($ap_altformat) { ?>
<div class="sm-hinweis"><?php echo ap_t('TEXT.ALTES_FORMAT'); ?></div>
<?php } ?>

<?php if (!$ap_themen) { ?>
<div class="sm-warnung"><b><?php echo ap_e(ap_t('TEXT.HINWEIS')); ?></b>
<?php echo ap_e(sprintf(ap_t('TEXT.THEMENDATEI_FEHLT'), ap_themen_datei())); ?></div>
<?php } ?>

<?php
// Die Zustandszeile. Bis 1.1.6 stand hier eine Kette von Sprachfragmenten;
// jetzt ist es ein Satz je Aussage.
$ap_kachel = function ($titel, $wert, $klasse = '') {
    echo '<div class="sm-kachel"><b class="' . $klasse . '">' . $wert . '</b>'
       . ap_e($titel) . '</div>';
};
?>
<div class="sm-kacheln">
<?php
$ap_kachel(ap_t('ALLGEMEIN.DIENST'),
    $ap_pid ? ap_e(ap_t('ALLGEMEIN.LAEUFT')) . ' (PID ' . (int) $ap_pid . ')'
            : '<span class="sm-aus">' . ap_e(ap_t('ALLGEMEIN.LAEUFT_NICHT')) . '</span>');
$ap_kachel(ap_t('ALLGEMEIN.PLUGIN'),
    ap_cfg($ap_cfg, 'enabled', '1') === '1'
        ? '<span class="sm-an">' . ap_e(ap_t('ALLGEMEIN.EIN')) . '</span>'
        : '<span class="sm-aus">' . ap_e(ap_t('ALLGEMEIN.AUS')) . '</span>');
/* Nachtwelle N9 (1.2.24): Kopfkachel MQTT in der Hausform (Regeln/04, Vorbild MGiSmart 1.1.28, Raumklima
   0.11.22) - gross der Schalter DIESES Plugins, klein der Autostart des Gateways aus ap_gateway_autostart()
   (null = kein MQTT-Abschnitt in general.json: "nicht feststellbar", nicht "aus"). */
$ap_kachel('MQTT',
    (ap_cfg($ap_cfg, 'mqtt', '1') === '1'
        ? '<span class="sm-an">' . ap_e(ap_t('ALLGEMEIN.EIN')) . '</span>'
        : '<span class="sm-aus">' . ap_e(ap_t('ALLGEMEIN.AUS')) . '</span>')
    . '<span class="sm-hilfe" style="display:block;font-size:0.6em;font-weight:400;">'
    . ap_e(sprintf(ap_t('ALLGEMEIN.KACHEL_MQTT_HILFE'), $ap_autost === null ? ap_t('ALLGEMEIN.UNBEKANNT')
        : ($ap_autost ? ap_t('ALLGEMEIN.EIN') : ap_t('ALLGEMEIN.AUS')))) . '</span>');
if ($ap_w) {
    $ap_kachel(ap_t('ALLGEMEIN.USV'), ap_e($ap_w['status']));
    $ap_kachel(ap_t('ALLGEMEIN.STAND_SEKUNDEN'), (int) $ap_alter);
}
?>
</div>

<?php
/* Die Warnung, die bis 1.1.6 fehlte: apcaccess liefert bei abgezogenem
   USB-Kabel einen vollstaendig aussehenden Datensatz mit Nullen. Wer die
   Tabelle darunter ohne diesen Kasten liest, glaubt einer 0-Prozent-Last. */
if ($ap_w && isset($ap_w['data_valid']) && (int) $ap_w['data_valid'] === 0) { ?>
<div class="sm-warnung"><b><?php echo ap_e(ap_t('ALLGEMEIN.KEINE_VERBINDUNG')); ?></b>
<?php echo ap_t('ALLGEMEIN.KEINE_VERBINDUNG_LANG'); ?></div>
<?php } ?>

<!-- Die Reiterleiste steht AUSGESCHRIEBEN, nicht als Schleife.
     Eine erzeugte Leiste macht hausstandard_pruefen.py blind: es sucht
     data-ziel="tab-…" als Literal, findet bei einer Schleife nichts und
     meldet die Spalte als "trifft nicht zu" - das sieht aus wie in Ordnung.
     Genau dieser Fehler steht in REGELN_1 schon zweimal.
     Die Positivliste steht als $ap_reiter am Dateikopf, und der Reiter Test
     haelt alle DREI Stellen gegeneinander: Liste, Leiste und Bereichs-ids. -->
<div class="sm-tabs">
	<a class="sm-tab<?php echo ap_aktiv('tab-settings'); ?>" data-ziel="tab-settings"
	   href="index.php?form=settings"><?php echo ap_e(ap_t('REITER.EINSTELLUNGEN')); ?></a>
	<a class="sm-tab<?php echo ap_aktiv('tab-schaubild'); ?>" data-ziel="tab-schaubild"
	   href="index.php?form=schaubild"><?php echo ap_e(ap_t('SCHAUBILD.REITER')); ?></a>
	<a class="sm-tab<?php echo ap_aktiv('tab-mqtt'); ?>" data-ziel="tab-mqtt"
	   href="index.php?form=mqtt">MQTT</a>
	<a class="sm-tab<?php echo ap_aktiv('tab-loxone'); ?>" data-ziel="tab-loxone"
	   href="index.php?form=loxone"><?php echo ap_e(ap_t('REITER.LOXONE')); ?></a>
	<a class="sm-tab<?php echo ap_aktiv('tab-test'); ?>" data-ziel="tab-test"
	   href="index.php?form=test"><?php echo ap_e(ap_t('REITER.TEST')); ?></a>
	<a class="sm-tab<?php echo ap_aktiv('tab-log'); ?>" data-ziel="tab-log"
	   href="index.php?form=log"><?php echo ap_e(ap_t('REITER.LOG')); ?></a>
</div>

<!-- ================= Reiter: Einstellungen ================= -->
<div class="sm-seite<?php echo ap_aktiv('tab-settings'); ?>" id="tab-settings">
<div class="sm-hinweis"><?php echo ap_t('EINST.WAS_IST_DAS'); ?></div>

<?php if ($ap_w) {
    $lad = ap_hat($ap_w, 'battery_charge') ? (float) $ap_w['battery_charge'] : null;
    $akku = !empty($ap_w['on_battery']); ?>
<h2><?php echo ap_e(ap_t('EINST.AKTUELLER_ZUSTAND')); ?></h2>
<div class="sm-gross"><?php echo ap_e($ap_w['status']);
    echo $akku ? ' &mdash; ' . ap_e(ap_t('EINST.NETZAUSFALL')) : ''; ?></div>
<?php if ($lad !== null) { ?>
<div class="sm-akku<?php echo ($lad < 50 || $akku) ? ' sm-voll' : ''; ?>"><i style="width: <?php echo (float) $lad; ?>%;"></i></div>
<?php } ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:34%;"><?php echo ap_e(ap_thema_text('model')); ?></th><td><?php echo ap_zahl($ap_w, 'model'); ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('alarm_level')); ?></th><td><?php
    echo ap_zahl($ap_w, 'alarm_level');
    $stufen = array(0 => 'EINST.STUFE_0', 1 => 'EINST.STUFE_1', 2 => 'EINST.STUFE_2', 3 => 'EINST.STUFE_3');
    if (ap_hat($ap_w, 'alarm_level') && isset($stufen[(int) $ap_w['alarm_level']])) {
        echo ' &middot; ' . ap_e(ap_t($stufen[(int) $ap_w['alarm_level']]));
    }
?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('battery_charge')); ?></th><td><?php echo ap_zahl($ap_w, 'battery_charge', '%'); ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('time_left')); ?></th><td><?php echo ap_zahl($ap_w, 'time_left', 'min'); ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('line_voltage')); ?></th><td><?php echo ap_zahl($ap_w, 'line_voltage', 'V'); ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('output_voltage')); ?></th><td><?php echo ap_zahl($ap_w, 'output_voltage', 'V'); ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('line_frequency')); ?></th><td><?php echo ap_zahl($ap_w, 'line_frequency', 'Hz'); ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('load_percent')); ?></th><td><?php echo ap_zahl($ap_w, 'load_percent', '%');
    if (ap_hat($ap_w, 'load_watt')) { echo ' &middot; ' . ap_zahl($ap_w, 'load_watt', 'W'); }
    if (ap_hat($ap_w, 'nominal_power')) { echo ' ' . ap_e(sprintf(ap_t('EINST.VON_NENNLEISTUNG'), $ap_w['nominal_power'])); } ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('battery_voltage')); ?></th><td><?php echo ap_zahl($ap_w, 'battery_voltage', 'V');
    if (ap_hat($ap_w, 'nominal_battery_volt')) { echo ' ' . ap_e(sprintf(ap_t('EINST.VON_NENNSPANNUNG'), $ap_w['nominal_battery_volt'])); } ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('internal_temp')); ?></th><td><?php echo ap_zahl($ap_w, 'internal_temp', '&deg;C'); ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('battery_date')); ?></th><td><?php echo ap_zahl($ap_w, 'battery_date');
    if (ap_hat($ap_w, 'battery_age_months')) {
        echo ' &middot; ' . ap_e(sprintf(ap_t('EINST.AKKU_ALTER'), $ap_w['battery_age_months']));
    } else {
        echo ' &middot; ' . ap_e(ap_t('EINST.AKKU_ALTER_UNKLAR'));
    }
    if (!empty($ap_w['replace_battery'])) { echo ' &mdash; <b>' . ap_e(ap_t('EINST.AUSTAUSCH_FAELLIG')) . '</b>'; } ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('self_test_result')); ?></th><td><?php echo ap_zahl($ap_w, 'self_test_result');
    if (ap_hat($ap_w, 'self_test_interval')) { echo ' &middot; ' . ap_zahl($ap_w, 'self_test_interval'); } ?></td></tr>
<tr><th><?php echo ap_e(ap_thema_text('transfers')); ?></th><td><?php echo ap_zahl($ap_w, 'transfers');
    if (ap_hat($ap_w, 'last_transfer')) { echo ' &middot; ' . ap_zahl($ap_w, 'last_transfer'); } ?></td></tr>
<tr><th><?php echo ap_e(ap_t('EINST.ABSCHALTSCHWELLEN')); ?></th><td><?php
    if (ap_hat($ap_w, 'shutdown_charge') || ap_hat($ap_w, 'shutdown_minutes')) {
        echo ap_zahl($ap_w, 'shutdown_charge', '%') . ' &middot; ' . ap_zahl($ap_w, 'shutdown_minutes', 'min');
    } else {
        echo ap_e(ap_t('EINST.SCHWELLEN_UNBEKANNT'));
    } ?></td></tr>
</table>
</div>
<?php } else { ?>
<div class="sm-hinweis"><?php echo ap_t('EINST.NOCH_KEINE_WERTE'); ?></div>
<?php } ?>

<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="ap_form" value="<?php echo ap_e($ap_formtoken); ?>">

<h2><?php echo ap_e(ap_t('EINST.BETRIEB')); ?></h2>
<div class="sm-feld">
<label><input data-role="none" type="checkbox" name="enabled" value="1"<?php
    echo ap_fwert('settings', 'enabled', ap_cfg($ap_cfg, 'enabled', '1')) === '1' ? ' checked' : ''; ?>>
<?php echo ap_e(ap_t('EINST.PLUGIN_EINGESCHALTET')); ?></label>
<div class="sm-hilfe"><?php echo ap_t('EINST.PLUGIN_EINGESCHALTET_HILFE'); ?></div>
</div>

<div class="sm-zeile">
<div class="sm-feld">
<label><?php echo ap_e(ap_t('EINST.INTERVALL')); ?></label>
<input data-role="none"<?php echo ap_fmark('settings', 'intervall'); ?> type="number" name="intervall" min="5" max="3600" value="<?php echo ap_e(ap_fwert('settings', 'intervall', ap_cfg($ap_cfg, 'intervall', '30'))); ?>">
</div>
<div class="sm-feld">
<label><?php echo ap_e(ap_t('EINST.AKTUALISIERUNG')); ?></label>
<input data-role="none"<?php echo ap_fmark('settings', 'aktualisierung'); ?> type="number" name="aktualisierung" min="5" max="86400" value="<?php echo ap_e(ap_fwert('settings', 'aktualisierung', ap_cfg($ap_cfg, 'aktualisierung', '300'))); ?>">
<div class="sm-hilfe"><?php echo ap_t('EINST.AKTUALISIERUNG_HILFE'); ?></div>
</div>
<div class="sm-feld">
<label><?php echo ap_e(ap_t('EINST.HOST')); ?></label>
<input data-role="none"<?php echo ap_fmark('settings', 'host'); ?> type="text" name="host" value="<?php echo ap_e(ap_fwert('settings', 'host', ap_roh($ap_cfg, 'host'))); ?>">
<div class="sm-hilfe"><?php echo ap_t('EINST.HOST_HILFE'); ?></div>
</div>
</div>

<h2><?php echo ap_e(ap_t('EINST.VORWARNUNG')); ?></h2>
<div class="sm-hilfe"><?php echo ap_t('EINST.VORWARNUNG_HILFE'); ?></div>
<div class="sm-zeile">
<div class="sm-feld">
<label><?php echo ap_e(ap_t('EINST.VORWARN_MIN')); ?></label>
<input data-role="none"<?php echo ap_fmark('settings', 'vorwarn_min'); ?> type="number" name="vorwarn_min" min="0" max="600" value="<?php echo ap_e(ap_fwert('settings', 'vorwarn_min', ap_cfg($ap_cfg, 'vorwarn_min', '5'))); ?>">
</div>
<div class="sm-feld">
<label><?php echo ap_e(ap_t('EINST.VORWARN_PROZENT')); ?></label>
<input data-role="none"<?php echo ap_fmark('settings', 'vorwarn_prozent'); ?> type="number" name="vorwarn_prozent" min="0" max="100" value="<?php echo ap_e(ap_fwert('settings', 'vorwarn_prozent', ap_cfg($ap_cfg, 'vorwarn_prozent', '10'))); ?>">
</div>
<div class="sm-feld">
<label><?php echo ap_e(ap_t('EINST.LOG_KB')); ?></label>
<input data-role="none"<?php echo ap_fmark('settings', 'log_kb'); ?> type="number" name="log_kb" min="32" max="20480" value="<?php echo ap_e(ap_fwert('settings', 'log_kb', ap_cfg($ap_cfg, 'log_kb', '512'))); ?>">
<div class="sm-hilfe"><?php echo ap_t('EINST.LOG_KB_HILFE'); ?></div>
</div>
</div>

<h2><?php echo ap_e(ap_t('EINST.MELDEWEGE')); ?></h2>
<div class="sm-feld">
<label><input data-role="none" type="checkbox" name="benachrichtigung" value="1"<?php
    echo ap_fwert('settings', 'benachrichtigung', ap_cfg($ap_cfg, 'benachrichtigung', '1')) === '1' ? ' checked' : ''; ?>>
<?php echo ap_e(ap_t('EINST.BENACHRICHTIGUNG')); ?></label>
<div class="sm-hilfe"><?php echo ap_t('EINST.BENACHRICHTIGUNG_HILFE'); ?></div>
</div>
<div class="sm-feld">
<label><input data-role="none" type="checkbox" name="email" value="1"<?php
    echo ap_fwert('settings', 'email', ap_cfg($ap_cfg, 'email', '0')) === '1' ? ' checked' : ''; ?>>
<?php echo ap_e(ap_t('EINST.EMAIL')); ?></label>
<div class="sm-hilfe"><?php echo ap_t('EINST.EMAIL_HILFE'); ?></div>
</div>
<div class="sm-feld">
<label><?php echo ap_e(ap_t('EINST.EMAIL_AN')); ?></label>
<input data-role="none"<?php echo ap_fmark('settings', 'email_an'); ?> type="text" name="email_an" value="<?php echo ap_e(ap_fwert('settings', 'email_an', ap_cfg($ap_cfg, 'email_an', 'root'))); ?>">
<div class="sm-hilfe"><?php echo ap_t('EINST.EMAIL_AN_HILFE'); ?></div>
</div>

<?php /* V2 (1.2.23, Entwurf 7.2): haus/usv/stufe an andere Plugins - ab Werk aus. */ ?>
<div class="sm-feld">
<label><input data-role="none" type="checkbox" name="haus_usv_ein" value="1"<?php
    echo ap_fwert('settings', 'haus_usv_ein', ap_cfg($ap_cfg, 'haus_usv_ein', '0')) === '1' ? ' checked' : ''; ?>>
<?php echo ap_e(ap_t('EINST.HAUS_USV_EIN')); ?></label>
<div class="sm-hilfe"><?php echo ap_t('EINST.HAUS_USV_HILFE'); ?></div>
</div>

<?php /* V1 (1.2.23, Entwurf 7.1): Sprachausgabe ueber die Stammfassung sprachausgabe.php 1.1.3 - ab Werk
       aus. Der Formularblock kommt aus dem Modul (ansage_formular_html), Haken und Sperrzeit aus der Linie.
       Seit 1.2.24 Stamm 1.2.1 mit der Tabelle der weiteren Ausgabeziele (Welle Mehrfach-Ziele). */ ?>
<h2><?php echo ap_e(ap_t('EINST.ANSAGE_UEBERSCHRIFT')); ?></h2>
<div class="sm-warnung"><?php echo ap_t('EINST.ANSAGE_LAUTSPRECHER'); ?></div>
<?php echo ansage_formular_html(ap_tts($ap_cfg), array(
    'w' => function ($n, $g) { return ap_fwert('settings', $n, $g); },
    'm' => function ($n) { return ap_fmark('settings', ap_ziele_x2_name($n)); },     // 1.2.24: name[N] -> name.N
    'c' => function ($n, $g) { return ap_fwert('settings', $n, $g ? '1' : '') === '1'; },
    'modi' => ap_ansage_modi(),
/* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): Tabelle der weiteren Ausgabeziele; nach einer Beanstandung traegt sie das Eingetippte. */
'ziele' => ap_mit_zielen(),
'ziele_post' => (is_array($ap_eingaben) && $ap_eingaben['formular'] === 'settings') ? ap_ziele_x2_post($ap_eingaben['werte']) : null), ap_ansage_k()); ?>
<?= ansage_regeln_html(ap_ansage_regeln($ap_cfg), array(), array(), array(
    'w' => function ($n, $g) { return ap_fwert('settings', $n, $g); },
    'm' => function ($n) { return ap_fmark('settings', $n); },
    'c' => function ($n, $g) { return ap_fwert('settings', $n, $g ? '1' : '') === '1'; },
    'token_vor_ort' => true), ap_ansage_k()) ?>
<?= ap_meld_form_html($ap_cfg) ?>
<div class="sm-hilfe"><?php echo ap_t('EINST.ANSAGE_AUDIOSERVER'); ?></div>
<div class="sm-feld">
<label><?php echo ap_e(ap_t('EINST.ANSAGE_ANLAESSE')); ?></label>
<?php foreach (array('ansage_ausfall' => 'EINST.ANSAGE_AUSFALL', 'ansage_rueckkehr' => 'EINST.ANSAGE_RUECKKEHR',
                     'ansage_vorwarnung' => 'EINST.ANSAGE_VORWARNUNG', 'ansage_abschaltung' => 'EINST.ANSAGE_ABSCHALTUNG') as $ap_ak => $ap_at) { ?>
<label style="display:block;font-weight:normal;"><input data-role="none" type="checkbox" name="<?php echo $ap_ak; ?>" value="1"<?php
    echo ap_fwert('settings', $ap_ak, ap_cfg($ap_cfg, $ap_ak, '1')) === '1' ? ' checked' : ''; ?>> <?php echo ap_e(ap_t($ap_at)); ?></label>
<?php } ?>
<div class="sm-hilfe"><?php echo ap_t('EINST.ANSAGE_ANLAESSE_HILFE'); ?></div>
</div>
</div>

<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?php echo ap_e(ap_t('LEGENDE.LESEN')); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ap_e(ap_t('LEGENDE.AKTION')); ?></span>
</div>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save" value="1"><?php echo ap_e(ap_t('ALLGEMEIN.SPEICHERN')); ?></button>
</div>
<div class="sm-hilfe"><?php echo ap_t('EINST.SPEICHERN_HILFE'); ?></div>
</form>

<h3><?php echo ap_e(ap_t('EINST.ANSAGE_TEST')); ?></h3>
<div class="sm-hilfe"><?php echo ap_t('EINST.ANSAGE_TEST_HILFE'); ?></div>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="ap_form" value="<?php echo ap_e($ap_formtoken); ?>">
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_test" value="1"><?php echo ap_e(ap_t('EINST.K_TESTANSAGE')); ?></button>
<?php /* Welle Mehrfach-Ziele (Sprachmodul 1.2.1): je weiteres Ziel ein Knopf "Testansage an Ziel n (Geraet (Plugin))";
   ohne weitere Ziele nichts. */
if (ap_mit_zielen()) { echo ansage_testknoepfe_html(ap_tts($ap_cfg), ap_ansage_k(), array('klasse' => 'sm-btn sm-b-aktion')); } ?>
<?= ap_ansage_lage_html() ?>
</div>
</form>

<h2><?php echo ap_e(ap_t('EINST.NOTABSCHALTUNG')); ?></h2>
<div class="sm-hilfe"><?php echo ap_t('EINST.NOTABSCHALTUNG_HILFE'); ?></div>

<h2><?= ap_t('EINST.H_SICHERUNG') ?></h2>
<div class="sm-hinweis"><?= ap_t('EINST.SICH_ERKLAERUNG') ?></div>
<div class="sm-warnung"><?= ap_t('EINST.SICH_WARNUNG') ?></div>
<?php
/* X-3 (30.09.2026): Bestuende die eigene Sicherung das Zurueckspielen nicht,
 * steht es hier - geprueft mit dem Sicherungsmodul, derselben Pruefung wie
 * beim Zurueckspielen. Genannt werden die Einstellungen, nicht ihre Werte. */
$ap_sich_mangel = ap_sicherung_eigene_maengel($ap_cfg);
if ($ap_sich_mangel) { ?>
<div class="sm-warnung" id="ap-sicherung-warnung"><b><?php echo ap_e(ap_t('TEXT.HINWEIS')); ?></b> <?php
    echo ap_e(sprintf(ap_t('EINST.SICH_EIGEN_WARNUNG'),
                      implode(', ', array_map('ap_feld_name', $ap_sich_mangel)))); ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="ap_form" value="<?php echo ap_e($ap_formtoken); ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="ap_sichern" value="1"><?= ap_t('EINST.K_SICHERN') ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="ap_form" value="<?php echo ap_e($ap_formtoken); ?>">
    <input data-role="none" type="file" name="ap_sicherung" accept=".json">
    <?= sicherung_haken_zeile(ap_sicherung_beschreibung()) ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ap_zurueck" value="1"><?= ap_t('EINST.K_ZURUECK') ?></button>
  </form>
</div>
</div>

<!-- ================= Reiter: Schaubild ================= -->
<div class="sm-seite<?php echo ap_aktiv('tab-schaubild'); ?>" id="tab-schaubild">
<h2><?php echo ap_e(ap_t('SCHAUBILD.REITER')); ?></h2>
<?php echo schaubild_reiter_html($ap_bild, $ap_bild_felder); ?>
</div>

<!-- ================= Reiter: MQTT ================= -->
<div class="sm-seite<?php echo ap_aktiv('tab-mqtt'); ?>" id="tab-mqtt">

<h2><?php echo ap_e(ap_t('MQTT.ZUSTAND')); ?></h2>
<div class="sm-kacheln">
<?php
$ap_kachel(ap_t('MQTT.BROKER'), $ap_broker !== '' ? ap_e($ap_broker)
    : '<span class="sm-aus">' . ap_e(ap_t('MQTT.KEIN_BROKER')) . '</span>');
$ap_kachel(ap_t('MQTT.AUTOSTART'),
    $ap_autost === null ? ap_e(ap_t('ALLGEMEIN.UNBEKANNT'))
    : ($ap_autost ? '<span class="sm-an">' . ap_e(ap_t('ALLGEMEIN.EIN')) . '</span>'
                  : '<span class="sm-aus">' . ap_e(ap_t('ALLGEMEIN.AUS')) . '</span>'));
$ap_kachel(ap_t('MQTT.PRAEFIX'), ap_e($ap_praefix));
?>
</div>
<?php if ($ap_autost === false) { ?>
<div class="sm-warnung"><b>MQTT:</b> <?php echo ap_t('MQTT.W_AUTOSTART'); ?></div>
<?php } ?>
<?php if (ap_cfg($ap_cfg, 'mqtt', '1') !== '1') { ?>
<div class="sm-warnung"><?php echo ap_t('MQTT.W_AUSGESCHALTET'); ?></div>
<?php } ?>
<?php if (!ap_praefix_gueltig($ap_praefix)) { ?>
<div class="sm-warnung"><?php echo ap_e(sprintf(ap_t('MQTT.PRAEFIX_GESPEICHERT_UNGUELTIG'), $ap_praefix)); ?></div>
<?php } ?>

<h2><?php echo ap_e(ap_t('MQTT.ABO_UEBERSCHRIFT')); ?></h2>
<div class="sm-step">
<p><b><?php echo ap_e(ap_t('MQTT.ABO_SATZ')); ?></b></p>
<p class="sm-pre"><?php echo ap_e($ap_praefix); ?>/#</p>
<p><?php echo ap_t('MQTT.ABO_WEG'); ?></p>
<p><b><?php echo ap_abo_text(); ?></b></p>
</div>

<h2><?php echo ap_e(ap_t('MQTT.EINSTELLUNGEN')); ?></h2>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<input data-role="none" type="hidden" name="ap_form" value="<?php echo ap_e($ap_formtoken); ?>">
<div class="sm-feld">
<label><input data-role="none" type="checkbox" name="mqtt" value="1"<?php
    echo ap_fwert('mqtt', 'mqtt', ap_cfg($ap_cfg, 'mqtt', '1')) === '1' ? ' checked' : ''; ?>>
<?php echo ap_e(ap_t('MQTT.EINSCHALTEN')); ?></label>
<div class="sm-hilfe"><?php echo ap_t('MQTT.EINSCHALTEN_HILFE'); ?></div>
</div>
<div class="sm-feld">
<label><?php echo ap_e(ap_t('MQTT.PRAEFIX')); ?></label>
<input data-role="none"<?php echo ap_fmark('mqtt', 'themenpraefix'); ?> type="text" name="themenpraefix" value="<?php echo ap_e(ap_fwert('mqtt', 'themenpraefix', $ap_praefix)); ?>">
<div class="sm-hilfe"><?php echo ap_t('MQTT.PRAEFIX_HILFE'); ?></div>
</div>
<div class="sm-feld">
<label><?php echo ap_e(ap_t('MQTT.ROHFELDER')); ?></label>
<input data-role="none"<?php echo ap_fmark('mqtt', 'rohfelder'); ?> type="text" name="rohfelder" value="<?php echo ap_e(ap_fwert('mqtt', 'rohfelder', ap_roh($ap_cfg, 'rohfelder'))); ?>" placeholder="LINEFREQ, HITRANS, LOTRANS">
<div class="sm-hilfe"><?php echo ap_t('MQTT.ROHFELDER_HILFE'); ?></div>
</div>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ap_e(ap_t('LEGENDE.AKTION')); ?></span>
</div>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save_mqtt" value="1"><?php echo ap_e(ap_t('ALLGEMEIN.SPEICHERN')); ?></button>
</div>
</form>

<h2><?php echo ap_e(ap_t('MQTT.THEMEN')); ?></h2>
<div class="sm-hilfe"><?php echo ap_t('MQTT.THEMEN_HILFE'); ?></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th style="width:30%;"><?php echo ap_e(ap_t('MQTT.SP_THEMA')); ?></th>
<th style="width:9%;"><?php echo ap_e(ap_t('MQTT.SP_ART')); ?></th>
<th style="width:8%;"><?php echo ap_e(ap_t('MQTT.SP_EINHEIT')); ?></th>
<th style="width:10%;"><?php echo ap_e(ap_t('MQTT.SP_RETAIN')); ?></th>
<th style="width:8%;"><?php echo ap_e(ap_t('LOXONE.NT_FEHLWERT')); ?></th>
<th><?php echo ap_e(ap_t('MQTT.SP_BEDEUTUNG')); ?></th></tr>
<?php foreach ($ap_themen as $k => $info) { ?>
<tr><td><span class="sm-mono"><?php echo ap_e($ap_praefix . '/' . $k); ?></span></td>
<td><?php echo ap_e($info['art']); ?></td>
<td><?php echo ap_e($info['einheit']); ?></td>
<td><?php echo $info['retain'] ? ap_e(ap_t('ALLGEMEIN.JA')) : ap_e(ap_t('ALLGEMEIN.NEIN')); ?></td>
<td><?php echo $info['fehlwert'] === null ? '&ndash;' : ap_e($info['fehlwert']); ?></td>
<td><?php echo ap_e(ap_thema_text($k));
    $lang = ap_thema_lang($k);
    if ($lang !== '') { echo '<div class="sm-hilfe">' . $lang . '</div>'; } ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-hinweis"><?php echo ap_t('MQTT.RETAIN_ERKLAERUNG'); ?></div>
</div>

<!-- ================= Reiter: Einbindung in Loxone ================= -->
<div class="sm-seite<?php echo ap_aktiv('tab-loxone'); ?>" id="tab-loxone">
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i> <?php echo ap_e(ap_t('LEGENDE.TECHNIK_HILFSMITTEL')); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ap_e(ap_t('LEGENDE.AKTION')); ?></span>
</div>

<h2><?php echo ap_e(ap_t('LOXONE.SCHRITT1')); ?></h2>
<div class="sm-step"><?php echo ap_t('LOXONE.SCHRITT1_TEXT'); ?></div>

<h2><?php echo ap_e(ap_t('LOXONE.SCHRITT2')); ?></h2>
<div class="sm-step">
<p><?php echo ap_t('LOXONE.SCHRITT2_TEXT'); ?></p>
<p class="sm-pre"><?php echo ap_e($ap_praefix); ?>/#</p>
<p><b><?php echo ap_abo_text(); ?></b></p>
<?php /* 1.2.23 (Entwurf 2.4, F-E8): unter Gateway V2 die 36 Haken der Musterseiten, zwei davon mit
       "Noncached"; Fassung unbekannt -> Abo-Satz UND Haken (Regeln/07). */
if (ap_gateway_fassung() !== 1) { ?>
<p><?php echo ap_e(sprintf(ap_t('LOXONE.V2_HAKEN_TEXT'), count(ap_v2_haken()))); ?></p>
<p class="sm-pre"><?php
    foreach (ap_v2_haken() as $ap_hk => $ap_nc) {
        echo ap_e($ap_praefix . '/' . $ap_hk) . ($ap_nc ? ' &mdash; ' . ap_e(ap_t('LOXONE.V2_NONCACHED')) : '') . "\n";
    } ?></p>
<p class="sm-hilfe"><?php echo ap_t('LOXONE.V2_HAUS_HINWEIS'); ?></p>
<?php } ?>
</div>

<h2><?php echo ap_e(ap_t('LOXONE.SCHRITT3')); ?></h2>
<div class="sm-step">
<p><?php echo ap_t('LOXONE.SCHRITT3_TEXT'); ?></p>
<?php /* 1.2.23 (E6, Entwurf 2.4/2.5): Namenstabelle statt VirtualInHttp-Vorlage. Je Thema der Name, den
       das MQTT-Gateway vergibt (ap_gateway_name(), EINE Stelle), Bauform, Bereich mit Fehlwert, retained,
       Haken unter Gateway V2 und die Stelle im Musterprojekt. */
$ap_nt = ap_mqtt_namen($ap_cfg); ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?php echo ap_e(ap_t('LOXONE.NT_NAME')); ?></th><th><?php echo ap_e(ap_t('LOXONE.NT_BAUFORM')); ?></th>
<th><?php echo ap_e(ap_t('LOXONE.NT_BEREICH')); ?></th><th><?php echo ap_e(ap_t('LOXONE.NT_FEHLWERT')); ?></th>
<th><?php echo ap_e(ap_t('MQTT.SP_RETAIN')); ?></th><th><?php echo ap_e(ap_t('LOXONE.NT_V2')); ?></th>
<th><?php echo ap_e(ap_t('LOXONE.NT_MUSTER')); ?></th><th><?php echo ap_e(ap_t('MQTT.SP_BEDEUTUNG')); ?></th></tr>
<?php foreach ($ap_nt as $ap_z) { ?>
<tr><td><span class="sm-mono"><?php echo ap_e($ap_z['name']); ?></span></td>
<td><?php echo ap_e(ap_t($ap_z['text'] ? 'LOXONE.T_TEXTEIN' : 'LOXONE.NT_VI')); ?></td>
<td><?php echo $ap_z['text'] ? '&mdash;' : ap_e($ap_z['min'] . ' … ' . $ap_z['max'] . ($ap_z['einheit'] !== '' ? ' ' . $ap_z['einheit'] : '')); ?></td>
<td><?php echo $ap_z['fehlwert'] === null ? '&mdash;' : '<span class="sm-mono">' . ap_e($ap_z['fehlwert']) . '</span>'; ?></td>
<td><?php echo ap_e(ap_t($ap_z['retain'] ? 'ALLGEMEIN.JA' : 'ALLGEMEIN.NEIN')); ?></td>
<td><?php echo $ap_z['v2'] === '' ? '&mdash;' : ap_e(ap_t($ap_z['v2'] === 'N' ? 'LOXONE.NT_HAKEN_NC' : 'LOXONE.NT_HAKEN')); ?></td>
<td><?php echo $ap_z['stelle'] === '' ? '&mdash;' : ap_e($ap_z['stelle']); ?></td>
<td><?php echo ap_e(ap_thema_text($ap_z['thema']));
    if ($ap_z['bestand']) { echo '<div class="sm-hilfe">' . ap_e(ap_t('LOXONE.NT_BESTAND')) . '</div>'; } ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-technik" type="button" onclick="apNamenKopieren()"><?php echo ap_e(ap_t('LOXONE.K_NAMEN_KOPIEREN')); ?></button>
</div>
<textarea data-role="none" id="ap-namen" readonly rows="3" style="width:100%;max-width:640px;font-family:Consolas,monospace;font-size:0.85em;"><?php
    $ap_nl = array();
    foreach ($ap_nt as $ap_z) { if ($ap_z['stelle'] !== '') { $ap_nl[] = $ap_z['name']; } }
    echo ap_e(implode("\n", $ap_nl)); ?></textarea>
<p class="sm-hilfe"><?php echo ap_t('LOXONE.NAMEN_HINWEIS'); ?></p>
<?php /* 1.2.21 (Hausherr 14.10.2026): Ein Praefix mit Ebenen (haus/apcups) heisst in Loxone mit Unterstrich. */ ?>
<?php if (strpos((string) $ap_praefix, '/') !== false) { ?>
<div class="sm-hinweis"><?php echo ap_e(sprintf(ap_t('LOXONE.PRAEFIX_SCHRAEG'), $ap_praefix,
    ap_gateway_name($ap_praefix, 'status'), $ap_praefix . '_status')); ?></div>
<?php } ?>
<script>
function apNamenKopieren() {
    var t = document.getElementById('ap-namen');
    if (!t) { return; }
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t.value); return; }
    t.focus(); t.select();
    try { document.execCommand('copy'); } catch (e) { }
}
</script>
</div>

<h2><?php echo ap_e(ap_t('LOXONE.SCHRITT4')); ?></h2>
<div class="sm-step"><?php echo ap_t('LOXONE.SCHRITT4_TEXT'); ?></div>

<h2><?php echo ap_e(ap_t('LOXONE.SCHRITT5')); ?></h2>
<div class="sm-step"><?php echo ap_t('LOXONE.SCHRITT5_TEXT'); ?></div>

<h2><?php echo ap_e(ap_t('LOXONE.SCHRITT6')); ?></h2>
<?php
/* Welle Bild 12 VOLL (1.2.20), neu gefasst in 1.2.23 (Gruppe 16, Entwurf Abschnitt 9): zwei Seiten aus dem
 * LoxBerry-Plugins Musterprojekt (Musterprojekt/baustein_listen.txt, Abschnitte "APC-UPS NG" 39 und
 * "APC-UPS NG Akku und Netz" 43 Zeilen). Die Eingaenge sind seit 1.2.23 einfache Virtuelle Eingaenge mit dem
 * Namen, den das MQTT-Gateway vergibt (ap_gateway_name()) - keine VirtualInHttp-Vorlage mehr. Texte aus
 * [LOXONE]; jede Zelle ist fertiges, maskiertes HTML. Zeile: array(Nr, Typ, Name, Parameter, Eingaenge). */
$ap_bs_gw = function ($thema) use ($ap_praefix) {
    return ap_gateway_name($ap_praefix, $thema);
};
/* Erst vsprintf auf den Sprachtext, dann maskieren: eingesetzte Namen kommen nie roh heraus. */
$ap_bs_k = function ($schluessel, $argumente = array()) {
    $s = (string) ap_t('LOXONE.' . $schluessel);
    return ap_e($argumente ? vsprintf($s, $argumente) : $s);
};
$ap_bs_mono = function ($s) { return '<span class="sm-mono">' . ap_e($s) . '</span>'; };
$ap_bs_strich = '&mdash;';
$ap_bs_ein = function ($nr) use ($ap_bs_k) { return $ap_bs_k('E_EIN', array($nr)); };
$ap_bs_aus = function ($pin, $nr) use ($ap_bs_k) { return $ap_bs_k('E_AUSGANG', array($pin, $nr)); };
/* Virtueller Eingang: Name = Gateway-Name des Themas. */
$ap_bs_vi_z = function ($nr, $thema, $param) use ($ap_bs_k, $ap_bs_gw, $ap_bs_mono, $ap_bs_strich) {
    return array($nr, $ap_bs_k('TYP_VI'), $ap_bs_mono($ap_bs_gw($thema)), $ap_bs_k($param), $ap_bs_strich);
};
/* Virtueller Texteingang: Name = Gateway-Name des Themas. */
$ap_bs_tx_z = function ($nr, $thema, $param) use ($ap_bs_k, $ap_bs_gw, $ap_bs_mono, $ap_bs_strich) {
    return array($nr, $ap_bs_k('T_TEXTEIN'), $ap_bs_mono($ap_bs_gw($thema)), $ap_bs_k($param), $ap_bs_strich);
};
/* Uebriger Baustein: Typ-Schluessel, Name <S>_NAME, Parameter <S>_PARAM. */
$ap_bs_zl = function ($nr, $typ, $s, $param, $verb) use ($ap_bs_k, $ap_bs_strich) {
    return array($nr, $ap_bs_k($typ), $ap_bs_k($s . '_NAME'), $param === '' ? $ap_bs_strich : $ap_bs_k($param),
                 $verb);
};
$ap_bs_s1_vi = array('on_battery', 'alarm_level', 'data_valid', 'replace_battery', 'time_left', 'status/zaehler',
                     'service/online', 'battery_charge', 'status/ok', 'time_on_battery', 'shutdown_pending');
$ap_bs_seiten = array(
    array('kopf' => 'BL_S1', 'seite' => 'APC-UPS NG', 'bild' => 'einbindung_loxone.png', 'zeilen' => array(
        $ap_bs_vi_z(1, 'on_battery', 'S1_01_PARAM'),
        $ap_bs_vi_z(2, 'alarm_level', 'S1_02_PARAM'),
        $ap_bs_vi_z(3, 'data_valid', 'S1_03_PARAM'),
        $ap_bs_vi_z(4, 'replace_battery', 'S1_04_PARAM'),
        $ap_bs_vi_z(5, 'time_left', 'S1_05_PARAM'),
        $ap_bs_vi_z(6, 'status/zaehler', 'S1_06_PARAM'),
        $ap_bs_vi_z(7, 'service/online', 'S1_07_PARAM'),
        $ap_bs_zl(8, 'T_EVZ', 'S1_08', 'S1_08_PARAM', $ap_bs_ein(37)),
        $ap_bs_zl(9, 'T_NICHT', 'S1_09', '', $ap_bs_ein(3)),
        $ap_bs_zl(10, 'T_ODER', 'S1_10', '', 'I1 = #8, I2 = #24'),
        $ap_bs_zl(11, 'T_ODER', 'S1_11', '', 'I1 = #10, I2 = #9'),
        $ap_bs_zl(12, 'T_BENACHR', 'S1_12', 'S1_12_PARAM', $ap_bs_ein(11)),
        $ap_bs_zl(13, 'T_SCHWELL', 'S1_13', 'S1_13_PARAM', $ap_bs_ein(2)),
        $ap_bs_zl(14, 'T_MERKER', 'S1_14', 'S1_14_PARAM', $ap_bs_ein(13)),
        $ap_bs_zl(15, 'T_STATUS', 'S1_15', 'S1_15_PARAM', 'V1 = #2, V2 = #5, V3 = #16, V4 = #3, V5 = #26, V6 = #34'),
        $ap_bs_vi_z(16, 'battery_charge', 'S1_16_PARAM'),
        $ap_bs_vi_z(17, 'status/ok', 'S1_17_PARAM'),
        $ap_bs_zl(18, 'T_KONSTANTE', 'S1_18', 'S1_18_PARAM', $ap_bs_strich),
        $ap_bs_zl(19, 'T_VALID', 'S1_19', 'S1_19_PARAM', 'V = #6, En = #18'),
        $ap_bs_zl(20, 'T_NICHT', 'S1_20', '', 'I = #7'),
        $ap_bs_zl(21, 'T_NICHT', 'S1_21', '', 'I = #17'),
        $ap_bs_zl(22, 'T_ODER', 'S1_22', 'S1_22_PARAM', 'I1 = ' . $ap_bs_aus('E', 19) . ', I2 = #20'),
        $ap_bs_zl(23, 'T_ODER', 'S1_23', 'S1_23_PARAM', 'I1 = #22, I2 = #21'),
        $ap_bs_zl(24, 'T_EVZ', 'S1_24', 'S1_24_PARAM', $ap_bs_ein(23)),
        $ap_bs_zl(25, 'T_BENACHR', 'S1_25', 'S1_25_PARAM', $ap_bs_ein(38)),
        $ap_bs_vi_z(26, 'time_on_battery', 'S1_26_PARAM'),
        $ap_bs_zl(27, 'T_FLANKE', 'S1_27', '', $ap_bs_ein(8)),
        $ap_bs_zl(28, 'T_BENACHR', 'S1_28', 'S1_28_PARAM', $ap_bs_k('E_EIN_AUSGANG', array('Off', 27))),
        $ap_bs_zl(29, 'T_EVZ', 'S1_29', 'S1_29_PARAM', $ap_bs_ein(13)),
        $ap_bs_zl(30, 'T_BENACHR', 'S1_30', 'S1_30_PARAM', $ap_bs_ein(29)),
        $ap_bs_vi_z(31, 'shutdown_pending', 'S1_31_PARAM'),
        $ap_bs_zl(32, 'T_BENACHR', 'S1_32', 'S1_32_PARAM', $ap_bs_ein(39)),
        $ap_bs_tx_z(33, 'status', 'S1_33_PARAM'),
        $ap_bs_tx_z(34, 'event', 'S1_34_PARAM'),
        $ap_bs_tx_z(35, 'last_error', 'S1_35_PARAM'),
        $ap_bs_zl(36, 'T_STATUS', 'S1_36', 'S1_36_PARAM', 'V1 = #7, V2 = ' . $ap_bs_aus('E', 19) . ', V3 = #6, V4 = #17, V5 = #35, V6 = #3, V7 = #33'),
        $ap_bs_zl(37, 'T_FORMEL', 'S1_37', 'S1_37_PARAM', 'I1 = #1'),
        $ap_bs_zl(38, 'T_FORMEL', 'S1_38', 'S1_38_PARAM', 'I1 = #4'),
        $ap_bs_zl(39, 'T_FORMEL', 'S1_39', 'S1_39_PARAM', 'I1 = #31'),
        ),
        'schritte' => array(
            array('S1_SCHRITT1', array(ap_t('REITER.TEST'), ap_t('TEST.K_ABFRAGEN'), ap_t('REITER.EINSTELLUNGEN'), ap_t('EINST.PLUGIN_EINGESCHALTET'))),
            array('S1_SCHRITT2', array($ap_praefix . '/#', $ap_praefix . '/status/ok', $ap_praefix . '/service/online')),
            array('S1_SCHRITT3', array(implode(', ', array_map($ap_bs_gw, $ap_bs_s1_vi)))),
            array('S1_SCHRITT4', array($ap_bs_gw('status'), $ap_bs_gw('event'), $ap_bs_gw('last_error'))),
            array('S1_SCHRITT5', array()),
            array('S1_SCHRITT6', array()),
            array('S1_SCHRITT7', array()),
            array('S1_SCHRITT8', array(ap_t('LOXONE.SP_EINGAENGE'), ap_t('LOXONE.SP_PARAMETER'))),
            array('S1_SCHRITT9', array($ap_bs_gw('status/zaehler'), ap_t('REITER.TEST'), ap_t('TEST.K_WERTE'))),
        ),
        'hinweise' => array(
            array('S1_H1', array()),
            array('S1_H2', array()),
            array('S1_H3', array()),
            array('S1_H4', array(ap_t('EINST.INTERVALL'))),
            array('S1_H9', array()),
            array('S1_H5', array()),
            array('S1_H6', array(ap_t('LOXONE.SP_NAME'))),
            array('S1_H7', array()),
            array('S1_H8', array(ap_t('REITER.EINSTELLUNGEN'), ap_t('EINST.MELDEWEGE'))),
        )),
    array('kopf' => 'BL_S2', 'seite' => 'APC-UPS NG Akku und Netz', 'bild' => 'einbindung_loxone_akku_netz.png', 'zeilen' => array(
        $ap_bs_vi_z(1, 'battery_charge', 'S2_01_PARAM'),
        $ap_bs_vi_z(2, 'load_percent', 'S2_02_PARAM'),
        $ap_bs_vi_z(3, 'load_watt', 'S2_03_PARAM'),
        $ap_bs_vi_z(4, 'nominal_power', 'S2_04_PARAM'),
        $ap_bs_vi_z(5, 'line_voltage', 'S2_05_PARAM'),
        $ap_bs_vi_z(6, 'output_voltage', 'S2_06_PARAM'),
        $ap_bs_vi_z(7, 'line_frequency', 'S2_07_PARAM'),
        $ap_bs_vi_z(8, 'battery_voltage', 'S2_08_PARAM'),
        $ap_bs_vi_z(9, 'nominal_battery_volt', 'S2_09_PARAM'),
        $ap_bs_vi_z(10, 'internal_temp', 'S2_10_PARAM'),
        $ap_bs_vi_z(11, 'battery_age_months', 'S2_11_PARAM'),
        $ap_bs_vi_z(12, 'replace_battery', 'S2_12_PARAM'),
        $ap_bs_vi_z(13, 'transfers', 'S2_13_PARAM'),
        $ap_bs_vi_z(14, 'cumulative_on_battery', 'S2_14_PARAM'),
        $ap_bs_vi_z(15, 'shutdown_charge', 'S2_15_PARAM'),
        $ap_bs_vi_z(16, 'shutdown_minutes', 'S2_16_PARAM'),
        $ap_bs_vi_z(17, 'shutdown_timeout', 'S2_17_PARAM'),
        $ap_bs_vi_z(18, 'on_line', 'S2_18_PARAM'),
        $ap_bs_tx_z(19, 'model', 'S2_19_PARAM'),
        $ap_bs_tx_z(20, 'serial', 'S2_20_PARAM'),
        $ap_bs_tx_z(21, 'battery_date', 'S2_21_PARAM'),
        $ap_bs_tx_z(22, 'self_test_result', 'S2_22_PARAM'),
        $ap_bs_tx_z(23, 'self_test_interval', 'S2_23_PARAM'),
        $ap_bs_tx_z(24, 'last_transfer', 'S2_24_PARAM'),
        $ap_bs_zl(25, 'T_SCHWELL', 'S2_25', 'S2_25_PARAM', $ap_bs_ein(2)),
        $ap_bs_zl(26, 'T_EVZ', 'S2_26', 'S2_26_PARAM', $ap_bs_ein(25)),
        $ap_bs_zl(27, 'T_BENACHR', 'S2_27', 'S2_27_PARAM', $ap_bs_ein(26)),
        $ap_bs_zl(28, 'T_SCHWELL', 'S2_28', 'S2_28_PARAM', $ap_bs_ein(10)),
        $ap_bs_zl(29, 'T_EVZ', 'S2_29', 'S2_29_PARAM', $ap_bs_ein(28)),
        $ap_bs_zl(30, 'T_BENACHR', 'S2_30', 'S2_30_PARAM', $ap_bs_ein(29)),
        $ap_bs_zl(31, 'T_SCHWELL', 'S2_31', 'S2_31_PARAM', $ap_bs_ein(1)),
        $ap_bs_zl(32, 'T_UND', 'S2_32', 'S2_32_PARAM', 'I1 = #31, I2 = #43'),
        $ap_bs_zl(33, 'T_EVZ', 'S2_33', 'S2_33_PARAM', $ap_bs_ein(32)),
        $ap_bs_zl(34, 'T_BENACHR', 'S2_34', 'S2_34_PARAM', $ap_bs_ein(33)),
        $ap_bs_zl(35, 'T_IMPULS', 'S2_35', 'S2_35_PARAM', $ap_bs_strich),
        $ap_bs_zl(36, 'T_SPEICHER', 'S2_36', 'S2_36_PARAM', 'V = #13, Set = ' . $ap_bs_aus('Q', 35)),
        $ap_bs_zl(37, 'T_FORMEL', 'S2_37', 'S2_37_PARAM', 'I1 = #13, I2 = #36'),
        $ap_bs_zl(38, 'T_SCHWELL', 'S2_38', 'S2_38_PARAM', $ap_bs_ein(37)),
        $ap_bs_zl(39, 'T_BENACHR', 'S2_39', 'S2_39_PARAM', $ap_bs_ein(38)),
        $ap_bs_zl(40, 'T_STATUS', 'S2_40', 'S2_40_PARAM', 'V1 = #12, V2 = #1, V3 = #11, V4 = #21, V5 = #8, V6 = #9, V7 = #22, V8 = #14'),
        $ap_bs_zl(41, 'T_STATUS', 'S2_41', 'S2_41_PARAM', 'V1 = #5, V2 = #7, V3 = #6, V4 = #2, V5 = #3, V6 = #4, V7 = #37, V8 = #24'),
        $ap_bs_zl(42, 'T_STATUS', 'S2_42', 'S2_42_PARAM', 'V1 = #19, V2 = #20, V3 = #23, V4 = #15, V5 = #16, V6 = #17'),
        $ap_bs_zl(43, 'T_FORMEL', 'S2_43', 'S2_43_PARAM', 'I1 = #18'),
        ),
        'schritte' => array(
            array('S2_SCHRITT1', array()),
            array('S2_SCHRITT2', array($ap_bs_gw('model'), $ap_bs_gw('serial'), $ap_bs_gw('battery_date'), $ap_bs_gw('self_test_result'), $ap_bs_gw('self_test_interval'), $ap_bs_gw('last_transfer'))),
            array('S2_SCHRITT3', array($ap_bs_gw('battery_charge'), $ap_bs_gw('replace_battery'), $ap_bs_gw('battery_charge'), $ap_bs_gw('load_watt'), $ap_bs_gw('line_voltage'), $ap_bs_gw('internal_temp'))),
            array('S2_SCHRITT4', array()),
            array('S2_SCHRITT5', array(ap_t('LOXONE.SP_EINGAENGE'), ap_t('LOXONE.SP_PARAMETER'))),
            array('S2_SCHRITT6', array(ap_t('REITER.TEST'), ap_t('TEST.K_WERTE'))),
        ),
        'hinweise' => array(
            array('S2_H1', array()),
            array('S2_H2', array($ap_bs_gw('battery_charge'))),
            array('S2_H3', array()),
            array('S2_H4', array()),
            array('S2_H5', array()),
        )),
);
?>
<p class="sm-hilfe"><?php echo ap_t('LOXONE.BAUSTEINE_VORTEXT'); ?></p>
<?php foreach ($ap_bs_seiten as $ap_bs_s) { ?>
<h4 class="sm-h4"><?php echo ap_e(ap_t('LOXONE.' . $ap_bs_s['kopf'])); ?></h4>
<div class="sm-hinweis"><b><?php echo $ap_bs_k('SCHRITTE_TITEL'); ?></b>
<ol class="sm-schritte">
<?php foreach ($ap_bs_s['schritte'] as $ap_bs_x) { ?>
<li><?php echo $ap_bs_k($ap_bs_x[0], $ap_bs_x[1]); ?></li>
<?php } ?>
</ol></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th>#</th><th><?php echo ap_e(ap_t('LOXONE.SP_BAUSTEIN')); ?></th>
<th><?php echo ap_e(ap_t('LOXONE.SP_NAME')); ?></th>
<th><?php echo ap_e(ap_t('LOXONE.SP_PARAMETER')); ?></th>
<th><?php echo ap_e(ap_t('LOXONE.SP_EINGAENGE')); ?></th></tr>
<?php foreach ($ap_bs_s['zeilen'] as $ap_bs_z) { ?>
<tr><td><?php echo (int) $ap_bs_z[0]; ?></td><td><?php echo $ap_bs_z[1]; ?></td><td><?php echo $ap_bs_z[2]; ?></td>
    <td><?php echo $ap_bs_z[3]; ?></td><td><?php echo $ap_bs_z[4]; ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-warnung"><b><?php echo $ap_bs_k('HINWEISE_TITEL'); ?></b>
<ul class="sm-schritte">
<?php foreach ($ap_bs_s['hinweise'] as $ap_bs_x) { ?>
<li><?php echo $ap_bs_k($ap_bs_x[0], $ap_bs_x[1]); ?></li>
<?php } ?>
</ul></div>
<figure class="sm-bild">
<img src="<?php echo ap_e($ap_bs_s['bild']); ?>" alt="<?php echo ap_e(sprintf(ap_t('LOXONE.BILD_ALT'), $ap_bs_s['seite'])); ?>" loading="lazy">
<figcaption><?php echo ap_e(sprintf(ap_t('LOXONE.BILD_UNTERSCHRIFT'), $ap_bs_s['seite'])); ?></figcaption>
</figure>
<p class="sm-hilfe"><?php echo ap_t('LOXONE.MUSTERPROJEKT'); ?></p>
<?php } ?>

<h2><?php echo ap_e(ap_t('LOXONE.SCHRITT7')); ?></h2>
<div class="sm-step"><?php echo ap_t('LOXONE.SCHRITT7_TEXT'); ?></div>

<h2><?php echo ap_e(ap_t('LOXONE.ALTER_WEG')); ?></h2>
<?php /* 1.2.23 (E5, Entwurf 2.5/3.2): zugeklappt "Bestehende Anlagen: HTTP-Endpunkt (XML)" mit dem Haken
       endpunkt_ein (Neuinstallation aus, Update an), der Adresse aus Sicht des Miniservers (A2: LAN-Adresse
       und Webserver-Port) und dem grauen Knopf "Vorlage alter Weg (XML)" (bleibt, Entscheidung 2). */ ?>
<details class="sm-step">
<summary><b><?php echo ap_e(ap_t('LOXONE.ALTER_WEG_ZU')); ?></b> &mdash; <?php
    echo ap_endpunkt_ein($ap_cfg) ? '<span class="sm-an">' . ap_e(ap_t('ALLGEMEIN.EIN')) . '</span>'
                                  : '<span class="sm-aus">' . ap_e(ap_t('ALLGEMEIN.AUS')) . '</span>'; ?></summary>
<div class="sm-hilfe"><?php echo ap_t('LOXONE.ALTER_WEG_TEXT'); ?></div>
<p class="sm-pre"><?php echo ap_e(ap_endpunkt_adresse()); ?></p>
<p class="sm-hilfe"><?php echo ap_t('LOXONE.ALTER_WEG_ADRESSE'); ?></p>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-loxone">
<input data-role="none" type="hidden" name="ap_form" value="<?php echo ap_e($ap_formtoken); ?>">
<div class="sm-feld">
<label><input data-role="none" type="checkbox" name="endpunkt_ein" value="1"<?php
    echo ap_fwert('endpunkt', 'endpunkt_ein', ap_roh($ap_cfg, 'endpunkt_ein')) === '1' ? ' checked' : ''; ?>>
<?php echo ap_e(ap_t('LOXONE.ENDPUNKT_EIN')); ?></label>
<div class="sm-hilfe"><?php echo ap_t('LOXONE.ENDPUNKT_EIN_HILFE'); ?></div>
</div>
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="save_endpunkt" value="1"><?php echo ap_e(ap_t('ALLGEMEIN.SPEICHERN')); ?></button>
</div>
</form>
<form method="post" action="index.php">
<input data-role="none" type="hidden" name="activetab" value="tab-loxone">
<input data-role="none" type="hidden" name="ap_form" value="<?php echo ap_e($ap_formtoken); ?>">
<div class="sm-knopfreihe">
<button data-role="none" class="sm-btn sm-b-technik" type="submit" name="download" value="xml_in"><?php echo ap_e(ap_t('LOXONE.KNOPF_XML')); ?></button>
</div>
</form>
<p class="sm-hilfe"><?php echo ap_e(ap_t('LOXONE.IMPORT_DOPPELT')); ?></p>
</details>
</div>

<!-- ================= Reiter: Test ================= -->
<div class="sm-seite<?php echo ap_aktiv('tab-test'); ?>" id="tab-test">
<?php /* U8 (1.2.14): die Legende steht oben im Reiter, vor der ersten
   Knopfreihe (Regeln/04 "Eine gesammelte Legende oben im Reiter"); bis
   1.2.13 stand der gruene Knopf der Selbstpruefung darueber. */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?php echo ap_e(ap_t('LEGENDE.LESEN')); ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?php echo ap_e(ap_t('LEGENDE.TECHNIK')); ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?php echo ap_e(ap_t('LEGENDE.AKTION')); ?></span>
</div>
<?php
/* Die Selbstpruefung laeuft NUR, wenn dieser Reiter wirklich der offene ist.
 *
 * Sie ruft systemctl auf, startet python3 zweimal und fragt den eigenen
 * Endpunkt ueber HTTP ab. Auf jedem Seitenaufbau waere das eine Pruefung,
 * die etwas kostet, ohne dass jemand hinsieht - und die Zeitschranke des
 * HTTP-Aufrufs laege bei jedem Klick auf "Speichern" im Weg.
 *
 * Damit das mit einem Klick erreichbar bleibt, laedt der Reiter Test als
 * einziger die Seite neu (siehe das Skript am Ende der Datei). Die uebrigen
 * Reiter schaltet das JavaScript weiterhin ohne Neuladen um.
 */
if ($tab === 'tab-test') {
    require_once __DIR__ . '/ap_test.php';
    ap_test_selbstpruefung($ap_cfg, $ap_w, $ap_pid, $ap_alter, $ap_broker, $ap_autost);
} else { ?>
<h2><?php echo ap_e(ap_t('TEST.SELBSTPRUEFUNG')); ?></h2>
<div class="sm-hinweis"><?php echo ap_t('TEST.SELBSTPRUEFUNG_LADEN'); ?></div>
<div class="sm-knopfreihe">
<a data-role="none" class="sm-btn sm-b-lesen" href="index.php?form=test"><?php
    echo ap_e(ap_t('TEST.SELBSTPRUEFUNG_KNOPF')); ?></a>
</div>
<?php } ?>

<h2><?php echo ap_e(ap_t('TEST.KNOEPFE')); ?></h2>

<!-- Die Knoepfe stehen AUSGESCHRIEBEN, nicht aus einer Schleife.
     hausstandard_pruefen.py vergleicht je Reiter die Farben der Legende mit
     den Farben der Knoepfe darin - und findet nur literale Klassenattribute.
     Eine PHP-Funktion, die class="sm-btn " . $klasse zusammensetzt, macht die
     Pruefung blind, und die Legende bekaeme unbemerkt Farben, die es im
     Reiter gar nicht gibt. Der Vorlauf steht deshalb in $ap_ftok. -->
<?php $ap_ftok = '<input data-role="none" type="hidden" name="activetab" value="tab-test">'
    . '<input data-role="none" type="hidden" name="ap_form" value="' . ap_e($ap_formtoken) . '">'; ?>

<h3><?php echo ap_e(ap_t('TEST.G_ANSEHEN')); ?></h3>
<div class="sm-knopfreihe">
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="status"><?php echo ap_e(ap_t('TEST.K_STATUS')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="werte"><?php echo ap_e(ap_t('TEST.K_WERTE')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="ereignisse"><?php echo ap_e(ap_t('TEST.K_EREIGNISSE')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="mqttinfo"><?php echo ap_e(ap_t('TEST.K_MQTT')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="abfragen"><?php echo ap_e(ap_t('TEST.K_ABFRAGEN')); ?></button></form>
</div>

<h3><?php echo ap_e(ap_t('TEST.G_TECHNIK')); ?></h3>
<div class="sm-knopfreihe">
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="apcupsd"><?php echo ap_e(ap_t('TEST.K_APCUPSD')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="konfig"><?php echo ap_e(ap_t('TEST.K_KONFIG')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="umgebung"><?php echo ap_e(ap_t('TEST.K_UMGEBUNG')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="vorlage"><?php echo ap_e(ap_t('TEST.K_VORLAGE')); ?></button></form>
</div>

<h3><?php echo ap_e(ap_t('TEST.G_AKTION')); ?></h3>
<div class="sm-hilfe"><?php echo ap_t('TEST.G_AKTION_HILFE'); ?></div>
<div class="sm-knopfreihe">
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="melden"><?php echo ap_e(ap_t('TEST.K_MELDEN')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="restart"><?php echo ap_e(ap_t('TEST.K_RESTART')); ?></button></form>
<form method="post" action="index.php"><?php echo $ap_ftok; ?><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="stop"><?php echo ap_e(ap_t('TEST.K_STOP')); ?></button></form>
</div>

<?php if ($ap_test_titel !== '') { ?>
<h2><?php echo ap_e($ap_test_titel); ?></h2>
<div class="sm-log"><?php echo ap_e($ap_test_text); ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?php echo ap_t('TEST.NOCH_NICHTS'); ?></div>
<?php } ?>
</div>

<!-- ================= Reiter: Logdateien ================= -->
<div class="sm-seite<?php echo ap_aktiv('tab-log'); ?>" id="tab-log">
<h2><?php echo ap_e(ap_t('REITER.LOG')); ?></h2>
<div class="sm-hilfe">
<?php if ($ap_log !== '') { ?>
<?php echo ap_e(ap_t('LOG.DATEI')); ?> <span class="sm-mono"><?php echo ap_e($ap_log); ?></span>
<?php echo ap_e(ap_t('LOG.NEUESTE_OBEN')); ?>
<?php } else { ?>
<?php echo ap_e(ap_t('LOG.LEER')); ?>
<?php } ?>
</div>
<?php if ($ap_zeilen) { ?>
<div class="sm-log"><?php foreach ($ap_zeilen as $z) { echo ap_e($z) . "\n"; } ?></div>
<?php } ?>
</div>

</div>
<script>
(function () {
	var reiter = document.querySelectorAll('.sm-tab');
	function zeige(id) {
		reiter.forEach(function (r) { r.classList.toggle('sm-active', r.dataset.ziel === id); });
		document.querySelectorAll('.sm-seite').forEach(function (s) { s.classList.toggle('sm-active', s.id === id); });
		document.querySelectorAll('input[name="activetab"]').forEach(function (f) { f.value = id; });
		if (history.replaceState) { history.replaceState(null, '', 'index.php?form=' + id.replace('tab-', '')); }
	}
	reiter.forEach(function (r) {
		r.addEventListener('click', function (e) {
			// Der Reiter Test laedt als einziger neu: seine Selbstpruefung
			// laeuft serverseitig und kostet einen HTTP-Aufruf und zwei
			// Python-Starts. Sie bei jedem Seitenaufbau mitlaufen zu lassen,
			// waere eine Pruefung, fuer die niemand da ist.
			if (r.dataset.ziel === 'tab-test') { return; }
			e.preventDefault();
			zeige(r.dataset.ziel);
		});
	});
	// Der Server hat sm-active bereits gesetzt; dieser Aufruf richtet nur die
	// versteckten activetab-Felder aus und ist ansonsten wirkungslos.
	zeige(<?php echo json_encode($tab); ?>);
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>
<?php
if ($ap_frame) {
    LBWeb::lbfooter();
}
