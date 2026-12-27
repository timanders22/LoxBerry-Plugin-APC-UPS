<?php
/**
 * APC-UPS NG - XML-Endpunkt fuer Loxone
 *
 * Diese Seite liefert dieselbe XML-Struktur wie die Originalfassung, damit
 * bestehende Loxone-Konfigurationen unveraendert weiterlaufen. Fuer neue
 * Anlagen ist MQTT der bessere Weg.
 *
 * ==== Was hier repariert wurde ====
 *
 * Die Originalfassung stuerzte unter PHP 8 ab, sobald etwas schiefging. In
 * ihrer debug()-Funktion stand viermal
 *
 *     array_push($summary, $message);
 *
 * obwohl $summary nirgends angelegt wurde und auch nicht in der
 * global-Liste der Funktion stand. Unter PHP 7 war das eine Warnung, unter
 * PHP 8 ist es ein fataler TypeError:
 *
 *     array_push(): Argument #1 ($array) must be of type array, null given
 *
 * Erreicht wurde die Stelle nur bei Loglevel 1 bis 4 - also genau dann,
 * wenn ein Fehler gemeldet werden sollte. Faellt die USV-Kommunikation aus,
 * starb damit die Seite, statt die vorgesehene Fehler-XML zu liefern.
 *
 * Zur Dringlichkeit: LoxBerry 3.0.0 bis 4.0 fahren PHP 7.4 - dort ist es noch
 * eine Verwarnung. Zum Fehler wird es mit Debian 13 (Trixie), wo LoxBerry auf
 * PHP 8 wechselt.
 *
 * Ausserdem rief die Originalfassung fest '/sbin/apcaccess' auf. Je nach
 * Debian-Fassung liegt das Programm woanders; jetzt wird gesucht.
 *
 * ==== Was sich mit 1.2.0 geaendert hat ====
 *
 * 1. **?selftest=1.** Bis 1.1.6 gab es keine Moeglichkeit, von der
 *    Oberflaeche aus festzustellen, ob die in Loxone eingetragene Adresse
 *    ueberhaupt noch antwortet. Genau diese Datei ist laut ihrem eigenen
 *    Kopf schon einmal mit einem fatalen Fehler gestorben - eine
 *    Fehlerklasse, die nur ein echter Aufruf findet.
 *    Ein Token gibt es hier bewusst NICHT: der Endpunkt loest nichts aus, er
 *    fragt nur ab. Die Hausregel verlangt ein Token fuer ausloesende
 *    Aufrufe; abfragende bleiben offen.
 * 2. **Die Host-Einstellung wird beachtet.** Bis 1.1.6 rief diese Datei
 *    'apcaccess status' OHNE Host-Argument auf, waehrend der MQTT-Weg den
 *    eingestellten Host benutzte. Wer eine entfernte USV eingestellt hatte,
 *    bekam ueber den alten Weg stillschweigend die Werte der oertlichen.
 * 3. **Die abgeleiteten Werte gibt es jetzt auch hier.** Bis 1.1.6 trug der
 *    XML-Weg nur die Rohfelder, der MQTT-Weg dagegen on_battery, load_watt,
 *    alarm_level und so weiter. Zwei Wege mit verschiedenem Inhalt sind
 *    zwei Wahrheiten. Sie kommen aus der Zustandsdatei des Dienstes, also
 *    aus DERSELBEN Berechnung wie die MQTT-Themen - hier wird nichts ein
 *    zweites Mal ausgerechnet.
 *    Dazu steht ihr Alter in Sekunden dabei: ein Wert aus der Zustandsdatei
 *    ist so frisch wie der letzte Durchgang des Dienstes, und wer das nicht
 *    sieht, haelt einen alten Wert fuer einen neuen.
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x.
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen();
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

$start = microtime(true);

/* Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.
 *
 * Steht VOR jedem Aufruf - eine Funktion in einem if-Block wird von PHP
 * nicht vorgezogen. Genau daran ist bin/apc_notify.php bis 1.1.6
 * gescheitert.
 *
 * Diese Datei liegt im UNANGEMELDETEN Baum. Sie darf nichts aus
 * webfrontend/htmlauth/ einbinden: auf dem installierten LoxBerry sind das
 * zwei getrennte Verzeichnisbaeume, und der require ginge ins Leere.
 * Deshalb steht die kleine Pfadsuche hier noch einmal.
 *
 * Wurzel ist, was config/plugins, data/plugins UND config/system/general.json
 * traegt (Regeln/06); bis 1.2.12 genuegten config/plugins und webfrontend,
 * und ein fremder Baum wurde zur Wurzel.
 */
if (!function_exists('apc_wurzel')) {
    function apc_wurzel()
    {
        $h = getenv('LBHOMEDIR');
        if ($h && is_dir($h . '/config/plugins') && is_dir($h . '/data/plugins')) {
            return rtrim($h, '/');
        }
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($d . '/config/plugins') && is_dir($d . '/data/plugins')
                && is_file($d . '/config/system/general.json')) {
                return $d;
            }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

/** Ordnername des Plugins - so heisst er auch unter config/plugins/.
 *  '' heisst: kein Pluginordner (ausgepacktes Archiv, dort heisst der
 *  Ablageort html). Von LBPPLUGINDIR zaehlt nur der letzte Teil. */
function apc_ordner()
{
    $kein = array('', '.', '/', 'html', 'htmlauth', 'bin', 'plugins');
    $dir = basename(rtrim((string) getenv('LBPPLUGINDIR'), '/'));
    if (!in_array($dir, $kein, true)) {
        return $dir;
    }
    $dir = basename(__DIR__);
    return in_array($dir, $kein, true) ? '' : $dir;
}

/** Die eingestellten Werte. Nur die, die hier gebraucht werden.
 *
 * Gelesen wird nur die Konfiguration des EIGENEN Ordners. Bis 1.2.12 stand
 * dahinter ein Rueckfall auf den festen Namen apc_ups_ng: aus einem Archiv
 * unter einer echten Wurzel las diese Seite die Konfiguration der Anlage und
 * fragte deren USV ab (in WSL gemessen, Pruefung-APC-UPS-1.2.13, Fall O9;
 * Regeln/06, "Ein Rueckfall auf den vorgesehenen Ordnernamen"). */
function apc_konfig()
{
    // intervall seit 1.2.14 (C5): fuer OK im Block CALC.
    // endpunkt_ein seit 1.2.23 (E5): Werk 0 (keine Konfiguration); fehlt der Schluessel in
    // einer Konfiguration mit dem Kopf [apc_ups_ng], gilt 1 - dieselbe Lese-Regel wie ap_config_read().
    $aus = array('host' => '', 'intervall' => '30', 'endpunkt_ein' => '0');
    $gesehen = false;
    $home = apc_wurzel();
    $ordner = apc_ordner();
    $kandidaten = array();
    if ($home !== '' && $ordner !== '') {
        $kandidaten[] = $home . '/config/plugins/' . $ordner . '/apc_ups_ng.cfg';
    }
    foreach ($kandidaten as $datei) {
        if (!is_file($datei)) {
            continue;
        }
        $roh = (string) @file_get_contents($datei);
        foreach (preg_split('/\R/', $roh) as $zeile) {
            $t = trim($zeile);
            if ($t === '' || $t[0] === ';' || $t[0] === '#' || $t[0] === '[') {
                continue;
            }
            $pos = strpos($t, '=');
            if ($pos === false) {
                continue;
            }
            $k = strtolower(trim(substr($t, 0, $pos)));
            if ($k === 'host' || $k === 'intervall' || $k === 'endpunkt_ein') {
                $aus[$k] = trim(trim(substr($t, $pos + 1)), "\"'");
                if ($k === 'endpunkt_ein') {
                    $gesehen = true;
                }
            }
        }
        if (!$gesehen && preg_match('/^\s*\[apc_ups_ng\]/mi', $roh)) {
            $aus['endpunkt_ein'] = '1';
        }
        break;
    }
    return $aus;
}

/** Die Zustandsdatei des Dienstes - dort stehen die abgeleiteten Werte. */
function apc_zustand()
{
    // A14 (1.2.23): der Name traegt den Ordner (fuer apc_ups_ng byte-gleich wie bisher); ohne
    // Pluginordner (Archiv) gibt es keinen Zustand.
    $ordner = apc_ordner();
    if ($ordner === '') {
        return null;
    }
    $f = is_dir('/run/shm') ? '/run/shm/' . $ordner . '_status.json'
                            : '/tmp/' . $ordner . '_status.json';
    if (!is_file($f)) {
        return null;
    }
    $j = @json_decode((string) @file_get_contents($f), true);
    return is_array($j) ? $j : null;
}

/** apcaccess suchen statt einen festen Pfad annehmen. */
function apc_programm()
{
    $out = array();
    @exec('command -v apcaccess 2>/dev/null', $out);
    if (!empty($out[0]) && is_executable(trim($out[0]))) {
        return trim($out[0]);
    }
    foreach (array('/sbin/apcaccess', '/usr/sbin/apcaccess', '/usr/bin/apcaccess') as $k) {
        if (is_file($k) && is_executable($k)) {
            return $k;
        }
    }
    return '';
}

function apc_x($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/* ================== Schalter endpunkt_ein (seit 1.2.23, E5) ==================
 *
 * Der Endpunkt liefert alle apcaccess-Felder (auch Seriennummer und Modell) an
 * jeden im LAN. Seit 1.2.23 steht er GANZ hinter dem Schalter endpunkt_ein
 * (Reiter Einbindung in Loxone): Neuinstallation aus, ein Update laesst ihn
 * bei bestehenden Anlagen an (Lese-Regel in apc_konfig(), postupgrade.sh
 * schreibt endpunkt_ein=1). Aus: HTTP 403, kein apcaccess-Aufruf, keine
 * Zustandsdatei; der Selbsttest antwortet SELFTEST;OK=0;ERR=ENDPUNKT_AUS.
 * Ein Merkwort gibt es bewusst nicht (F-E7): der Endpunkt loest nichts aus.
 */
/* bis 1.2.24 hiess dieses Feld $cfg: das LoxBerry-SDK ueberschreibt ein globales $cfg beim ersten Lesen von general.json (Ausfall MGiSmart 01.11.2026). */
$ap_lauf_cfg = apc_konfig();
if ($ap_lauf_cfg['endpunkt_ein'] !== '1') {
    http_response_code(403);
    /* 1.2.25 (Nachzug 01.11.2026, wie Renault NG 2.1.23): !empty statt isset - bis 1.2.24 galt auch ?selftest=0 und ?selftest= als Selbsttest,
     * und eine Adresse mit diesem Anhang tat nie etwas anderes. */
    if (!empty($_GET['selftest'])) {
        header('Content-Type: text/plain; charset=UTF-8');
        echo "SELFTEST;OK=0;ERR=ENDPUNKT_AUS\n";
        exit;
    }
    header('Content-Type: text/xml; charset=UTF-8');
    echo "<?xml version='1.0' encoding='UTF-8'?>\n<root>\n <error>Endpunkt ausgeschaltet</error>\n"
        . " <errorinfo>Im Plugin Reiter Einbindung in Loxone „HTTP-Endpunkt für Loxone annehmen“ setzen</errorinfo>\n"
        . " <status>ERROR</status>\n</root>\n";
    exit;
}

/* ================== Selbsttest ==================
 *
 * Beantwortet genau eine Frage: antwortet diese Adresse noch? Kein
 * Geraetekontakt, kein Schreibzugriff, kein Aufruf von apcaccess - sonst
 * wuerde die Pruefung selbst zum Eingriff. Seit 1.2.23 hinter dem Schalter.
 */
if (!empty($_GET['selftest'])) {
    header('Content-Type: text/plain; charset=UTF-8');
    echo "SELFTEST;OK=1;QUELLE=apc_ups_ng\n";
    exit;
}

header('Content-Type: text/xml; charset=UTF-8');
echo "<?xml version='1.0' encoding='UTF-8'?>\n";
echo "<root>\n";
echo " <timestamp>" . time() . "</timestamp>\n";
echo " <date_RFC822>" . date(DATE_RFC822) . "</date_RFC822>\n";

$prog = apc_programm();
if ($prog === '') {
    echo " <error>apcaccess wurde nicht gefunden</error>\n";
    echo " <errorcode>127</errorcode>\n";
    echo " <errorinfo>Ist apcupsd installiert? sudo apt-get install -y apcupsd</errorinfo>\n";
    echo " <execution>" . round(microtime(true) - $start, 5) . " s</execution>\n";
    echo " <status>ERROR</status>\n";
    echo "</root>\n";
    exit;
}

// Denselben Host benutzen wie der MQTT-Weg. Das Muster ist eng: Rechnername
// oder Adresse, notfalls mit Port - was nicht passt, wird NICHT
// durchgereicht, sondern weggelassen, und dann fragt apcaccess wie bisher
// die oertliche USV.
$befehl = escapeshellarg($prog) . ' status';
if ($ap_lauf_cfg['host'] !== '' && preg_match('/^[A-Za-z0-9._-]+(:[0-9]{1,5})?$/', $ap_lauf_cfg['host'])) {
    $befehl .= ' ' . escapeshellarg($ap_lauf_cfg['host']);
}

$result = array();
$retval = 0;
// Mit Zeitgrenze: bis 1.2.12 lief apcaccess hier ohne jede Grenze, und ein
// haengender apcupsd hielt die Seite - und damit die Abfrage des
// Miniservers - fest, bis er von selbst antwortete (in WSL gemessen,
// Pruefung-APC-UPS-1.2.13, Fall T3: 117 s). Nach 20 s SIGTERM, nach weiteren
// 5 s SIGKILL; die Rueckgabe 124 bzw. 137 steht dann als errorcode da.
@exec('timeout -k 5 20 ' . $befehl . ' 2>&1', $result, $retval);

if ($retval != 0) {
    echo " <error>Die USV antwortet nicht</error>\n";
    echo " <errorcode>" . (int) $retval . "</errorcode>\n";
    echo " <errorinfo>" . apc_x(implode("\n", $result)) . "</errorinfo>\n";
    echo " <execution>" . round(microtime(true) - $start, 5) . " s</execution>\n";
    echo " <status>ERROR</status>\n";
    echo "</root>\n";
    exit;
}

echo " <UPS>\n";
foreach ($result as $zeile) {
    if (strpos($zeile, ':') === false) {
        continue;
    }
    $pos = strpos($zeile, ':');
    $name = strtoupper(str_replace(' ', '_', trim(substr($zeile, 0, $pos))));
    $wert = trim(substr($zeile, $pos + 1));
    // Nur Namen zulassen, die als XML-Element gueltig sind. Die
    // Originalfassung schrieb ungeprueft, was apcaccess lieferte - eine
    // unerwartete Zeile konnte damit ungueltiges XML erzeugen.
    if ($name === '' || !preg_match('/^[A-Z_][A-Z0-9_]*$/', $name)) {
        continue;
    }
    echo "   <$name>" . apc_x($wert) . "</$name>\n";
}
echo " </UPS>\n";

/* Die abgeleiteten Werte - dieselben, die ueber MQTT hinausgehen.
 *
 * Sie stammen aus der Zustandsdatei des Dienstes, nicht aus einer zweiten
 * Rechnung an dieser Stelle: zwei Stellen, die dasselbe ausrechnen, laufen
 * auseinander. Laeuft der Dienst nicht, fehlt der Block - und der Grund
 * steht dabei, statt dass jemand eine leere Zahl fuer eine gemessene haelt.
 */
$z = apc_zustand();
if (is_array($z) && !empty($z['werte']) && is_array($z['werte'])) {
    $alter = max(0, time() - (int) (isset($z['zeit']) ? $z['zeit'] : 0));
    echo " <CALC alter=\"" . (int) $alter . "\">\n";
    /* Entscheidung 4 (29.09.2026), C5: OK faellt auf 0, sobald die
     * Zustandsdatei aelter ist als das Dreifache des Abfragetakts - etwa weil
     * der Dienst steht. Bis 1.2.13 lieferte der Block dann unbegrenzt den
     * letzten Zustand mit DATA_VALID=1 (gemessen: 3600 s alt, Takt 30 s,
     * ONBATT neben einer Netz meldenden USV). ALTER steht als Element daneben,
     * weil eine Befehlserkennung <X>\v ein Attribut schlecht greift; das
     * Attribut alter bleibt. Der Takt wie im Reiter Test: mindestens 5 s,
     * unlesbar = Vorgabe 30 s. */
    // E3 (1.2.23): preg_match statt ctype_digit (Regeln/03 - ctype ist nicht garantiert).
    $takt = preg_match('/^[0-9]+\z/', (string) $ap_lauf_cfg['intervall']) === 1 ? max(5, (int) $ap_lauf_cfg['intervall']) : 30;
    echo "   <OK>" . ($alter <= 3 * $takt ? 1 : 0) . "</OK>\n";
    echo "   <ALTER>" . (int) $alter . "</ALTER>\n";
    foreach ($z['werte'] as $k => $v) {
        $name = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '_', (string) $k));
        if ($name === '' || !preg_match('/^[A-Z_][A-Z0-9_]*$/', $name)) {
            continue;
        }
        echo "   <$name>" . apc_x($v === null ? '' : $v) . "</$name>\n";
    }
    echo " </CALC>\n";
} else {
    echo " <CALC_HINWEIS>Der Dienst hat noch keine Zustandsdatei geschrieben."
        . " Die abgeleiteten Werte (on_battery, load_watt, alarm_level ...)"
        . " stehen deshalb nicht zur Verfuegung; die Rohfelder oben sind"
        . " davon unberuehrt.</CALC_HINWEIS>\n";
}

echo " <execution>" . round(microtime(true) - $start, 5) . " s</execution>\n";
echo " <status>OK</status>\n";
echo "</root>\n";
