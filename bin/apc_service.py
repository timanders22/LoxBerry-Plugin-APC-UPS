#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
APC-UPS NG - Ueberwachungsdienst

Fragt in einstellbarem Takt apcaccess ab und veroeffentlicht die Werte per
MQTT. Wechselt die USV zwischen Netz- und Akkubetrieb, legt der Dienst
zusaetzlich eine Meldung in den LoxBerry-Benachrichtigungsbereich und
verschickt auf Wunsch eine E-Mail.

Grundlage ist das Plugin von Christian Woerstenfeld (Apache-Lizenz 2.0).
Neu geschrieben fuer LoxBerry 4:

  * Durchlaufender Dienst mit MQTT statt einer Seite, die auf Zuruf
    apcaccess aufruft.
  * apcaccess wird gesucht statt fest unter /sbin erwartet.
  * Ereignisse (Akkubetrieb, Netz zurueck, Kommunikationsverlust) werden im
    Dienst erkannt, nicht mehr ueber Ereignisskripte von apcupsd.

==== Was sich mit 1.2.0 geaendert hat ====

1. **Jede Protokollzeile stand doppelt in der Datei.** Der FileHandler
   schrieb nach ``log/plugins/<ordner>/apc_ups_ng.log``, ein StreamHandler
   zusaetzlich auf stdout - und sowohl ``daemon/daemon`` als auch
   ``ap_dienst()`` leiten stdout mit ``>>`` in genau dieselbe Datei. Der
   StreamHandler ist entfallen; wer das Skript von Hand aufruft, bekommt
   die Ausgabe weiterhin, weil das Startskript umleitet.
2. **Die Protokolldatei wurde nie gekappt.** ``log/plugins`` liegt auf einer
   Ramdisk, und bei 30 Sekunden Takt entstehen rund 2900 Zeilen am Tag.
3. **MQTT versuchte es genau einmal.** Schlug ``connect()`` beim Start fehl -
   der Normalfall beim Hochfahren, wenn der Broker noch nicht antwortet -,
   blieb MQTT bis zum naechsten Klick auf "Speichern" aus. Jetzt wird die
   Verbindung im laufenden Betrieb nachgeholt.
4. **Das erste Ereignis nach einem Dienstneustart fiel unter den Tisch.**
   ``ereignis()`` kehrte bei ``alt is None`` sofort zurueck. Wer den Dienst
   waehrend eines Stromausfalls neu startete, bekam keine Meldung.
5. **Es gab keine Ereignishistorie.** Jetzt fuehrt der Dienst eine Liste
   neben der Konfiguration.
6. **Ein Zeitstempel geht mit hinaus.** MQTT ist ein Push-Weg: dort gibt es
   kein "Alter", sondern einen Zeitstempel. Ohne ihn kann der Miniserver
   einen retained Wert nicht von einem frischen unterscheiden.
"""

import atexit
import fcntl
import json
import logging
import logging.handlers
import os
import signal
import socket
import subprocess
import sys
import threading
import time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import apc_common as gem   # noqa: E402

# 1.2.28 (K8a): der Dienst kennt keine Schalter. Ein Tippfehler von Hand startet ihn nicht.
if __name__ == "__main__" and sys.argv[1:]:
    sys.stderr.write("FEHLER: unbekannter Schalter %s. Der Dienst kennt keine Schalter. Es wurde nichts gestartet.\n"
                     % ", ".join(sys.argv[1:]))
    sys.exit(2)

# Aus einem ausgepackten Archiv startet der Dienst nicht - VOR allem, was
# schreibt (Protokollordner, PID-Datei, Zustandsdatei). Bis 1.2.12 lief er
# dort los und nahm, lag das Archiv unter einer echten Wurzel, Konfiguration
# und Protokoll der Anlage (in WSL gemessen, Pruefung-APC-UPS-1.2.13, Fall
# P4). Was "Archiv" heisst, entscheidet apc_common (ARCHIVMODUS).
if __name__ == "__main__" and gem.ARCHIVMODUS:
    sys.stderr.write(gem.archiv_meldung("apc_service.py"))
    sys.exit(1)

# Nur in die Datei protokollieren.
#
# Ein zweiter Kanal auf stdout schriebe jede Zeile ein zweites Mal in
# dieselbe Datei, weil das Startskript stdout dorthin umleitet. Scheitert
# das Anlegen der Datei, bleibt stderr - dort landet die Zeile dann ueber
# die Umleitung des Startskripts trotzdem im Protokoll.
_handlers = []
try:
    os.makedirs(gem.LOG_DIR, exist_ok=True)
    # WatchedFileHandler, NICHT FileHandler.
    # Am Geraet gemessen (06.09.2026, LoxBerry 4.0.0.15): log/plugins liegt auf
    # einer Ramdisk (/dev/zram0). Wird sie geleert, ist die Protokolldatei fort -
    # und ein FileHandler, der sie beim Start EINMAL geoeffnet hat, schreibt bis
    # zum naechsten Neustart in einen geloeschten Inode. Sichtbar wird davon
    # nichts. Der WatchedFileHandler prueft bei jeder Zeile Geraetenummer und
    # Inode und oeffnet noetigenfalls neu; er steht in der Standardbibliothek.
    # Aufgefallen am Heimkino-Dienst, der sieben Stunden ohne Protokoll lief.
    _handlers.append(logging.handlers.WatchedFileHandler(os.path.join(gem.LOG_DIR, "apc_ups_ng.log")))
except OSError:
    _handlers.append(logging.StreamHandler(sys.stderr))

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s %(levelname)-7s %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S",
    handlers=_handlers,
)
log = logging.getLogger("apc_ups_ng")

LOG_DATEI = os.path.join(gem.LOG_DIR, "apc_ups_ng.log")

# A14 (1.2.23): der Name traegt den Ordner - fuer apc_ups_ng byte-gleich wie bisher;
# eine Zweitinstallation sperrt ihre eigene Datei statt die der ersten.
PID_DATEI = os.path.join(gem.LOG_DIR if os.path.isdir("/run/shm") is False else "/run/shm",
                         gem.PLUGIN_NAME + ".pid")

# V1: Aufruf der Bruecke bin/ap_ansage.php. Fest "php" wie apc_notify.php
# (benachrichtigen()); die Pruefstaende setzen hier eine Attrappe ein.
ANSAGE_PHP = "php"
ANSAGE_ZEIT = 20
# 1.2.31: Aufruf von bin/ap_vervollstaendigen.php beim Dienststart; die Pruefstaende setzen hier eine Attrappe ein.
VERVOLLSTAENDIGEN_PHP = "php"
_sperre_fh = None


def einmal_starten():
    """Nur eine Fassung des Dienstes zulassen.

    Ohne Sperre konnte die Oberflaeche beliebig viele starten: ap_dienst()
    rief nohup auf, ohne vorher nachzusehen. Zwei schnelle Klicks auf
    Speichern - jeder loest einen Neustart aus - und es liefen zwei Dienste,
    die dieselbe USV abfragten und sich beim Schreiben nach MQTT gegenseitig
    ueberholten.

    Die Sperre haengt an der offenen Datei, nicht an ihrem Inhalt: stirbt der
    Prozess, gibt das Betriebssystem sie frei. Eine liegengebliebene
    PID-Datei blockiert also nichts.
    """
    global _sperre_fh
    try:
        os.makedirs(os.path.dirname(PID_DATEI), exist_ok=True)
        _sperre_fh = open(PID_DATEI, "a+", encoding="utf-8")
        # BlockingIOError ist eine Unterklasse von OSError - ein eigener
        # except-Zweig dafuer stand hier und war unerreichbar.
        fcntl.flock(_sperre_fh, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        return False
    _sperre_fh.seek(0)
    _sperre_fh.truncate()
    _sperre_fh.write(str(os.getpid()))
    _sperre_fh.flush()
    atexit.register(_sperre_freigeben)
    return True


def _sperre_freigeben():
    global _sperre_fh
    if _sperre_fh is None:
        return
    try:
        fcntl.flock(_sperre_fh, fcntl.LOCK_UN)
        _sperre_fh.close()
    except OSError:
        pass
    try:
        os.unlink(PID_DATEI)
    except OSError:
        pass
    _sperre_fh = None


class Mqtt:
    """Duenne Huelle um paho-mqtt.

    Faellt still aus, wenn Bibliothek oder Gateway fehlen - der Dienst
    protokolliert dann weiter. Eine gescheiterte Verbindung wird aber im
    laufenden Betrieb nachgeholt: bis 1.1.6 wurde genau einmal versucht,
    und beim Hochfahren des Rechners ist der Broker haeufig noch nicht so
    weit. MQTT blieb dann bis zum naechsten Speichern aus.
    """

    # Erst nach einer Minute wieder versuchen, dann immer seltener, hoechstens
    # alle fuenf Minuten. Ein Dienst, der im Sekundentakt gegen einen toten
    # Broker laeuft, fuellt nur das Protokoll.
    WARTE_MIN = 60
    WARTE_MAX = 300

    # Die zurueckbehaltenen Altwerte frueherer Fassungen raeumt seit 1.2.13
    # Dienst._altlast() ab - am Broker, mit Nachlesen, Merker erst danach.
    # Bis 1.2.12 stand hier _altlast_raeumen(): zwei leere retain-Nachrichten
    # gleich nach connect(), also VOR dem CONNACK, und der Merker fiel auf das
    # blosse Absenden - auch bei abgewiesener Anmeldung (in WSL gemessen,
    # Pruefung-APC-UPS-1.2.13, Faelle A6 bis A8).

    def __init__(self, praefix):
        self.praefix = praefix
        self.client = None
        self.verbunden = False
        self.naechster_versuch = 0
        self.warte = self.WARTE_MIN
        self.retain = gem.retain_themen()
        # Angenommene Anmeldungen (CONNACK 0) dieses Clients und das Zeichen
        # an die Hauptschleife, dass paho von selbst neu verbunden hat.
        self.anmeldungen = 0
        self.neu_verbunden = threading.Event()
        self._letzter_rc = None

    def start(self, leise=False):
        """Verbindung aufbauen. Rueckgabe: True, wenn sie steht."""
        # C4/M5: ein unzulaessiges Praefix (etwa mit # oder +, oder mit
        # Schraegstrich am Rand) wird gemeldet, und es entsteht KEINE
        # Verbindung - gesendet wird nichts. Bis 1.2.13 lief jede
        # Veroeffentlichung in eine Ausnahme, und jede Runde baute einen neuen
        # Client auf, waehrend der alte verbunden blieb.
        if not gem.praefix_gueltig(self.praefix):
            if not leise:
                log.error("MQTT: das Themenpraefix %r ist unzulaessig - es wird nichts "
                          "gesendet. Im Reiter MQTT berichtigen und speichern.", self.praefix)
            return False
        try:
            import paho.mqtt.client as mqtt
        except ImportError:
            if not leise:
                log.error("paho-mqtt fehlt - MQTT bleibt aus. "
                          "Paket python3-paho-mqtt nachinstallieren.")
            return False
        zugang = gem.mqtt_zugangsdaten()
        if not zugang:
            if not leise:
                log.warning("Kein MQTT-Broker in general.json gefunden")
            return False
        # Die Rueckrufform: neueste zuerst, dann abwaerts.
        #
        # Am 06.09.2026 gemessen: auf dem Geraet liegt paho-mqtt 2.1.0, und
        # VERSION1 schreibt dort bei JEDEM Start eine DeprecationWarning auf
        # die Fehlerausgabe - die landet ueber die Umleitung des
        # Startskripts mitten im Protokoll:
        #     DeprecationWarning: Callback API version 1 is deprecated
        # Gesetzt wird ein einziger Rueckruf, on_connect; er sucht den
        # Rueckgabecode an der Stelle, an der ihn alle Fassungen tragen
        # (_bei_verbindung). VERSION2 ist damit unbedenklich.
        client = None
        for art in ('VERSION2', 'VERSION1'):
            wert = getattr(getattr(mqtt, 'CallbackAPIVersion', None), art, None)
            if wert is None:
                continue
            try:
                client = mqtt.Client(wert)
                break
            except (AttributeError, TypeError, ValueError):
                client = None
        if client is None:
            client = mqtt.Client()      # paho-mqtt 1.x
        if zugang["user"]:
            client.username_pw_set(zugang["user"], zugang["pass"] or "")
        # Der Last Will ist Teil des Lebenszeichens und geht deshalb NICHT
        # zurueckbehalten hinaus (Regeln/07, Hausstandard 03.09.2026,
        # bekraeftigt 17.09.2026). Bis 1.2.9 stand hier retain=True: nach
        # einem Verbindungsabriss blieb eine 0 fuer immer im Broker stehen,
        # und ein Abnehmer, der sich Tage spaeter verband, bekam sie als
        # aktuelle Aussage ueber einen laengst wieder laufenden Dienst.
        client.will_set(self.praefix + "/service/online", "0", retain=False)
        client.on_connect = self._bei_verbindung
        try:
            client.connect(zugang["host"], zugang["port"], keepalive=60)
        except (OSError, ValueError) as fehler:
            # ValueError: paho weist einen ungueltigen Port (0, ueber 65535)
            # so ab. Bis 1.2.12 stand hier nur OSError, und ein Brokerport 0
            # in general.json beendete den Dienst mit "Unerwarteter Fehler"
            # (in WSL gemessen, Pruefung-APC-UPS-1.2.13, Fall D1).
            if not leise:
                log.error("MQTT-Broker %s:%s nicht erreichbar: %s",
                          zugang["host"], zugang["port"], fehler)
            return False
        self.client = client
        self.client.loop_start()
        self.verbunden = True
        self.warte = self.WARTE_MIN
        log.info("MQTT verbunden mit %s:%s, Themenpraefix %s",
                 zugang["host"], zugang["port"], self.praefix)
        # service/online=1 geht aus _bei_verbindung() hinaus - erst nach dem
        # CONNACK, und nach jeder Neuverbindung wieder.
        return True

    def _bei_verbindung(self, _k, _d, _f, *rest):
        """Jede angenommene Anmeldung - die erste wie jede Neuverbindung.

        paho verbindet nach einem Abriss selbst neu (loop_start), und der
        Broker hat dann den Letzten Willen service/online=0 zugestellt. Bis
        1.2.12 ging service/online=1 nur einmal nach connect() hinaus: nach
        jeder Neuverbindung blieb in Loxone die 0 stehen, und der Vollversand,
        den Regeln/07 nach einer Verbindung verlangt, blieb aus. In WSL
        gemessen (Pruefung-APC-UPS-1.2.13, Fall W): nach einer vom Broker
        getrennten Verbindung kam binnen 15 s weder service/online 1 noch ein
        unveraenderter Zustandswert.

        Der Rueckgabecode steht unter paho 1.x und VERSION1 als Zahl, unter
        VERSION2 als ReasonCode an derselben Stelle (Regeln/07); gesucht wird
        er dort, der Rest wird nicht abgezaehlt.
        """
        try:
            rc = int(getattr(rest[0], "value", rest[0]) or 0) if rest else 0
        except (TypeError, ValueError):
            rc = 0
        if rc != 0:
            if rc != self._letzter_rc:
                log.error("MQTT: der Broker hat die Anmeldung abgewiesen (CONNACK %d: %s).",
                          rc, gem.CONNACK_TEXT.get(rc, "unbekannter Grund"))
            self._letzter_rc = rc
            return
        self._letzter_rc = 0
        self.anmeldungen += 1
        self.senden("service/online", "1")
        if self.anmeldungen > 1:
            log.info("MQTT neu verbunden - service/online und alle Werte gehen neu hinaus.")
            self.neu_verbunden.set()

    def nachfassen(self):
        """Steht die Verbindung nicht, es spaeter noch einmal versuchen.

        Rueckgabe: True, wenn in diesem Anlauf eine Verbindung entstanden
        ist - dann muss der Aufrufer alle Werte neu senden, weil der Broker
        nichts von ihnen weiss.
        """
        if self.verbunden:
            return False
        jetzt = time.time()
        if jetzt < self.naechster_versuch:
            return False
        # Erst den Zeitpunkt setzen, dann versuchen: schlaegt der Versuch mit
        # einer Ausnahme fehl, wird trotzdem nicht sofort wieder gerannt.
        self.naechster_versuch = jetzt + self.warte
        self.warte = min(self.WARTE_MAX, self.warte * 2)
        if self.start(leise=True):
            log.info("MQTT-Verbindung nachgeholt.")
            return True
        return False

    def senden(self, unterthema, wert):
        if not self.client:
            return
        text = "" if wert is None else str(wert)
        behalten = unterthema in self.retain
        # Ein retained Thema ohne Aussage geht als "-" retained hinaus
        # (Entscheidung 5, 29.09.2026) - nie leer: eine leere Nutzlast mit
        # retain loescht das Thema im Broker (Regeln/07, belegt 14.09.2026),
        # und bis 1.2.13 ging sie deshalb FLUECHTIG hinaus, waehrend der
        # Altwert (etwa alarm_level 0, "alles ruhig") retained stehen blieb
        # (in WSL gemessen, Befund M1).
        if behalten and text == "":
            text = "-"
        try:
            self.client.publish(self.praefix + "/" + unterthema, text,
                                qos=0, retain=behalten)
        except Exception as fehler:  # noqa: BLE001
            log.error("MQTT-Veroeffentlichung fehlgeschlagen: %s", fehler)
            self._abbauen()

    def senden_voll(self, thema, wert, retain=False, qos=0):
        """V2 (1.2.23): ein Thema OHNE Praefix senden (haus/usv/...). Rueckgabe True,
        wenn paho die Nachricht angenommen hat."""
        if not self.client:
            return False
        try:
            info = self.client.publish(thema, str(wert), qos=qos, retain=retain)
        except Exception as fehler:  # noqa: BLE001
            log.error("MQTT-Veroeffentlichung fehlgeschlagen: %s", fehler)
            self._abbauen()
            return False
        try:
            return int(getattr(info, "rc", 0) or 0) == 0
        except (TypeError, ValueError):
            return True

    def _abbauen(self):
        """Den Client ganz abbauen (C4): abmelden, Netzfaden anhalten, Socket
        schliessen. Bis 1.2.13 stand nach einem gescheiterten publish() nur
        verbunden=False da; nachfassen() baute einen NEUEN Client, und der alte
        blieb verbunden - nach vier Runden fuenf offene Verbindungen (in WSL
        gemessen, Befund 4)."""
        k, self.client = self.client, None
        self.verbunden = False
        if k is None:
            return
        for schritt in ("disconnect", "loop_stop"):
            try:
                getattr(k, schritt)()
            except Exception:  # noqa: BLE001
                pass
        try:
            s = k.socket()
            if s is not None:
                s.close()
        except Exception:  # noqa: BLE001
            pass

    def stop(self):
        if not self.client:
            return
        try:
            self.senden("service/online", "0")
            self.client.loop_stop()
            self.client.disconnect()
        except Exception:  # noqa: BLE001
            pass
        self.verbunden = False


def email_senden(betreff, text, empfaenger="root"):
    """E-Mail ueber den oertlichen sendmail verschicken.

    Der Weg der Originalfassung. Ist kein Mailversand eingerichtet, schlaegt
    das still fehl - deshalb die Rueckmeldung, damit es im Protokoll steht.
    """
    for prog in ("/usr/sbin/sendmail", "/usr/lib/sendmail"):
        if os.path.isfile(prog):
            break
    else:
        return False, "sendmail ist auf diesem System nicht vorhanden"
    empfaenger = (empfaenger or "root").strip() or "root"
    # Ohne From-Kopfzeile weisen die meisten Mailserver und Spamfilter die
    # Nachricht rundheraus ab. Der Rechnername reicht als Absender.
    absender = "loxberry@" + (socket.gethostname() or "loxberry")
    nachricht = ("From: {0}\nTo: {1}\nSubject: {2}\n"
                 "Content-Type: text/plain; charset=UTF-8\n\n{3}\n"
                 .format(absender, empfaenger, betreff, text))
    try:
        # Zehn statt dreissig Sekunden: der Aufruf laeuft zwar in einem
        # Nebenlauf, aber ein haengender Mailserver soll nicht minutenlang
        # einen Faden binden.
        lauf = subprocess.run([prog, "-t"], input=nachricht, text=True,
                              capture_output=True, timeout=10)
    except (OSError, subprocess.SubprocessError) as fehler:
        return False, str(fehler)
    if lauf.returncode != 0:
        return False, (lauf.stderr or "").strip()[:200]
    return True, empfaenger


def email_im_hintergrund(betreff, text, empfaenger="root"):
    """E-Mail verschicken, ohne die Hauptschleife anzuhalten.

    sendmail lief bisher im Hauptfaden. Haengt der Mailserver, stand der
    ganze Dienst - und weil in dieser Zeit auch die MQTT-Bibliothek nicht
    zum Zug kommt, riss der Broker die Verbindung wegen ausbleibendem
    Lebenszeichen ab. Ausgerechnet bei einem Stromausfall, also genau dann,
    wenn die Meldung wichtig ist.
    """
    def arbeit():
        ok, info = email_senden(betreff, text, empfaenger)
        if ok:
            log.info("E-Mail an %s verschickt.", info)
        else:
            log.warning("E-Mail nicht verschickt: %s", info)

    threading.Thread(target=arbeit, name="apc-mail", daemon=True).start()


class Dienst:
    def __init__(self):
        self.cfg, alt = gem.konfiguration_lesen()
        if alt:
            log.info("Konfiguration im alten Format erkannt - wird uebernommen "
                     "und beim naechsten Speichern neu geschrieben")
        self.praefix = gem.mqtt_praefix(self.cfg)
        self.mqtt = Mqtt(self.praefix)
        self._retain = gem.retain_themen()
        # M7: wann service/online=1 zuletzt im Vollversand hinausging
        self._letztes_online = 0.0
        # M4: Abraeumen unter frueheren Praefixen - offen, und wann wieder
        self._raeumen_offen = True
        self._raeumen_naechster = 0.0
        self.laeuft = True
        self.letzter_stand = {}
        self.letzter_status = None
        self.erster_durchgang = True
        self.config_mtime = self._mtime()
        # Beobachtet wird auch die Systemdatei mit den Brokerdaten. Bis
        # 1.2.9 stand hier nur die eigene Konfiguration; ein Brokerwechsel
        # in general.json wirkte deshalb erst, wenn jemand ausserdem die
        # Plugin-Einstellungen speicherte (in WSL gemessen,
        # Pruefung-APC-UPS-1.2.10, Fall general_live).
        self.general_mtime = self._mtime_general()
        self._gemeldet = {}
        self._letzte_kappung = 0
        # Womit die bestehende MQTT-Verbindung aufgebaut wurde; gesetzt in
        # start(), verglichen nach jedem Neueinlesen.
        self._mqtt_stand = None
        # Altlast-Abraeumen (_altlast): fuer welche Kennung in diesem Lauf
        # erledigt, und wann der naechste Versuch faellig ist.
        self._altlast_erledigt = ""
        self._altlast_naechster = 0.0
        # E4 (1.2.23): Lebenszeichen in Hausform. _ok: -1 bis zur ersten Abfrage,
        # dann 1 (apcaccess hat geantwortet) oder 0 (stumm oder ausgeschaltet).
        self._zaehler = 0
        self._zuletzt_gut = 0           # fuer den Healthcheck
        self._ok = -1
        # A13: "ausgeschaltet" einmal senden, nicht bei jedem Lauf.
        self._aus_gemeldet = False
        # V1/V2: die Stufe dieses Laufs (alarm_level, -1 ohne Aussage).
        self._stufe = -1
        self._ereignisse_jetzt = []
        self._v1 = {"letzte_stufe": None, "letztes_pending": None, "ausfall": False,
                    "vorwarnung": False, "abschaltung": False, "zuletzt": {}}
        self._v1_faden = None
        self._haus_gesendet = None
        self._haus_zaehler = 0
        self._haus_raeumen_naechster = 0.0

    def _altlast(self):
        """Zurueckbehaltene Altwerte frueherer Fassungen einmal abraeumen.

        Welche Themen, steht in apc_common.ALTLAST: das Lebenszeichen (bis
        1.2.9 retained), valid und battery_age_months (bis 1.2.12). Sie gehen
        heute fluechtig hinaus; ein Altwert im Broker bliebe sonst fuer immer
        stehen und kaeme nach jedem Neustart von Broker oder Gateway als
        frische Aussage beim Miniserver an.

        Am Broker, nicht blind (apc_common.broker_leeren): geloescht wird nur,
        was wirklich behalten liegt, danach wird NACHGELESEN, und erst dann
        faellt der Merker. CONNACK ungleich 0 und SUBACK 0x80 heissen "nicht
        zu fragen" - kein Merker, ein neuer Versuch nach zehn Minuten.
        Unmittelbar nach der Loeschung geht der gueltige Wert hinaus
        (fluechtig): das MQTT-Gateway reicht die Loeschung als leeren Wert an
        den Miniserver weiter.
        """
        if self.cfg.get("mqtt", "1") != "1" or not self.mqtt.client:
            return
        praefix = self.praefix
        kennung = gem.altlast_kennung(praefix)
        if self._altlast_erledigt == kennung:
            return
        if gem.altlast_merker_lesen() == kennung:
            self._altlast_erledigt = kennung
            return
        jetzt = time.time()
        if jetzt < self._altlast_naechster:
            return
        self._altlast_naechster = jetzt + 600

        def auswahl(thema):
            return (thema.startswith(praefix + "/")
                    and thema[len(praefix) + 1:] in gem.ALTLAST)

        def gueltig_hinterher(geleert):
            # Unmittelbar nach der Loeschung, noch vor dem Nachlesen.
            for thema in geleert:
                unter = thema[len(praefix) + 1:]
                if unter == "service/online":
                    self.mqtt.senden(unter, "1")
                elif unter in self.letzter_stand:
                    self.mqtt.senden(unter, self.letzter_stand[unter])

        erg = gem.broker_leeren(praefix, auswahl, nach_loeschen=gueltig_hinterher)
        if erg["rc"] == 0:
            self._altlast_erledigt = kennung
            self._gemeldet.pop("altlast", None)
            if erg["geleert"]:
                log.info("MQTT: %d zurueckbehaltene Altwerte frueherer Fassungen "
                         "geloescht und nachgelesen (%s).", len(erg["geleert"]),
                         ", ".join(erg["geleert"]))
            if not gem.altlast_merker_schreiben(kennung):
                log.warning("MQTT: der Merker %s liess sich nicht schreiben - nach dem "
                            "naechsten Start wird noch einmal nachgelesen.",
                            gem.ALTLAST_MERKER)
            return
        if erg["rc"] == 1:
            text = ("MQTT: {0} zurueckbehaltene Altwerte stehen nach dem Loeschen noch "
                    "im Broker (zum Beispiel {1}) - neuer Versuch in zehn Minuten."
                    .format(len(erg["rest"]), erg["rest"][0]))
        else:
            text = ("MQTT: zurueckbehaltene Altwerte frueherer Fassungen nicht "
                    "abgeraeumt - {0}. Neuer Versuch in zehn Minuten.".format(erg["grund"]))
        self._einmal("altlast", text, "warning")

    def _mqtt_soll(self):
        """Was eine MQTT-Verbindung festlegt: Schalter, Praefix, Zugang.

        Der Zugang (Broker, Port, Benutzer, Kennwort) steht in general.json
        von LoxBerry, nicht in der Konfiguration des Plugins. Seit 1.2.10
        beobachtet der Dienst auch deren Aenderungszeit; bis dahin wurde er
        nur mitgeprueft, wenn sich die Plugin-Konfiguration geaendert hatte,
        und ein Brokerwechsel allein blieb bis zum naechsten Speichern ohne
        Wirkung.
        """
        return (self.cfg.get("mqtt", "1") == "1",
                gem.mqtt_praefix(self.cfg),
                gem.mqtt_zugangsdaten())

    def _praefixe_raeumen(self):
        """Behaltene Themen unter FRUEHEREN Praefixen abraeumen (M4).

        Der Merker gem.PRAEFIX_MERKER fuehrt jedes Praefix, unter dem dieser
        Dienst gesendet hat. Jedes, das nicht das heutige Sendepraefix ist -
        nach einem Praefixwechsel, oder alle, wenn MQTT aus ist -, wird mit
        broker_leeren() geleert (nur die eigenen Themen) und NACHGELESEN;
        erst dann faellt es aus dem Merker. Klappt das nicht (Broker nicht zu
        fragen, etwas steht noch), bleibt es drin: neuer Versuch nach zehn
        Minuten, und die Deinstallation leert es ebenfalls.

        Bis 1.2.13 blieben beim Praefixwechsel alle 19 retained Themen unter
        dem alten Praefix fuer immer im Broker, ebenso beim Ausschalten von
        MQTT (in WSL gemessen, Befund M4). Laeuft gleich danach ein Neustart
        des Dienstes (Speichern in der Oberflaeche), erledigt es der Start.
        """
        if not self._raeumen_offen:
            return
        jetzt = time.time()
        if jetzt < self._raeumen_naechster:
            return
        ein, praefix, _zugang = self._mqtt_soll()
        soll = praefix if (ein and gem.praefix_gueltig(praefix)) else ""
        liste = gem.praefix_merker_lesen()
        bleibt = []
        for alt in liste:
            if alt == soll:
                continue
            if not gem.praefix_abonnierbar(alt):
                log.warning("MQTT: unter dem frueheren Praefix %r laesst sich nicht "
                            "abonnieren - dort wird nichts geleert.", alt)
                continue
            erg = gem.broker_leeren(alt, gem.eigene_auswahl(alt))
            if erg["rc"] == 0:
                if erg["geleert"]:
                    log.info("MQTT: unter dem frueheren Praefix %s/ %d behaltene Themen "
                             "geloescht und nachgelesen.", alt, len(erg["geleert"]))
                else:
                    log.info("MQTT: unter dem frueheren Praefix %s/ lag nichts behalten.", alt)
                continue
            bleibt.append(alt)
            if erg["rc"] == 1:
                log.warning("MQTT: unter dem frueheren Praefix %s/ stehen nach dem Loeschen "
                            "noch %d Themen (zum Beispiel %s) - neuer Versuch in zehn "
                            "Minuten.", alt, len(erg["rest"]), erg["rest"][0])
            else:
                log.warning("MQTT: die behaltenen Themen unter dem frueheren Praefix %s/ "
                            "wurden nicht geleert - %s. Neuer Versuch in zehn Minuten.",
                            alt, erg["grund"])
        neu = list(bleibt)
        if soll and soll not in neu:
            neu.append(soll)
        if neu != liste and not gem.praefix_merker_schreiben(neu):
            log.warning("MQTT: der Merker %s liess sich nicht schreiben.", gem.PRAEFIX_MERKER)
        if bleibt:
            self._raeumen_naechster = time.time() + 600
        else:
            self._raeumen_offen = False
        # M9: die Abo-Datei des Gateways folgt dem Praefix.
        if soll and gem.abo_datei_nachfuehren(soll) is None:
            log.warning("MQTT: die Abo-Datei %s liess sich nicht schreiben.", gem.ABO_DATEI)

    def _mqtt_nachziehen(self):
        """Nach dem Neueinlesen die MQTT-Verbindung an die Konfiguration anpassen.

        Bis 1.2.9 wurden Praefix und MQTT-Schalter nur beim Start gelesen.
        In WSL gemessen (Pruefung-Upgradeluecke-2026-09-17, Befund B1): ein
        Dienst, der mit der Vorgabe-Konfiguration gestartet war, las die
        zurueckgespielte Konfiguration mit Praefix merkpraefix7 zwar ein,
        sendete aber weiter 37 Werte in 25 s unter apcups - bis zum naechsten
        Neustart. Ebenso blieb MQTT an, wenn mqtt=0 gespeichert wurde.

        Getrennt wird wie beim Beenden des Dienstes (Mqtt.stop): service/online
        geht unter dem ALTEN Praefix mit 0 hinaus, danach ein sauberes
        disconnect - der Broker verwirft dabei den Last Will, er loest ihn
        nicht aus. Unter dem neuen Praefix entsteht die Verbindung wie beim
        Start. Das ist dasselbe, was Speichern in der Oberflaeche bisher ueber
        den Neustart des Dienstes bewirkt hat.

        Rueckgabe: True, wenn die Verbindung neu aufgebaut wurde.
        """
        soll = self._mqtt_soll()
        if soll == self._mqtt_stand:
            return False
        alt_ein, alt_praefix, alt_zugang = self._mqtt_stand
        ein, praefix, zugang = soll
        # Das Kennwort steht im Zugang - protokolliert wird nur, OB er sich
        # geaendert hat.
        log.info("MQTT-Einstellungen geaendert (MQTT %s -> %s, Praefix %s -> %s, "
                 "Zugang %s) - Verbindung wird neu aufgebaut",
                 "ein" if alt_ein else "aus", "ein" if ein else "aus",
                 alt_praefix, praefix,
                 "geaendert" if zugang != alt_zugang else "unveraendert")
        self.mqtt.stop()
        self.praefix = praefix
        self.mqtt = Mqtt(praefix)
        self._mqtt_stand = soll
        # M4: das bisherige Praefix abraeumen (oder alle, wenn MQTT aus ist).
        self._raeumen_offen = True
        self._raeumen_naechster = 0.0
        self._praefixe_raeumen()
        if ein:
            self.mqtt.start()
        else:
            log.info("MQTT ist ausgeschaltet")
        return True

    def _mtime(self):
        try:
            return os.path.getmtime(gem.CONFIG_FILE)
        except OSError:
            return 0

    def _mtime_general(self):
        """Aenderungszeit von config/system/general.json, 0 wenn es sie nicht gibt.

        Eine fehlende Datei ist kein Fehler: dann gibt es keinen Broker, und
        mqtt_zugangsdaten() liefert None. Gemessen wird die Zeit, nicht der
        Inhalt - ob sich an MQTT wirklich etwas geaendert hat, entscheidet
        _mqtt_nachziehen() am Vergleich von _mqtt_soll().
        """
        try:
            return os.path.getmtime(gem.GENERAL_FILE)
        except OSError:
            return 0

    def _einmal(self, schluessel, text, stufe="error", wieder_nach=3600):
        """Dieselbe Meldung nicht bei jedem Durchgang wiederholen.

        Eine fehlende USV bleibt fehlend. Ohne diese Bremse schriebe der
        Dienst bei 30 Sekunden Takt 2880 gleichlautende Zeilen am Tag.
        """
        jetzt = time.time()
        alt = self._gemeldet.get(schluessel)
        if alt and alt[0] == text and (jetzt - alt[1]) < wieder_nach:
            return False
        self._gemeldet[schluessel] = (text, jetzt)
        getattr(log, stufe)("%s", text)
        return True

    def _senden(self, thema, wert, erzwingen=False):
        if wert is None or str(wert) == "":
            # A10 (1.2.23): der Fehlwert aus apc_themen.json (-1, -999, "-", data_valid
            # 0, comm_lost 1) - Hausregel 18.10.2026 "nie nichts". Bis 1.2.22 ging ein
            # retained Zustand als "-" hinaus und ein Messwert gar nicht.
            fw = gem.fehlwert(thema)
        else:
            fw = None
        if fw is not None:
            wert = fw
        elif wert is None or str(wert) == "":
            if thema in self._retain:
                # Entscheidung 5: ein retained Zustand ohne Aussage heisst "-".
                wert = "-"
            elif thema != "last_error":
                # M8 (Regeln/07: "null wird nicht gesendet"): ein Messwert
                # ohne Wert geht nicht hinaus. Bis 1.2.13 gingen elf Themen
                # mit leerer Nutzlast hinaus, und das Gateway reicht leere
                # Werte an den Miniserver weiter. last_error "" bleibt: es
                # heisst "kein Fehler" und geht fluechtig hinaus.
                self.letzter_stand.pop(thema, None)
                return False
        wert = "" if wert is None else str(wert)
        if not erzwingen and self.letzter_stand.get(thema) == wert:
            return False
        self.letzter_stand[thema] = wert
        self.mqtt.senden(thema, wert)
        return True

    def zustand_schreiben(self, daten):
        try:
            temp = gem.STATUS_FILE + ".tmp"
            with open(temp, "w", encoding="utf-8") as fh:
                json.dump(daten, fh, ensure_ascii=False)
            os.replace(temp, gem.STATUS_FILE)
            os.chmod(gem.STATUS_FILE, 0o644)
        except OSError as fehler:
            log.warning("Zustandsdatei nicht schreibbar: %s", fehler)

    def _melden(self, titel, text, schwere):
        """Ereignis protokollieren, ablegen, senden und weiterreichen."""
        log.warning("%s - %s", titel, text)
        self._ereignisse_jetzt.append(titel)
        # C9: bis 1.2.13 blieb ein gescheitertes Anhaengen (volle Karte) ohne
        # jede Spur - das Ereignis fehlte im Reiter Test, und nichts sagte es.
        if not gem.ereignis_anhaengen(time.time(), titel, text):
            log.warning("Das Ereignis liess sich nicht in %s ablegen - es fehlt in der "
                        "Ereignisliste des Reiters Test.", gem.EREIGNIS_FILE)
        self.mqtt.senden("event", titel)

        if self.cfg.get("benachrichtigung", "1") == "1":
            if not gem.benachrichtigen("{0}: {1}".format(titel, text), schwere):
                log.info("LoxBerry-Benachrichtigung nicht moeglich")
        if self.cfg.get("email", "0") == "1":
            # Im Nebenlauf: ein haengender Mailserver darf die Hauptschleife
            # nicht anhalten - sonst reisst waehrend eines Stromausfalls die
            # MQTT-Verbindung ab, weil das Lebenszeichen ausbleibt.
            email_im_hintergrund("APC-UPS NG: " + titel, text,
                                 self.cfg.get("email_an", "root"))

    @staticmethod
    def _zusatz(werte):
        ladung = werte.get("battery_charge")
        rest = werte.get("time_left")
        zusatz = ""
        if ladung is not None:
            zusatz += "  Akku {0:.0f} %".format(ladung)
        if rest is not None:
            zusatz += "  noch {0:.0f} min".format(rest)
        return zusatz

    def erstmeldung(self, werte):
        """Der Zustand beim Start des Dienstes, wenn er nicht ruhig ist.

        Bis 1.1.6 kehrte ereignis() bei ``alt is None`` sofort zurueck. Wer
        den Dienst waehrend eines Stromausfalls neu startete - oder wessen
        LoxBerry waehrend eines Ausfalls hochfuhr -, bekam keine Meldung,
        weil es keinen WECHSEL gab. Gemeldet wird deshalb einmalig, wenn der
        erste gemessene Zustand nicht in Ordnung ist.
        """
        if werte.get("comm_lost"):
            self._melden("Verbindung zur USV verloren",
                         "Beim Start des Dienstes erreicht apcupsd die USV nicht.",
                         "error")
        elif werte.get("on_battery"):
            self._melden("Stromausfall",
                         "Beim Start des Dienstes speist die USV bereits aus dem Akku."
                         + self._zusatz(werte), "error")
        elif werte.get("replace_battery"):
            self._melden("Akkutausch faellig",
                         "Die USV meldet beim Start des Dienstes einen faelligen "
                         "Akkutausch.", "warning")

    def ereignis(self, alt, neu, werte):
        """Zustandswechsel melden - einmal je Wechsel, nicht je Durchgang."""
        if alt is None or alt == neu:
            return
        zusatz = self._zusatz(werte)

        if werte.get("on_battery"):
            titel = "Stromausfall"
            text = "Die USV speist aus dem Akku." + zusatz
            schwere = "error"
        # Enthaltensein, nicht Gleichheit: apcupsd meldet zusammengesetzte
        # Zustaende wie "ONBATT LOWBATT". Bis 1.1.6 stand hier
        # "alt in (...)", also ein Vergleich auf Gleichheit - der traf genau
        # dann nicht, wenn es ernst geworden war. Aus "Netz wieder da" wurde
        # dann die nichtssagende Meldung "Zustand geaendert". Gemessen in
        # einem Dienstlauf ueber die Folge Netz - Akku - knapp - Abschaltung
        # - Netz.
        elif any(z in alt for z in gem.AKKU_ZUSTAENDE):
            titel = "Netz wieder da"
            text = "Die USV ist zurueck im Netzbetrieb." + zusatz
            schwere = "info"
        elif "COMMLOST" in neu:
            titel = "Verbindung zur USV verloren"
            text = "apcupsd erreicht die USV nicht mehr."
            schwere = "error"
        else:
            titel = "Zustand geaendert"
            text = "Die USV meldet jetzt {0} (vorher {1}).".format(neu, alt)
            schwere = "warning"

        self._melden(titel, text, schwere)

    def _lebenszeichen(self):
        """service/online=1 im Vollversand (M7), fluechtig, hoechstens alle 30 s.

        Bis 1.2.13 ging es nur nach einer Anmeldung hinaus; nach einem
        Neustart des Miniservers hatte der Eingang dann keinen Wert, bis sich
        der Dienst neu anmeldete - das kann Tage dauern (Regeln/07: das
        Lebenszeichen geht bei jedem Durchgang hinaus; Muster Einspeisebremse
        0.9.20). Seit 1.2.23 (N6) ruft es _herzschlag() bei JEDEM Lauf, nicht
        nur im Vollversand alle 300 s: unter Gateway V2 mit Dedup stand der
        Eingang nach einem Miniserver-Neustart sonst bis zu 300 s auf 0."""
        jetzt = time.time()
        if jetzt - self._letztes_online < 30:
            return
        self._letztes_online = jetzt
        self.mqtt.senden("service/online", "1")

    def durchgang(self, erzwingen=False):
        ergebnis = gem.abfragen(self.cfg)
        werte = ergebnis["werte"]
        jetzt = int(time.time())
        self._ereignisse_jetzt = []

        if werte is None:
            self._einmal("abfrage", ergebnis["fehler"], "warning")
            self._ok = 0
            self._stufe = -1
            self._senden("valid", "0", erzwingen)
            # M2 (Entscheidung 5) und A10 (1.2.23): das Geraet schweigt - die
            # Zustaende der USV UND die Messwerte gehen mit ihrem Fehlwert hinaus
            # (data_valid 0, comm_lost 1, Zustaende -1, Messwerte -1/-999, Texte
            # "-") statt als stehenbleibender Altwert. Die Stammdaten bleiben stehen.
            self._keine_aussage(erzwingen)
            self._senden("last_error", ergebnis["fehler"].splitlines()[0], erzwingen)
            self._senden("timestamp", jetzt, True)
            self.zustand_schreiben({"zeit": jetzt, "version": gem.version(),
                                    "werte": None, "roh": {}, "zusatz": {},
                                    "zuletzt_gut": self._zuletzt_gut,
                                    "fehler": ergebnis["fehler"]})
            self.erster_durchgang = False
            self._v1_pruefen(None)
            return

        self._gemeldet.pop("abfrage", None)
        self._ok = 1
        neu = werte["status"]
        if self.erster_durchgang:
            self.erstmeldung(werte)
        else:
            self.ereignis(self.letzter_status, neu, werte)
        self.letzter_status = neu
        self.erster_durchgang = False

        # Sagen Statustext und Statusbits dasselbe? Nur melden, nicht
        # korrigieren - die Bittabelle ist nicht an dieser Anlage gemessen.
        streit = gem.statflag_widerspruch(ergebnis["roh"], werte)
        if streit:
            self._einmal("statflag",
                         "Statustext und STATFLAG widersprechen sich bei: "
                         + ", ".join(streit)
                         + ". Massgeblich bleibt der Statustext.", "warning")

        log.info("%s  Akku %s %%  Rest %s min  Netz %s V  Last %s %%  Stufe %s",
                 neu, werte["battery_charge"], werte["time_left"],
                 werte["line_voltage"], werte["load_percent"],
                 werte["alarm_level"])

        self._senden("valid", "1", erzwingen)
        self._senden("last_error", "", erzwingen)
        # M3: ist die Verbindung zur USV abgerissen (COMMLOST), gehen die
        # Messwerte mit Zeitbezug NICHT als Zahl hinaus - apcupsd liefert dann die
        # zuletzt bekannten Zahlen oder 0 (in WSL gemessen, Befund M3). Seit 1.2.23
        # (A10) gehen sie mit ihrem Fehlwert hinaus (-1, internal_temp -999,
        # last_transfer "-"): bis 1.2.22 ging dann nichts, und unter Gateway V2
        # stand der letzte Akkustand beliebig lange. letzter_stand traegt den
        # Fehlwert - nach der Stoerung weicht der neue Wert ab und geht sofort hinaus.
        stoerung = bool(werte.get("comm_lost"))
        zeitbezug = gem.zeitbezug_themen() if stoerung else frozenset()
        for thema, wert in werte.items():
            if thema in zeitbezug:
                self._senden(thema, None, erzwingen)
                continue
            self._senden(thema, wert, erzwingen)
        for feld, wert in ergebnis["zusatz"].items():
            if stoerung:
                self.letzter_stand.pop("raw/" + feld, None)
                continue
            self._senden("raw/" + feld, wert, erzwingen)
        # Der Zeitstempel geht IMMER hinaus, auch wenn sich sonst nichts
        # geaendert hat: er ist das Mittel, mit dem der Miniserver einen
        # frischen Wert von einem retained liegengebliebenen unterscheidet.
        self._senden("timestamp", jetzt, True)

        gem.praefix_haus_melden(self.praefix)   # 1.2.36: im gemeinsamen Bereich? melden, nicht anhalten
        if werte.get("data_valid"):
            self._zuletzt_gut = jetzt
        self.zustand_schreiben({
            "zuletzt_gut": self._zuletzt_gut,
            "haus_bereiche": list(gem._haus_bereiche().HB_BEREICHE),   # 1.2.36
            "zeit": jetzt, "version": gem.version(),
            "werte": werte, "roh": ergebnis["roh"],
            "zusatz": ergebnis["zusatz"], "fehler": "",
        })
        stufe = werte.get("alarm_level")
        self._stufe = int(stufe) if stufe is not None else -1
        self._v1_pruefen(werte)

    # ------------------------------------------------------------------
    # Seit 1.2.23 (Gruppe 16): Fehlwerte, Lebenszeichen, ausgeschaltet, V1, V2
    # ------------------------------------------------------------------

    def _keine_aussage(self, erzwingen=False):
        """A10: apcaccess stumm oder Plugin ausgeschaltet - die Zustaende und die
        Messwerte mit Zeitbezug gehen mit ihrem Fehlwert hinaus (apc_themen.json):
        data_valid 0, comm_lost 1, on_line/on_battery/replace_battery/alarm_level/
        shutdown_pending -1, Messwerte -1 (internal_temp -999), Texte "-". Die
        Stammdaten (Nennwerte, Schwellen, Modell ...) bleiben stehen."""
        for thema in gem.ZUSTAND_THEMEN:
            if thema == "data_valid":
                self._senden(thema, "0", erzwingen)
            elif thema == "comm_lost":
                self._senden(thema, "1", erzwingen)
            else:
                self._senden(thema, None, erzwingen)
        for thema in sorted(gem.zeitbezug_themen()):
            self._senden(thema, None, erzwingen)

    def _ausgeschaltet(self):
        """A13: das Plugin ist ausgeschaltet (enabled ungleich 1). EINMAL: valid 0,
        last_error "Plugin ausgeschaltet", alle Zustaende und Messwerte "keine
        Aussage"; danach nur noch das Lebenszeichen. Der Dienst meldet sich
        weiter - kein "online 0 und trennen" (das gaebe den falschen Rat "Dienst
        neu starten", Pruefbericht A13). Status #36 zeigt dann "apcupsd antwortet
        nicht: Plugin ausgeschaltet"."""
        self._ok = 0
        self._stufe = -1
        self._senden("valid", "0", True)
        self._senden("last_error", "Plugin ausgeschaltet", True)
        self._keine_aussage(True)
        log.info("Plugin ausgeschaltet - Zustaende und Messwerte auf 'keine Aussage' "
                 "gesendet; das Lebenszeichen laeuft weiter.")

    def _neu_senden(self):
        """Nach einer Neuverbindung oder einem Neueinlesen: alles neu senden."""
        self.letzter_stand.clear()
        self._haus_gesendet = None

    def _herzschlag(self):
        """E4: Lebenszeichen in Hausform bei JEDEM Lauf (Takt = intervall), auch bei
        enabled=0: status/zaehler (0-999, laeuft um), status/ts (Unix-Sekunden),
        status/ok (1/0/-1, Noncached-Gegenstueck: jeder Lauf ein Wert), alle nie
        retained. Dazu service/online (N6, hoechstens alle 30 s) und - mit dem
        Haken haus_usv_ein - haus/usv/zaehler (V2)."""
        self._zaehler = (self._zaehler + 1) % 1000
        self.mqtt.senden("status/zaehler", str(self._zaehler))
        self.mqtt.senden("status/ts", str(int(time.time())))
        self._senden("status/ok", str(self._ok), True)
        self._lebenszeichen()
        if self._haus_soll() and self.mqtt.client:
            self._haus_zaehler = (self._haus_zaehler + 1) % 1000
            self.mqtt.senden_voll(gem.HAUS_USV_ZAEHLER, self._haus_zaehler, retain=False, qos=0)

    # ---------------- V1: Sprachausgabe (Entwurf 7.1) ----------------

    V1_REIHE = ("abschaltung", "vorwarnung", "ausfall", "rueckkehr")

    def _v1_pruefen(self, werte):
        """Welcher Anlass gilt in diesem Durchgang? Je Durchgang hoechstens EINE
        Ansage, die dringendste (abschaltung > vorwarnung > ausfall > rueckkehr).
        ausfall: Ereignis "Stromausfall" (Wechsel oder beim Start); rueckkehr:
        "Netz wieder da", NUR wenn vorher in diesem Lauf ein Ausfall angesagt wurde;
        vorwarnung: alarm_level wechselt auf 2 (von < 2 oder ohne Aussage, auch im
        ersten Durchgang); abschaltung: shutdown_pending wechselt auf 1. Je Ausfall
        hoechstens eine Vorwarnung und eine Abschaltungsansage (die Merker fallen mit
        "Netz wieder da"). COMMLOST und Akkutausch werden nicht angesagt."""
        v = self._v1
        stufe = None if werte is None else werte.get("alarm_level")
        pending = None if werte is None else werte.get("shutdown_pending")
        kandidaten = []
        if pending == 1 and v["letztes_pending"] != 1 and not v["abschaltung"]:
            kandidaten.append("abschaltung")
        if stufe == 2 and v["letzte_stufe"] not in (2, 3) and not v["vorwarnung"]:
            kandidaten.append("vorwarnung")
        if "Stromausfall" in self._ereignisse_jetzt:
            kandidaten.append("ausfall")
        rueckkehr = "Netz wieder da" in self._ereignisse_jetzt
        if rueckkehr and v["ausfall"]:
            kandidaten.append("rueckkehr")
        if werte is not None:
            v["letzte_stufe"] = stufe
            v["letztes_pending"] = pending
        gesagt = None
        for anlass in self.V1_REIHE:
            if anlass in kandidaten:
                if self._v1_ansagen(anlass, werte):
                    gesagt = anlass
                break
        if gesagt in ("abschaltung", "vorwarnung", "ausfall"):
            v["ausfall"] = True
        if gesagt == "abschaltung":
            v["abschaltung"] = True
        if gesagt == "vorwarnung":
            v["vorwarnung"] = True
        if rueckkehr:
            v["ausfall"] = False
            v["vorwarnung"] = False
            v["abschaltung"] = False

    def _v1_ansagen(self, anlass, werte):
        """Eine Ansage im Nebenlauf ueber bin/ap_ansage.php starten. Nur mit gesetztem
        Anlass-Haken; Ausgabeart, Nachtruhe, Sperre und Schalter prueft seit 1.2.25 die
        Bruecke (gemeinsame Regeln). Laeuft noch ein Aufruf, wird dieser verworfen.
        Rueckgabe True, wenn ein Aufruf gestartet wurde."""
        if not gem.ansage_oder_meldung(self.cfg, anlass):     # 1.2.36: Ansage-Haken oder Meldung an SignalBot
            return False
        if self._v1_faden is not None and self._v1_faden.is_alive():
            log.info("Ansage %s uebersprungen - die vorige laeuft noch.", anlass)
            return False

        def zahl(k):
            w = (werte or {}).get(k)
            try:
                return int(round(float(w))) if w is not None else -1
            except (TypeError, ValueError):
                return -1

        auftrag = json.dumps({"anlass": anlass, "ladung": zahl("battery_charge"),
                              "rest": zahl("time_left")})
        bruecke = os.path.join(os.path.dirname(os.path.abspath(__file__)), "ap_ansage.php")

        def arbeit():
            try:
                lauf = subprocess.run([ANSAGE_PHP, bruecke, gem.PLUGIN_NAME], input=auftrag,
                                      text=True, capture_output=True, timeout=ANSAGE_ZEIT)
                zeile = ((lauf.stdout or "").strip().splitlines() or ["-"])[-1][:200]
                rc = lauf.returncode
            except subprocess.TimeoutExpired:
                zeile, rc = "gescheitert (Zeit, %d s)" % ANSAGE_ZEIT, 1
            except (OSError, subprocess.SubprocessError) as fehler:
                zeile, rc = "gescheitert (%s)" % type(fehler).__name__, 1
            # Nie der Text, nur die ASCII-Zeile von ansage_cli() (Hausregel Nr. 18).
            log.info("Ansage %s: %s", anlass, zeile)
            gem._klein_schreiben(gem.ANSAGE_DIENST_DATEI, json.dumps(
                {"zeit": int(time.time()), "anlass": anlass, "zeile": zeile, "rc": rc}) + "\n", 0o600)

        self._v1_faden = threading.Thread(target=arbeit, name="apc-ansage", daemon=True)
        self._v1_faden.start()
        return True

    # ---------------- V2: haus/usv/stufe (Entwurf 7.2) ----------------

    def _haus_soll(self):
        return self.cfg.get("haus_usv_ein", "0") == "1" and self.cfg.get("mqtt", "1") == "1"

    def _haus_usv(self, erzwingen=False):
        """haus/usv/stufe (ohne Praefix, retained, qos 1) = alarm_level 0-3, -1 ohne
        Aussage - bei Aenderung, im Vollversand und nach jeder Neuverbindung. Beim
        ersten Senden faellt der Merker (das Abraeumen braucht ihn)."""
        if not self._haus_soll() or not self.mqtt.client:
            return
        stufe = self._stufe if self._stufe in (0, 1, 2, 3) else -1
        if not erzwingen and stufe == self._haus_gesendet:
            return
        if self.mqtt.senden_voll(gem.HAUS_USV_THEMA, stufe, retain=True, qos=1):
            self._haus_gesendet = stufe
            if not gem.haus_usv_merker_da() and not gem.haus_usv_merker_setzen():
                log.warning("V2: der Merker %s liess sich nicht schreiben - haus/usv/stufe "
                            "wuerde beim Ausschalten nicht abgeraeumt.", gem.HAUS_USV_MERKER)

    def _haus_usv_raeumen(self):
        """Haken oder MQTT aus, aber der Merker liegt: haus/usv/stufe am Broker
        loeschen und nachlesen (nur genau dieses Thema). Gescheitert: neuer Versuch
        nach zehn Minuten."""
        if self._haus_soll() or not gem.haus_usv_merker_da():
            return
        jetzt = time.time()
        if jetzt < self._haus_raeumen_naechster:
            return
        erg = gem.haus_usv_leeren()
        if erg["rc"] == 0:
            self._haus_gesendet = None
            log.info("V2: haus/usv/stufe %s.", "geloescht und nachgelesen" if erg["geleert"]
                     else "lag nicht mehr im Broker - Merker entfernt")
            return
        self._haus_raeumen_naechster = jetzt + 600
        log.warning("V2: haus/usv/stufe nicht abgeraeumt (%s) - neuer Versuch in zehn Minuten.",
                    erg["grund"] or ", ".join(erg["rest"]))

    def _kappen(self):
        """Hoechstens einmal je Stunde nachsehen, ob das Protokoll zu gross ist."""
        jetzt = time.time()
        if jetzt - self._letzte_kappung < 3600:
            return
        self._letzte_kappung = jetzt
        if gem.log_kappen(LOG_DATEI, gem.zahl(self.cfg, "log_kb", 512, int)):
            log.info("Protokolldatei gekappt.")

    def start(self):
        log.info("APC-UPS NG %s startet", gem.version())
        log.info("Konfiguration: %s", gem.CONFIG_FILE)
        log.info("Themenliste: %s (%d Themen)", gem.themen_datei(),
                 len(gem.themen_schluessel()))
        if not gem.themen_schluessel():
            log.error("apc_themen.json fehlt oder ist unlesbar - es kann nicht "
                      "entschieden werden, welche Themen retained gehoeren.")
        prog = gem.apcaccess_pfad()
        log.info("apcaccess: %s", prog or "NICHT GEFUNDEN")

        if self.cfg.get("enabled", "1") != "1":
            log.warning("Das Plugin ist ausgeschaltet. Im Reiter Einstellungen "
                        "einschalten und speichern. Der Dienst meldet sich weiter "
                        "(Lebenszeichen) und sendet einmal 'keine Aussage'.")

        self._mqtt_stand = self._mqtt_soll()
        # M4: vor dem ersten Senden frueher benutzte Praefixe abraeumen (auch
        # alle, wenn MQTT aus ist); M9: Abo-Datei nachfuehren.
        self._praefixe_raeumen()
        if self._mqtt_stand[0]:
            self.mqtt.start()
        else:
            log.info("MQTT ist ausgeschaltet")

        intervall = max(5, gem.zahl(self.cfg, "intervall", 30, int))
        vollmeldung_alle = max(intervall, gem.zahl(self.cfg, "aktualisierung", 300, int))
        letzte_vollmeldung = 0

        while self.laeuft:
            # Steht die MQTT-Verbindung nicht, hier nachfassen. Kommt sie
            # zustande, muessen alle Werte neu hinaus: der Broker kennt sie
            # nicht, und der Doppelt-senden-Filter wuerde sie zurueckhalten.
            if self.cfg.get("mqtt", "1") == "1" and self.mqtt.nachfassen():
                self._neu_senden()
                letzte_vollmeldung = 0
            # Hat paho von selbst neu verbunden (_bei_verbindung), gilt
            # dasselbe: der Vollversand geht jetzt hinaus, nicht erst mit der
            # naechsten Vollmeldung.
            if self.mqtt.neu_verbunden.is_set():
                self.mqtt.neu_verbunden.clear()
                self._neu_senden()
                letzte_vollmeldung = 0

            erzwingen = False
            if self.cfg.get("enabled", "1") == "1":
                self._aus_gemeldet = False
                erzwingen = (time.time() - letzte_vollmeldung) >= vollmeldung_alle
                self.durchgang(erzwingen=erzwingen)
                if erzwingen:
                    letzte_vollmeldung = time.time()
            elif not self._aus_gemeldet or not self.letzter_stand:
                # A13 (1.2.23): einmal "ausgeschaltet" (auch direkt nach dem Start
                # und nach einer Neuverbindung), danach nur das Lebenszeichen.
                self._ausgeschaltet()
                self._aus_gemeldet = True
            # E4/N6: das Lebenszeichen bei JEDEM Lauf, auch bei enabled=0.
            self._herzschlag()
            # V2: haus/usv/stufe bei Aenderung und im Vollversand; abraeumen,
            # sobald der Haken oder MQTT aus ist.
            self._haus_usv(erzwingen)
            self._haus_usv_raeumen()

            # Nach dem Durchgang: dann kennt letzter_stand die gueltigen
            # Werte, die unmittelbar nach einer Loeschung hinausgehen.
            self._altlast()
            # M4: ein gescheitertes Abraeumen alle zehn Minuten wiederholen.
            self._praefixe_raeumen()

            self._kappen()

            # Zwei Dateien, eine Entscheidung: die eigene Konfiguration und
            # die Systemdatei mit den Brokerdaten. Die zweite wird nicht neu
            # eingelesen (das tut mqtt_zugangsdaten() in _mqtt_soll()),
            # sondern nur auf ihre Aenderungszeit angesehen.
            cfg_zeit = self._mtime()
            general_zeit = self._mtime_general()
            if cfg_zeit != self.config_mtime or general_zeit != self.general_mtime:
                if cfg_zeit != self.config_mtime:
                    log.info("Konfiguration geaendert - wird neu eingelesen")
                    self.config_mtime = cfg_zeit
                    self.cfg, _ = gem.konfiguration_lesen()
                    self._neu_senden()
                    intervall = max(5, gem.zahl(self.cfg, "intervall", 30, int))
                    vollmeldung_alle = max(intervall,
                                           gem.zahl(self.cfg, "aktualisierung", 300, int))
                if general_zeit != self.general_mtime:
                    log.info("general.json geaendert - MQTT-Zugang wird nachgesehen")
                    self.general_mtime = general_zeit
                if self._mqtt_nachziehen():
                    self._neu_senden()
                    letzte_vollmeldung = 0

            ende = time.time() + intervall
            while (self.laeuft and time.time() < ende
                   and not self.mqtt.neu_verbunden.is_set()):
                time.sleep(min(1.0, max(0.05, ende - time.time())))

    def stop(self):
        self.laeuft = False
        self.mqtt.stop()


def konfiguration_vervollstaendigen():
    """Seit 1.2.31 (Regeln/05): fehlende Vorgaben einmal in die Datei schreiben - beim Dienststart.

    Geschrieben wird ueber bin/ap_vervollstaendigen.php und damit ueber ap_lib.php, nicht von hier:
    ein Schreiber fuer ein Format (Bauart BLE-Scanner 1.3.40). Die Zeile mit den Namen schreibt
    ap_config_vervollstaendigen() selbst ins Protokoll; hier steht nur eine Zeile, wenn der Aufruf
    scheiterte - nie ein Wert. Waehrend einer Aktualisierung (Marke) schreibt die PHP-Seite nichts.
    Rueckgabe: die Ausgabezeile des Skripts oder "" (fuer die Pruefung)."""
    skript = os.path.join(os.path.dirname(os.path.abspath(__file__)), "ap_vervollstaendigen.php")
    try:
        r = subprocess.run([VERVOLLSTAENDIGEN_PHP, skript, gem.PLUGIN_NAME], stdout=subprocess.PIPE,
                           stderr=subprocess.PIPE, timeout=20, check=False)
    except (OSError, subprocess.SubprocessError) as fehler:
        log.warning("Konfiguration nicht vervollstaendigt: Aufruf von ap_vervollstaendigen.php scheiterte (%s)",
                    type(fehler).__name__)
        return ""
    zeilen = r.stdout.decode("utf-8", "replace").strip().splitlines()
    zeile = zeilen[-1] if zeilen else ""
    if r.returncode != 0 or not zeile.startswith("VERVOLLSTAENDIGEN;"):
        log.warning("Konfiguration nicht vervollstaendigt: Rueckgabe %s, Ausgabe %r", r.returncode, zeile[:200])
    return zeile


def main():
    if not einmal_starten():
        log.warning("Es laeuft bereits ein APC-UPS NG-Dienst (%s) - dieser Start wird "
                    "beendet. Das ist kein Fehler: die Oberflaeche startet den "
                    "Dienst bei jedem Speichern neu.", PID_DATEI)
        return 0

    # 1.2.31 (Regeln/05): fehlende Vorgaben einmal in die Datei - vor dem ersten Lesen in Dienst().
    konfiguration_vervollstaendigen()
    dienst = Dienst()

    def beenden(signum, rahmen):   # noqa: ARG001
        log.info("Signal %s empfangen - beende", signum)
        dienst.laeuft = False

    signal.signal(signal.SIGTERM, beenden)
    signal.signal(signal.SIGINT, beenden)

    try:
        dienst.start()
    except KeyboardInterrupt:
        pass
    except Exception:  # noqa: BLE001
        # Ohne diesen Zweig endet der Dienst bei einem unerwarteten Fehler
        # STILL: das Protokoll bekaeme nichts zu sehen, weil stdout in eine
        # Datei umgeleitet ist, die niemand liest. Der Waechter unter
        # cron/ startet ihn danach wieder - aber nur, wenn jemand die
        # Ursache findet, wird es auch besser.
        log.exception("Unerwarteter Fehler - der Dienst beendet sich.")
        return 1
    finally:
        dienst.stop()
        _sperre_freigeben()
        log.info("Beendet")
    return 0


if __name__ == "__main__":
    sys.exit(main())
