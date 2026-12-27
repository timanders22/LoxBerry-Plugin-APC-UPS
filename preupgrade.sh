#!/bin/sh

# To use important variables from command line use the following code:
# A6 (1.2.23): mit Vorgabe wie APC_PDIR unten.
# [upgrade_daten] Argumente des Installers festhalten - unten sichert der gemeinsame Baustein
# [upgrade_daten] upgrade_daten.sh (neben diesem Skript) den ganzen Datenordner.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] || { echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - das Paket ist unvollstaendig, nichts angefasst."; exit 2; }
# [upgrade_daten] Einstellungen und Dienstmerker festhalten; nach einem abgebrochenen Update zuerst dessen Stand herstellen.
. "$(dirname "$0")/upgrade_daten.sh" && upgrade_daten_anfang "$UPGD_ORDNER" "$UPGD_WURZEL" "$(dirname "$0")"

PDIR="${3:-apc_ups_ng}"       # Third argument is Plugin installation folder

# ---------- Die Wurzel: gelesen, nicht geraten ----------
# Bis 1.2.12 war sie das fuenfte Argument oder LBHOMEDIR, ohne Pruefung. Fehlten beide,
# lauteten die Pfade /data/plugins, /config/plugins, /log/plugins - ab der
# Laufwerkswurzel, und dieses Skript legte dort die Marke an (am Geraet als
# loxberry nicht moeglich, als root schon). In WSL gemessen
# (Pruefung-APC-UPS-1.2.13, Fall H1). Reihenfolge: $5, dann LBHOMEDIR - beide
# nur mit config/plugins und data/plugins darunter -, dann die Suche vom
# eigenen Ablageort aufwaerts nach config/plugins, data/plugins UND
# config/system/general.json (Regeln/06). Ohne Wurzel: <WARNING>, nichts
# anlegen, nichts sichern, keinen Dienst anhalten, Rueckgabe 1. Dieselbe
# Stelle steht in postinstall.sh und postupgrade.sh.
apc_wurzel_suchen() {
    v=$(cd "$(dirname "$(readlink -f "$0")")" 2>/dev/null && pwd -P)
    i=0
    while [ -n "$v" ] && [ "$v" != "/" ] && [ "$i" -lt 8 ]; do
        if [ -d "$v/config/plugins" ] && [ -d "$v/data/plugins" ] \
           && [ -f "$v/config/system/general.json" ]; then
            echo "$v"; return 0
        fi
        v=$(dirname "$v"); i=$((i + 1))
    done
    return 1
}
APC_BASE="${5:-}"
if [ -z "$APC_BASE" ] || [ ! -d "$APC_BASE/config/plugins" ] || [ ! -d "$APC_BASE/data/plugins" ]; then
    if [ -n "${LBHOMEDIR:-}" ] && [ -d "$LBHOMEDIR/config/plugins" ] \
       && [ -d "$LBHOMEDIR/data/plugins" ]; then
        APC_BASE="$LBHOMEDIR"
    else
        APC_BASE=$(apc_wurzel_suchen) || APC_BASE=""
    fi
fi
if [ -z "$APC_BASE" ]; then
    echo "<WARNING> Es wurde keine LoxBerry-Wurzel gefunden: weder als fuenftes Argument"
    echo "<WARNING> noch in \$LBHOMEDIR, und oberhalb dieses Skripts traegt kein Verzeichnis"
    echo "<WARNING> config/plugins, data/plugins und config/system/general.json."
    echo "<WARNING> Es wurde nichts angelegt, nichts gesichert und kein Dienst angehalten."
    exit 2
fi
# Rueckfall, falls sudo die Umgebung ausgeraeumt hat (env_reset).
LBPCONFIG="${LBPCONFIG:-$APC_BASE/config/plugins}"
LBPLOG="${LBPLOG:-$APC_BASE/log/plugins}"
# sudo -n -u loxberry setzt die Umgebung zurueck - ohne diesen
# Rueckfall zeigte $LBPDATA ins Nichts und der Pfad auf /<ordner>.
LBPDATA="${LBPDATA:-$APC_BASE/data/plugins}"

PLOG="$LBPLOG/$PDIR"
PCONFIG="$LBPCONFIG/$PDIR"

# ---------- Marke "Aktualisierung laeuft" - als Erstes ----------
# Der Installer legt die Cron-Datei rund eine Minute VOR postinstall.sh neu
# an (Regeln/06, am Geraet gemessen an der Einspeisebremse 08.09.2026).
# Faellt der Fuenf-Minuten-Takt in diese Luecke, startete der Waechter den
# Dienst mit der mitgelieferten Vorgabe-Konfiguration; in WSL gemessen
# (Pruefung-Upgradeluecke-2026-09-17, Befund B1) sendete dieser Dienst danach
# unter dem Vorgabe-Praefix statt unter dem eingestellten. Solange die Marke
# juenger als eine Stunde ist, startet der Waechter nichts; postupgrade.sh
# entfernt sie und startet den Dienst selbst. Sie liegt NEBEN dem
# Datenordner, weil purge_installation den Ordner selbst loescht.
APC_PDIR="${3:-apc_ups_ng}"
# 05.11.2026: ein Ordnername mit "/" oder "." waere ein Pfad hinaus (dieselbe Formel wie MGiSmart und Govee).
case "$APC_PDIR" in
    ''|.|..|*/*) echo "<FAIL> Unbrauchbarer Ordnername '$APC_PDIR' - nichts angefasst."; exit 2 ;;
esac
MARKE="$APC_BASE/data/plugins/$APC_PDIR.upgrade_laeuft"
# I2 (Entscheidung 1): VOR dem Anlegen festhalten, ob schon eine Marke lag.
# Dann hat ein frueherer Versuch DIESES Updates nach preupgrade.sh
# abgebrochen, und eine liegende Upgrade-Sicherung ist dessen Abschrift.
APC_MARKE_VORHER=0
[ -f "$MARKE" ] && APC_MARKE_VORHER=1
mkdir -p "$APC_BASE/data/plugins" 2>/dev/null
# In geschweiften Klammern: sonst schreibt die Schale ihre eigene Meldung
# ("cannot create ...") am 2>/dev/null vorbei ins Protokoll.
{ date +%s > "$MARKE"; } 2>/dev/null
if grep -qx '[0-9][0-9]*' "$MARKE" 2>/dev/null; then
    echo "<OK> Dienststart bis zum Ende der Installation gesperrt."
else
    # Seit 1.2.14 entscheidet postinstall.sh allein an dieser Marke, ob es
    # eine Aktualisierung ist (Entscheidung 1). Ohne sie hielte es das
    # Update fuer eine Neuinstallation und legte die Einstellungen beiseite -
    # deshalb hier Abbruch, vor purge_installation (Bauform KODI-NG 1.2.12).
    echo "<FAIL> Die Marke $MARKE liess sich nicht anlegen."
    echo "<FAIL> Ohne sie hielte postinstall.sh dieses Update fuer eine Neuinstallation"
    echo "<FAIL> und legte die Einstellungen beiseite. Die Aktualisierung wird"
    echo "<FAIL> abgebrochen; die bisherige Fassung bleibt unveraendert installiert."
    exit 2
fi
# ---------- Update-Schutz (05.11.2026, Bauart Govee 0.9.34) ----------
# plugininstall.pl bricht nur bei Rueckgabewert >1 vor purge_installation ab. Die Kopie entsteht als <Ziel>.neu.<pid>, traegt 0600,
# BEVOR Inhalt hineinkommt, wird mit cmp verglichen und erst dann per mv an ihren Platz gestellt: eine heile Sicherung bleibt heil.
ZS_FEHL=""
zs_hinlegen() {   # $1 Quelle, $2 Ziel
    [ -d "$2" ] && return 1
    zs_neu="$2.neu.$$"
    rm -f "$zs_neu" 2>/dev/null
    if ( : > "$zs_neu" ) 2>/dev/null && chmod 600 "$zs_neu" 2>/dev/null \
       && cp "$1" "$zs_neu" 2>/dev/null && cmp -s "$1" "$zs_neu" \
       && mv -f "$zs_neu" "$2" 2>/dev/null; then
        return 0
    fi
    rm -f "$zs_neu" 2>/dev/null
    return 1
}
zs_schluss() {   # Fehlschlag gesammelt: Marke weg, Abbruch vor purge_installation
    [ -n "$ZS_FEHL" ] || return 0
    echo "<FAIL> Nicht gesichert:$ZS_FEHL - die Aktualisierung wird abgebrochen, damit der Purge die Originale nicht loescht."
    echo "<FAIL> Die bisherige Fassung bleibt installiert. Bitte Platz und Rechte unter config/plugins und data/plugins pruefen."
    [ "$APC_MARKE_VORHER" = 1 ] || rm -f "$MARKE" 2>/dev/null
    exit 2
}

# Ist PID ein Dienst dieses Plugins? Argumentweise (Regeln/03): argv[0] ein
# Python, argv[1] genau das Skript. Ein Editor mit der Datei offen, eine
# Suche mit dem Pfad im Muster oder ein Dienst aus einem anderen Baum wird
# nie getroffen.
apc_ist_dienst() {
    [ -r "/proc/$1/cmdline" ] || return 1
    tr '\0' '\n' 2>/dev/null < "/proc/$1/cmdline" | {
        IFS= read -r a0 || exit 1
        IFS= read -r a1 || exit 1
        case "${a0##*/}" in python|python3|python3.*) ;; *) exit 1 ;; esac
        [ "$a1" = "$2" ]
    }
}
# Alle Dienste mit Skript $1, die dem Benutzer mit der Nummer $2 gehoeren.
apc_dienste_suchen() {
    for d in /proc/[0-9]*; do
        [ "$(stat -c %u "$d" 2>/dev/null)" = "$2" ] || continue
        apc_ist_dienst "${d#/proc/}" "$1" && echo "${d#/proc/}"
    done
    return 0
}
# Beendet sie (zehn Sekunden Zeit, dann hart) und gibt die Nummern aus.
apc_dienste_beenden() {
    ZIEL=$(apc_dienste_suchen "$1" "$2")
    [ -n "$ZIEL" ] || return 0
    kill $ZIEL 2>/dev/null
    i=0
    while [ $i -lt 10 ] && [ -n "$(apc_dienste_suchen "$1" "$2")" ]; do
        sleep 1
        i=$((i + 1))
    done
    REST=$(apc_dienste_suchen "$1" "$2")
    [ -n "$REST" ] && kill -9 $REST 2>/dev/null
    echo $ZIEL
}
# Der Dienst laeuft als loxberry; wo es den Benutzer nicht gibt, als der
# eigene.
APC_UID=$(id -u loxberry 2>/dev/null || id -u)
APC_DIENST="$APC_BASE/bin/plugins/$APC_PDIR/apc_service.py"

# Der Sicherungsordner liegt unter data/, NICHT unter /tmp.
#
# /tmp ist auf dem LoxBerry eine Ramdisk: bricht die Installation ab oder
# startet der Rechner dazwischen neu, ist die Sicherung weg. Und /tmp ist fuer
# jeden lesbar. Geaendert am 10.08.2026 nach der Durchsicht aller Plugins.
# Die Sicherung liegt NEBEN dem Ordner, nicht darin. Gemessen an
# sbin/plugininstall.pl (Zweig master, 23.08.2026): der Installer ruft
# &purge_installation nicht nur beim Deinstallieren, sondern auch im
# Upgrade-Zweig (`&purge_installation;`, master bc59d76 :901), und deren Rumpf
# (purge_installation, :1648-1653) loescht ohne jede Bedingung config/plugins/<x>/, bin/plugins/<x>/, data/plugins/<x>/,
# templates/plugins/<x>/ und beide webfrontend/-Ordner. Eine Sicherung IN
# data/plugins/<x>/ wird also von genau dem Schritt vernichtet, den sie
# ueberdauern soll. Der Punkt im Namen ist der ganze Unterschied:
# "rm -rf .../<x>/" trifft den Nachbarn "<x>.upgrade_sicherung" nicht.
SICHER="$LBPDATA/$PDIR.upgrade_sicherung"

# Traegt eine apc_ups_ng.cfg einen vollstaendigen Stand? Die Oberflaeche
# schreibt die Datei immer ganz (ap_config_write() in ap_lib.php): Kopf
# [apc_ups_ng], alle Schluessel, formtoken als LETZTE Zeile mit 32
# Hexzeichen (index.php, bin2hex von 16 Byte). Eine abgeschnittene Datei
# verliert zuerst diese Zeile; die mitgelieferte Vorgabe hat keinen
# Formulartoken. Die Groesse allein sagt nichts: in WSL gemessen
# (Pruefung-APC-UPS-1.2.12, Fall F5) bestand eine auf 80 Byte
# abgeschnittene Datei "[ -s ]" und verdraengte die heile Zweitschrift.
# Ein Lesefehler zaehlt als "kein Inhalt": dann wird nichts ersetzt.
apc_cfg_hat_inhalt() {
    [ -f "$1" ] && [ -r "$1" ] || return 1
    grep -qE '^\[apc_ups_ng\][[:space:]]*$' "$1" 2>/dev/null || return 1
    grep -qE '^formtoken=[0-9a-fA-F]{32}[[:space:]]*$' "$1" 2>/dev/null
}

# Erst die NEUE Sicherung bauen und pruefen, dann die alte ablegen - nicht
# umgekehrt. Bis 1.2.11 stand hier "rm -rf $SICHER" VOR dem Kopieren. In
# WSL gemessen (Pruefung-APC-UPS-1.2.12, Faelle F1 bis F3, dieselbe Lage
# wie Bestand-2026-09-18/klasse-D): brach ein Upgrade nach
# purge_installation ab und wurde erneut angestossen, loeschte der zweite
# Lauf die einzige Abschrift und legte einen leeren Ordner an; ebenso,
# wenn das Kopieren scheiterte ("ulimit -f 0" statt voller Karte).
# Bauart wie GardenaSmartSystem preupgrade.sh: in $SICHER.neu bauen,
# Rueckgabewert UND jede Datei byteweise pruefen, die alte nach
# $SICHER.alt, die neue an ihren Platz, erst danach die alte weg.
#
# Eine Sicherung, die hier schon liegt, stammt aus einem Upgrade, das nicht
# zu Ende lief: postupgrade.sh raeumt sie nur nach gelungenem Zurueckspielen
# weg. Sie wird nur von einer neuen verdraengt, deren apc_ups_ng.cfg selbst
# einen vollstaendigen Stand traegt - sonst ist sie die bessere. Gemessen
# (Fall F2): hatte der Installer vor dem Abbruch die mitgelieferte Vorgabe
# schon kopiert, ersetzte die Sicherung dieser Vorgabe die des Anwenders.
NEU="$SICHER.neu"
echo "<INFO> Backing up existing config files"
# Ein Rest aus einem Lauf, der zwischen den beiden Umbenennungen unten
# endete: dann ist $SICHER.tausch die einzige Sicherung. (Bis 1.2.13 hiess
# der Zwischenstand .alt; .alt heisst seit 1.2.14 "beiseitegelegt" und wird
# nie eingespielt - Entscheidung 1.)
if [ -d "$SICHER.tausch" ] && [ ! -e "$SICHER" ]; then
    mv "$SICHER.tausch" "$SICHER" 2>/dev/null
fi
# I2 (Entscheidung 1): eine Upgrade-Sicherung, die hier schon liegt, bleibt
# NUR, wenn auch die Marke schon vor diesem Lauf lag - abgebrochener Versuch
# dieses Updates (Fall F2 aus 1.2.12, Bauform KODI-NG 1.2.12). Sonst stammt
# sie aus einem frueheren Vorgang: bis 1.2.13 spielte postupgrade.sh sie ein,
# sobald die jetzige Konfiguration keinen vollstaendigen Stand trug (in WSL
# gemessen, Faelle F3b und F5b: Praefix einer Juni-Sicherung). Sie kommt nach
# $SICHER.alt und wird gemeldet.
if [ "$APC_MARKE_VORHER" != "1" ] && { [ -e "$SICHER" ] || [ -L "$SICHER" ]; }; then
    rm -rf "$SICHER.alt" 2>/dev/null
    if mv -f "$SICHER" "$SICHER.alt" 2>/dev/null; then
        echo "<WARNING> Unter $SICHER lag eine Sicherung aus einem frueheren Vorgang (keine Marke"
        echo "<WARNING> eines abgebrochenen Updates). Sie wird nicht eingespielt und liegt jetzt unter $SICHER.alt."
    else
        rm -rf "$SICHER" 2>/dev/null
        if [ -e "$SICHER" ] || [ -L "$SICHER" ]; then
            echo "<WARNING> Unter $SICHER liegt eine Sicherung aus einem frueheren Vorgang, die sich weder"
            echo "<WARNING> beiseitelegen noch entfernen liess - postupgrade.sh spielte sie ein. Bitte von Hand entfernen."
        else
            echo "<WARNING> Unter $SICHER lag eine Sicherung aus einem frueheren Vorgang; sie liess sich"
            echo "<WARNING> nicht beiseitelegen und wurde entfernt, damit dieses Update keinen alten Stand einspielt."
        fi
    fi
fi
rm -rf "$NEU" 2>/dev/null
SICHER_OK=0
if [ -d "$PCONFIG" ]; then
    mkdir -p "$NEU" 2>/dev/null
    if cp -a "$PCONFIG/." "$NEU/" 2>/dev/null; then CP_RC=0; else CP_RC=$?; fi
    # I3: ERST nach dem Kopieren. "cp -a <Quelle>/." uebertraegt die Rechte des
    # Quellordners auf das Ziel; bis 1.2.13 stand chmod davor, der Ordner war
    # danach 755, und das Protokoll meldete 0700 (in WSL gemessen, Befund 3).
    chmod 0700 "$NEU" 2>/dev/null
    # Die Wirkung pruefen, nicht den Rueckgabewert allein (Hausregeln, 2).
    ABWEICHEND=$( { cd "$PCONFIG" && find . -type f | while IFS= read -r f; do
                      cmp -s "$f" "$NEU/$f" || printf '%s ' "${f#./}"
                  done; } 2>/dev/null || echo "(Konfiguration nicht lesbar)" )
    if [ "$CP_RC" -eq 0 ] && [ -z "$ABWEICHEND" ]; then
        SICHER_OK=1
    else
        echo "<WARNING> Die Konfiguration liess sich NICHT vollstaendig sichern"
        echo "<WARNING> (cp Rueckgabewert $CP_RC; nicht in der Sicherung: ${ABWEICHEND:-keine})."
        ZS_FEHL="$ZS_FEHL Konfiguration"
    fi
else
    echo "<INFO> Kein Konfigurationsordner $PCONFIG vorhanden."
fi
if [ "$SICHER_OK" = "1" ] && [ -d "$SICHER" ] \
   && ! apc_cfg_hat_inhalt "$NEU/apc_ups_ng.cfg" \
   && apc_cfg_hat_inhalt "$SICHER/apc_ups_ng.cfg"; then
    SICHER_OK=0
    echo "<WARNING> Unter $SICHER liegt eine Sicherung aus einem nicht abgeschlossenen"
    echo "<WARNING> Upgrade, die vollstaendige Einstellungen traegt; die jetzige"
    echo "<WARNING> Konfiguration traegt keine. Die liegengebliebene Sicherung wird"
    echo "<WARNING> nicht ersetzt, postupgrade.sh spielt sie zurueck."
fi
if [ "$SICHER_OK" = "1" ]; then
    rm -rf "$SICHER.tausch" 2>/dev/null
    if [ -e "$SICHER" ] && ! mv "$SICHER" "$SICHER.tausch" 2>/dev/null; then
        rm -rf "$NEU" 2>/dev/null
        echo "<WARNING> Die bisherige Sicherung liess sich nicht beiseite legen und"
        echo "<WARNING> bleibt unveraendert: $SICHER"
        ZS_FEHL="$ZS_FEHL Update-Sicherung"
    elif mv -T "$NEU" "$SICHER" 2>/dev/null; then
        rm -rf "$SICHER.tausch" 2>/dev/null
        # I3: gemeldet wird, was nachgelesen ist - nicht eine feste Zahl.
        RECHTE=$(stat -c %a "$SICHER" 2>/dev/null)
        if [ "$RECHTE" = "700" ]; then
            echo "<OK> Konfiguration gesichert nach $SICHER (Rechte $RECHTE)."
        else
            echo "<WARNING> Konfiguration gesichert nach $SICHER, aber mit den Rechten ${RECHTE:-(nicht lesbar)} statt 700."
        fi
    else
        if [ -d "$SICHER.tausch" ]; then mv "$SICHER.tausch" "$SICHER" 2>/dev/null; fi
        rm -rf "$NEU" 2>/dev/null
        echo "<WARNING> Die neue Sicherung liess sich nicht an ihren Platz bringen."
        echo "<WARNING> Platz und Rechte in $LBPDATA pruefen."
        ZS_FEHL="$ZS_FEHL Update-Sicherung"
    fi
else
    rm -rf "$NEU" 2>/dev/null
    if [ -d "$SICHER" ]; then
        echo "<WARNING> Die bisherige Sicherung unter $SICHER bleibt unangetastet."
    fi
fi

# Laufenden Dienst anhalten, damit er nicht in die neue Fassung hineinlaeuft.
#
# Frueher stand hier  pkill -f apc_service.py.  Das erschlaegt jeden Prozess,
# in dessen Befehlszeile die Zeichenkette vorkommt - auch einen offenen
# Editor oder ein Sicherungsskript, das gerade den Ordner durchsucht. Der
# Dienst schreibt seine Prozessnummer in eine Datei; danach wird punktgenau
# beendet, mit zehn Sekunden Zeit zum Aufraeumen.
#
# Geprueft wird VOR dem ersten Signal, nicht erst vor dem harten. Bis 1.2.10
# ging das SIGTERM ungeprueft an die Nummer aus der Datei, und nur das
# SIGKILL war abgesichert. Prozessnummern werden aber wiederverwendet: liegt
# eine alte Datei herum und traegt ihre Zahl inzwischen ein fremder Vorgang,
# beendete das erste Signal genau den. In WSL gemessen
# (Pruefung-APC-UPS-1.2.10, Fall fremd_pid): ein Prozess
# "python3 -c ... <Dienstpfad>" mit seiner Nummer in der PID-Datei war nach
# preupgrade.sh tot.
# A14 (1.2.23): Name aus dem Ordner (fuer apc_ups_ng byte-gleich).
PIDF="/run/shm/$APC_PDIR.pid"
[ -f "$PIDF" ] || PIDF="$PLOG/$APC_PDIR.pid"
if [ -f "$PIDF" ]; then
    P=$(cat "$PIDF" 2>/dev/null)
    if [ -n "$P" ] && kill -0 "$P" 2>/dev/null && apc_ist_dienst "$P" "$APC_DIENST"; then
        kill "$P" 2>/dev/null
        i=0
        while [ $i -lt 10 ] && kill -0 "$P" 2>/dev/null; do
            sleep 1
            i=$((i + 1))
        done
        # Nur hart beenden, wenn er noch lebt UND es wirklich unser Dienst ist.
        if kill -0 "$P" 2>/dev/null && apc_ist_dienst "$P" "$APC_DIENST"; then
            kill -9 "$P" 2>/dev/null
        fi
        # Nur HIER gemeldet: eine liegengebliebene PID-Datei allein ist kein
        # laufender Dienst. Bis 1.2.8 stand die Zeile hinter dem schliessenden
        # fi und kam damit auch dann, wenn die Nummer in der Datei zu keinem
        # lebenden Vorgang gehoerte - das Protokoll behauptete dann etwas,
        # was nicht geschehen war.
        echo "<INFO> Laufender Dienst angehalten."
    elif [ -n "$P" ] && kill -0 "$P" 2>/dev/null; then
        echo "<INFO> Die Nummer $P aus $PIDF gehoert einem fremden Vorgang -"
        echo "<INFO> es wurde nichts beendet, die Datei wird entfernt."
    else
        echo "<INFO> Der Dienst lief nicht - es war nichts anzuhalten."
    fi
    rm -f "$PIDF"
fi

# Dazu jeder eigene Dienst OHNE PID-Datei. In WSL gemessen
# (Pruefung-Upgradeluecke-2026-09-17, Befund B5): fehlte die PID-Datei, lief
# der alte Dienst durch das ganze Upgrade weiter, und danach liefen zwei.
# Nur Python mit genau diesem Skript, nur der Benutzer des Dienstes - nie
# ein Teilwort systemweit.
WAISEN=$(apc_dienste_beenden "$APC_DIENST" "$APC_UID")
[ -n "$WAISEN" ] && echo "<INFO> Ein Dienst ohne PID-Datei lief und wurde beendet (PID $WAISEN)."


# ==== NETZ-EINSTELLUNGEN-UPDATE (automatisch eingefuegt, nicht doppeln) ====
# Zweitschrift NEBEN den Konfigurationsordner, zusaetzlich zur bisherigen
# Sicherung. Grund: der Installer kopiert config/* aus dem Archiv ueber
# config/plugins/<ordner> (plugininstall.pl `cp -r -v $tempfolder/config/*`,
# master bc59d76 :939, ohne -n) und
# ueberschreibt dabei die Datei des Nutzers. Bisher haing die Rettung allein
# an postupgrade.sh. Laeuft das aus irgendeinem Grund nicht durch, greift
# jetzt postinstall.sh auf diese Zweitschrift zu - sie liegt ausserhalb des
# ueberschriebenen Ordners und wird vom Installer nicht angefasst.
NETZ_BASE="$APC_BASE"
NETZ_PDIR="${3:-apc_ups_ng}"
NETZ_CFG="$NETZ_BASE/config/plugins/$NETZ_PDIR"
NETZ_ZWEIT="$NETZ_BASE/config/plugins/$NETZ_PDIR.backup.apc_ups_ng.cfg"
# Entschieden wird nach INHALT, nicht nach Groesse (apc_cfg_hat_inhalt
# oben). Bis 1.2.11 stand hier "[ -s ]": eine abgeschnittene Datei
# verdraengte die heile Zweitschrift (Fall F5; Bestand-2026-09-18/klasse-C).
# Geschrieben wird daneben und dann umbenannt: "cp -p" auf die vorhandene
# Zweitschrift kappt sie zuerst und fuellt sie danach - scheitert das
# Schreiben, stand sie leer da (Fall F3, "ulimit -f 0").
# Gemeldet wird nur, was nachgesehen ist. Bis 1.2.11 kam "Zweitschrift der
# Einstellungen angelegt." unbedingt, auch ohne Konfiguration (Faelle F1, F5).
if apc_cfg_hat_inhalt "$NETZ_CFG/apc_ups_ng.cfg"; then
    rm -f "$NETZ_ZWEIT.neu" 2>/dev/null
    if zs_hinlegen "$NETZ_CFG/apc_ups_ng.cfg" "$NETZ_ZWEIT"; then
        echo "<INFO> Zweitschrift der Einstellungen angelegt."
    else
        rm -f "$NETZ_ZWEIT.neu" 2>/dev/null
        echo "<WARNING> Die Zweitschrift liess sich nicht anlegen: $NETZ_ZWEIT"
        ZS_FEHL="$ZS_FEHL apc_ups_ng.cfg"
        if [ -f "$NETZ_ZWEIT" ]; then
            echo "<WARNING> Die bisherige Zweitschrift bleibt unveraendert."
        fi
    fi
elif [ -f "$NETZ_ZWEIT" ]; then
    # Die Zweitschrift schreibt JEDES Speichern der Oberflaeche neu (seit 1.2.23,
    # A4: ap_zweitschrift_schreiben()) - sie ist die
    # laufende Rueckfallkopie, kein Rest eines frueheren Vorgangs. preupgrade.sh
    # laeuft nur bei einem Update, die Marke liegt also vor: Entscheidung 1
    # erlaubt das Zurueckspielen, und genau das heilt eine kaputte Konfiguration.
    # (Nur die Upgrade-Sicherung, die dieses Skript selbst anlegt, wird nach der
    # Marke eines FRUEHEREN Laufs beurteilt - siehe oben. Ein Zwischenbau vom
    # 29.09.2026 legte auch die Zweitschrift nach .alt; das nahm dem Update
    # mit kaputter Konfiguration jeden Rueckweg.)
    echo "<WARNING> $NETZ_CFG/apc_ups_ng.cfg traegt keinen vollstaendigen Stand"
    echo "<WARNING> (Kopf [apc_ups_ng] und Formulartoken). Die vorhandene Zweitschrift"
    echo "<WARNING> bleibt deshalb unveraendert: $NETZ_ZWEIT"
else
    echo "<INFO> Keine Konfiguration mit vollstaendigem Stand - keine Zweitschrift angelegt."
fi

zs_schluss
# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): den ganzen Datenordner
# [upgrade_daten] neben den Ordner sichern; misslingt das, bricht die Aktualisierung mit Rueckgabe 2 ab.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
else
    echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt installiert."
    exit 2
fi
exit 0
