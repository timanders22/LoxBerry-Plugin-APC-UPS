# LoxBerry-Plugin APC-UPS NG

Überwacht eine APC-USV über `apcupsd` und meldet Zustand, Akkuladung,
Restlaufzeit und Last per MQTT an den Loxone Miniserver. Bei Stromausfall und
Netzrückkehr gibt es zusätzlich eine Benachrichtigung.

## Neu in 1.2.41

- **Keine wiederholten Meldungen nach Neustart, Update oder Speichern:** Das Plugin merkt sich dauerhaft, was es schon gemeldet hat. Bisher kamen „Akkutausch fällig“, „Stromausfall“ und „Verbindung zur USV verloren“ bei jedem Start des Dienstes noch einmal, auch nach jedem Speichern der Einstellungen. Kommt das Netz zurück, während der LoxBerry aus ist, folgt „Netz wieder da“ jetzt nach dem Start. Läuft beim Update auf diese Fassung gerade ein schon gemeldeter Stromausfall oder Verbindungsverlust, kommt die Meldung nicht noch einmal, und nach dem Ende folgt die Entwarnung. Das gilt auch, wenn die Speicherkarte zwischendurch voll ist.
- **Dienst angehalten:** Wer den Dienst mit „Dienst anhalten“ beendet und später wieder startet, bekommt eine Störung, die dann noch besteht, neu gemeldet. Ist sie vorbei, kommt auch keine Entwarnung mehr zu der alten Meldung.
- **Netz zurück, Akku noch leer:** Meldet die USV Netzbetrieb mit fast leerem Akku (`ONLINE LOWBATT`), gilt das als Netzbetrieb: `on_battery`, `alarm_level` und `shutdown_pending` stehen auf 0, und es kommt „Netz wieder da“. Bisher meldete das Plugin dafür noch einmal einen Stromausfall. Ohne Netz bleibt `LOWBATT` wie bisher Alarmstufe 3.
- **„Verbindung zur USV verloren“ kommt erst, wenn die Verbindung 15 Minuten fehlt**, also zur selben Zeit wie im Healthcheck (bei langem Abfragetakt nach drei Takten). Ein kurzer Aussetzer oder das Hochfahren des LoxBerry löst keine Meldung mehr aus. `comm_lost` geht weiterhin sofort an Loxone.
- Hat das Plugin noch nie Werte einer USV bekommen, meldet es keine Störung, und der Healthcheck sagt „Noch nicht eingerichtet“.
- Die Rückkehr der Verbindung heißt jetzt „Verbindung zur USV wieder da“ und ist ein Hinweis, keine Warnung. Gleicht die USV nur die Netzspannung an (`TRIM`, `BOOST`), steht das in der Ereignisliste, ohne Benachrichtigung und E-Mail.
- **Stromausfall mit schwachem Akku:** Beginnt ein Stromausfall gleich mit der Vorwarnung oder der Abschaltung, folgt darauf jetzt ebenfalls „Netz wieder da“. Ist der Haken für die Vorwarnung nicht gesetzt, geht stattdessen der Stromausfall hinaus; bisher kam in diesem Fall nichts. Für die Ansage und für SignalBot gelten dabei jeweils die eigenen Haken.
- Wartet die Ansage eines Stromausfalls noch, wenn das Netz schon zurück ist, entfällt sie.
- **Ansagen und SignalBot:** Hat sich eine Störung schon erledigt, bevor die Meldung hinausgeht, wird sie nicht mehr gesendet. Was während einer laufenden Ansage dazukommt, geht gleich danach hinaus und bleibt nicht liegen. Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus. Das gilt auch für die LoxBerry-Benachrichtigung und die E-Mail.
- **Zweiter Stromausfall nach kurzer Rückkehr des Netzes:** Ansage und SignalBot melden ihn jetzt ebenfalls, frühestens fünf Minuten nach der vorigen Meldung desselben Anlasses. Bisher fiel er in die eingestellte Sperre und blieb stumm. Dasselbe gilt für Vorwarnung und Abschaltung.
- **SignalBot ohne Broker:** Ist der MQTT-Broker gerade nicht erreichbar, holt das Plugin die Meldung nach, sobald er wieder da ist, auch „Netz wieder da“. Bisher ging sie verloren.
- **SignalBot ohne Ansage:** War bei einem Anlass der Haken für die Ansage nicht gesetzt, ging er auch an SignalBot nicht hinaus. Jetzt zählt für jeden Weg nur sein eigener Haken.
- **LoxBerry gerade überlastet:** Nimmt der LoxBerry eine Ansage, eine Nachricht an SignalBot oder eine Benachrichtigung nicht an, etwa kurz nach einem Stromausfall, versucht es das Plugin in wachsendem Abstand erneut, auch nach einem Neustart. Bisher ging die Meldung dann verloren. Antwortet der Webserver des LoxBerry nicht, hält die Benachrichtigung Messwerte, Alarmstufe und Ansagen nicht mehr auf; bisher kamen sie bei einem Stromausfall dann bis zu 15 Sekunden später.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.

## Neu in 1.2.40

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: Dienst, Alter des letzten gelungenen Abrufs der USV, Themenpräfix und MQTT-Gateway. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher stand im Plugin dort „nicht feststellbar“.
- **Verlorene Einstellungen kommen zurück:** Fehlt die Einstellungsdatei oder ist sie leer oder beschädigt, etwa nach einem Stromausfall, holt das Öffnen der Plugin-Seite sie aus der Zweitschrift zurück und sagt es. Bisher legte die Seite die Werkseinstellungen an und überschrieb damit auch die Zweitschrift.
- Während einer Aktualisierung fassen „Starten“ und „Neu starten“ den Dienst nicht an und sagen es. Die Installation startet ihn am Ende selbst, wenn er vorher lief; „Anhalten“ wirkt weiterhin und gilt auch danach.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 1.2.39

- **Neuer Reiter „Schaubild“:** Er zeigt Akkuladung, Restlaufzeit und Last als Ringe, die Minuten bis zum Herunterfahren bei einem Ausfall in diesem Augenblick und die aufgezeichneten Stromausfälle der letzten 30 Tage samt Dauer. Die Vorwarnung lässt sich als Linie ziehen und wird erst mit „Übernehmen“ gespeichert; der Probelauf sagt vorher, ob der Wert angenommen würde. Geschaltet wird hier nichts.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 1.2.38

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.

## Neu in 1.2.36

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` bzw. `haus_bereiche.py` im Dienst.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.
- Gemeinsames Sicherungsmodul auf 1.3.0 nachgezogen (Einheitlichkeit, wie in der Welle Lade-Beanstandungen); am Verhalten von „Einstellungen sichern“ und „Einstellungen zurückspielen“ ändert sich nichts.

## Neu in 1.2.35

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).
- Die flache Konfiguration trägt dafür den Schlüssel `ansage_ruhe_bis_frei` (ab Werk leer); geprüft wie die übrigen Zeiten, gesichert und zurückgespielt.

## Neu in 1.2.34

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 1.2.33

- **Geändert – gemeinsame Abfrage der Upgrade-Marke:** Der Takt alle fünf Minuten ruht während einer Aktualisierung jetzt mit dem gemeinsamen Block statt mit der eigenen Abfrage. Eine Marke bis 300 s in der Zukunft galt bisher; jetzt gilt sie nicht. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 1.2.32

- **Verhalten geändert – Einstellungen sichern und zurückspielen über das gemeinsame Sicherungsmodul 1.2.11:** Beide Knöpfe im Reiter Einstellungen verhalten sich jetzt wie in den übrigen Plugins dieser Reihe.
  - „Zurückspielen“ wirkt nur, wenn der Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“ unmittelbar vor dem Knopf gesetzt ist; ohne ihn wird die Datei nicht gelesen und nichts geändert.
  - Eine Einstellung in der Datei, die diese Fassung nicht kennt, wird verworfen und mit ihrem Namen genannt; die übrigen werden trotzdem zurückgespielt. Bis 1.2.31 wurde die ganze Datei abgewiesen.
  - Ein leerer Wert in der Datei überschreibt keinen gespeicherten; der bisherige Wert bleibt und wird genannt.
  - Wie bisher ändert eine Datei mit einem ungültigen Wert gar nichts, und alle Beanstandungen werden genannt, jetzt jeweils mit dem Namen der Einstellung. Eine Datei, die ein Sprechtoken für Alexa-NG oder Chromecast 4 Lox NG trägt, wird weiter abgewiesen; die hinterlegten Sprechtoken und das Formularmerkmal bleiben beim Zurückspielen erhalten.
  - Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weg und werden mit ihrem Namen genannt, nie mit ihrem Wert. Bis 1.2.31 fielen sie still weg.
  - Eine neue Sicherung trägt im Kopf das Kennzeichen `LoxBerry-Plugin-APC-UPS` und die Fassung. Sicherungen der Fassungen 1.2.14 bis 1.2.31 (Kennzeichen „APC-UPS NG (…)“) werden weiter angenommen; Einstellungen, die eine ältere Sicherung noch nicht kannte, behalten ihren geltenden Wert und werden genannt.
  - Die Datei darf jetzt bis 256 KB groß sein (bisher 64 KB); eine Sicherung dieses Plugins ist wenige Kilobyte groß. Eine Datei, die ein Editor mit einer unsichtbaren Markierung am Anfang (UTF-8-BOM) gespeichert hat, wird gelesen wie ohne sie.
  - Inhalt wie bisher: alle Einstellungen der Reiter Einstellungen und MQTT, keine Zugangsdaten, kein Formularmerkmal, keine Sprechtoken.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt, und mit den Sicherungen aller 18 Fassungen 1.2.14 bis 1.2.31. Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 1.2.31

- **Konfiguration wird nach einem Update vervollständigt:** Fehlen in `apc_ups_ng.cfg` Einstellungen, die eine neuere Fassung mitbringt, trägt der Dienst sie beim Start jetzt einmal in die Datei ein, bevor er die Konfiguration liest (neu: `bin/ap_vervollstaendigen.php`, geschrieben wird über `ap_lib.php`). Das Protokoll `apc_ups_ng.log` nennt die ergänzten Namen, keine Werte. Bisher ergänzte das Plugin fehlende Einstellungen nur beim Lesen; in die Datei kamen sie erst beim nächsten Speichern im Formular. Fehlt `endpunkt_ein`, wird wie bisher beim Lesen einer bestehenden Datei `1` eingetragen, nicht die Vorgabe `0` einer Neuinstallation – der Lese-Endpunkt einer bestehenden Anlage bleibt also offen.
- Eingefügt werden nur die fehlenden Zeilen, unmittelbar vor der Zeile `formtoken=`; alle übrigen Zeilen bleiben byteweise stehen, auch Schlüssel, die das Plugin nicht kennt, und die Zeilenenden. Die Zweitschrift zieht mit. Nicht angefasst werden eine fehlende oder leere Datei, eine ohne Kopf `[apc_ups_ng]` oder ohne Formularmerkmal (also auch die mitgelieferte Vorlage) und jede Datei, solange eine Aktualisierung läuft. Ist das Plugin ausgeschaltet (`enabled=0`), startet der Dienst nicht, und die Datei wird erst beim nächsten Speichern vollständig.
- Gemessen im Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, dazu ein echter Lauf des Dienststarts mit Attrappen für Sperre und Dienst; am Gerät ist es noch nicht gemessen.

## Neu in 1.2.30

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 1.2.29

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 1.2.28

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Formular:** Tafel- und HomePod-Felder gehören jetzt zu den Feldern, die eine Beanstandung im Formular mitführt und markiert. Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.
- **`alarm_level` 3:** Auch wenn die USV `LOWBATT` meldet oder die Zeit `TIMEOUT` (`MAXTIME`) abgelaufen ist, stehen `alarm_level=3` und `shutdown_pending=1` an. Bisher blieb es dort bei Stufe 1, Loxone warf nichts ab.
- **Dienst:** Ein unbekannter Schalter von Hand startet nicht mehr den Dauerdienst.
- **HomePod:** Schalter und Gerätename aus dem Formular werden jetzt gespeichert. Bisher gingen sie beim Speichern verloren.

## Neu in 1.2.27

- Die Oberfläche zeigt PHP-Fehler nicht mehr im Browser an: Sie verrieten Serverpfade und hätten heruntergeladene Dateien beschädigt.

## Neu in 1.2.26

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. Ausschalten: Reiter *Einstellungen*, Haken „Auch auf offenen Dashboard-Tafeln ansagen“; ein gespeichertes Aus bleibt. Es gelten dieselben Regeln wie für die Lautsprecher.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 1.2.25

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt Sprachausgabe bei Stromausfall, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** Stromausfall, Vorwarnung und Abschaltung (alle drei dringend, also auch nachts) und Netz wieder da (nur, wenn der Ausfall angesagt wurde), jeder Anlass mit eigenem Haken. Die bisherige Sperrzeit in Sekunden gilt weiter, bis Sie den Block speichern.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Reiter *Test* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage im Reiter *Test* spricht immer.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.
* **Lautsprecher an der USV:** Bei einem Stromausfall hängen Lautsprecher und Router oft nicht an der USV; die Benachrichtigungen bleiben der verlässliche Weg.


## Neu in 1.2.24

Pflegefassung der Nachtwelle (29.10.2026) mit der Welle Mehrfach-Ziele, ohne Änderung an Werten, Themen oder Meldungen:

* **Gemeinsame Sprachausgabe 1.2.1** (bisher 1.1.3), dazu die Ausgabeart **SonoX** (ab Werk nicht gewählt, ungemessen
  – kein Sonos im Haus; Sonos4Lox gab es schon). **SonoX schickt den Ansagetext an Google** und antwortet erst nach der
  Wiedergabe. Jede Ansage dauert höchstens 15 s – seit 1.2.1 auch mit einem einzigen Ziel und mit Sonos (bisher bis
  30 s); der Dienst wartet höchstens 20 s. Die Einstellung trägt dafür den neuen Schlüssel `tts_ziele` (leer = keine
  weiteren Ziele).
* **Mehrere Lautsprecher gleichzeitig (Sprachmodul 1.2.1):** Unter der Ausgabeart (jetzt „Ziel 1“) nimmt die Tabelle
  *Weitere Ausgabeziele (gleichzeitig)* bis zu fünf weitere Ziele auf – etwa Google-Lautsprecher (Chromecast 4 Lox NG)
  in einem Raum und Amazon Echo (Alexa-NG) in einem anderen neben dem Loxone Music Server. Die Ansage geht an alle
  eingeschalteten Ziele zugleich (eine Ansage dauert so lange wie das langsamste Ziel, höchstens 15 s);
  scheitert eines, sprechen die anderen. Protokoll und Reiter Test nennen jedes Ziel, im Reiter Test gibt es je Ziel
  eine Testansage. Die bestehende Einstellung ist unverändert Ziel 1; ohne weitere Ziele verhält sich alles wie in
  1.2.23. Antwort an Loxone, MQTT-Themen und Brückenbefehl `ansage` bleiben, wie sie sind.
* **Vor einem Zurückgehen** auf 1.2.23 oder älter die weiteren Ziele entfernen: ältere Fassungen kennen die Liste nicht
  und fielen beim Laden auf die Werkseinstellung der Sprachausgabe zurück.
* **Reiter Test, neue Zeile „Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?“** Unter MQTT-Gateway V2
  liest das Plugin `config/system/subscriptions.json` und nennt jeden der 36 Datenpunkte (Reiter *Einbindung in
  Loxone*, Schritt 2), der dort nicht angehakt ist, und jeden, bei dem „Noncached“ nicht stimmt (`status/ok` und
  `service/online` brauchen es, die übrigen nicht). Unter Gateway V1 und bei ausgeschalteter MQTT-Veröffentlichung
  heißt die Zeile „trifft nicht zu“.
* **Kopf, Kachel MQTT:** Groß steht weiter der Schalter dieses Plugins, klein darunter jetzt der Autostart des
  MQTT-Gateways (ein/aus, „nicht feststellbar“ ohne MQTT-Abschnitt in der LoxBerry-Konfiguration) – wie in den übrigen
  Plugins.
* Eine Befehlsbrücke hat diese Linie weiterhin nicht (Entscheidung Gruppe 16).

## Neu in 1.2.23

* **Werte über das MQTT-Gateway in einfache Virtuelle Eingänge:** Die Vorlage für den MQTT-Weg
  (`VI_APC-UPS-NG_MQTT.xml`, ein Virtueller HTTP-Eingang mit `http://localhost`) entfällt. An ihre Stelle tritt
  im Reiter „Einbindung in Loxone“ eine **Namenstabelle** (Name, den das Gateway vergibt, Bauform, Bereich,
  Fehlwert, retained, Haken unter Gateway V2, Stelle auf den Musterseiten) mit Knopf zum Kopieren. Unter
  Gateway V2 nennt Schritt 2 die 36 Haken der Musterseiten, zwei davon „Noncached“ (`status/ok`,
  `service/online`). Die Vorlage für den alten XML-Weg bleibt.
* **-1 statt „-“ oder nichts:** Antwortet apcaccess nicht, ist die Verbindung zur USV abgerissen (COMMLOST)
  oder das Plugin ausgeschaltet, gehen alle Zahlen- und Digitalthemen als -1 hinaus (Innentemperatur -999,
  Texte „-“), `data_valid` als 0, `comm_lost` als 1. Fehlt einem Modell ein Wert (Temperatur, Netzfrequenz,
  Schwellen), ebenso. **Prüfungen in Loxone auf = 0 sehen künftig -1 bzw. -999 (keine Aussage).** Stammdaten
  (Modell, Nennwerte, Schwellen) bleiben stehen, solange apcupsd schweigt. `event` bleibt bewusst retained:
  es ist das „letzte Ereignis“.
* **Lebenszeichen in Hausform:** neu `status/zaehler` (0–999, je Lauf), `status/ok` (1/0/-1) und `status/ts`,
  auch bei ausgeschaltetem Plugin; `service/online` geht jetzt bei jedem Lauf hinaus. `timestamp` und `valid`
  bleiben für bestehende Anlagen. Ist das Plugin ausgeschaltet, meldet der Dienst das einmal („Plugin
  ausgeschaltet“, alle Werte -1) und lebt weiter.
* **Sprachausgabe bei Stromausfall** (ab Werk aus) über das gemeinsame Sprachmodul (Alexa NG, Chromecast, Music
  Server, Sonos4Lox, eigene Adresse): Stromausfall, Rückkehr, Vorwarnung und Abschaltung (die letzten beiden
  dringend), Sperrzeit je Anlass. Lautsprecher und Router hängen oft nicht an der USV – die Benachrichtigungen
  bleiben der verlässliche Weg.
* **Haus-Thema `haus/usv/stufe`** (ab Werk aus): die Alarmstufe 0–3 (-1 ohne Aussage) und das Lebenszeichen
  `haus/usv/zaehler` für andere Plugins; beim Ausschalten und bei der Deinstallation räumt das Plugin das Thema
  wieder ab.
* **Lese-Endpunkt hinter einem Schalter:** Die XML-Seite für Loxone antwortet nur mit dem Haken „HTTP-Endpunkt
  für Loxone annehmen“ (Reiter Einbindung, zugeklappt). Neuinstallation aus; ein Update lässt ihn bei
  bestehenden Anlagen an. Adresse jetzt mit LAN-Adresse und Webserver-Port.
* **Berichtigungen:** Konfiguration 0600, die Zweitschrift wird bei jedem Speichern mitgeschrieben; eine eben
  geheilte Konfiguration überschreibt das Update nicht mehr mit einer kaputten Sicherung; Selbsttest am
  Webserver-Port; Laufzeitdateien tragen den Ordnernamen; ctype ist nicht mehr nötig; Hilfetext zu
  „Plugin eingeschaltet“ berichtigt; Sicherungen von 1.2.22 lassen sich weiter zurückspielen.
* Musterprojekt: beide Seiten auf Virtuelle Eingänge umgestellt, Formeln gegen -1, Statustexte. Gerendert unter
  PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.2.22

* **Einbindung in Loxone: Eingang En der Analogwertvalidierung nicht negieren (Hinweis und Bild);** ohne diese Korrektur löste die Ausfallmeldung nie aus. Config legt den Eingang En negiert an – die Konstante 1 kam dann als 0 an, und die Validierung #19 der Seite „APC-UPS NG“ prüfte die Zeit Tmc nicht. Wer die Seite schon gebaut hat: Haken bei ‚En‘ entfernen (Eigenschaftsfenster, Parameter). Das Bild zeigt den Eingang jetzt ohne Negation. Plugin-Verhalten unverändert.

## Neu in 1.2.21

* **Themenpräfix mit Schrägstrich:** Bei einem Präfix mit Ebenen wie `haus/apcups` hießen die Eingänge der
  MQTT-Vorlage bisher `haus/apcups_on_battery` usw., das MQTT-Gateway liefert die Werte aber an
  `haus_apcups_on_battery` – die Eingänge aus der Vorlage bekamen so keinen Wert. Die Vorlage, die
  Baustein-Listen und alle Namen im Reiter „Einbindung in Loxone“ folgen jetzt der Regel des Gateways
  (Schrägstrich wird zu `_`), und der Reiter weist bei einem solchen Präfix darauf hin. Wer mit einem
  solchen Präfix die Vorlage schon importiert hat, benennt die betroffenen Eingänge in Loxone von Hand
  um (Name wie in der Tabelle) – ein zweiter Import legt doppelte Objekte an. Beim Vorgabe-Präfix
  `apcups` ändert sich nichts.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.2.20

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt) mit zwei Bildern und
Schritt-für-Schritt-Anleitung.

* **Reiter Einbindung in Loxone, Schritt 6:** zwei Baustein-Listen statt einer (78 statt 15 Zeilen) –
  „Zustand, Störung und Stromausfall“ (Stromausfall, Vorwarnung mit Lastabwurf, Abschaltung, Akkutausch,
  Netz wieder da, gestörte Abfrage) und „Akku, Netz und Last“ (Überlast, Wärme, Akku lädt nicht, Netz
  unruhig, Gerätedaten) –, je mit Kasten „So übernehmen Sie diese Seite“, Hinweisen und dem Bild der
  Seite aus dem Musterprojekt. Neun Textthemen (Zustand, Ereignis, Fehlermeldung, Modell, Seriennummer,
  Akkudatum, Selbsttest, Selbsttest-Abstand, Grund der letzten Umschaltung) als Virtuelle Texteingänge.
* **Sammelmeldung berichtigt:** Der Akkutausch hält die „USV-Meldung“ nicht mehr dauerhaft an – er hat
  eine eigene Meldung; an seiner Stelle meldet die Sammelmeldung jetzt eine gestörte Abfrage (Dienst aus,
  Abfrage stumm, apcupsd antwortet nicht).
* **Loxone-Vorlagen:** Die Kommentare der Vorlage für den alten XML-Weg sowie Kommentar und Hinweis am
  Kopf beider Vorlagen kommen aus der Sprachdatei (deutsch/englisch); die Titel bleiben fest. Kein
  Neuimport nötig.
* **Textberichtigung:** Die Textthemen legt das MQTT-Gateway nicht selbst an – von Hand als Virtueller
  Texteingang anlegen, Titel = Präfix_Thema (z. B. `apcups_status`).
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.2.19

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei.

* Unter der Baustein-Liste (Schritt 6) steht das Bild der Seite „APC-UPS NG“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.2.18

Baustein-Liste in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Liste (Reiter Einbindung in Loxone, Schritt 6):** An den beiden ODER-Bausteinen
  nennt die Spalte „Eingänge verbinden mit“ die Eingänge ausdrücklich (`I1 = #8, I2 = #4`);
  beim ersten virtuellen Eingang steht der Hinweis „kommt über das Gateway“ in Klammern hinter
  dem Strich wie bei den übrigen Eingängen. Gleiche Bausteine, gleiche Verbindungen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.2.17

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Die Statuskacheln über den Reitern (Dienst, Plugin, MQTT, USV-Zustand, Alter der Werte)
  bleiben, wie sie sind.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.2.16

Verbesserungen aus dem Durchgang (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`, Entscheidung 19).
Gemessen unter PHP 7.4, 8.4 und 8.5; nicht am Gerät.

* **Ein Rohfeld, das kein apcaccess-Feldname ist, oder ein doppelter Name
  verhindert das Speichern,** auch der übrigen MQTT-Einstellungen. Das Feld ist
  markiert, die Eingabe steht wieder darin. Bisher wurde das Stück still
  weggelassen und der Rest gespeichert; ein Feld als Liste wurde als „ARRAY“
  gespeichert.
* Kleinbuchstaben werden weiterhin zu Großbuchstaben; Komma, Semikolon und
  Leerzeichen trennen gleichermaßen.
* Eine Sicherung mit doppeltem Rohfeld wird beim Zurückspielen abgewiesen;
  „Einstellungen sichern“ warnt vorher.
* Beanstandete Felder sind zusätzlich für Bildschirmleser markiert
  (`aria-invalid`).

## Neu in 1.2.15

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen unter PHP 7.4,
8.4 und 8.5 an der Oberfläche; nicht am Gerät.

* **Nach einer Beanstandung stehen die eingetippten Werte wieder im Formular**
  (Einstellungen und MQTT). Das beanstandete Feld ist rot umrandet; gespeichert
  bleibt der bisherige Stand. Bis 1.2.14 stand wieder der alte Stand im
  Formular, und alles Getippte war weg. Nach erfolgreichem Speichern zeigt die
  Seite wie bisher die gespeicherten Werte.
* **„Einstellungen sichern“ warnt gelb**, wenn die eigene Sicherung beim
  Zurückspielen abgewiesen würde – etwa bei einem von Hand geänderten Wert oder
  dem Altwert `apcups/` als Präfix. Die Datei kommt trotzdem und trägt dann
  `_warnung` mit den Namen der Einstellungen, ohne ihre Werte.

## Neu in 1.2.14

Die Durchsicht vom 29.09.2026 hatte vier Prüfer (Code, Oberfläche, Installer, MQTT). Jeder Punkt ist gemessen. Zu
jedem gibt es eine Gegenprobe, die an 1.2.13 rot und an 1.2.14 grün ist. Gemessen wurde in WSL mit einer Attrappe für
`apcaccess` und einem Prüfbroker; der Stand im Broker zusätzlich am LoxBerry.

**Einstellungen sichern und zurückspielen funktioniert jetzt.** Beide Knöpfe hatten nie eine Wirkung: Den Formularen
fehlte das Formularmerkmal, sodass jeder Klick abgewiesen wurde. „Sichern“ hätte zudem eine Funktion aufgerufen, die
es in der Oberfläche nicht gibt. Neu gilt:
- Die Sicherung trägt alle Einstellungen und einen lesbaren Kopf, aber kein Formularmerkmal.
- Beim Zurückspielen wird jeder Wert geprüft wie beim Speichern; bisher wurde jeder übernommen, auch Listen als
  `Array`.
- Nach dem Zurückspielen erscheint eine Meldung, und ein laufender Dienst wird nachgezogen.

**Der Stand im Broker stimmt.**
- Ein zurückbehaltener Zustand ohne Aussage geht als `-` hinaus. Bisher ging eine leere Nachricht ohne Retain hinaus,
  und im Broker blieb der alte Wert stehen.
- Scheitert die Abfrage von `apcupsd`, gehen die Zustände (`status`, `data_valid`, `on_line`, …) als `-` hinaus. Die
  Angaben zum Gerät (Modell, Seriennummer, Nennwerte) bleiben stehen.
- Bei unterbrochener Verbindung zur USV (COMMLOST) gehen keine Messwerte mehr als frisch hinaus.
- Nach einem Wechsel des Themenpräfixes und beim Ausschalten von MQTT werden die Themen unter dem bisherigen Präfix
  geleert und beim Broker nachgelesen.
- Ein Präfix mit Schrägstrich am Rand oder mit `#`/`+` wird beanstandet, statt still verändert zu werden.
- `service/online` geht auch im Vollversand hinaus. Leere Messwerte gehen nicht mehr hinaus.
- Eine abgewiesene Anmeldung am Broker wird auch unter paho 2 im Klartext gemeldet.
- `mqtt_subscriptions.cfg` kommt mit, und das MQTT-Gateway liest sie. Das Abo muss niemand mehr von Hand eintragen.
- Scheitert eine Veröffentlichung, bleibt keine offene Broker-Verbindung zurück; bisher waren es bis zu fünf.

**Ausfall wird erkannt.** Der Endpunkt meldet im Block `CALC` jetzt `OK` und `ALTER`. `OK=0` gilt, sobald die
Zustandsdatei älter ist als der dreifache Abfragetakt.

**Oberfläche.**
- Nach jedem Absenden wird umgeleitet. F5 schreibt keinen Merker erneut und startet den Dienst nicht erneut.
- Eingaben werden beanstandet, statt still zurechtgebogen zu werden. Ein Tippfehler im Host löscht den gespeicherten
  Host nicht mehr.
- Der Reiter Test hat eine neue Zeile „Tragen alle Formulare das Merkmal?“. Die Zeilen zum Wächter und zur Vorlage
  unterscheiden jetzt die Fälle ehrlich.
- Die englische Seite zeigt keine deutschen Sätze mehr.
- Die Baustein-Liste für Loxone arbeitet mit einer Kaskade statt mit einem ODER aus drei Eingängen.
- PHP 8.5 meldet keine Verfallswarnung mehr.

**Installation.**
- Eine Neuinstallation spielt keine Einstellungen einer früheren Installation mehr ein. Sie werden als `.alt`
  beiseitegelegt und einmal genannt.
- Eine Upgrade-Sicherung aus einem früheren Vorgang wird nicht mehr eingespielt, außer das Update war abgebrochen und
  wird wiederholt.
- Die Zweitschrift heilt eine kaputte Konfiguration bei einem Update weiterhin.
- Der Sicherungsordner steht wirklich auf 0700.
- Die Hilfe beschreibt `ISCONFIGURED` so, wie es am Gerät gemessen ist.

## Neu in 1.2.13

**Zwei Themen gehen nicht mehr zurückbehalten hinaus.** `<Präfix>/valid`
sagt, ob die *eigene* Abfrage des Dienstes (`apcaccess`) geklappt hat — eine
Aussage des Dienstes über sich selbst. Stirbt der Dienst, bliebe die letzte 1
im Broker stehen, und nach einem Neustart von Broker oder Gateway läse Loxone
„Abfrage in Ordnung" von einem Dienst, der nicht mehr läuft. Ebenso
`<Präfix>/battery_age_months`: ein Alter wird allein durch die Uhr falsch.
Beide gehen jetzt flüchtig hinaus; nach einem Neustart von Broker oder
Gateway fehlen sie bis zum nächsten Abfragetakt. **Unverändert retained**
bleiben `comm_lost` und `data_valid`: das stellt `apcupsd` über die USV
fest, nicht der Dienst über sich. Damit sind 20 der 38 Themen retained.

**Altwerte werden am Broker abgeräumt — und nachgelesen.** Wer von einer
früheren Fassung kommt, hat `valid`, `battery_age_months`, `service/online`
und `timestamp` noch zurückbehalten im Broker stehen. Der Dienst meldet sich
dafür einmal kurz mit einer eigenen Verbindung am Broker an, löscht nur, was
dort wirklich liegt, sendet unmittelbar danach den gültigen Wert und liest
nach; erst dann setzt er seinen Merker. Weist der Broker die Anmeldung oder
das Abonnement ab, gilt das als „nicht zu fragen" — kein Merker, ein neuer
Versuch nach zehn Minuten, eine Zeile im Protokoll. Bis 1.2.12 wurden nur
zwei Themen gelöscht, und zwar gleich nach dem Verbindungsaufbau, noch vor
der Antwort des Brokers; der Merker fiel auf das bloße Absenden, auch bei
einem abgewiesenen Kennwort.

**Die Deinstallation räumt den Broker ab.** Bis 1.2.12 blieben Zustand,
Modell, Seriennummer und das letzte Ereignis nach dem Entfernen für immer im
Broker stehen. Jetzt löscht `uninstall` die zurückbehaltenen Themen der Linie
(nur die eigenen Namen unter dem eingestellten Präfix) und liest nach. Ein
Leeren, das hängt, wird nach 60 s beendet, notfalls hart, und steht dann als
Warnung im Protokoll.

**Nach einer Neuverbindung stand `service/online` auf 0.** Reißt die
Verbindung zum Broker ab, stellt der Broker den Letzten Willen `0` zu, und
paho verbindet selbst neu. Bis 1.2.12 ging `service/online=1` aber nur beim
allerersten Verbinden hinaus — Loxone zeigte den Dienst danach als tot, bis
er neu gestartet wurde, und die unveränderten Zustände kamen erst mit der
nächsten Vollmeldung. Jetzt geht nach jeder Anmeldung `1` hinaus und sofort
ein Vollversand.

**Ein ausgepacktes Archiv wirkt nicht mehr auf die Anlage.** Lag das
entpackte Plugin unterhalb einer echten LoxBerry-Wurzel, nahmen Oberfläche,
Dienst und Hilfsprogramme deren Konfiguration, Dienst und
Benachrichtigungsbereich: „Dienst anhalten" im Reiter Test beendete den
Dienst der Anlage. Die Pfade der Anlage gelten jetzt nur noch, wenn die
Datei dort installiert liegt oder `LBHOMEDIR` und `LBPPLUGINDIR` ausdrücklich
gesetzt sind; sonst bleibt alles im eigenen Ordner, und Dienst- und
Meldeknöpfe sagen, warum sie nichts tun. Eine Zweitinstallation
(`apc_ups_ng01`) verwaltet jetzt ihre eigene Konfiguration statt der der
ersten.

**„Dienst anhalten" hält den Dienst jetzt wirklich an.** Der Knopf im Reiter
Test beendete bisher nur den Prozess: der Wächter startete ihn binnen fünf
Minuten wieder, ebenso der nächste Neustart des LoxBerry und jedes Speichern
der Einstellungen. Jetzt legt der Knopf einen Merker neben den Datenordner
(`data/plugins/<ordner>.angehalten`, er übersteht damit auch eine
Aktualisierung), und Wächter, Systemstart, Aktualisierung und Speichern
lassen den Dienst aus, bis „Dienst neu starten" gedrückt wird. Der Reiter
Test zeigt einen so angehaltenen Dienst als Hinweis statt als Fehler, und die
Deinstallation räumt den Merker weg. Der Haken „Plugin eingeschaltet" im
Reiter Einstellungen wirkt wie bisher.

**Die LoxBerry-Wurzel wird gelesen, nicht geraten.** Wurzel ist, was
`config/plugins`, `data/plugins` und `config/system/general.json` trägt.
Bis 1.2.12 genügte an vier Stellen „`config/plugins` und `webfrontend`",
und die Hakenskripte rechneten ohne fünftes Argument mit Pfaden ab der
Laufwerkswurzel (`/data/plugins`, `/log/plugins`). Ohne Wurzel warnen sie
jetzt und tun nichts.

**Kleinere Punkte.** Die Marke „Aktualisierung läuft" gilt auch, wenn sie
bis zu fünf Minuten „aus der Zukunft" stammt (eine nachgestellte Uhr hob
die Sperre sonst auf). `postinstall.sh` spielt eine Zweitschrift nur ein,
wenn sie selbst einen vollständigen Stand trägt, und meldet es erst nach dem
Nachsehen. Die Knöpfe im Reiter Test und der XML-Endpunkt brechen eine
hängende Abfrage nach 20 bzw. 30 s ab, notfalls hart (`timeout -k`); der
XML-Endpunkt rief `apcaccess` bisher ganz ohne Zeitgrenze. Ein Brokerport
in `general.json`, der 0 oder keine Zahl ist, beendete den Dienst mit
„Unerwarteter Fehler"; jetzt steht er im Protokoll, und der Dienst läuft
weiter.

In Loxone ändert sich nichts an Namen oder Bausteinen: kein Thema fällt weg
oder wird umbenannt. In der Loxone-Projektdatei der Anlage, an der das
Plugin gepflegt wird, hängt an keinem Thema der Linie ein Baustein.

Gemessen in WSL mit echtem paho 1.6.1 gegen einen eigenen Broker, der das
Retain-Bit jedes empfangenen Pakets aufschreibt, nicht am Gerät:
`Pruefung-APC-UPS-1.2.13/` — vier Prüfstände mit 38, 52, 7 und 13 Zeilen;
vor der Änderung 20, 38, 4 und 8 rot, danach 0. Jede Behebung einzeln
zurückgebaut (42 Rückbauten), jede an ihrer Zeile rot.

## Neu in 1.2.12

**Die Sicherung wurde gelöscht, bevor die neue stand.** `preupgrade.sh`
räumte `data/plugins/<ordner>.upgrade_sicherung` mit `rm -rf` ab und
kopierte erst danach die Konfiguration hinein. Brach ein Upgrade nach dem
Abräumen durch den Installer (`purge_installation`) ab und wurde es erneut
angestoßen, war diese Sicherung aber die einzige Abschrift der Einstellungen:
der zweite Lauf löschte sie und legte einen leeren Ordner an. Dasselbe, wenn
das Kopieren scheiterte (volle Karte). Jetzt wird die neue Sicherung daneben
gebaut, Datei für Datei gegen die Konfiguration verglichen, und erst dann
tritt sie an die Stelle der alten. Eine Sicherung, die aus einem nicht
abgeschlossenen Upgrade liegengeblieben ist, wird nur von einer ersetzt, die
selbst vollständige Einstellungen trägt — hatte der Installer vor dem Abbruch
schon die mitgelieferte Vorgabe kopiert, bleibt die ältere, bessere liegen.

**Die Zweitschrift wurde nach Größe beurteilt.** Ob die Zweitschrift
`config/plugins/<ordner>.backup.apc_ups_ng.cfg` erneuert wird, entschied
bisher allein „die Datei ist nicht leer". Eine abgeschnittene
Konfiguration ist nicht leer — sie verdrängte die heile Zweitschrift.
Entschieden wird jetzt nach Inhalt: der Kopf `[apc_ups_ng]` und ein
vollständiger Formulartoken, den die Oberfläche als letzte Zeile schreibt.
Die Zweitschrift wird daneben geschrieben und dann umbenannt; ein direktes
`cp` kappte sie zuerst und ließ sie leer zurück, wenn das Schreiben
scheiterte. Die Meldung „Zweitschrift der Einstellungen angelegt." kommt nur
noch, wenn das nachgesehen ist — bisher kam sie immer, auch ohne
Konfiguration.

**Das Zurückspielen löschte die Sicherung auch, wenn es scheiterte.**
`postupgrade.sh` las den Rückgabewert von `cp` nicht, löschte die Sicherung
danach ohne Bedingung und meldete „Konfiguration zurueckgestellt.". Jetzt
fällt die Sicherung erst, wenn jede ihrer Dateien byteweise in der
Konfiguration steht; sonst bleibt sie liegen, und das Protokoll sagt, wo.
`uninstall` räumt die neuen Zwischenstände (`….neu`, `….alt`) mit ab.

Gemessen in WSL, nicht am Gerät: `Pruefung-APC-UPS-1.2.12/` (elf Fälle, 38
Prüfzeilen; vor der Änderung 13 rot, davon 10 Befunde des alten Stands und
3 Gegenproben für die neuen Namen, danach 0), jede Korrektur einzeln
zurückgebaut und an ihrer Zeile rot (8 von 8). Anlass: die
Bestandsmessungen vom 18.09.2026 (`Bestand-2026-09-18/`, Klassen C und D).

Nicht geändert: steht die Konfiguration schon **vor** dem Upgrade
abgeschnitten da, bleibt sie es auch danach — `postupgrade.sh` spielt die
Sicherung zurück, und die trägt denselben Stand. Die heile Zweitschrift
bleibt jetzt aber erhalten und kann von Hand zurückkopiert werden.

## Neu in 1.2.11

**Das Startskript startete blind.** `daemon/daemon` läuft beim Systemstart als
`root` und startete den Dienst bis 1.2.10 bedingungslos — ohne eine der drei
Fragen zu stellen, die der Wächter `cron/cron.05min` derselben Fassung längst
stellte. In WSL gemessen (18.09.2026, Prozesse argumentweise über `/proc`
gezählt):

| Lage | vorher | jetzt |
|---|---|---|
| `enabled=0` — der Dienst ist im Reiter Test bewusst angehalten | 1 Prozess | 0 |
| Ein Dienst läuft bereits, das Skript wird erneut aufgerufen | 2 Prozesse | 1 (derselbe) |
| Eine frische Upgrade-Marke liegt (eine Aktualisierung läuft) | 1 Prozess | 0 |

Damit lief ein angehaltener Dienst nach jedem Neustart des Rechners wieder,
und in der Lücke einer Aktualisierung konnte ein zweiter Dienst neben dem
ersten entstehen. Die Marke führt diese Fassung seit 1.2.10 selbst; nur das
Startskript beachtete sie nicht.

Die drei Fragen sind jetzt wortgleich mit denen des Wächters. Ein laufender
Dienst wird **argumentweise** erkannt (`argv[0]` ein Python, `argv[1]` genau
das Dienstskript, und der Prozess gehört dem Benutzer des Dienstes) — ein
Editor mit der Datei offen oder ein gleichnamiger Dienst aus einem anderen
Baum wird nie dafür gehalten. Die Marke gilt nur, solange sie höchstens eine
Stunde alt ist; älter, aus der Zukunft oder unlesbar gilt sie nicht, damit
eine abgebrochene Installation den Dienst nicht für immer stilllegt.

**Ohne lesbare Uhr fällt die Markenprüfung geschlossen aus.** Liefert `date`
nichts — unter Last kann ein `fork` scheitern —, rechnete der Wächter mit
einer leeren Zeichenkette; das Alter wurde negativ, die Bedingung fiel durch,
und er startete den Dienst mitten in der Aktualisierung. Gemessen mit einer
stummen `date`-Attrappe: 1 Prozess statt 0. Berichtigt in `cron/cron.05min`
und in `daemon/daemon`.

Unverändert bleibt, dass `daemon/daemon` `apcupsd` anstößt: das ist der
Systemdienst, nicht der Dienst dieses Plugins.

Der Weg nach einer Installation läuft nicht über `daemon/daemon`:
`postupgrade.sh` entfernt die Marke und startet danach über den Wächter
(gemessen, Fall `nach_installation`: null Aufrufe des Startskripts, danach
genau ein Dienst). Eine Ausnahme für diesen einen Aufruf wird deshalb nicht
gebraucht.

Gemessen in WSL, nicht am Gerät: `Pruefung-APC-UPS-1.2.11/` (zehn Fälle, 26
Prüfzeilen; vor der Änderung 5 rot, danach 0), jede Korrektur einzeln
zurückgebaut und an ihrer Zeile rot (6 von 6). Die 143 Prüfzeilen aus
`Pruefung-APC-UPS-1.2.10/` bleiben grün.

## Neu in 1.2.10

**Nach einem Update konnte der Dienst unter dem falschen Themenpräfix senden.**
LoxBerry legt beim Update die Cron-Datei rund eine Minute vor den
Hakenskripten neu an. Fiel der Fünf-Minuten-Wächter in diese Lücke, startete
er den Dienst mit der mitgelieferten Vorgabe-Konfiguration. Der Dienst las die
kurz darauf zurückgespielte Konfiguration zwar ein, blieb aber beim Präfix
`apcups` — gemessen in WSL: 37 Werte unter `apcups`, keiner unter dem
eingestellten Präfix, bis zum nächsten Neustart des Dienstes. Wer ein eigenes
Präfix eingestellt hat, bekam in Loxone keine frischen Werte mehr.

Behoben an drei Stellen:

* Der Dienst zieht beim Neueinlesen der Konfiguration **Präfix, MQTT-Schalter
  und MQTT-Zugang** nach. Ändert sich eines davon, trennt er die Verbindung
  so, wie er es beim Beenden tut (`service/online` geht unter dem alten Präfix
  mit `0` hinaus), und verbindet sich unter dem neuen neu — ohne Neustart.
  Auch `mqtt=0` wirkt jetzt sofort; bisher sendete der Dienst weiter.
* `preupgrade.sh` legt als Erstes die Marke
  `data/plugins/apc_ups_ng.upgrade_laeuft` an. Solange sie jünger als eine
  Stunde ist, startet der Wächter nichts; eine ältere oder unlesbare Marke
  gilt nicht. `postupgrade.sh` entfernt sie am Ende der Installation und
  **startet den Dienst sofort** über den Wächter — bisher lief nach einem
  Update bis zu fünf Minuten lang kein Dienst. Ist das Plugin ausgeschaltet
  (`enabled=0`), bleibt der Dienst aus. `uninstall` räumt die Marke weg.
* Ein Dienst **ohne PID-Datei** wird jetzt erkannt: `preupgrade.sh`,
  `postupgrade.sh` und `uninstall` beenden ihn, der Wächter startet neben ihm
  keinen zweiten. Erkannt wird er nur an der eigenen Befehlszeile (Python mit
  genau diesem Skript) und am Benutzer des Dienstes — ein Editor mit der Datei
  offen wird nie getroffen. Bisher liefen in diesem Fall nach dem Update zwei
  Dienste.

Dazu: `postinstall.sh` fällt wie die übrigen Hakenskripte auf das fünfte
Argument zurück, wenn die Umgebung leer ist. Ohne das zeigte der
Protokollordner auf `/apc_ups_ng`; die Protokolldatei entstand nicht, und die
Python-Dateien wurden nicht ausführbar gesetzt.

Gemessen in WSL, nicht am Gerät: `Pruefung-APC-UPS-1.2.10/` (elf Fälle, 94
Prüfzeilen; 1.2.10 vor der Änderung 47 rot, danach 0), jede Korrektur einzeln
zurückgebaut und dabei rot geworden.

### Nachtrag 1.2.10 — Lebenszeichen, verwaiste Dienste, fremde Prozessnummern

**Das Lebenszeichen ging zurückbehalten hinaus.** `<Präfix>/service/online`
und `<Präfix>/timestamp` waren bis 1.2.9 retained, ebenso der Last Will. Der
Hausstandard verlangt das Gegenteil: Zustände retained, Messwerte mit
Zeitbezug nicht, **das Lebenszeichen nie** — zurückbehalten zeigt es auch dann
noch „lebt“, wenn der Dienst seit Tagen steht, und ein Zeitstempel, der selbst
im Broker liegen bleibt, kann nicht mehr beantworten, wie frisch ein Wert ist.
Beide Themen sind jetzt flüchtig, der Last Will ebenfalls; damit sind 22 der
38 Themen retained statt 24. Unverändert retained bleibt `valid`: das ist ein
Zustand der Quelle (hat `apcaccess` brauchbare Werte geliefert?) in derselben
Klasse wie `comm_lost`, kein Lebenszeichen. Was sich dadurch in Loxone ändert:
nach einem Neustart von Broker oder Gateway stehen `service_online` und
`timestamp` nicht mehr sofort an, sondern mit dem nächsten Abfragetakt (ab
Werk 30 Sekunden). Genau das ist der Zweck — ein Lebenszeichen, das sofort
anliegt, ohne dass jemand es geschickt hat, ist keines.

**Wer von 1.2.9 oder früher kommt, hat die alten Werte noch im Broker
stehen.** Ein zurückbehaltenes Thema verschwindet nicht dadurch, dass niemand
mehr retained sendet. Der Dienst löscht deshalb beim ersten Verbindungsaufbau
nach dem Update beide Themen **einmal** mit leerer Nutzlast und `retain` — so
löscht ein Broker ein zurückbehaltenes Thema — und schickt den gültigen Wert
unmittelbar hinterher; das MQTT-Gateway reicht eine leere Nutzlast sonst als
leeren Wert an den Miniserver weiter. Dass es nur einmal geschieht, merkt sich
`data/plugins/apc_ups_ng/retain_lebenszeichen_geraeumt`. Diese Datei überlebt
ein Upgrade absichtlich nicht: nach jedem Update wird noch einmal abgeräumt,
das kostet zwei Nachrichten und fängt ein zwischenzeitlich gewechseltes
Präfix mit ab. Der Reiter **Test** prüft die Regel seither selbst und
beanstandet jedes Lebenszeichen-Thema, das wieder retained geriete.

**Die Oberfläche startete neben einem verwaisten Dienst einen zweiten.**
`ap_dienst_pid()` kannte nur die PID-Datei und prüfte die Befehlszeile als
Teilzeichenkette. Fehlte die Datei, während der Dienst lief, sah „Speichern“
keinen Dienst und startete einen weiteren — die Dateisperre hängt an der
Datei und lässt den nächsten Start durch. Die Oberfläche sucht jetzt dieselben
Prozesse wie die Hakenskripte: argumentweise (Python mit genau diesem Skript
als erstem Argument) und beim Benutzer des Dienstes. „Speichern“ und „Dienst
neu starten“ beenden dabei **alle** eigenen Dienste, auch die ohne PID-Datei.

**Ein `kill` an eine Prozessnummer, die inzwischen einem anderen gehört.**
`preupgrade.sh`, `uninstall/uninstall` und die Oberfläche schickten das erste
Signal ungeprüft an die Zahl aus der PID-Datei; nur das harte Beenden danach
war abgesichert. Prozessnummern werden aber wiederverwendet. Geprüft wird
jetzt **vor** dem ersten Signal; gehört die Nummer einem fremden Vorgang,
wird nichts beendet, die Datei wird entfernt und das Installationsprotokoll
sagt es.

**Ein Brokerwechsel in `config/system/general.json` wirkte erst beim nächsten
Speichern.** Der Dienst beobachtete nur die Änderungszeit seiner eigenen
Konfiguration. Er beobachtet jetzt beide Dateien; ändern sich Broker, Port
oder Zugangsdaten, baut er die Verbindung neu auf, ohne neu zu starten. Eine
Berührung ohne inhaltliche Änderung lässt die Verbindung stehen.

**`uninstall` ließ die Zweitschrift liegen.** `preupgrade.sh` legt
`config/plugins/apc_ups_ng.backup.apc_ups_ng.cfg` neben den Konfigordner —
also außerhalb dessen, was LoxBerry beim Deinstallieren löscht. Sie trägt den
Formulartoken. Das Deinstallationsskript überschreibt die Datei jetzt, löscht
sie und meldet erst danach, was es vorgefunden hat. (Überschreiben ist auf
Speicherkarte und eMMC kein sicheres Löschen — der Flash-Controller
entscheidet, wohin geschrieben wird; es ist der Unterschied zwischen „steht
noch da“ und „muss man suchen“.)

Gemessen in WSL, nicht am Gerät: dieselben Prüfstände, um die Fälle
`oberflaeche`, `fremd_pid`, `retain` und `general_live` erweitert.

## Neu in 1.2.8

**Das Installationsprotokoll behauptete, einen Dienst angehalten zu haben, der
gar nicht lief.** Die Meldung „Laufender Dienst angehalten." hing allein an der
Existenz der PID-Datei — und eine liegengebliebene PID-Datei ist kein laufender
Dienst. Sie steht jetzt **innerhalb** der Lebendprüfung, die es darüber ohnehin
schon gab; lag die Datei nur herum, heißt es „Der Dienst lief nicht — es war
nichts anzuhalten."

**Am Verhalten ändert sich nichts** — es wird nichts anders beendet, nur anders
gemeldet.

Geeicht am Gerät (LoxBerry 4.0.0.15), in beide Richtungen, gegen einen
Wegwerfbaum mit einer nachweislich toten Prozessnummer: 1.2.7 meldete dort
„Laufender Dienst angehalten.", 1.2.8 meldet „Der Dienst lief nicht". Ohne
PID-Datei kommt in beiden Fassungen keine Zeile.

Dazu, aus einem früheren Durchgang und beides ohne Wirkung auf die
Anlage: die **Sprachdateien sind umgeordnet** (338 gegen 338 Schlüssel,
gleiche Werte, gleiche Dateigröße auf das Byte — nur die Reihenfolge folgt
jetzt dem Erzeuger; zeilenweise sortiert sind alt und neu identisch). Und
`index.php` liest `$_SERVER['REQUEST_METHOD']` jetzt mit `isset()`: auf der
Anlage setzt die SAPI den Schlüssel immer, ein Prüflauf über die
Kommandozeile nicht — dort meldete die Zeile unter PHP 7.4 einen Hinweis
und unter 8.4 eine Warnung.

## Neu in 1.2.6

**Der Dienst konnte sein Protokoll verlieren, ohne dass es auffiel.**

Am 06.09.2026 an einem laufenden LoxBerry gemessen — aufgefallen am
Heimkino-Plugin, das sieben Stunden lief und keine Protokolldatei hatte:
`log/plugins` liegt auf einer **Ramdisk** (`/dev/zram0`). Wird sie geleert,
ist die Datei fort — und ein `logging.FileHandler`, der sie beim Start
**einmal** geöffnet hat, schreibt bis zum nächsten Neustart in einen
gelöschten Inode. Es gibt keine Fehlermeldung; es gibt gar nichts.

Diese Fassung benutzt deshalb `logging.handlers.WatchedFileHandler`. Der
prüft bei jeder Zeile Gerätenummer und Inode und öffnet nötigenfalls neu; er
steht in der Standardbibliothek und ist für genau diesen Fall gebaut.

Auf dem Gerät geeicht, in beide Richtungen: mit dem alten Handler ist die
Zeile nach dem Löschen verloren, mit dem neuen steht sie in der wieder
angelegten Datei. Auf einem Windows-Arbeitsplatz lässt sich das nicht
messen — dort kann eine offene Datei gar nicht gelöscht werden.

Dieselbe Bauart hatten APC-UPS NG, BLE-Scanner NG, Heimkino und Ultraschall
Entfernung; alle vier sind am selben Tag nachgezogen worden. Über alle
Plugin-Ordner gezählt (06.09.2026) benutzen jetzt genau diese vier den
`WatchedFileHandler`.

**Eine fünfte Stelle ist offen und soll hier benannt sein, statt zu fehlen:**
Skoda Connect NG stand hier zunächst als Ausnahme mit der Begründung, ein Cron
starte das Programm bei jedem Lauf neu. Nachgemessen trifft das nicht zu: der
Cron ruft dort nur `waechter` und `wachzeichen`; der eigentliche Dienst läuft
dauerhaft (`bin/dienst.sh`, `nohup … &`). In diesem Zweig steht ein
`RotatingFileHandler` — der hält ebenfalls einen offenen Deskriptor und öffnet
nur bei seiner **eigenen** Größenrotation neu, nicht wenn die Datei unter ihm
verschwindet. Die Bauart ist dort also dieselbe, nur in anderem Gewand, und
noch nicht behoben.

**Weiter:** `ap_config_write()` rief `@mkdir()` auch dann, wenn das
Verzeichnis schon da war. Das `@` unterdrückt nur die Ausgabe — ein
gesetzter Fehlerbehandler sieht die Warnung trotzdem, und jeder
Prüfstand setzt einen (`rendern.py`, 06.09.2026). Jetzt erst `is_dir()`,
dann anlegen. Dazu ein umgeschriebenes Wort in der deutschen Oberfläche
berichtigt.


## Herkunft und Pflege

Grundlage ist das Plugin **APC-UPS** von **Christian Woerstenfeld**, Stand
2022.01.29, Apache-Lizenz 2.0
([Woersty/LoxBerry-Plugin-APC-UPS](https://github.com/Woersty/LoxBerry-Plugin-APC-UPS) ·
[LoxBerry-Wiki des Originals](https://wiki.loxberry.de/plugins/apc_ups/start)).
Die dort beschriebene Bedienung gilt für das Original, nicht für diese Fassung.

**Die urheberrechtliche Nennung bleibt bei ihm** und steht dort, wo die
Apache-Lizenz sie verlangt: in `NOTICE` (samt Liste der Änderungen nach
Abschnitt 4 b), hier im README, in der Hilfeseite und im Kopf beider
Python-Dateien.

**Nicht mehr in `plugin.cfg`** — und das ist Absicht. LoxBerry benutzt `[AUTHOR]
NAME` und `EMAIL` zusammen mit `[PLUGIN] NAME` als **Kennung** des Plugins, nicht
als Urhebervermerk. Bis 1.0.0 trug diese Fortführung deshalb die Kennung eines
fremden Plugins, zeigte mit `AUTOMATIC_UPDATES` aber auf ein anderes
Repository — eine Mischform, die LoxBerry nicht sauber auflösen kann. Und
Fehlerberichte wären beim Originalautor gelandet, der mit dieser Fassung nichts
zu tun hat.

**Maintainer dieser Fortführung:** [timanders22](https://github.com/timanders22).
Das Original ist seit dem 22.01.2022 ohne Commit — nach den Merkmalen des
LoxBerry-Wikis (Punkt „Schritt 1") gilt es als verwaist. Diese Fassung wird
hier gepflegt; Fehlermeldungen und Wünsche bitte als Issue in **diesem**
Repository, nicht beim ursprünglichen Autor.

## Version 1.2.1 — was gepackt wird, kommt auch an

**Diese Fassung ändert am Verhalten des Plugins nichts.** Für eine bestehende
Anlage ist sie byte-gleich mit 1.2.0 — gemessen gegen das *veröffentlichte*
Archiv von v1.2.0: von 35 Dateien unterscheiden sich vier, und das sind die
drei `.cfg` mit der neuen Nummer und die `.gitattributes` selbst. Wer 1.2.0
laufen hat, verpasst nichts.

Behoben ist etwas anderes: **eine Dauerfehlmeldung im eigenen Prüfwerkzeug.**

`Werkzeuge/fassungslage.py` vergleicht das veröffentlichte Archiv byteweise
mit dem Arbeitsordner. Für v1.2.0 meldete es *„DIESELBE NUMMER, VERSCHIEDENER
INHALT. Nummer erhoehen."* — die Meldung, für die es dieses Werkzeug gibt.
Nachgemessen war sie kein Befund:

| | |
|---|---|
| Dateien mit abweichendem **Inhalt** | **0** |
| Dateien mit abweichenden **Zeilenenden** | **5** |
| nur im Archiv | `.gitattributes` |

Die fünf waren deckungsgleich mit den fünf CRLF-Dateien des Ordners
(`plugin.cfg`, `release.cfg`, `prerelease.cfg`, `language_de.ini`,
`language_en.ini`).

**Die Ursache lag im Repository, nicht im Bauablauf.** Dort lag eine
`.gitattributes` mit `* text=auto` — die Vorgabe, die Visual Studio beim
Anlegen eines Repositories hinterlässt. Sie ist mit dem Fork des
Originalrepositories mitgewandert und lag **nur** dort: im Arbeitsordner gab
es sie nicht, also hat sie nie jemand gesehen. GitHub wendet sie an, wenn es
das Archiv zu einem Tag erzeugt; jede als Text erkannte Datei kommt mit LF
heraus, unabhängig davon, was eingecheckt wurde.

Belegt über vier Releases — v1.0.0, v1.1.0, v1.1.6, v1.2.0: in allen vieren
liegt die Datei, in allen vieren sind die fünf LF. **Seit jeher so, kein
Rückschritt.** Und nicht hauseigen: die Schwesterlinien Einspeisebremse,
Bewässerung und Intercom haben keine `.gitattributes` und liefern aus, was
gepackt wurde.

Geschadet hat es nichts — LoxBerry liest diese Dateien zeilenweise, und LF ist
das, was jedes Linux-Werkzeug erwartet. Gekostet hat es die Verlässlichkeit
einer Prüfung: *ein rotes Kreuz, das nichts bedeutet, ist schlimmer als keine
Prüfung.* Beim dritten Mal sieht man nicht mehr hin — und übersieht dann den
Fall, in dem wirklich der Inhalt abweicht.

### Was 1.2.1 tut

- **`.gitattributes` mit `* -text`** liegt jetzt im Plugin-Ordner und ersetzt
  damit die geerbte. `-text` heißt: git rechnet an keiner Datei herum, weder
  beim Einchecken noch beim Auschecken noch beim Erzeugen des Archivs.
- **Die fünf Dateien stehen auf LF** — also auf dem Stand, den sie beim
  Anwender seit v1.0.0 ohnehin haben. Deshalb ändert sich für bestehende
  Anlagen kein Byte.
- **Der Sprachdatei-Erzeuger schreibt LF** statt CRLF, und seine Wache ist
  mitgedreht: sie schlägt jetzt bei CRLF an. Ohne das hätte der nächste Lauf
  die Abweichung stillschweigend wiederhergestellt. Geeicht in beide
  Richtungen — richtig grün, zurückgebaut rot.

### Der Bezugspunkt für Zeilenenden ist das veröffentlichte Archiv

Die Lehre, die über diese Fassung hinausreicht: `zeilenenden_vergleichen.py`
gegen das lokal gepackte ZIP beantwortet die Frage *„habe ich beim Ändern
etwas verschoben?"* — nicht die Frage *„kommt beim Anwender an, was ich
meine"*. Zwischen dem eigenen ZIP und dem Archiv, das über das Auto-Update
ausgeliefert wird, liegt das Repository. Für die zweite Frage gibt es genau
einen Weg: das veröffentlichte Archiv herunterladen und byteweise
vergleichen.

## Version 1.2.0 — Befunde, Alarmstufe, fünfter Reiter

Diese Fassung entstand aus einer Zeile-für-Zeile-Durchsicht von 1.1.6 gegen die
Hausregeln. **Zwei der Befunde sind schwer**, und beide wurden am Nachbau
gemessen, nicht erschlossen:

**`bin/apc_common.py` rief `time.tzset()` auf, ohne `time` zu importieren.** Der
Aufruf stand in `try: … except AttributeError`; ein `NameError` läuft dort nicht
hinein. Auf jedem System mit `/etc/timezone` und ohne gesetztes `TZ` — also auf
jedem Debian — scheiterte damit schon der **Import** des Moduls, und mit ihm der
Dienst, die Einmalabfrage und der Knopf *Jetzt abfragen*. Gemessen an einem
Nachbau mit umgebogener Zeitzonendatei: 1.1.6 endet mit `NameError` und
Rückgabewert 1, 1.2.0 läuft durch.

**`bin/apc_notify.php` rief `lb_wurzel_ermitteln()` auf, bevor die Funktion
definiert war.** PHP zieht Funktionen aus einem `if`-Block nicht vor. Gemessen
mit leerem `LBHOMEDIR`: 1.1.6 endet mit *Call to undefined function* und
Rückgabewert 255, 1.2.0 mit der vorgesehenen Meldung und Rückgabewert 1.

### Neue Funktionen

- **`alarm_level` 0–3 und `shutdown_pending`.** Das Plugin liest die
  Abschaltschwellen aus apcupsd (`MBATTCHG`, `MINTIMEL`, `MAXTIME`) und meldet
  gestuft, wie eng es wird: 0 Netz, 1 Akku, 2 Vorwarnung, 3 apcupsd fährt
  herunter. Damit kann der Miniserver Verbraucher gestaffelt abwerfen. Liefert
  die USV keine Schwellen, bleibt es bei Stufe 1 — eine erfundene Schwelle wäre
  schlimmer als keine Stufung. Bei abgerissener Verbindung gibt es **keinen**
  Wert; eine 0 hieße dort „alles ruhig".
- **Neue Messgrößen:** `nominal_power`, `output_voltage`, `line_frequency`,
  `internal_temp`, `nominal_battery_volt`, `self_test_result`,
  `self_test_interval`, `status_flag`, `battery_age_months`, `timestamp`.
- **`battery_age_months`** rechnet das Akkualter aus `BATTDATE`. Ist das
  Datumsformat zweideutig (`05/06/19` — Tag oder Monat zuerst?), bleibt der Wert
  **leer**: ein falsches Akkualter stünde als Zahl in Loxone und sähe richtig
  aus.
- **Rohfeld-Durchreicher.** Ein Feld in der Oberfläche nimmt beliebige
  apcaccess-Feldnamen und veröffentlicht sie unter `<Präfix>/raw/<FELD>`. Ab
  Werk leer.
- **Ereignishistorie** mit Zeitstempel, im Reiter *Test* einsehbar.
- **`?selftest=1`** am XML-Endpunkt, und der Reiter *Test* ruft ihn wirklich auf.
- **Wächter** unter `cron/cron.05min`: stirbt der Dienst, lief er bis 1.1.6 bis
  zum nächsten Neustart nicht wieder an.
- **Fünfter Reiter *MQTT*** mit dem einzutragenden Abo. Eine Suche über das
  ganze Plugin 1.1.6 nach dem Abo-Thema ergab null Treffer — ohne diesen Eintrag
  im Gateway kommt am Miniserver nichts an.
- **Baustein-Liste** im Reiter *Einbindung in Loxone*, vierzehn Zeilen zum
  1:1-Nachbauen.
- **Selbstprüfung** im Reiter *Test*: siebzehn Zeilen mit Haken, Kreuz oder
  Punkt. Ein Punkt heißt „hier nicht beantwortbar" und zählt weder als bestanden
  noch als durchgefallen.

### Berichtigt

- **Zwei Themenlisten liefen auseinander.** Die PHP-Fassung kannte `data_valid`
  und `comm_lost`, die Python-Fassung nicht — und die Python-Fassung wurde von
  nichts aufgerufen. Massgeblich ist jetzt `bin/apc_themen.json`, das beide
  Sprachen lesen; der Reiter *Test* hält sie gegeneinander.
- **„Alle Themen sind retained" stand an sieben Stellen und war falsch.**
  Gemessen sind es 24 von 38. Für Messwerte ist Retain schädlich: wer sich nach
  einer Stunde neu verbindet, bekäme eine stundenalte Restlaufzeit serviert.
- **Der Kommentar einer Vorlage wird in Loxone zum Anzeigenamen.**
  `apcups_data_valid` trug dort einen Satz von 161 Zeichen. Die Beschriftungen
  stehen jetzt in den Sprachdateien und sind kurz.
- **Die Vorlage war der geerbte Stand von vor den Ergänzungen:** ohne
  `<Info templateType>`, ohne `HintText`, ohne `Unit`, mit `MinVal`/`MaxVal`
  pauschal auf ±2147483647. Sechs Textthemen bekamen einen Analogeingang, der
  dauerhaft 0 zeigt — sie bleiben jetzt draußen.
- **Der XML-Endpunkt überging die Host-Einstellung.** Wer eine entfernte USV
  eingestellt hatte, bekam über den alten Weg die Werte der örtlichen.
- **Jede Protokollzeile stand doppelt in der Datei**, und gekappt wurde nie —
  auf einer Ramdisk.
- **MQTT versuchte genau einmal zu verbinden.** Beim Hochfahren, wenn der Broker
  noch nicht antwortet, blieb es bis zum nächsten Speichern aus.
- **Das erste Ereignis nach einem Dienstneustart fiel unter den Tisch.**
- **Die Reiter wurden nur vom JavaScript geschaltet** — ohne Skript war die
  Seite leer, nicht etwa untereinander aufgeklappt.
- **Die Beanstandung zur E-Mail-Adresse erreichte den Anwender nie**, weil sie
  beim erfolgreichen Speichern unbedingt überschrieben wurde.
- **`data_valid` wurde in der Oberfläche nicht ausgewertet.** Bei abgezogenem
  USB-Kabel zeigte sie eine vollständig aussehende Werte-Tabelle.
- **Eine CSS-Eigenschaft steckte in einem Sprachschlüssel**, und zwei
  Sprachwerte begannen mit dem schließenden `>` eines `<input>`-Tags.
- **Die Formulare trugen kein Merkmal gegen fremde Absender.**
- **Der MQTT-Gateway wurde „ein eigenes Plugin" genannt** — er ist seit
  LoxBerry 3 Bestandteil des Systems.
- **Der Downloadname trug keine Anführungszeichen** und kein `VI_`.
- Der Speichern-Knopf war grün statt orange; die Überschrift im Reiter
  *Logdateien* hieß „Protokoll".

### Aktualisierungsfall

Die neuen Konfigurationsschlüssel fehlen in jeder bestehenden Anlage. Beide
Leser starten von den Vorgaben, ein fehlender Schlüssel ist also der
Vorgabewert; `rohfelder` ist ab Werk leer. Gemessen an einer alten
Konfiguration ohne die neuen Schlüssel: alte Werte bleiben, neue bekommen ihre
Vorgabe.

## Version 1.1.0 — eigene Kennung, eigener Name

Diese Fassung heißt **APC-UPS NG** und trägt eine **eigene Kennung**. Ordner und
interne Namen lauten `apc_ups_ng`, der Anzeigename ist *APC-UPS NG*.

**Warum überhaupt:** siehe oben unter *Herkunft und Pflege* — die alte Kennung
gehörte einem fremden Plugin.

**Warum zusätzlich ein neuer Ordner:** Kennung allein hätte gereicht, damit
LoxBerry beide auseinanderhält. Aber mehrere Dateien liegen in einem von allen
Plugins geteilten Bereich:

| Datei | vorher | jetzt |
|---|---|---|
| Zwischenstand | `/run/shm/apc_ups_status.json` | `/run/shm/apc_ups_ng_status.json` |
| Prozesskennung | `/run/shm/apc_ups.pid` | `/run/shm/apc_ups_ng.pid` |

Wären die geblieben, hätten sich Original und Fortführung bei paralleler
Installation **gegenseitig überschrieben** — der Dienst des einen hätte die
Prozesskennung des anderen gelesen. Die Umbenennung ist erst damit vollständig.
Mitgezogen wurden aus demselben Grund `apc_ups_ng.cfg`, `apc_ups_ng.log` und die
Namen der Loxone-Vorlagen.

**Was das für Sie bedeutet:**

* Wer **1.0.0 aus diesem Repository** hat: LoxBerry sieht 1.1.0 als neues
  Plugin. Einmal von Hand installieren, danach läuft das Auto-Update wieder von
  selbst. Die alte Installation lässt sich anschließend entfernen.
* Wer das **Original** hat: unverändert — beide können nebeneinander laufen,
  ohne sich zu stören. Genau dafür ist die Trennung da.
* **Loxone-Adressen ändern sich**, weil der Ordner im Pfad steht:
  aus `/plugins/apc_ups/…` wird `/plugins/apc_ups_ng/…`. Der Reiter *Einbindung
  in Loxone* zeigt die neuen Adressen und erzeugt die Vorlage passend dazu.

## Version 1.0.0 — LoxBerry 4 und Hausstandard

**Zur Versionsnummer:** Das Original zählte nach Datum. Hier beginnt die Zählung
neu bei `1.0.0`. Für `LoxBerry::System::plugin_version_compare` ist das
rechnerisch **älter** als `2021.05.14`, weil der Hauptstand als Zahl verglichen
wird und 1 kleiner ist als 2021.

Praktische Folge: Wer die Originalfassung installiert hat, bekommt diese hier
**nicht** als Update angeboten und muss sie einmal von Hand einspielen. Ab dann
greift das Auto-Update normal.

### Der Fehler, der auf LoxBerry 4 zuschlägt

Anders als bei anderen alten Plugins ist es hier nicht die Schnittstelle — die
stand schon auf 2.0. Es ist ein **fataler PHP-8-Fehler an der schlechtesten
denkbaren Stelle**.

In `webfrontend/html/index.php`, also genau der Seite, die Loxone abfragt, steht
in der Funktion `debug()` viermal:

```php
array_push($summary, $message);
```

`$summary` wird nirgends angelegt und steht auch nicht in der `global`-Liste der
Funktion. Unter PHP 7 war das eine Warnung. Unter PHP 8 ist es ein **fataler
TypeError**:

```
array_push(): Argument #1 ($array) must be of type array, null given
```

Nachgemessen unter PHP 8.1 mit dem isolierten Originalcode. Erreicht wird die
Stelle nur bei Loglevel 1 bis 4 — also **genau dann, wenn ein Fehler gemeldet
werden soll**. Solange alles gutgeht, läuft die Seite; fällt die
USV-Kommunikation aus, stirbt sie, statt die vorgesehene Fehler-XML zu liefern.

Zur Dringlichkeit: LoxBerry 3.0.0 bis 4.0 fahren PHP **7.4** - dort ist es noch
eine Verwarnung. Zum Fehler wird es mit Debian 13 („Trixie“), wo LoxBerry auf
PHP 8 wechselt. Der Fehler ist also nicht von heute, sondern von uebermorgen -
behoben ist er trotzdem, weil er sonst genau dann zuschlaegt, wenn niemand mehr
daran denkt.

### Weitere Befunde

- **Zwei von drei Abhängigkeiten sind tot.** `dpkg/apt` verlangte
  `apcupsd sendemail policykit-1`. `sendemail` wird nirgends benutzt — die Mails
  gehen über `/usr/sbin/sendmail`, ein anderes Programm. `policykit-1` kommt im
  ganzen Plugin nicht vor und ist auf neueren Debian-Fassungen durch `polkitd`
  abgelöst. Beide sind entfallen.
- **Alle drei standen auf einer Zeile**, obwohl die Datei ein Paket je Zeile
  erwartet.
- **`plugin.cfg` sagte `VERSION=2021.05.14`**, obwohl der letzte Tag
  `2022.01.29` heißt — die Datei wurde beim Release nicht mitgezogen.
- **Der Daemon griff tief ins System:** er löschte Dateien in `/etc/apcupsd` und
  ersetzte sie durch Symlinks in den Plugin-Ordner, schrieb mit `sed` in
  `/etc/init.d/apcupsd` und `/etc/default/apcupsd` und rief
  `/etc/init.d/apcupsd restart` auf. Auf einem systemd-System ist das weder nötig
  noch harmlos: geht die Deinstallation schief, bleibt apcupsd mit toten Symlinks
  zurück.
- **`uninstall` rief `apt-get remove` ohne `-y` auf** und hätte auf eine
  Rückfrage gewartet, die niemand beantworten kann.
- **`/sbin/apcaccess` war fest verdrahtet.** Je nach Debian-Fassung liegt das
  Programm woanders.

### Was diese Fassung anders macht

**Messung** — ein durchlaufender Dienst in Python 3 fragt `apcaccess` im
einstellbaren Takt ab, statt bei jedem Seitenaufruf. `apcaccess` wird gesucht
statt an einem festen Pfad erwartet. Aus Auslastung und Nennleistung wird
zusätzlich die geschätzte Last in Watt berechnet.

**Meldewege** — **MQTT** als Regelweg. (Die Zahl der Themen und welche davon retained sind, steht in der Tabelle weiter unten; sie wird aus `bin/apc_themen.json` erzeugt.) Beim Wechsel
zwischen Netz- und Akkubetrieb zusätzlich eine LoxBerry-Benachrichtigung und auf
Wunsch eine E-Mail. Die Ereigniserkennung sitzt jetzt im Dienst und nicht mehr in
Ereignisskripten, die apcupsd aufrufen musste.

**Der alte XML-Weg bleibt.** Die Seite unter `webfrontend/html/index.php` liefert
dieselbe Struktur wie bisher — wer sie schon in Loxone eingebunden hat, muss
nichts ändern. Sie ist nur PHP-8-fest gemacht und erzeugt kein ungültiges XML
mehr, wenn `apcaccess` eine unerwartete Zeile liefert.

**Oberfläche** — neu als `webfrontend/htmlauth/index.php` im Hausstandard mit
Reitern. Seit 1.2.0 sind es fünf, seit 1.2.39 sechs: *Einstellungen*, *Schaubild*, *MQTT*,
*Einbindung in Loxone*, *Test*, *Logdateien*.
Zweisprachig, Deutsch und Englisch. Die Perl-CGI-Oberfläche mit `HTML::Template` und zwei
Sprachdateien ist entfallen. Der Reiter *Test* prüft apcupsd, zeigt die Rohdaten
und kann eine Testbenachrichtigung ablegen.

**Installation** — `dpkg/apt` nur noch mit `apcupsd` und `python3-paho-mqtt`.
Eine Systemdatei ändert das Plugin nicht: der Versuch, in `/etc/default/apcupsd`
`ISCONFIGURED=yes` zu setzen, scheitert als `loxberry`, und das Protokoll sagt
es. Das bleibt ohne Folgen – apcupsd startet über systemd, und dessen Unit liest
die Datei nicht (am Gerät gemessen: `ISCONFIGURED=no`, und apcupsd läuft). Der
Dienst läuft als `loxberry`, nicht als `root`.

## MQTT-Themen

Diese Tabelle ist aus `bin/apc_themen.json` erzeugt - derselben Datei,
aus der Dienst und Oberfläche lesen. Eine von Hand geführte zweite Liste
lief bis 1.1.6 auseinander.

| Thema | Art | Einheit | retained | Bedeutung |
|---|---|---|---|---|
| `<Präfix>/status` | text | — | ja | Zustandstext der USV |
| `<Präfix>/data_valid` | digital | — | ja | Werte brauchbar |
| `<Präfix>/comm_lost` | digital | — | ja | Verbindung abgerissen |
| `<Präfix>/on_line` | digital | — | ja | Netzbetrieb |
| `<Präfix>/on_battery` | digital | — | ja | Akkubetrieb |
| `<Präfix>/alarm_level` | analog | — | ja | Alarmstufe 0-3 |
| `<Präfix>/shutdown_pending` | digital | — | ja | Abschaltung steht bevor |
| `<Präfix>/battery_charge` | analog | % | nein | Akkuladung |
| `<Präfix>/time_left` | analog | min | nein | Restlaufzeit |
| `<Präfix>/line_voltage` | analog | V | nein | Netzspannung |
| `<Präfix>/output_voltage` | analog | V | nein | Ausgangsspannung |
| `<Präfix>/line_frequency` | analog | Hz | nein | Netzfrequenz |
| `<Präfix>/load_percent` | analog | % | nein | Auslastung |
| `<Präfix>/load_watt` | analog | W | nein | Last geschätzt |
| `<Präfix>/nominal_power` | analog | W | ja | Nennleistung |
| `<Präfix>/battery_voltage` | analog | V | nein | Akkuspannung |
| `<Präfix>/nominal_battery_volt` | analog | V | ja | Akku-Nennspannung |
| `<Präfix>/internal_temp` | analog | °C | nein | Innentemperatur |
| `<Präfix>/replace_battery` | digital | — | ja | Akkutausch fällig |
| `<Präfix>/battery_age_months` | analog | Mon | nein | Akkualter |
| `<Präfix>/self_test_result` | text | — | ja | Letzter Selbsttest |
| `<Präfix>/self_test_interval` | text | — | ja | Selbsttest-Abstand |
| `<Präfix>/time_on_battery` | analog | s | nein | Zeit im Akkubetrieb |
| `<Präfix>/cumulative_on_battery` | analog | s | nein | Akkubetrieb insgesamt |
| `<Präfix>/transfers` | analog | — | nein | Umschaltungen |
| `<Präfix>/last_transfer` | text | — | nein | Grund der letzten Umschaltung |
| `<Präfix>/shutdown_charge` | analog | % | ja | Abschaltschwelle Ladung |
| `<Präfix>/shutdown_minutes` | analog | min | ja | Abschaltschwelle Restzeit |
| `<Präfix>/shutdown_timeout` | analog | s | ja | Abschaltschwelle Zeitlimit |
| `<Präfix>/status_flag` | text | — | ja | Statusbits roh |
| `<Präfix>/model` | text | — | ja | Modell |
| `<Präfix>/serial` | text | — | ja | Seriennummer |
| `<Präfix>/battery_date` | text | — | ja | Akku eingebaut am |
| `<Präfix>/timestamp` | analog | s | nein | Zeitpunkt der Messung |
| `<Präfix>/valid` | digital | — | nein | Letzte Abfrage brauchbar |
| `<Präfix>/service/online` | digital | — | nein | Dienst läuft |
| `<Präfix>/event` | text | — | ja | Letztes Ereignis |
| `<Präfix>/last_error` | text | — | nein | Letzte Fehlermeldung |

Voreingestelltes Präfix: `apcups`. **Nicht alle Themen sind retained** — 20 von 38 sind es. Zustände bleiben im Broker liegen,
Messwerte nicht: wer sich nach einer Stunde neu verbindet, bekäme sonst
eine stundenalte Restlaufzeit serviert und hielte sie für aktuell. Wie
frisch ein Wert ist, sagt `<Präfix>/timestamp`.

Die Bausteine der zwei Baustein-Listen aus dem Reiter *Einbindung in Loxone* stehen fertig verbunden
auf den Seiten „APC-UPS NG“ und „APC-UPS NG Akku und Netz“ im [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt),
einer gemeinsamen Projektdatei mit allen Plugin-Seiten und Vorlagen.

## Notabschaltung

Ob und wann der LoxBerry bei leerem Akku heruntergefahren wird, entscheidet
**apcupsd**, nicht dieses Plugin. Die Schwellen stehen in
`/etc/apcupsd/apcupsd.conf` unter `BATTERYLEVEL`, `MINUTES` und `TIMEOUT`. Das
ist bewusst nicht in die Oberfläche geholt: es ist eine Systemdatei, die apcupsd
selbst verwaltet.

## Stand der Prüfung

**132 Messungen und 3 Gegenproben**, alle Zahlen aus den Ausgaben gezählt.
Die Prüfstände liegen unter `Pruefung-APC-UPS-1.2.0/`; ihre README nennt den
Aufruf und die Grenzen jedes einzelnen.

| Prüfstand | Fälle | Was er misst |
|---|---|---|
| `pruefe_common.py` | 58 | Themenliste gegen die Berechnung, Batteriealter samt zweideutigem Fall, jede Alarmstufe einzeln, die neuen Messgrößen, STATFLAG, Rohfelder, Aktualisierungsfall, Log-Kappung, Ereignisliste |
| `gegenprobe.py` | 3 | baut je eine Korrektur zurück und prüft, dass es **rot** wird |
| `seitenlauf.py` | 13 | jeder Reiter serverseitig geöffnet, unter PHP 7.4 **und** 8.4, dazu ein erfundener `form`-Wert |
| `postlauf.py` | 34 | beide Speicher-Handler gegeneinander, ungültige Eingaben, das Formularmerkmal, die Vorlagen, die lesenden Testknöpfe |
| `dienstlauf.py` | 27 | ein Dienstlauf über Netz → Akku → knapp → Abschaltung → Netz → Verbindung weg |

Dazu die Hauswerkzeuge: `hausstandard_pruefen.py` (alle elf Spalten),
`sprachschluessel_pruefen.py`, `umschrift_pruefen.py`, `ini_pruefen.py`
(alle drei Lesemodi liefern dasselbe), `formularpruefung.py`,
`sprachdatei_lesbar.py`, `installationslage_pruefen.py`,
`zeilenenden_vergleichen.py` gegen das Archiv von 1.1.6 (0 Dateien
angeglichen — kein Zeilenende hat sich verschoben), und `php -l` gegen
**beide** Fassungen 7.4 und 8.4.

Beide schweren Befunde sind am Nachbau gemessen, nicht erschlossen: die alte
Fassung wird rot, die neue grün, unter derselben Bedingung.

**Der Dienstlauf hat dabei einen dritten Fehler gefunden**, der beim Lesen
unauffällig war: `ereignis()` verglich den vorherigen Zustand auf *Gleichheit*
mit `ONBATT`, `LOWBATT`, `SHUTTING`. apcupsd meldet aber zusammengesetzte
Zustände wie `ONBATT LOWBATT` — genau dann, wenn es ernst wird. Aus „Netz
wieder da" wurde dadurch die nichtssagende Meldung „Zustand geändert".

### Was ausdrücklich NICHT geprüft ist

- **Der Betrieb an einer echten USV.** Es stand keine zur Verfügung; alle
  Messungen laufen gegen eine Attrappe im Format von `apcaccess`.
- **Die Einmal-Sperre des Dienstes.** `fcntl` gibt es auf dem Prüfrechner
  nicht.
- **Der Endpunkt über einen Webserver.** Die Prüfzeile im Reiter *Test* meldet
  hier „keine Antwort" — ein Hinweis, kein Kreuz.
- **Ob Loxone Config die erzeugten Vorlagen annimmt.** Gemessen sind
  Wohlgeformtheit, Attributreihenfolge, Zeilenenden, Tabulatoren, `Unit`,
  `Info`-Element und die Grenzen.
- **Ob `TZ` auf einem konkreten LoxBerry gesetzt ist.** Davon hängt ab, ob der
  Zeitzonen-Befund dort schon zugeschlagen hat; `env | grep ^TZ` beantwortet es
  in einer Sekunde.

## Installation

Über *Plugin-Verwaltung → Plugin installieren* das ZIP oder die Release-Adresse
angeben. Danach im Reiter *Test* mit *Jetzt abfragen* prüfen, ob die USV
antwortet. Kommt dort nichts, hilft *apcupsd prüfen* weiter — meistens ist die
USV nicht per USB erkannt, oder in `/etc/apcupsd/apcupsd.conf` steht bei
`UPSTYPE usb` noch ein `DEVICE` (Debian liefert `/dev/ttyS0` vor; für USB bleibt
es leer). `ISCONFIGURED` spielt auf dem LoxBerry keine Rolle.

## Aufgeräumt

- **`bin/__pycache__` mit drei `.pyc`-Dateien** aus einem Python-3.10-Lauf lagen
  im Paket. Auf dem Zielsystem passen sie zur dort vorhandenen Python-Fassung
  nicht zwangsläufig, und gebraucht werden sie ohnehin nicht — Python legt sie
  bei Bedarf selbst an. Entfernt; eine `.gitignore` verhindert die Wiederkehr.
- **Tote Vorlagenvariablen.** `postinstall.sh`, `preupgrade.sh` und
  `postupgrade.sh` wiesen zusammen **31** Variablen der LoxBerry-Vorlage zu, die
  nirgends gelesen wurden (`COMMAND`, `PTEMPDIR`, `PVERSION`, `PCGI`, `PHTML`,
  `PTEMPL`, `PDATA`, `PSBIN`, `PBIN` …). Entfernt; danach gegengeprüft, dass
  keine benutzte Variable ohne Zuweisung übrig ist.

### Ein Fehler im Deinstallationsskript

`uninstall/uninstall` suchte die PID-Datei an zwei Orten:

```
for PIDF in /run/shm/apc_ups_ng.pid "$LBPLOG/$PDIR/apc_ups_ng.pid"; do
```

`$PDIR` wurde in diesem Skript aber **nie zugewiesen** — der zweite Pfad wurde
damit zu `$LBPLOG//apc_ups_ng.pid` und traf nie etwas. Aufgefallen ist das nicht,
weil der erste Pfad im Normalfall zutrifft: `apc_service.py` legt die PID-Datei
unter `/run/shm` ab, solange es dieses Verzeichnis gibt. Nur wenn es das *nicht*
gibt — und genau dafür war der zweite Pfad gedacht — lief das Beenden ins Leere.
`$PDIR` wird jetzt aus dem dritten Argument gesetzt.

Beim harten Beenden wird zusätzlich **argumentweise** gegengeprüft statt per
Teilzeichenkette: Prozessnummern werden wiederverwendet, und ein `kill -9` an
den Falschen ist nicht rückgängig zu machen.

### Rückstände einer früheren Textumstellung

Elf deutsche Texte standen fest in `index.php`, obwohl es Sprachschlüssel dafür
gab oder geben sollte — auf Englisch erschienen sie deutsch: `Netzausfall`,
`noch rund … Minuten`, `Last … W`, `zuletzt:`, `Austausch fällig`,
`Jetzt abfragen` (zweimal), `· neueste Zeile zuerst`, der Satz über die fehlende
Protokolldatei sowie drei Meldungstexte beim Speichern.

Zwei Schlüssel waren dabei aus einem maschinellen Durchlauf **zusammengeklebt**:

- `STAND_VOR_2 = "&nbsp;% · Stand vor"` — das Prozentzeichen des vorangehenden
  Satzes klebte am Anfang; der saubere `STAND_VOR` existierte daneben,
- `NEUESTE_ZEILE_ZUERST_NOCH_KEINE_PR` enthielt **zwei** unabhängige Sätze in
  einem Wert.

Beide sind durch sauber getrennte Schlüssel ersetzt und alle elf Stellen
angeschlossen. 144 Schlüssel je Sprachdatei, deckungsgleich, keiner fehlt.

*Nicht* angetastet: `ALLGEMEIN.JA/NEIN/SPEICHERN` und `REITER.MQTT` sind
tatsächlich unbenutzt, kosten aber nichts und bleiben als Reserve stehen.

