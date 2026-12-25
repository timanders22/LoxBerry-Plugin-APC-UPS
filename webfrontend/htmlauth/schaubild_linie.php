<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('ap_config_read')) { require_once __DIR__ . '/ap_lib.php'; }
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('ap_schaubild')) {

/**
 * Netzausfaelle und Verbindungsabrisse aus der Ereignisliste des Dienstes, aelteste zuerst: array(von, bis|null, Akkutext).
 * Ein zweites "Stromausfall" ohne Rueckkehr dazwischen gehoert zum selben Ausfall, wenn es binnen sechs Stunden kommt.
 */
function ap_schaubild_strecken(array $ereignisse, $akku_jetzt, $weg_jetzt, $jetzt)
{
    $aus = array('netz' => array(), 'usv' => array());
    $offen = array('netz' => null, 'usv' => null);
    $zu = function ($art, $bis) use (&$aus, &$offen) {
        if ($offen[$art] !== null) { $aus[$art][] = array($offen[$art][0], $bis); $offen[$art] = null; }
    };
    foreach (array_reverse($ereignisse) as $e) {
        if (!is_array($e) || !isset($e['zeit'], $e['titel']) || !is_int($e['zeit']) || !is_string($e['titel'])) { continue; }
        $z = $e['zeit'];
        if ($e['titel'] === 'Verbindung zur USV verloren') { $zu('usv', null); $zu('netz', null); $offen['usv'] = array($z); continue; }
        if ($e['titel'] === 'Akkutausch faellig') { continue; }
        $zu('usv', $z);
        if ($e['titel'] === 'Stromausfall') {
            if ($offen['netz'] !== null && $z - $offen['netz'][0] > 21600) { $zu('netz', null); }
            if ($offen['netz'] === null) { $offen['netz'] = array($z); }
        } elseif ($e['titel'] === 'Netz wieder da') { $zu('netz', $z); }
    }
    $zu('netz', $akku_jetzt ? $jetzt : null);
    $zu('usv', $weg_jetzt ? $jetzt : null);
    return $aus;
}

function ap_schaubild()
{
    $L = ap_schaubild_linie();
    list($c) = ap_config_read();
    $st = ap_status();
    $stand = is_array($st) && isset($st['zeit']) ? (int) $st['zeit'] : null;
    $w = is_array($st) && !empty($st['werte']) && is_array($st['werte']) ? $st['werte'] : array();
    $weg = !empty($w['comm_lost']);
    $akku = !empty($w['on_battery']);
    $z = function ($k) use ($w, $weg) { return !$weg && isset($w[$k]) && is_numeric($w[$k]) ? (float) $w[$k] : null; };
    $text = function ($k) use ($w) { return isset($w[$k]) && is_string($w[$k]) ? trim($w[$k]) : ''; };
    $vor_min = (int) $c['vorwarn_min'];
    $vor_pro = (int) $c['vorwarn_prozent'];
    $lad = $z('battery_charge');
    $rest = $z('time_left');
    $last = $z('load_percent');
    $ab_lad = $z('shutdown_charge');
    $ab_min = $z('shutdown_minutes');
    $art = function ($wert, $ab, $vor) { return $ab === null ? '' : ($wert <= $ab ? 'schlecht' : ($wert <= $ab + $vor ? 'warn' : 'gut')); };
    $marken = function ($ab, $vor) { return $ab === null ? array() : array(array('name' => ap_t('BILD.HERUNTER'), 'wert' => $ab), array('name' => ap_t('BILD.VORWARNUNG'), 'wert' => $ab + $vor)); };

    $ringe = array();
    if ($lad !== null) { $ringe[] = array('name' => ap_t('BILD.LADUNG'), 'wert' => $lad, 'einheit' => '%', 'min' => 0, 'max' => 100, 'art' => $art($lad, $ab_lad, $vor_pro), 'marken' => $marken($ab_lad, $vor_pro)); }
    if ($rest !== null) { $ringe[] = array('name' => ap_t('BILD.REST'), 'wert' => $rest, 'einheit' => 'min', 'min' => 0, 'max' => 30 * max(1, ceil(max($rest, (float) $ab_min + $vor_min) / 30)), 'art' => $art($rest, $ab_min, $vor_min), 'marken' => $marken($ab_min, $vor_min)); }
    if ($last !== null) { $ringe[] = array('name' => ap_t('BILD.LAST'), 'wert' => $last, 'einheit' => '%', 'min' => 0, 'max' => 100, 'art' => $last > 100 ? 'schlecht' : '', 'unter' => $z('load_watt') !== null ? schaubild_mit($z('load_watt'), array('einheit' => 'W'), $L) : ''); }
    $teile = array(array('art' => 'ring', 'id' => 'usv', 'titel' => ap_t('BILD.T_RING'), 'ringe' => $ringe, 'leer' => ap_t($weg ? 'BILD.LEER_WEG' : 'BILD.LEER')));

    $balken = array();
    $spanne = $rest !== null && $ab_min !== null ? $rest - $ab_min : 0;
    if ($spanne > 0) {
        $schritt = 1;
        foreach (array(1, 2, 5, 10, 15, 30, 60, 120, 240) as $s) { $schritt = $s; if ($spanne / $s <= 14) { break; } }
        for ($m = 0; $m <= $spanne; $m += $schritt) {
            $b = $spanne - $m;
            $balken[] = array('name' => (string) $m, 'text' => sprintf(ap_t('BILD.NACH'), $m), 'wert' => round($b, 1), 'art' => $b <= $vor_min ? 'warn' : 'gut', 'jetzt' => $akku && $m === 0);
        }
    }
    $teile[] = array('art' => 'balken', 'id' => 'frist', 'titel' => ap_t($akku ? 'BILD.T_FRIST_AKKU' : 'BILD.T_FRIST'), 'text' => ap_t('BILD.X_FRIST'), 'einheit' => 'min', 'min' => 0, 'max' => max($spanne, 1.2 * $vor_min, 10),
        'balken' => $balken, 'linien' => array(array('name' => ap_t('BILD.VORWARNUNG'), 'wert' => $vor_min, 'art' => 'warn', 'regler' => 'vorwarn_min', 'zaehlen' => 'ueber')), 'leer' => ap_t($rest !== null && $ab_min !== null ? 'BILD.LEER_ERREICHT' : 'BILD.LEER_FRIST'));

    $jetzt = $stand !== null ? $stand : time();
    $strecken = ap_schaubild_strecken(ap_ereignisse(200), $akku, $weg, $jetzt);
    $bis = time();
    $von = $bis - 30 * 86400;
    $spur = function ($k, $name, $farbe) use ($strecken, $von, $L) {
        $s = array();
        foreach ($strecken[$k] as $x) {
            if ($x[0] < $von && ($x[1] === null || $x[1] < $von)) { continue; }
            $s[] = array('von' => $x[0], 'bis' => $x[1] === null ? $x[0] : $x[1], 'art' => $farbe, 'text' => '(' . date('d.m.', $x[0]) . ($x[1] === null ? ', ' . ap_t('BILD.ENDE_OFFEN') : ', ' . schaubild_mit(($x[1] - $x[0]) / 60, array('einheit' => 'min', 'stellen' => 1), $L)) . ')');
        }
        return array('name' => $name, 'unter' => sprintf(ap_t('BILD.ANZAHL'), count($s)), 'strecken' => $s);
    };
    $teile[] = array('art' => 'zeitleiste', 'id' => 'ausfaelle', 'titel' => ap_t('BILD.T_ZEIT'), 'text' => ap_t('BILD.X_ZEIT'), 'von' => $von, 'bis' => $bis, 'leer' => ap_t('BILD.LEER'),
        'spuren' => $stand === null && !$strecken['netz'] && !$strecken['usv'] ? array() : array($spur('netz', ap_t('BILD.S_NETZ'), 'schlecht'), $spur('usv', ap_t('BILD.S_USV'), 'grau')));

    $dauer = array();
    foreach (array_slice($strecken['netz'], -15) as $x) {
        if ($x[1] === null) { continue; }
        $d = round(($x[1] - $x[0]) / 60, 1);
        $dauer[] = array('name' => date('d.m.', $x[0]), 'text' => date('d.m.Y H:i', $x[0]), 'wert' => $d, 'art' => $rest !== null && $d >= $rest ? 'schlecht' : '');
    }
    if ($dauer) {
        $teile[] = array('art' => 'balken', 'id' => 'dauer', 'titel' => ap_t('BILD.T_DAUER'), 'text' => ap_t('BILD.X_DAUER'), 'einheit' => 'min', 'stellen' => 1, 'min' => 0, 'balken' => $dauer,
            'linien' => $rest !== null ? array(array('name' => ap_t('BILD.REST_JETZT'), 'wert' => $rest, 'art' => 'warn')) : array());
    }

    $stufe = isset($w['alarm_level']) && is_numeric($w['alarm_level']) ? (int) $w['alarm_level'] : null;
    $werte = array();
    if ($stufe !== null && $stufe >= 0 && $stufe <= 3) { $werte[] = array(ap_t('BILD.STUFE'), ap_t('EINST.STUFE_' . $stufe)); }
    if ($ab_lad !== null || $ab_min !== null) {
        $werte[] = array(ap_t('BILD.HERUNTER'), implode(' / ', array_filter(array($ab_lad !== null ? schaubild_mit($ab_lad, array('einheit' => '%'), $L) : '', $ab_min !== null ? schaubild_mit($ab_min, array('einheit' => 'min'), $L) : ''))));
    }
    foreach (array('line_voltage' => array('BILD.NETZSPANNUNG', 'V', 0), 'internal_temp' => array('BILD.TEMPERATUR', '°C', 1), 'battery_age_months' => array('BILD.AKKUALTER', ap_t('BILD.MONATE'), 0)) as $k => $f) {
        if ($z($k) !== null) { $werte[] = array(ap_t($f[0]), schaubild_mit($z($k), array('einheit' => $f[1], 'stellen' => $f[2]), $L)); }
    }
    $fehler = is_array($st) && !empty($st['fehler']) && is_string($st['fehler']) ? strtok($st['fehler'], "\n") : '';
    $regler = array(
        array('id' => 'vorwarn_min', 'name' => ap_t('BILD.R_MIN'), 'einstellung' => true, 'art' => 'ganz', 'min' => 0, 'max' => min(ap_grenzen()['vorwarn_min'][1], max(60, 2 * $vor_min, (int) $spanne)), 'einheit' => 'min', 'wert' => $vor_min, 'hilfe' => ap_t('BILD.H_MIN')),
        array('id' => 'vorwarn_prozent', 'name' => ap_t('BILD.R_PROZENT'), 'einstellung' => true, 'art' => 'ganz', 'min' => 0, 'max' => 100, 'einheit' => '%', 'wert' => $vor_pro, 'hilfe' => ap_t('BILD.H_PROZENT')));
    $teile[] = array('art' => 'karten', 'id' => 'lage', 'titel' => ap_t('BILD.T_KARTE'), 'karten' => array(array(
        'name' => $text('model') !== '' ? $text('model') : ap_t('BILD.USV'),
        'text' => $weg ? ap_t('BILD.L_WEG') : ($akku ? ap_t('BILD.L_AKKU') : (!empty($w['on_line']) ? ap_t('BILD.L_NETZ') : ap_t('BILD.L_OFFEN'))),
        'lage' => !$w || $weg ? 'weg' : ($akku ? ($stufe !== null && $stufe >= 2 ? 'fehler' : 'warn') : (!empty($w['replace_battery']) ? 'warn' : (!empty($w['on_line']) ? 'an' : 'aus'))),
        'werte' => $werte, 'regler' => array('vorwarn_min', 'vorwarn_prozent'))));

    return array('stand' => $stand, 'alt_ab' => 3 * max(5, (int) $c['intervall']), 'teile' => $teile, 'regler' => $regler,
        'hinweis' => $fehler !== '' ? sprintf(ap_t('BILD.M_FEHLER'), $fehler) : (ap_cfg($c, 'enabled', '1') !== '1' ? ap_t('BILD.M_AUS') : ''));
}

function ap_schaubild_schreiben(array $neu)
{
    list($c) = ap_config_read();
    return ap_config_write(array_merge($c, $neu)) ? true : ap_t('TEXT.SCHREIBFEHLER') . ' ' . ap_paths()['config'];
}

function ap_schaubild_einstellen($id, $wert)
{
    if (!in_array($id, array('vorwarn_min', 'vorwarn_prozent'), true)) { return sprintf(ap_t('EINST.SICH_FREMD'), $id); }
    list($ok, $w, $grund) = ap_wert_pruefen($id, is_int($wert) ? $wert : (string) $wert);
    if (!$ok) { return $grund; }
    $r = ap_schaubild_schreiben(array($id => $w));
    if ($r !== true) { return $r; }
    ap_log('Schaubild: ' . $id . ' auf ' . $w . ' gestellt.');
    ap_dienst('uebernehmen');
    return true;
}

function ap_schaubild_linie()
{
    return array(
        't' => 'ap_t',
        'titel' => 'APC-UPS NG',
        'bild' => 'ap_schaubild',
        'cfg' => function () { list($c) = ap_config_read(); return array('schaubild' => array('takt' => $c['schaubild_takt'], 'steuern' => $c['schaubild_steuern'])); },
        'speichern' => function ($block) { return ap_schaubild_schreiben(array('schaubild_takt' => (string) $block['takt'], 'schaubild_steuern' => (string) $block['steuern'])); },
        'einstellen' => 'ap_schaubild_einstellen',
    );
}

}
return ap_schaubild_linie();
