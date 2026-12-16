# Fachabnahme am laufenden System – zweiter Durchgang (17.12.2026, Stand `c146f7a`)

Prüfer: unabhängige Abnahme. Der Prüfer hat den Code nicht gebaut. Gewertet wird nur, was im laufenden System beobachtet wurde. `docs/fragenkatalog.md` und die Tests zählen nicht als Beleg. Code wurde nur gelesen, um eine beobachtete Abweichung einzuordnen.

**Kundenziel:** „Alle Fragestellungen rund um Marketing, Vertrieb und Customer Service in der Application abbilden – von der Kampagne (neue Adressen einstellen, Workflow designen) bis Vertragsabschluss und Kundenpflege.“

## Gesamturteil

**Das Kundenziel ist fachlich erreicht.** Der Kundenweg läuft in einem Durchgang vollständig durch, von den importierten Adressen bis zur NPS-Umfrage und zur Kundenpflege-Aufgabe. Alle 20 Stationen haben funktioniert.

- Die beiden schweren Lücken der vorigen Abnahme sind im Laufbetrieb geschlossen:
  - **L1:** Der Angebotswert landet jetzt in der Chance, auch bei mehreren Versionen.
  - **L2:** Termine und Anrufe lassen sich planen.
- Ebenfalls geschlossen:
  - Online-Annahme von Angeboten
  - 1:1-Mail aus dem CRM
  - Neuberechnung des Scorings bei Änderungen
  - Kunde-360 mit Angeboten, Aufträgen, Projekten und Kundenwert
  - einstellbare Tage für die Kundenpflege
  - Kündigungsquote
  - Export in Euro, auch für Angebote und Aufträge
  - Dublettenwarnung beim Anlegen
- Was bleibt, sind Grenzen und kleinere Unschärfen:
  - drei bewusste Grenzen: Kundenportal, Kalenderabgleich, Öffnungsmessung
  - zwei Kennzahlenfehler: Kosten je Lead, Pipelinewert vor der Annahme
  - ein paar Komfortlücken

| Bereich | Fragen | vollständig | teilweise | fehlt | Quote | vorher |
|---|---|---|---|---|---|---|
| Marketing | 18 | 15 | 2 | 1 | **89 %** | 86 % |
| Vertrieb | 19 | 17 | 2 | 0 | **95 %** | 79 % |
| Customer Service | 18 | 17 | 0 | 1 | **94 %** | 94 % |
| Kundenpflege/Verträge | 17 | 16 | 1 | 0 | **97 %** | 85 % |
| Bereichsübergreifend | 18 | 15 | 2 | 1 | **89 %** | 86 % |
| **Gesamt** | **90** | **80** | **7** | **3** | **93 %** | 86 % |

Die Quote rechnet wie bisher: vollständig = 1, teilweise = 0,5, fehlt = 0. Grundlage sind dieselben 90 Fragen wie in `2026-12-17-fachabnahme-laufzeit.md`, damit die Werte vergleichbar bleiben.

**Grenzen laut Fragenkatalog:** Sie zählen nur, wenn eine typische Frage dadurch unbeantwortbar wird. Das trifft auf genau drei zu:

| Frage | warum unbeantwortbar | Bew. |
|---|---|---|
| M17 „Wie viele haben die Mail geöffnet?“ | Es gibt keine Öffnungsmessung. Klickrate und Reaktionsrate sind ein guter Ersatz, beantworten die Frage aber nicht. | f |
| S14 „Kann der Kunde den Stand seines Tickets selbst sehen?“ | Es gibt keinen Kundenzugang. | f |
| B17 „Stehen meine CRM-Termine in Outlook/Google?“ | Es gibt keinen Abgleich und keine ICS-Datei. | f |

Diese Grenzen machen **keine** typische Frage unbeantwortbar:

- Rechnungen und Zahlungsstatus (gehört in die Buchhaltung)
- Angebots-PDF auf dem Server (Browserdruck reicht, dazu die Online-Annahme)
- E-Mail-Eingang als Webhook statt IMAP (Betriebsfrage, siehe Hinweis H1)
- Bounces von Hand
- App ohne Angebotspositionen

## Methode

- **Umgebung:**
  - Eigene Kopie `/tmp/fa`. Der Branch `crm-luecken` war im Hauptrepo bereits ausgecheckt, deshalb lief `git worktree add --detach /tmp/fa c146f7a`. Das ist derselbe Stand wie HEAD.
  - Frische SQLite-Datenbank, `migrate`, `seed --admin-email=qa@example.com`.
  - `dev:member` für `qa@example.com` (admin) in `tom-kyle-demo`.
  - Server `php -S 127.0.0.1:8097`.
- **Zugriff:**
  - Alle Aktionen liefen per `curl` mit Cookie-Jar und dem CSRF-Token aus dem jeweiligen Formular.
  - Öffentliche Seiten (`/f`, `/q`, `/r`, `/s`, `/u`, `/hilfe`) liefen mit einem eigenen Jar ohne Anmeldung.
  - Die API lief mit Bearer-Token.
- **Zwei Mandanten:**
  - **Testmandant `tom-kyle-demo`:** Rollenprüfung. Der Versand ist unterdrückt, nachgewiesen mit `outbound_messages.status = suppressed`, Grund „Testmandant – kein Versand“ (Angebot A-2026-003).
  - **Prüfmandant `fa-live`:** „Prüfung Seekontor Live GmbH“, kein Testmandant. Angelegt im laufenden System über die Betreiberoberfläche: `operator:create`, danach `POST /platform/tenants`. Dort lief der Ende-zu-Ende-Durchlauf.
    - Mail-Transport `log`: Es entstehen nur `.eml`-Dateien in `storage/mail`, insgesamt 12. **Keine Mail hat das System verlassen.**
    - Fantasieadressen `@mailfaenger-pruefung.de`, weil der Mailer `example.*` zu Recht blockiert.
- **Rollen:** Im Testmandanten wurden zusätzlich Personen angelegt:
  - `qa-consultant`, `qa-consultant2` (zweites Team „Vertrieb Süd“)
  - `qa-marketing`, `qa-service`, `qa-teamlead`, `qa-reader`
- **Zeitsimulation:** Diese Zeitpunkte wurden per Datenbankzugriff vorgezogen, danach lief `php bin/console tick`:
  - Wartezeit im Kampagnenablauf
  - Vertragsende (Verlängerung, Kündigung)
  - SLA-Frist
  - „ohne Kontakt seit X Tagen“ (Aktivitäten, Tickets und Mails der Firma zurückdatiert)

  Alles andere lief über Oberfläche, öffentliche Endpunkte oder API.

## Ende-zu-Ende-Durchlauf (Mandant `fa-live`, ein Durchgang)

| # | Station | Route / Aktion | Ergebnis (Beleg) |
|---|---|---|---|
| 1 | Adressen importieren | `POST /import` (CSV mit `;`, Herkunft „Messe Kiel 2026 Prüfung“) | 200, „3 neu angelegt 0 ergänzt 1 übersprungen 3 Einwilligungen“. Die Großschreibungs-Dublette `ANNA@…` wurde erkannt. Bernd mit „nein“ steht auf `email_consent=unknown`. Firma, Branche und Stadt sind gesetzt. |
| 2 | Zielgruppe | `POST /segments` (Branche = Logistik UND Einwilligung = erteilt) | 303 → `/segments/2`, „Vorschau: 2 Treffer in Ihrem Sichtbereich“ |
| 3 | Vorlage + Kampagne mit Ablauf | `POST /templates`, `POST /campaigns`, 5 × `POST /campaigns/2/steps`, `enroll`, `status=active` | Ablauf: E-Mail → Warten 1 Tag → Verzweigung „Geklickt → weiter, sonst beenden“ → Aufgabe „Anrufen: {{name}}“ → Status „Reagiert“. Budget 400 €, Ist-Kosten 300 €. |
| 4 | Versand | `tick` | `campaign_steps: 2`, `mail.sent: 2`. Betreff „Hallo Anna – Einladung zum Logistiktag“, Platzhalter ersetzt, Klick- und Abmeldelink angehängt. |
| 5 | Klick | `GET /r/{token}/0` | 302 → `https://example.com/logistiktag`. `/r/{token}/7` liefert 404, es gibt also keinen offenen Redirect. Anna steht auf `clicked`. |
| 6 | Verzweigung | Wartezeit vorgezogen, `tick` | Anna: `responded`, Aufgabe „Anrufen: Anna Anker“ fällig am 18.12. Clara (kein Klick): Ablauf beendet, `next_step_at=NULL`. |
| 7 | Lead über Webformular | `POST /forms` (Kampagne zugeordnet), öffentlich `POST /f/{token}`, Mail, `POST /f/confirm/{token}` | Erst nach der Bestätigung entsteht Lead 5 „Dampfer Logistik AG“: `email_consent=granted`, `campaign_id=2`, 45 Punkte, Bereich Vertrieb. Der Workflow legt die Aufgabe „Lead qualifizieren“ an, der Teilnehmer steht auf `registered`. |
| 8 | Lead-Ansicht | `GET /leads/5` | Zeigt jetzt „Quelle Webformular · Kampagne Logistiktag 2027“, „Punkte 45“, „Werbeeinwilligung erteilt“ samt Protokolleintrag „Double-Opt-In bestätigt“, dazu die Formulare „E-Mail schreiben“ und „Als geplanten Anruf/Termin vormerken“. |
| 9 | Termine planen | `POST /activities`: Meeting am 18.12. 14:00 **ohne** Haken, Anruf am 17.12. mit `plan=1`, Anruf ohne Datum | Meeting: `due_at` gesetzt, `done_at=NULL`. Geplanter Anruf: ebenso. Der Anruf ohne Datum ist als erledigt dokumentiert. Beide Termine erscheinen in `/tasks` und auf der Startseite unter „Nächste 7 Tage“. **L2 ist geschlossen.** |
| 10 | 1:1-Mail | `POST /mail/lead/5` | `outbound_messages` mit `is_marketing=0`, Status `sent`. Im Verlauf steht „E-Mail: Ihre Anfrage Lagerdigitalisierung“. |
| 11 | Qualifizieren + überführen | `POST /leads/5/status` (qualified), `POST /leads/5/convert` | → `/opportunities/6`. Kontakt Dora angelegt, Einwilligung übernommen (Protokoll „übernommen aus Lead“), `campaign_id=2`, Lebenszyklus `opportunity`. Die Chance hat **0,00 €**. |
| 12 | Angebot mit Positionen | Produkte anlegen, `POST /quotes` mit 3 Positionen (10 Beratungstage −10 %, 12 Monate Wartung, Reisekosten) | „Summe netto 17.150,00 €, zzgl. 19 % USt 3.258,50 €, Gesamtbetrag 20.408,50 €“. Die Chance bleibt bei **0,00 € Wert**, bis das Angebot angenommen ist (siehe N2). |
| 13 | Versand / Online-Ansicht | `POST /quotes/3/send`, `tick`, `GET /q/{token}` | Mail „Ihr Angebot A-2026-001 …“ mit Link, gültig bis 15.01.2027. Die öffentliche Seite zeigt Positionen und Summen und das Formular **„Angebot annehmen“** (Name, Bestätigung). |
| 14 | Online-Annahme durch den Kunden | `POST /q/{token}/accept` (Name „Dora Dampfer“) | 200 „Sie haben das Angebot A-2026-001 angenommen“. Ergebnis: Angebot `accepted`, **Chance 6 auf `amount_cents=1715000`**, Phase Gewonnen, Benachrichtigung „wurde online angenommen“, Verlaufseintrag mit Namen. Eine zweite Annahme liefert 404. **L1 und L3 sind geschlossen.** |
| 15 | Auftrag + Projekt | `POST /opportunities/6/order` | AU-2026-001 über 17.150,00 € (`quote_id=3`). Projekt mit 2 Übergabeaufgaben, Meilenstein angelegt und erledigt, Feedback 5/5. |
| 16 | Vertrag aus Auftrag | `GET /contracts/new?order_id=2`, `POST /contracts` | V-2026-001 Wartung 500 €/Monat mit automatischer Verlängerung um 12 Monate und 90 Tagen Kündigungsfrist. Anzeige „500,00 € MRR“, „Kündigung möglich bis 30.11.2026“. |
| 17 | Verlängerung | `tick`, danach Vertragsende vorgezogen | `renewal_due: 1`: Verlängerungschance über 6.000 €, Aufgabe „Verlängerungsgespräch“, Benachrichtigung. Danach `renewed: 1`, neues Ende 15.12.2027. |
| 18 | Kündigung | Zweiter Vertrag (Anker, 300 €/Monat), `POST /contracts/3/cancel`, Ende vorgezogen | `notice_given` → `ended: 1`, Status `cancelled`. Die Firma steht danach auf `customer_status=former`. |
| 19 | Ticket mit SLA | `POST /cases` (dringend, mit Vertrag), Antwort, interne Notiz | T-2026-001: Erstreaktion fällig nach 60 Minuten, Lösung nach 480 Minuten. Antwort-Mail „[T-2026-001] …“ verschickt, `first_responded_at` gesetzt. Die Notiz erzeugt keine Mail. |
| 20 | Zufriedenheit und Kundenpflege | Status „gelöst“, `tick`, `/s/{token}` Bewertung 4. NPS an Zielgruppe (`POST /segments/2/nps`), Antworten 3 und 10. Kundenpflege mit 30 Tagen. | `csat_score=4`. Bewertung 3 → Aufgabe „Rückruf: kritische Bewertung (3)“, Bericht „0 NPS (2 Antworten)“. Pflege-Workflow → „Kunde anrufen: Dampfer Logistik AG“. |

**Ergebnis:** Alle 20 Stationen laufen ohne Datenbankeingriff, abgesehen von den simulierten Zeiten. Die Wertkette ist jetzt durchgehend richtig: Angebot 17.150 €, Chance 17.150 €, Auftrag 17.150 €, „17.150,00 € gewonnen im Zeitraum“, „17.150,00 € Umsatz aus Kampagnen · 5.617 % ROI“. Zielerreichung „50.000,00 € · 34 %“.

## Ergebnisse je Bereich

Abkürzungen: **v** = vollständig, **t** = teilweise, **f** = fehlt. „live“ steht für `/t/fa-live`, „demo“ für `/t/tom-kyle-demo`. „(Vorabnahme)“ heißt: in diesem Durchgang nicht erneut ausgelöst, Bewertung aus der vorigen Abnahme übernommen, weil die betroffene Funktion laut Diff nicht geändert wurde.

### Marketing (18): 15 v · 2 t · 1 f → 89 % (vorher 86 %)

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| M1 | Adressen aus Excel/CSV | Station 1. Englische Kopfzeilen (`First Name;…;Consent`, „yes“) als Rolle marketing im Testmandanten: „1 neu angelegt … 1 Einwilligungen“. | v |
| M2 | Dubletten beim Import | Großschreibungs-Dublette übersprungen. Nebenbefund: Für die übersprungene Zeile entsteht trotzdem ein zweiter Eintrag im Einwilligungsprotokoll (`consent_log` 4 und 6 für Anna). | v |
| M3 | Einwilligung mit Herkunftsnachweis | `consent_log`: „granted · Import: Messe Kiel 2026 Prüfung“. Manuelle Erfassung mit Herkunft „Visitenkarte Messe, schriftlich“. | v |
| M4 | Zielgruppe nach Regeln | Station 2. UND/ODER, Firmenfelder, Punktzahl, Schlagwort. | v |
| M5 | Zielgruppe füllt Kampagne nach | Kampagne auf „automatisch aufnehmen“ gesetzt, neuer Kontakt Nina mit Einwilligung, `tick`: `campaign_auto_enroll: 1`, Nina `added_by=segment`, sofort Mail aus Schritt 1 | v |
| M6 | Vorlagen mit Platzhaltern | „Hallo Anna – Einladung …“. Bei Leads setzt `{{first_name}}` den vollen Namen ein („Hallo Dora Dampfer“), das ist kosmetisch. | v |
| M7 | Kampagnenablauf designen | Stationen 3 bis 6 | v |
| M8 | A/B-Test | (Vorabnahme) Variante B im E-Mail-Schritt vorhanden (`template_b_id`) | v |
| M9 | Klickmessung | Station 5 | v |
| M10 | Abmeldung und Sperrliste | `POST /u/{token}` 200 „Ihre Einwilligung wurde widerrufen“. Clara `revoked`, `suppressions` +1. Die Einzelmail an Clara wird danach abgelehnt: „An diese Person kann keine E-Mail gesendet werden …“. | v |
| M11 | Webformular mit Double-Opt-In → Lead | Station 7. Vor der Bestätigung gibt es keinen Lead. | v |
| M12 | Lead-Scoring konfigurierbar | Regel „Kontakt · position enthält CEO · +60“. **Bestandskontakt Bernd auf CEO geändert → Punktzahl 60, Lebenszyklus `mql`.** Neuer Kontakt Erik: ebenfalls 60. **L4 ist für das Scoring geschlossen.** | v |
| M13 | MQL-Übergabe | Workflow „Lebenszyklus geändert → neu = mql“ löst bei Bernd (Bearbeitung) und Erik (Anlage) aus: Aufgabe und Benachrichtigung. `{{name}}`/`{{score}}` liefern „MQL anrufen: Erik Ewer (60 Punkte)“, `{{title}}` bleibt beim Kontakt leer. **Rest:** Wer den Lebenszyklus von Hand auf „MQL“ setzt (Clara über Bearbeiten), löst den Workflow **nicht** aus. Kein Lauf in `workflow_runs`. | t |
| M14 | Kampagnenerfolg, ROI, Kosten je Lead | ROI richtig: „17.150,00 € Umsatz aus Kampagnen · 5.617 %“, also (17.150 − 300) / 300. **Falsch: „Kosten/Lead 150,00 €“** bei 1 Lead und 300 € Ist-Kosten. Ein überführter Kampagnen-Lead wird doppelt gezählt, einmal als `leads.campaign_id` und einmal als Teilnehmer `converted` (`src/Marketing/Campaigns.php:451`). | t |
| M15 | Veranstaltungen (Kapazität, Warteliste) | demo, Kampagne „Kiel Webinar“ mit Kapazität 1: 3 × angemeldet → 1 `registered`, 2 `waitlisted`, Anzeige „1 von 1 Plätzen · 2 auf der Warteliste“. Teilnehmer 7 ausgeschlossen → Teilnehmer 8 rückt automatisch auf `registered` nach. | v |
| M16 | Budget und Kosten | Budget, Ist-Kosten, erwarteter Umsatz, Anzeige der Kosten | v |
| M17 | Öffnungsrate | Bewusst keine Öffnungsmessung (E-017). Die Frage bleibt unbeantwortbar, Ersatz ist die Klickrate „33 %“. | f |
| M18 | Marketing-Berichte | live `reports?r=marketing`: Lead-Quellen „Webformular 1 · 1 · 100 % · 45“, Lebenszyklus, „Einwilligung erteilt 3 · unbekannt 1“ | v |

### Vertrieb (19): 17 v · 2 t · 0 f → 95 % (vorher 79 %)

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| V1 | Lead manuell erfassen | demo als consultant: `POST /leads` 303 → `/leads/6` | v |
| V2 | Leads automatisch zuweisen | Pro Bereich gibt es nur **eine** Standard-Zuständige. Die Einstellungen haben keine Rundum-Verteilung. Der Formular-Lead 5 und der Mail-Lead 7 bleiben „nicht zugewiesen“, weil im Bereich Vertrieb niemand hinterlegt ist. Unverändert gegenüber der Vorabnahme. | t |
| V3 | Lead qualifizieren | Die Lead-Ansicht zeigt jetzt Punkte, Kampagne und Einwilligung (Station 8). Status Kontaktiert/Qualifiziert/Disqualifiziert. Kriterien wie Budget und Zeitpunkt nur als Notiz oder eigenes Feld. Das reicht für die typische Frage „Ist der Lead reif?“. | v |
| V4 | Lead überführen mit Einwilligung | Station 11 | v |
| V5 | Dublettenschutz bei Überführung | (Vorabnahme) vorhandener Kontakt wird verknüpft | v |
| V6 | Pipeline-Board, Phasenwechsel, Konflikt | `GET /pipeline` 200 „Angebot 1 · 4.000,00 €“. `POST /opportunities/7/stage` mit veralteter Version liefert **409**. | v |
| V7 | Pipelines und Phasen pflegen | (Vorabnahme) `/settings/pipelines` | v |
| V8 | Gewichtete Pipeline und Prognose | Handangelegte Chance (4.000 €, 50 %, Jan. 2027) erscheint in der Prognose „2027-01 · 1 · 4.000,00 € · 2.000,00 €“. **Rest:** Eine Chance aus Lead-Überführung hat 0 €. Ihr laufendes Angebot über 17.150 € (Entwurf, versendet) erhöht den Pipelinewert erst bei der Annahme. Bis dahin meldet der Bericht diese Chance mit 0 €, sofern niemand den Betrag von Hand pflegt (Station 12). | t |
| V9 | Produktkatalog | `POST /products` (Einheit, 19 %, monatlich). Im Angebot auswählbar „Beratungstag (1.200,00 €)“, Preis wird übernommen. | v |
| V10 | Angebot mit Positionen, Rabatt, USt | Station 12 | v |
| V11 | Angebotsversionen | demo: Version 1 mit 3.000 €, Version 2 mit 2.700 € (−10 %). Die neue Version setzt das Angebot auf Entwurf zurück, danach „Als versendet markieren“. | v |
| V12 | Angebotsdokument und Versand | Station 13. Im Testmandanten unterdrückt: `suppressed`, „Testmandant – kein Versand“. Der Mailtext nennt nur „ansehen und ausdrucken“, nicht die Online-Annahme (kosmetisch). | v |
| V13 | Kunde nimmt online an | Station 14 | v |
| V14 | Annahme → gewonnen → Auftrag mit richtigem Wert | live: 17.150 € in Chance und Auftrag. demo: interne Annahme von Version 2 → **Chance 8 = 2.700 €** (nicht 3.000 €), Auftrag AU-2026-002 = 2.700 €. | v |
| V15 | Verlustgründe | `POST /opportunities/7/stage` (Verloren, „Preis zu hoch“). Bericht „Preis zu hoch: 1 (6.000,00 €)“. | v |
| V16 | Termine und Anrufe planen | Station 9 | v |
| V17 | Vertriebsziele | Ziel 50.000 € für 2026-12 → „Qa 17.150,00 € · 50.000,00 € · 34 %“ | v |
| V18 | Auftrag → Projekt mit Meilensteinen und Feedback | Station 15 | v |
| V19 | 1:1-E-Mail aus dem CRM | Station 10. Zusätzlich `POST /mail/contact/7` an Anna (nach Bewertung 3) `sent`. Beachtet Widerruf und Sperrliste (M10). | v |

### Customer Service (18): 17 v · 0 t · 1 f → 94 % (unverändert)

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| S1 | Ticket mit Kontakt, Firma, Vertrag | Station 19, Vertragsauswahl „V-2026-001 …“ | v |
| S2 | Ticket aus E-Mail-Eingang | Webhook-Adresse unter Einstellungen erzeugt. `POST /api/v1/inbound/fa-live/{secret}` „Fehler beim Export“ → `{"type":"case","id":6}`, Dora und Dampfer automatisch zugeordnet. Falsches Geheimnis liefert 404. | v |
| S3 | Ticket aus Webformular | (Vorabnahme) Formularziel „Tickets“ vorhanden | v |
| S4 | Zuordnung nach Stichwort | „Bitte um Angebot“ → `{"type":"lead","id":7}`, Bereich Vertrieb. „Fehler beim Export“ → Ticket, Bereich Kundenservice. | v |
| S5 | Kundenantwort landet im Ticket | „Re: [T-2026-001] …“ → `{"type":"case_message","id":4}`, Ticket wieder `open` | v |
| S6 | SLA nach Priorität | dringend 60/480, hoch 240/1440, normal 480/4320 Minuten, pflegbar | v |
| S7 | SLA in Geschäftszeiten | (Vorabnahme) Feld „1-5 08:00-17:00“ vorhanden | v |
| S8 | Eskalation bei SLA-Verletzung | Frist vorgezogen, `tick`: `sla_breaches: 1`, Benachrichtigung „SLA überschritten: T-2026-002 …“, Liste „SLA verletzt“. Nebenbefund: Die Kennzahl „Frist überschritten“ im Service-Bericht zählt nur überzogene **Lösungs**fristen und zeigte „0“, obwohl T-2026-002 die Erstreaktionsfrist verletzt hatte. | v |
| S9 | Antwort aus dem Ticket | Station 19. demo als service: Antwort, `first_responded_at` gesetzt | v |
| S10 | Interne Notiz | `kind=note`, keine Mail | v |
| S11 | Textbausteine | demo `/cases/5`: Auswahl „Textbaustein“ (Ahoi …) | v |
| S12 | Wissensvorschläge im Ticket | demo `/cases/5` „Segel gerissen“: „Passende Wissensartikel: Segelriss: Sofortmaßnahmen an Bord“ | v |
| S13 | Öffentliche Hilfe | `GET /hilfe/tom-kyle-demo` 200 | v |
| S14 | Kundenportal | nicht vorhanden (Grenze). Der Kunde sieht seine Tickets nicht. | f |
| S15 | Tickets zusammenführen | `POST /cases/6/merge` (T-2026-001) 303 → T-2026-002 `closed`, `merged_into_id=4` | v |
| S16 | Anhänge an Tickets | Upload `text/plain` an Ticket 4 303, Download 200 | v |
| S17 | Zufriedenheitsumfrage | Station 20, „4,0 / 5 Zufriedenheit (1)“ | v |
| S18 | Service-Berichte | Nach Bereich, Zuständigkeit (mit „SLA verletzt“), Alter, Priorität. Als Teamleitung: „nicht zugewiesen 3 · 2 · Qa-service 1 · 0“. | v |

### Kundenpflege und Verträge (17): 16 v · 1 t · 0 f → 97 % (vorher 85 %)

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| K1 | Vertrag mit Laufzeit, Frist, Intervall | Station 16 | v |
| K2 | Vertrag aus Auftrag | `contracts.order_id=2`, Anzeige „Auftrag AU-2026-001“ | v |
| K3 | Verlängerungserinnerung | Station 17 | v |
| K4 | Automatische Verlängerung | Station 17 | v |
| K5 | Kündigung zum Laufzeitende | Station 18 | v |
| K6 | Vertragsänderung nachvollziehbar | 500 € → 550 €: Vertragshistorie „geändert value_cents: 50000 → 55000“. Lesbar, aber mit technischem Feldnamen und Cent-Betrag. | v |
| K7 | Service mit Vertragsbezug | Vertragsseite listet „Service-Tickets zu diesem Vertrag“ | v |
| K8 | MRR/ARR | „500,00 € MRR · 6.000,00 € ARR“ | v |
| K9 | Kundenwert | Der Auftragsumsatz stimmt jetzt: „Dampfer Logistik AG · 1 · 17.150,00 € · 5.000,00 € · 22.150,00 €“. **Rest:** Das Angebot enthielt 12 Monate Wartung (6.000 €), der Wartungsvertrag aus demselben Auftrag zählt seine bisherigen Monate (5.000 €) noch einmal dazu. Wiederkehrende Positionen im Angebot und der Folgevertrag werden also doppelt gezählt. | t |
| K10 | Gefährdete Kunden, Abwanderung | **„Kündigungsquote 12 Mon. 50 %“**, „Abwanderung 1 Verträge … entgangener MRR 300,00 €“. Die gekündigte Firma wird `former` und erscheint deshalb nicht mehr unter „Gefährdete Kunden“. Das ist folgerichtig. | v |
| K11 | NPS an Zielgruppe | `POST /segments/2/nps`: „NPS-Umfrage an 2 Kontakte versendet. 0 übersprungen …“. Ergebnis „0 NPS (2 Antworten)“. | v |
| K12 | Unzufriedene zurückrufen | Bewertung 3 → „Rückruf: kritische Bewertung (3)“ | v |
| K13 | Projektfeedback | „5,0 / 5 Projektfeedback“ | v |
| K14 | Kunde seit X Tagen ohne Kontakt | Einstellung **`care_days` = 30 über die Oberfläche gespeichert**. Eigener Workflow „Kundenpflege“, Spuren der Firma auf 75 Tage zurückdatiert → `time_triggers: 1`, Aufgabe „Kunde anrufen: Dampfer Logistik AG“ | v |
| K15 | Kunde-360 | `/companies/9` zeigt jetzt „Geschäft mit diesem Kunden: 22.150,00 € Kundenwert · 17.150,00 € gewonnene Chancen · 5.000,00 € Vertragsumsatz · 500,00 € MRR“, außerdem **Angebote, Aufträge, Projekte**, Tickets, Verträge, Bewertungen und E-Mails | v |
| K16 | Folgegeschäft aus Projekt | (Vorabnahme) `POST /projects/{id}/followup`, Formular auf der Projektseite vorhanden | v |
| K17 | Lebenszyklus „Kunde“ bei Gewinn | Dora `customer`, Dampfer `customer_status=customer` | v |

### Bereichsübergreifend (18): 15 v · 2 t · 1 f → 89 % (vorher 86 %)

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| B1 | Rollen und Rechte | GET-Matrix demo (Auszug unten). Schreibversuch als reader: `POST /leads` → 403. | v |
| B2 | Mandanten- und Teamtrennung | consultant2 (Team „Vertrieb Süd“) bekommt für Chance, Angebot, Lead und Auftrag von consultant (Team Vertrieb) **404**. Die Suche „Brigg“ liefert 0 Treffer, Vertriebsbericht „0,00 € gewonnen“. consultant auf `/t/fa-live/…` → 404. | v |
| B3 | Globale Suche | `A-2026-001` → Angebot, `T-2026-002` → Ticket, `V-2026-001` → Vertrag und Verlängerungschance, „Dampfer“ → Firma, Kontakte, Lead, Chancen, Vertrag, Projekt. Nebenbefund: Die **Auftragsnummer `AU-2026-001` findet nichts.** | v |
| B4 | Listenexport | `/export/{contacts,companies,leads,opportunities,cases,contracts,quotes,orders}` 200. **Beträge in Euro** („17150,00“). Status in Angeboten und Aufträgen technisch (`accepted`, `open`). Projekte, Kampagnen und Aufgaben nur über Bericht-CSV. | v |
| B5 | Änderungsprotokoll | `/admin/audit` 200 (nur Administration) | v |
| B6 | Eigene Felder | Feldverwaltung vorhanden. In Zielgruppenregeln, Lead-Export (Kopfzeile ohne eigene Felder) und Berichtsbaukasten gibt es **keine eigenen Felder**. Die Seite sagt selbst: „erscheinen auf der Detailseite … und in der Datenschutzauskunft“. | t |
| B7 | Konfigurierbare Berichte | `/reports/builder` 200 für alle Rollen mit Berichtsrecht | v |
| B8 | Workflow-Editor | 27 Auslöser, 12 Aktionen. Eigene Regeln „MQL-Übergabe“ und „Kundenpflege“ wirksam. Bedingungsfelder heißen weiter technisch (`owner_user_id`, `_to`), die Scoring-Felder ebenfalls (`area_id`, `company_id`). | v |
| B9 | Benachrichtigungen | Online-Annahme, Verlängerung, SLA, MQL, dringendes Ticket | v |
| B10 | Dateien | Upload/Download Ticket. Upload-Formular an Lead, Chance, Angebot, Projekt und Firma. | v |
| B11 | DSGVO-Auskunft | `GET /privacy/contact/10/export` 200, JSON-Anhang mit Kontakten, Leads, 2 Einwilligungen, Kampagnen, 6 Nachrichten, 9 Aktivitäten, 2 Tickets, Chance, Bewertung und Formulareingabe. Nebenbefund: **Angebote samt Name der annehmenden Person** fehlen in der Auskunft. | v |
| B12 | DSGVO-Löschung | `POST /privacy/contact/12/anonymize` → „Gelöschte Person #12“, E-Mail leer | v |
| B13 | Dubletten | **Warnung beim Anlegen:** `DORA@…` → 422 „Mit dieser E-Mail-Adresse gibt es bereits einen Kontakt: Dora Dampfer …“, mit Option „trotzdem anlegen“. **Rest:** Gleicher Name mit anderer Adresse wird ohne Hinweis angelegt, und `/duplicates` meldet „Keine Dubletten gefunden“, weil bei Kontakten nur die E-Mail verglichen wird. | t |
| B14 | API / mobile Synchronisation | Token, `/me`, `/contacts`, `/quotes`, `/reports/sales`, `/reports/customers`, `/sync` 200. Als consultant nur Chancen im Sichtbereich. **Neuer Befund:** `/api/v1/me` liefert als `tenant.name` den Namen der Person („Qa“, „Qa-consultant“) statt des Mandanten. | v |
| B15 | Paralleles Bearbeiten | Chance 409, Ticketstatus 409 „Das Ticket wurde zwischenzeitlich geändert“ | v |
| B16 | Nutzer, Rollen, Teams | Team „Vertrieb Süd“ angelegt, Mitglied umgehängt (`POST /admin/members/8`). Einladung aus der Vorabnahme. | v |
| B17 | Kalenderanbindung | nicht vorhanden (Grenze) | f |
| B18 | Startseite / Arbeitsvorrat | „Überfällig · Heute · Nächste 7 Tage“ mit den geplanten Terminen, „Chancen ohne nächsten Schritt“, Arbeitsvorrat | v |

**Rollenmatrix (GET, demo):**

| Pfad | consultant | marketing | service | teamlead | reader |
|---|---|---|---|---|---|
| leads, opportunities, pipeline | 200 | 200 | 403 | 200 | 200 |
| quotes | 200 | 403 | 403 | 200 | 200 |
| orders, projects, contracts | 200 | 403 | 200 | 200 | 200 |
| campaigns | 200 | 200 | 403 | 200 | 200 |
| segments, templates, forms, import | 403 | 200 | 403 | 403 | 403 |
| cases | 200 | 403 | 200 | 200 | 200 |
| reports (alle Reiter, builder) | 200 | 200 | 200 | 200 | 403 |
| workflows, admin/members, admin/audit | 403 | 403 | 403 | 403 | 403 |
| export contacts / leads | 403 | 200 | 403 | 200 | 403 |
| export cases | 403 | 403 | 200 | 200 | 403 |

Die Berichte filtern nach Sichtbereich: service sieht im Vertriebsbericht „0,00 € offene Pipeline“, marketing „27.100,00 €“.

**Jede Rolle kann ihre Fragen beantworten:**

| Rolle | nachgewiesen |
|---|---|
| consultant | Lead → Chance → Angebot → Annahme → Auftrag |
| marketing | Import, Zielgruppe, Veranstaltung, Bericht |
| service | Ticket, Wissensvorschlag, Antwort, Bericht |
| teamlead | Zuweisung, Teamberichte |
| reader | nur lesen |

Einschränkungen:

- Workflows gestalten nur die Administration, nicht Marketing oder Teamleitung. Kampagnenabläufe kann Marketing selbst bauen.
- consultant darf die eigenen Leads nicht exportieren.

## Lücken nach Gewicht

1. **N1 – Kosten je Lead doppelt gezählt** (M14). Mittel, weil eine Marketing-Kennzahl falsch ist.
   - Beleg: live `reports?r=marketing` „Logistiktag 2027 · Leads 1 · Kosten/Lead 150,00 €“, bei 300 € Ist-Kosten.
   - Ursache: `($leads + $conv)` zählt den überführten Kampagnen-Lead zweimal (`src/Marketing/Campaigns.php:451`).
   - Folge: Die Kosten je Lead erscheinen umso niedriger, je erfolgreicher die Kampagne ist.
2. **N2 – Pipelinewert vor der Annahme** (V8, Rest von L1). Mittel.
   - Eine Chance aus Lead-Überführung startet mit 0 €.
   - Angebotsentwurf und Versand (17.150 €) ändern den Chancenwert nicht (Station 12/13: „0,00 € Wert“).
   - Folge: Pipeline, Prognose und „Nach Verantwortlichen · offen gewichtet“ sind bis zur Annahme zu niedrig.
   - Abhilfe: Betrag der aktuellen Angebotsversion übernehmen, solange die Chance offen ist.
3. **N3 – Kundenwert zählt Wiederkehrendes doppelt** (K9). Niedrig bis mittel.
   - Gewonnene Chance (inkl. 12 × 500 € Wartung) plus Vertragsumsatz desselben Wartungsvertrags ergibt „22.150,00 €“ statt 17.150 €.
   - Tritt auf, sobald wiederkehrende Positionen im Angebot stehen und daraus ein Vertrag entsteht. Den Vertrag aus dem Auftrag schlägt das System selbst vor.
4. **Grenzen, die eine typische Frage unbeantwortbar machen.** Bewusst so entschieden, mit Ausbaupfad.
   - **S14 Kundenportal:** Kunden können den Stand ihrer Tickets nicht selbst sehen. Teilersatz: Mails mit Ticketnummer.
   - **B17 Kalenderabgleich:** Geplante Termine gibt es nur im CRM, kein ICS-Export.
   - **M17 Öffnungsrate:** Datenschutzentscheidung E-017. Klickrate ist vorhanden.
5. **L4-Rest – Manueller MQL-Wechsel löst keinen Workflow aus** (M13). Niedrig bis mittel.
   - Wer den Lebenszyklus über „Bearbeiten“ auf `mql` setzt (Clara), löst den Auslöser „Lebenszyklus geändert“ nicht aus. Es gibt keinen Eintrag in `workflow_runs`.
   - Automatisch über das Scoring funktioniert es.
6. **L8-Rest – Komfortlücken.** Niedrig.
   - V2: keine Rundum-Verteilung von Leads. Ohne Standard-Zuständige bleiben Formular- und Mail-Leads unzugewiesen.
   - B6: eigene Felder nicht in Zielgruppen, Export und Berichtsbaukasten
   - B13: keine Dublettenerkennung über den Namen
   - B3: Auftragsnummer nicht suchbar
7. **Neue Kleinbefunde.** Niedrig.
   - `/api/v1/me` meldet als Mandantennamen den Personennamen. Die App würde einen falschen Mandanten anzeigen.
   - Service-Bericht: „Frist überschritten“ zählt keine verletzten Erstreaktionsfristen. Die Liste „SLA verletzt“ stimmt.
   - Die Ticket-Zuständigkeit lässt sich als Teamleitung an Personen außerhalb der eigenen Teams vergeben (T-2026-004 an `qa-consultant2`, Team „Vertrieb Süd“). Die Auswahlliste enthält auch die Rolle „Lesen“. Die Teamprüfung aus 6270927 greift nur für `owner_user_id`. Ob das gewollt ist, sollte Architektur/Sicherheit entscheiden. Der eigene Sichtbereich wird dadurch nicht erweitert.
   - Die DSGVO-Auskunft enthält keine Angebote bzw. Online-Annahmen (Name der annehmenden Person).
   - Der Import schreibt für übersprungene Dubletten-Zeilen zusätzliche Einträge ins Einwilligungsprotokoll.
   - Die Verlängerungsaufgabe hängt an der Firma, nicht an der Verlängerungschance (`opportunity_id` leer).
   - Kontakt nach der Überführung: „0 Punkte“, der Lead hatte 45.
   - Die Angebotsmail erwähnt die Online-Annahme nicht.
8. **L10 – Oberflächendetails, unverändert.** Niedrig.
   - Technische Schlüssel sichtbar: Lebenszyklus `subscriber`/`customer` auf der Kontaktseite, Bedingungs- und Scoring-Felder, `value_cents` in der Vertragshistorie, Status in CSV
   - SLA ohne Feiertage

**Hinweis H1 (Betrieb, unverändert):** Der E-Mail-Eingang braucht einen Weiterleitungsdienst Mail → JSON-Webhook. Vor dem Produktivbetrieb bei ALL-INKL klären.

## Abgleich mit der vorigen Abnahme

| Lücke vorher | Status heute | Beleg |
|---|---|---|
| L1 Angebotswert nicht in der Chance | **geschlossen** (Annahme). Rest bei offenen Angeboten → N2. | Station 14, demo Version 2 → 2.700 € |
| L2 Termine nicht planbar | **geschlossen** | Station 9 |
| L3 keine Online-Annahme | **geschlossen** | Station 14, Zweitannahme 404 |
| L4 Scoring/MQL nur beim Anlegen | **weitgehend geschlossen.** Rest: manueller Lebenszyklus-Wechsel | M12, M13 |
| L5 kein Kundenportal | **besteht** (Grenze) | S14 |
| L6 Kunde-360 unvollständig | **geschlossen** | K15 |
| L7 keine 1:1-Mail, kein Kalender, keine Öffnungen | 1:1-Mail **geschlossen**. Kalender und Öffnungen **bestehen** (Grenzen). | V19, B17, M17 |
| L8 Round-Robin | besteht | V2 |
| L8 Lead-Ansicht ohne Punkte/Kampagne/Einwilligung | **geschlossen** | Station 8 |
| L8 Pflege-Tage fest | **geschlossen** | K14 |
| L8 Kündigungsquote „–“ | **geschlossen** | K10 „50 %“ |
| L8 eigene Felder nicht filter- oder exportierbar | besteht | B6 |
| L8 Export in Cent, ohne Angebote/Aufträge | **geschlossen** | B4 |
| L8 keine Dublettenwarnung | **geschlossen** (E-Mail). Name besteht. | B13 |
| L9 E-Mail-Eingang über Weiterleitungsdienst | besteht (Betrieb) | H1 |
| L10 technische Schlüssel, SLA ohne Feiertage | besteht | – |
| **neu** | N1 Kosten je Lead, N3 Kundenwert doppelt, API-Mandantenname, SLA-Kennzahl, Ticket-Zuständigkeit teamfremd, Auskunft ohne Angebote | siehe oben |

## Bewertung des Kundenziels

| Teilziel | Ergebnis |
|---|---|
| Kampagne: Adressen einstellen, Zielgruppe, Workflow designen, Reaktion messen | **erreicht** |
| Vertrieb bis Vertragsabschluss | **erreicht**, prozessual und jetzt auch wertmäßig. Online-Annahme, Termine und 1:1-Mail sind da. |
| Customer Service | **erreicht**, bis auf das Kundenportal (Grenze) |
| Kundenpflege | **erreicht**: NPS, Rückruf, Pflege-Auslöser mit einstellbaren Tagen, Kunde-360, Kündigungsquote |

**Empfehlung:**

1. **Fachlich abnehmen.** Die Abdeckung liegt bei 93 %, ohne die drei bewussten Grenzen bei rund 97 %.
2. **Vor einem Release beheben,** beide sind klein und betreffen eine Kennzahl bzw. die App-Anzeige:
   - N1 (Kosten je Lead)
   - den API-Mandantennamen
3. **N2 als nächste Verbesserung einplanen** (Angebotsbetrag in offene Chance übernehmen), danach N3 und den manuellen MQL-Auslöser.
4. **Die Ticket-Zuständigkeit außerhalb des Teams** an Architektur/Sicherheit geben: gewollt oder Lücke.
5. **Kundenportal und Kalenderabgleich** als Ausbaustufen im Plan führen und den Kunden darauf hinweisen. Sie sind die einzigen Stellen, an denen eine typische Frage unbeantwortet bleibt.
