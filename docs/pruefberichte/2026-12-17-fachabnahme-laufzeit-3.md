# Fachabnahme am laufenden System – dritter Durchgang (17.12.2026, Stand `3865c45`)

Prüfer: unabhängige Abnahme. Der Prüfer hat den Code nicht gebaut. Gewertet wird nur, was im laufenden System beobachtet wurde. `docs/fragenkatalog.md` und die Tests zählen nicht als Beleg. Code wurde nur gelesen, um eine beobachtete Abweichung einzuordnen.

**Kundenziel:** „Alle Fragestellungen rund um Marketing, Vertrieb und Customer Service in der Application abbilden – von der Kampagne (neue Adressen einstellen, Workflow designen) bis Vertragsabschluss und Kundenpflege.“

## Gesamturteil

**Das Kundenziel ist erreicht.** Der Kundenweg lief erneut in einem Durchgang durch, mit 22 Stationen: von den importierten Adressen bis zu NPS und Kundenpflege-Aufgabe. Die Wertkette stimmt jetzt schon ab dem Angebotsversand.

Alle zwölf seit Abnahme 2 gemeldeten Lückenschlüsse wurden am laufenden System nachgeprüft. **Alle zwölf wirken.** Die Kleinbefunde aus Abnahme 2 sind ebenfalls behoben, soweit sie im Lückenschluss enthalten waren: API-Mandantenname, SLA-Kennzahl, Auskunft mit Angeboten und Ticket-Zuständigkeit im Team.

Damit bleibt **eine** typische Frage unbeantwortbar: die Öffnungsrate (M17). Das ist eine bewusste Datenschutzentscheidung (E-017). Die übrigen Befunde sind Unschärfen mit niedrigem Gewicht.

| Bereich | Fragen | vollständig | teilweise | fehlt | Quote | Abnahme 2 | Abnahme 1 |
|---|---|---|---|---|---|---|---|
| Marketing | 18 | 17 | 0 | 1 | **94 %** | 89 % | 86 % |
| Vertrieb | 19 | 19 | 0 | 0 | **100 %** | 95 % | 79 % |
| Customer Service | 18 | 18 | 0 | 0 | **100 %** | 94 % | 94 % |
| Kundenpflege/Verträge | 17 | 17 | 0 | 0 | **100 %** | 97 % | 85 % |
| Bereichsübergreifend | 18 | 18 | 0 | 0 | **100 %** | 89 % | 86 % |
| **Gesamt** | **90** | **89** | **0** | **1** | **99 %** (98,9 %) | 93 % | 86 % |

Die Quote rechnet wie bisher: vollständig = 1, teilweise = 0,5, fehlt = 0. Grundlage sind dieselben 90 Fragen wie in `2026-12-17-fachabnahme-laufzeit.md` und `…-2.md`.

**Grenzen nach E-025:** Ticketstatus per Link und Kalender-Abo beantworten die typischen Fragen S14 und B17. Beide wurden deshalb als vollständig gewertet. Die Einschränkungen sind unten genannt:

- **Ticketstatus:** keine Ticketübersicht für den Kunden, Link erst ab der ersten Antwort.
- **Kalender:** nur in eine Richtung.

Wer beide Grenzen strenger wertet (je „teilweise“), kommt auf **98 %**.

## Methode

- **Umgebung:**
  - Eigene Kopie: `git worktree add --detach /tmp/fa3 3865c45`
  - Frische SQLite-Datenbank: `migrate`, danach `seed --admin-email=qa@example.com`
  - `dev:member` für `qa@example.com` (admin) in `tom-kyle-demo`
  - `config/app.local.php` nur in der Kopie, mit `url` = `http://127.0.0.1:8096`, damit die Links in den Mails stimmen
  - Server: `php -S 127.0.0.1:8096`
  - Am Ende Server gestoppt und Worktree entfernt
- **Zugriff:**
  - Alle Aktionen per `curl` mit Cookie-Jar und dem CSRF-Token aus der jeweiligen Seite.
  - Öffentliche Seiten (`/f`, `/q`, `/r`, `/s`, `/ticket`, `/cal`) liefen mit eigenen Jars ohne Anmeldung.
  - Die API lief mit Bearer-Token.
- **Mandanten:**
  - **Prüfmandant `fa-live`:** „Prüfung Seekontor Live GmbH“, kein Testmandant. Angelegt im laufenden System mit `operator:create`, danach `POST /platform/tenants`. Hier lief der Ende-zu-Ende-Durchlauf.
    - Mail-Transport `log`, Fantasieadressen `@mailfaenger-pruefung.de`.
    - 16 `.eml`-Dateien in `storage/mail`. **Keine Mail hat das System verlassen.**
  - **Testmandant `tom-kyle-demo`:** Angebotsversand → `outbound_messages.status = suppressed`, Grund „Testmandant – kein Versand“.
- **Rollen in `fa-live`:**

  | Person | Rolle | Teams |
  |---|---|---|
  | `qa` | admin | Vertrieb |
  | `v1`, `v2` | consultant | Vertrieb |
  | `sv1` | service | Kundenservice |
  | `lead` | teamlead | Vertrieb, Kundenservice |
  | `mk` | marketing | – |
  | `leser` | reader | – |
  | `fremd` | service | Extern |
  | `sued` | consultant | Extern |

- **Zeitsimulation:** Diese Zeitpunkte wurden per Datenbank vorgezogen, danach lief `php bin/console tick`:
  - Wartezeit im Kampagnenablauf
  - Erstreaktionsfrist
  - Vertragsende (Verlängerung, Kündigung)
  - Kundenpflege: Spuren der Firma auf 1.10.2026 zurückdatiert

  Außerdem wurde `companies.customer_status` der Firma Anker vor der Kündigung auf `customer` gesetzt. Alles andere lief über Oberfläche, öffentliche Endpunkte oder API.

## Ende-zu-Ende-Durchlauf (Mandant `fa-live`, ein Durchgang)

| # | Station | Route / Aktion | Ergebnis (Beleg) |
|---|---|---|---|
| 0 | Vorbereitung | Teams, eigenes Feld „Messe-Interesse“ (Auswahl) für Kontakte und Leads, Bereich Vertrieb mit Standard-Team Vertrieb und **Rundum-Verteilung** (`POST /settings`, `section=area`, `round_robin=1`) | `areas.round_robin=1`, `default_team_id=3` |
| 1 | Adressen importieren | `POST /import` (CSV mit `;`, deutsche Kopfzeilen) | „3 neu angelegt 0 ergänzt 1 übersprungen 3 Einwilligungen“. Großschreibungs-Dublette `ANNA@…` erkannt. Bernd („nein“) steht auf `unknown`. |
| 2 | Zielgruppen | `POST /segments`: (a) Branche = Logistik UND Einwilligung erteilt, (b) **`cf.messe_interesse` = Lager** | (a) „2 Treffer“: Anna, Clara. (b) „2 Treffer“: Anna, Bernd. **Eigenes Feld als Regel wirkt.** |
| 3 | Vorlage + Kampagne mit Ablauf | `POST /templates`, `POST /campaigns` (Budget 400 €, Ist 300 €), 5 Schritte, `enroll`, `status=active` | E-Mail → Warten 1 Tag → Verzweigung „geklickt → weiter, sonst Ende“ → Aufgabe „Anrufen: {{name}}“ → Status „Reagiert“ |
| 4 | Versand | `tick` | `campaign_steps: 2`, `mail.sent: 2`. „Hallo Anna – Einladung zum Logistiktag“, Klick- und Abmeldelink angehängt. |
| 5 | Klick | `GET /r/{token}/0` | 302 → `https://example.com/logistiktag`. `/r/{token}/7` liefert 404. Anna steht auf `clicked`. |
| 6 | Verzweigung | Wartezeit vorgezogen, `tick` | Anna `responded`, Aufgabe „Anrufen: Anna Anker“. Clara: Ablauf beendet (`next_step_at` leer). |
| 7 | Webformular + Double-Opt-In | `POST /forms` (Kampagne, Bereich Vertrieb), `POST /f/{token}`, `tick`, `POST /f/confirm/{token}` | Lead 5 „Dampfer Logistik AG“ erst nach der Bestätigung: `granted`, `campaign_id=2`, 40 Punkte, Workflow-Aufgabe „Lead qualifizieren“, Teilnehmer `registered` |
| 8 | **Rundum-Verteilung** | 3 weitere Formular-Leads, außerdem Mail-Lead über Webhook | Lead 5 → Qa, 6 → V1, 7 → V2, 8 → Lead, Mail-Lead 9 → Qa (jetzt geringste Last). **Kein Lead bleibt unzugewiesen.** |
| 9 | Lead-Ansicht | `GET /leads/5` | „Quelle Webformular · Kampagne Logistiktag 2027 · Punkte 40 · Werbeeinwilligung erteilt“, Protokoll „Double-Opt-In bestätigt“ |
| 10 | Termine + 1:1-Mail | `POST /activities` (Meeting 18.12. 14:00, Anruf mit `plan=1`, Anruf ohne Datum), `POST /mail/lead/5` | Meeting und Anruf geplant (`due_at`, `done_at` leer). Anruf ohne Datum ist erledigt. Mail `is_marketing=0`, verschickt. |
| 11 | **Kalender-Abo** | `POST /devices/calendar`, `GET /cal/{token}.ics` | 200 `text/calendar`, VEVENTs „Anruf: Rückruf Dora“, „Termin: Vor-Ort-Termin Lager“ (13:00–14:00 Z), Aufgaben. Falscher Token liefert 404. |
| 12 | **Manueller MQL-Auslöser** | Workflow „Lebenszyklus geändert, `_to` = mql“. Clara über `POST /contacts/9` (Bearbeiten) auf `mql` gesetzt. | `workflow_runs` Regel 19 `ok`, Aufgabe „MQL anrufen: Clara Craft (15 Punkte)“ für V1 |
| 13 | Qualifizieren + überführen | `POST /leads/5/status`, `POST /leads/5/convert` | → Chance 6, Kontakt Dora (`granted`, Lebenszyklus `opportunity`), Chance mit 0 € |
| 14 | Angebot mit Positionen | Produkte, `POST /quotes`: 10 Beratungstage −10 %, 12 Monate Wartung, Reisekosten | „Summe netto 17.150,00 €, zzgl. 19 % 3.258,50 €, Gesamtbetrag 20.408,50 €“. Chance noch 0 € (Entwurf). |
| 15 | **Versand → Pipeline** | `POST /quotes/3/send`, `tick` | Angebot `sent`, **Chance 6 `amount_cents=1715000`**. Vertriebsbericht „17.150,00 € offene Pipeline (1) · 1.715,00 € gewichtet“. Mit Abschlussdatum 15.01.2027 steht in der Prognose „2027-01 · 1 · 17.150,00 € · 1.715,00 €“. |
| 16 | Online-Annahme | `GET /q/{token}`, `POST /q/{token}/accept` („Dora Dampfer“) | „Sie haben das Angebot A-2026-001 angenommen“. Angebot `accepted`, Chance gewonnen (Phase 17), Dora `customer`, Firma `customer`. |
| 17 | Auftrag + Projekt | `POST /opportunities/6/order`, Meilenstein, Feedback 5, Folgegeschäft | AU-2026-001 über 17.150 € (`quote_id=3`). Projekt mit Übergabeaufgaben, Feedback 5/5, Folgechance „Ausbau Lager 2“. |
| 18 | Vertrag aus Auftrag | `GET /contracts/new?order_id=2`, `POST /contracts` (500 €/Monat ab 1.3.2026, 12 Monate, 90 Tage Frist) | V-2026-001. Kunde-360: „17.150,00 € Kundenwert · 17.150,00 € gewonnene Chancen · 0,00 € Vertragsumsatz bisher · 500,00 € MRR“. **Keine Doppelzählung mehr.** |
| 19 | Verlängerung / Kündigung | `tick`, Ende vorgezogen. Zweiter Vertrag (Anker, 300 €), `POST /contracts/3/cancel` | `renewal_due: 1` (Chance 6.000 €, Aufgabe), danach `renewed: 1`, neues Ende 16.12.2027. Anker: `notice_given` → `ended: 1`, Firma `former`. Bericht „50 % Kündigungsquote 12 Mon.“, „entgangener MRR 300,00 €“. |
| 20 | Ticket mit SLA + **Kundenlink** | `POST /cases` (dringend, Vertrag), Antwort und Notiz durch `sv1`, `tick` | Fristen +60/+480 Minuten, `first_responded_at` gesetzt. Die Mail „[T-2026-001] …“ enthält „Status und Verlauf Ihres Anliegens, Antwort auch online: …/ticket/{token}“. |
| 21 | **Kunde sieht und antwortet online** | `GET /ticket/{token}`, `POST /ticket/{token}` | Seite zeigt „Status In Bearbeitung“ und den Verlauf, **ohne** interne Notiz (0 Treffer „Firmware“). Kundenantwort erscheint im Verlauf. Nach „gelöst“: „Status Gelöst“. Falscher Token liefert 404. |
| 22 | Zufriedenheit + Kundenpflege | `/s/{token}` Bewertung 4. NPS an Zielgruppe, Antworten 3 und 10. Workflow „Kundenpflege“ mit `care_days`=30. | `csat_score=4`. „Rückruf: kritische Bewertung (3)“, „0 NPS (2 Antworten)“. `time_triggers: 1` → „Kunde anrufen: Dampfer Logistik AG“. |

**Wertkette:** Angebot 17.150 € → Chance 17.150 € schon beim Versand → Auftrag 17.150 € → Kundenwert 17.150 €. Marketingbericht: „17.150,00 € Umsatz aus Kampagnen · 5.617 % ROI · Kosten/Lead 75,00 €“, also 300 € geteilt durch 4 Leads.

## Ergebnisse je Bereich

Abkürzungen: **v** = vollständig, **t** = teilweise, **f** = fehlt. „(Vorabnahme)“ heißt: in diesem Durchgang nicht erneut ausgelöst, Bewertung aus Abnahme 2 übernommen, weil der Diff `c146f7a..3865c45` die Funktion nicht berührt.

### Marketing (18): 17 v · 0 t · 1 f → 94 % (vorher 89 %)

| # | Frage | Beleg | Bew. | vorher |
|---|---|---|---|---|
| M1 | Adressen aus Excel/CSV | Station 1 | v | v |
| M2 | Dubletten beim Import | Station 1. Nebenbefund unverändert: übersprungene Zeile erzeugt zweiten `consent_log`-Eintrag (4 und 6 für Anna). | v | v |
| M3 | Einwilligung mit Herkunft | „granted · Import: Messe Kiel 2026 Prüfung 3“, „Webformular … Double-Opt-In bestätigt“ | v | v |
| M4 | Zielgruppe nach Regeln | Station 2, jetzt auch mit eigenem Feld | v | v |
| M5 | Zielgruppe füllt Kampagne nach | (Vorabnahme) | v | v |
| M6 | Vorlagen mit Platzhaltern | „Hallo Anna …“. Bei Leads weiter voller Name („Hallo Dora Dampfer“), kosmetisch. | v | v |
| M7 | Kampagnenablauf designen | Stationen 3–6 | v | v |
| M8 | A/B-Test | (Vorabnahme) `template_b_id` im E-Mail-Schritt vorhanden | v | v |
| M9 | Klickmessung | Station 5 | v | v |
| M10 | Abmeldung/Sperrliste | (Vorabnahme). Abmeldelink in jeder Kampagnenmail vorhanden. | v | v |
| M11 | Webformular mit DOI → Lead | Station 7 | v | v |
| M12 | Lead-Scoring | (Vorabnahme). Punkte 40 bzw. 10 je Quelle sichtbar. | v | v |
| M13 | MQL-Übergabe | Station 12: **manueller Wechsel löst jetzt aus** | **v** | t |
| M14 | Kampagnenerfolg, ROI, Kosten je Lead | „Leads 4 · Chancen 1 · 17.150,00 € · **Kosten/Lead 75,00 €** · ROI 5.617 %“. Der überführte Lead zählt einmal. | **v** | t |
| M15 | Veranstaltungen | (Vorabnahme) | v | v |
| M16 | Budget/Kosten | Budget 400 €, Ist 300 €, erwarteter Umsatz | v | v |
| M17 | Öffnungsrate | Keine Öffnungsmessung (E-017). Ersatz: Klickrate „17 %“. | f | f |
| M18 | Marketing-Berichte | „Lead-Quellen: Webformular 4 · 1 · 25 % · 40, E-Mail 1 · 0“, Lebenszyklus, Einwilligung | v | v |

### Vertrieb (19): 19 v → 100 % (vorher 95 %)

| # | Frage | Beleg | Bew. | vorher |
|---|---|---|---|---|
| V1 | Lead manuell erfassen | (Vorabnahme). Schreibschutz als reader: `POST /leads` 403. | v | v |
| V2 | Leads automatisch zuweisen | Station 8: Rundum-Verteilung nach Auslastung im Standard-Team. Mail-Lead 9 ebenfalls zugewiesen. | **v** | t |
| V3 | Lead qualifizieren | Station 9/13 | v | v |
| V4 | Überführung mit Einwilligung | Station 13 | v | v |
| V5 | Dublettenschutz bei Überführung | (Vorabnahme) | v | v |
| V6 | Pipeline, Phasenwechsel, Konflikt | `POST /opportunities/7/stage` mit `version=0` → **409** | v | v |
| V7 | Pipelines pflegen | (Vorabnahme) | v | v |
| V8 | Gewichtete Pipeline, Prognose | Station 15: Wert ab Versand. **Rest (niedrig):** siehe N-A. | **v** | t |
| V9 | Produktkatalog | Produkte mit Einheit, 19 %, „monatlich“, im Angebot gewählt | v | v |
| V10 | Angebot mit Positionen/Rabatt/USt | Station 14 | v | v |
| V11 | Angebotsversionen | (Vorabnahme) | v | v |
| V12 | Angebotsdokument/Versand | Station 15. Demo: `suppressed`. Der Mailtext nennt weiter nur „ansehen und ausdrucken“. | v | v |
| V13 | Online-Annahme | Station 16 | v | v |
| V14 | Annahme → Auftrag mit Wert | Station 17 | v | v |
| V15 | Verlustgründe | Chance 7 „Verloren“, `lost_reason` „Preis zu hoch“ | v | v |
| V16 | Termine/Anrufe planen | Station 10, dazu Station 11 | v | v |
| V17 | Vertriebsziele | (Vorabnahme). Spalte „Ziel/Erreichung“ im Bericht vorhanden. | v | v |
| V18 | Auftrag → Projekt | Station 17 | v | v |
| V19 | 1:1-E-Mail | Station 10 | v | v |

### Customer Service (18): 18 v → 100 % (vorher 94 %)

| # | Frage | Beleg | Bew. | vorher |
|---|---|---|---|---|
| S1 | Ticket mit Kontakt/Firma/Vertrag | Station 20 | v | v |
| S2 | Ticket aus E-Mail | Webhook: „Fehler beim Export“ → `{"type":"case","id":6}`, Dora und Dampfer zugeordnet, Team Kundenservice. Falsches Geheimnis liefert 404. | v | v |
| S3 | Ticket aus Webformular | (Vorabnahme) Formularziel „Tickets“ vorhanden | v | v |
| S4 | Zuordnung nach Stichwort | „Bitte um Angebot“ → Lead (Bereich Vertrieb), „Fehler …“ → Ticket | v | v |
| S5 | Kundenantwort im Ticket | „Re: [T-2026-002] …“ → `case_message`. Zusätzlich online (Station 21). | v | v |
| S6 | SLA nach Priorität | dringend 60/480, hoch 240/1440 … | v | v |
| S7 | SLA in Geschäftszeiten | (Vorabnahme) | v | v |
| S8 | Eskalation | `sla_breaches: 1`. Service-Bericht jetzt „1 Frist überschritten“ bei verletzter **Erstreaktion** (T-2026-002). | v | v |
| S9 | Antwort aus Ticket | Station 20 als `sv1` | v | v |
| S10 | Interne Notiz | `kind=note`, keine Mail, nicht im Kundenlink | v | v |
| S11 | Textbausteine | (Vorabnahme) | v | v |
| S12 | Wissensvorschläge | (Vorabnahme) | v | v |
| S13 | Öffentliche Hilfe | (Vorabnahme) | v | v |
| S14 | Kunde sieht Ticketstand | Station 21: Status, Verlauf, Antwortformular über persönlichen Link. **Grenze:** keine Ticketübersicht, Link erst mit der ersten Antwort. Bei Telefon-Tickets fehlt die ursprüngliche Anfrage im Verlauf (N-E). | **v** | f |
| S15 | Tickets zusammenführen | T-2026-003 → T-2026-001 (gleiche Person) 303, `merged_into_id=4`. T-2026-002 (Anna) → T-2026-001 (Dora) **abgelehnt**, kein Merge. | v | v |
| S16 | Anhänge | (Vorabnahme) Upload-Formular am Ticket vorhanden | v | v |
| S17 | Zufriedenheitsumfrage | Station 22 | v | v |
| S18 | Service-Berichte | „2 offene Tickets · 1 Frist überschritten“ als Teamleitung | v | v |

### Kundenpflege und Verträge (17): 17 v → 100 % (vorher 97 %)

| # | Frage | Beleg | Bew. | vorher |
|---|---|---|---|---|
| K1 | Vertrag mit Laufzeit/Frist/Intervall | Station 18 | v | v |
| K2 | Vertrag aus Auftrag | `order_id=2`, Anzeige „Auftrag AU-2026-001“ | v | v |
| K3 | Verlängerungserinnerung | Station 19 | v | v |
| K4 | Automatische Verlängerung | Station 19 | v | v |
| K5 | Kündigung zum Laufzeitende | Station 19 | v | v |
| K6 | Vertragsänderung nachvollziehbar | (Vorabnahme) | v | v |
| K7 | Service mit Vertragsbezug | Ticket T-2026-001 mit V-2026-001 | v | v |
| K8 | MRR/ARR | „500,00 € MRR · 6.000,00 € ARR“ | v | v |
| K9 | Kundenwert | Station 18: 17.150 € statt vorher 22.150 €. Rest: siehe N-C. | **v** | t |
| K10 | Gefährdete Kunden/Abwanderung | „50 % Kündigungsquote“, „1 Verträge … entgangener MRR 300,00 €“ | v | v |
| K11 | NPS an Zielgruppe | Station 22 | v | v |
| K12 | Unzufriedene zurückrufen | „Rückruf: kritische Bewertung (3)“ | v | v |
| K13 | Projektfeedback | Feedback 5/5 | v | v |
| K14 | Kunde X Tage ohne Kontakt | `care_days`=30 über Oberfläche, Station 22 | v | v |
| K15 | Kunde-360 | `/companies/9`: Kundenwert, Angebote, Aufträge, Projekte, Verlauf | v | v |
| K16 | Folgegeschäft aus Projekt | `POST /projects/2/followup` → Chance 7 | v | v |
| K17 | Lebenszyklus „Kunde“ bei Gewinn | Dora `customer`, Dampfer `customer` | v | v |

### Bereichsübergreifend (18): 18 v → 100 % (vorher 89 %)

| # | Frage | Beleg | Bew. | vorher |
|---|---|---|---|---|
| B1 | Rollen und Rechte | Matrix unten. reader `POST /leads` → 403. | v | v |
| B2 | Mandanten-/Teamtrennung | `sued` (Team Extern): Chance, Angebot, Auftrag, Projekt, Ticket → 404, Suche „Dampfer“ „Keine Treffer“. `v1` auf `/t/tom-kyle-demo/leads` → 404. | v | v |
| B3 | Globale Suche | **`AU-2026-001` → „Aufträge 1“**. „Dampfer“ → Firma, Kontakt, Lead, Chance, Auftrag, Projekt. | v | v |
| B4 | Listenexport | 8 Listen mit 200, Beträge in Euro. Status weiter technisch (`accepted`, `open`, `monthly`). | v | v |
| B5 | Änderungsprotokoll | (Vorabnahme) | v | v |
| B6 | Eigene Felder | Zielgruppe (Station 2). CSV-Kopfzeile „…;Messe-Interesse“ bei Kontakten und Leads. Berichtsbaukasten „Kontakte nach Messe-Interesse (eigenes Feld): Lager 2 · Transport 1 · (leer) 1“, ebenso bei Leads. | **v** | t |
| B7 | Konfigurierbare Berichte | `/reports/builder` 200 für alle Rollen mit Berichtsrecht | v | v |
| B8 | Workflow-Editor | 27 Auslöser, 11 Aktionen. Eigene Regeln „MQL-Übergabe“ und „Kundenpflege“ wirksam. Bedingungsfelder weiter technisch (`_to`, `owner_user_id`). | v | v |
| B9 | Benachrichtigungen | Ticketzuweisung, SLA, MQL, Annahme | v | v |
| B10 | Dateien | (Vorabnahme) | v | v |
| B11 | DSGVO-Auskunft | `/privacy/contact/10/export`: jetzt mit `angebote` (A-2026-001) und **`angebotsannahmen`**, außerdem `eigene_felder` | v | v |
| B12 | DSGVO-Löschung | (Vorabnahme) | v | v |
| B13 | Dubletten | „Anna Anker“ mit anderer Adresse → 422 „bereits einen Kontakt mit diesem Namen (mit anderer E-Mail-Adresse): Anna Anker (Nr. 7) …“. Mit `allow_duplicate` angelegt, danach `/duplicates`: „Gleicher Name: Anna Anker (verschiedene Adressen – bitte prüfen) · 2 Einträge“. | **v** | t |
| B14 | API / Sync | Token für `v1`. `/api/v1/me` liefert jetzt `tenant.name` = „Prüfung Seekontor Live GmbH“. Listen 200. | v | v |
| B15 | Paralleles Bearbeiten | Chance 409 | v | v |
| B16 | Nutzer, Rollen, Teams | Team „Extern“ angelegt, Mitglieder umgehängt (`POST /admin/members/{id}`) | v | v |
| B17 | Termine in Outlook/Google | Station 11: ICS-Abo. **Grenze:** nur vom CRM in den Kalender, nicht zurück. | **v** | f |
| B18 | Startseite/Arbeitsvorrat | (Vorabnahme) | v | v |

**Rollenmatrix (GET, `fa-live`):**

| Pfad | v1 consultant | mk marketing | sv1 service | lead teamlead | leser reader | sued consultant (fremdes Team) |
|---|---|---|---|---|---|---|
| leads, pipeline | 200 | 200 | 403 | 200 | 200 | 200 |
| opportunities/6 | 200 | 200 | 403 | 200 | 200 | 404 |
| quotes/3 | 200 | 403 | 403 | 200 | 200 | 404 |
| orders/2, projects/2 | 200 | 403 | 200 | 200 | 200 | 404 |
| contracts/2 (ohne Team) | 404 | 403 | 200 | 404 | 200 | 404 |
| campaigns/2 | 404 | 200 | 403 | 404 | 200 | 404 |
| segments, forms, import | 403 | 200 | 403 | 403 | 403 | 403 |
| cases/4 | 200 | 403 | 200 | 200 | 200 | 404 |
| reports, builder | 200 | 200 | 200 | 200 | 403 | 200 |
| workflows, admin/members | 403 | 403 | 403 | 403 | 403 | 403 |
| export contacts/leads | 403 | 200 | 403 | 200 | 403 | 403 |
| export cases | 403 | 403 | 200 | 200 | 403 | 403 |

**Ticket-Zuständigkeit im Team** (Kleinbefund aus Abnahme 2), geprüft als Teamleitung mit `case.assign` = team:

- an `fremd` (nur Team Extern) → **422** „Zuweisen ist nur an Personen aus den eigenen Teams möglich“
- an `sv1` und `v1` (eigene Teams) → 303

## Verbleibende Lücken nach Gewicht

1. **M17 Öffnungsrate – bewusste Grenze** (E-017). Einzige typische Frage ohne Antwort. Ersatz: Klickrate und Reaktionsrate im Kampagnenbericht. Mittel, nur wenn der Kunde die Kennzahl ausdrücklich fordert.
2. **N-A – Prognose nach Monat bei überführten Chancen** (V8-Rest). Niedrig bis mittel.
   - Nach der Lead-Überführung hat die Chance kein erwartetes Abschlussdatum.
   - Der Angebotsversand setzt den Betrag, aber weder Datum noch Phase. Beleg: Station 15, alle Monatszeilen „0 · 0,00 €“, bis das Datum von Hand gesetzt wurde.
   - Die Chance bleibt in „Erstgespräch“ mit 10 %, obwohl ein Angebot draußen ist. Die gewichtete Pipeline (1.715 € statt 8.575 € bei Phase „Angebot“) wirkt dadurch zu vorsichtig.
   - Vorschlag: beim Versand Abschlussdatum = Angebotsgültigkeit vorschlagen und Phase „Angebot“ anbieten.
3. **N-B – Ticket bekommt bei manueller Anlage das Team der anlegenden Person.** Niedrig bis mittel.
   - T-2026-001 (Bereich Kundenservice, Standard-Team Kundenservice) wurde von `qa` angelegt und steht auf `team_id=3` (Vertrieb). Das per Mail eingegangene T-2026-003 steht richtig auf Team 4.
   - Ursache: `Support::ownership()` liefert das Team der anlegenden Person, das in `Cases::create()` Vorrang vor `areas.default_team_id` hat (`src/Web/CaseController.php:56`, `src/Service/Cases.php:59`).
   - Folge: Eine Teamleitung, die nur im Team Kundenservice ist, sieht solche Tickets nicht in ihrem Teambereich. Das betrifft Berichte und Listen.
4. **N-C – Kundenwert-Regel ist pauschal** (K9-Rest). Niedrig.
   - `Contracts::revenueToDate()` lässt bei **jedem** Vertrag mit `order_id` die ersten `renewal_term_months` weg, auch wenn das Angebot keine wiederkehrende Position enthielt. In dem Fall wird der Kundenwert zu niedrig.
   - Außerdem rechnet die Regel mit der Verlängerungsdauer statt mit der ersten Laufzeit (Beginn bis Ende).
   - Im Durchlauf war das Ergebnis richtig (17.150 €).
5. **N-D – Verlängerungschance mit unstimmigen Werten.** Niedrig.
   - Export: „Verlängerung V-2026-001 … Erstgespräch; 6000,00; 75; 2026-11-30“.
   - Die Wahrscheinlichkeit 75 % passt nicht zur Phase (10 %), und das erwartete Abschlussdatum ist die schon verstrichene Kündigungsfrist. Die Verlängerungsaufgabe hängt weiter nur an der Firma (`opportunity_id` leer).
6. **N-E – Kundenlink zeigt die Erstanfrage nicht.** Niedrig.
   - Bei einem intern angelegten Ticket (Telefon) beginnt der Verlauf unter `/ticket/{token}` mit „Antwort von uns“. Die Beschreibung „Scanner im Lager 2 synchronisiert nicht.“ fehlt.
   - Ohne erste Antwort gibt es noch keinen Link, auch keine Eingangsbestätigung mit Link (S14-Grenze, E-025).
7. **Kleinbefunde.** Niedrig.
   - Die Auswahlliste „Zuständig“ zeigt der Teamleitung weiter alle Personen, auch teamfremde und die Rolle „Lesen“. Die Prüfung beim Speichern greift (422). Die Liste ist also nur unbequem.
   - Rundum-Verteilung bezieht Administration und Teamleitung ein, sobald sie im Standard-Team sind. Lead 5 ging an `qa`, Lead 8 an `lead`. Das ist fachlich vertretbar, sollte aber dokumentiert sein.
   - Eigene Felder des Leads werden bei der Überführung nicht auf den Kontakt übernommen. „Messe-Interesse = Lager“ bleibt am Lead, auch bei gleichem Schlüssel.
   - Unverändert aus Abnahme 2:
     - Kontakt nach Überführung „0 Punkte“, der Lead hatte 40.
     - Import schreibt für übersprungene Dubletten einen zweiten Einwilligungseintrag.
     - Angebotsmail erwähnt die Online-Annahme nicht.
     - Leads werden in Vorlagen mit vollem Namen angesprochen.
   - `GET /cal/{token}.ics` setzt ein Sitzungs-Cookie (`crmini_sid`). Harmlos, aber unnötig für einen Abo-Endpunkt.
8. **L10 – Oberflächendetails, unverändert.** Niedrig.
   - technische Schlüssel in Export und Workflow-Bedingungen (`accepted`, `monthly`, `_to`)
   - SLA ohne Feiertage

**Hinweis H1 (Betrieb, unverändert):** Der E-Mail-Eingang braucht einen Weiterleitungsdienst Mail → JSON-Webhook. Vor dem Produktivbetrieb bei ALL-INKL klären.

## Abgleich mit Abnahme 2

| Lücke in Abnahme 2 | Status heute | Beleg |
|---|---|---|
| N1 Kosten je Lead doppelt | **geschlossen** | M14 „75,00 €“ bei 4 Leads und 300 € |
| N2 Pipelinewert vor Annahme | **geschlossen**. Rest: Datum und Phase → N-A. | Station 15 |
| N3 Kundenwert doppelt | **geschlossen**. Rest: pauschale Regel → N-C. | Station 18 |
| S14 Kundenportal | **geschlossen** (Link-Lösung nach E-025) | Station 21 |
| B17 Kalender | **geschlossen** (ICS-Abo, eine Richtung) | Station 11 |
| M17 Öffnungsrate | besteht (Grenze) | – |
| L4-Rest manueller MQL | **geschlossen** | Station 12 |
| V2 Rundum-Verteilung | **geschlossen** | Station 8 |
| B6 eigene Felder | **geschlossen** | Station 2, Export, Baukasten |
| B13 Namensdubletten | **geschlossen** | B13 |
| B3 Auftragssuche | **geschlossen** | B3 |
| API-Mandantenname | **geschlossen** | B14 |
| „Frist überschritten“ ohne Erstreaktion | **geschlossen** | S8/S18 |
| Ticket-Zuständigkeit teamfremd | **geschlossen** (Speichern). Auswahlliste unverändert. | Rollenabschnitt |
| Auskunft ohne Angebote | **geschlossen** | B11 |
| Import-Einwilligung doppelt, Verlängerungsaufgabe ohne Chance, Kontakt 0 Punkte, Angebotsmail | bestehen | Punkt 7 |
| **neu** | N-A, N-B, N-C (Rest), N-D, N-E | siehe oben |

## Empfehlung

1. **Fachlich abnehmen.** Die Abdeckung liegt bei 99 %. Bei strenger Wertung der beiden E-025-Grenzen sind es 98 %. Offen bleibt nur die bewusst ausgeschlossene Öffnungsrate.
2. **Keine neuen Funktionen.** Vor dem Release nur zwei Korrekturen, beide klein:
   - **N-B:** Ticket-Team aus dem Bereich, wenn nicht ausdrücklich gewählt. Betrifft Sichtbereich und Teamberichte.
   - **N-D:** Werte der Verlängerungschance (Wahrscheinlichkeit, Datum).
3. **N-A und N-C** als Folgeaufgaben in `docs/plan.md` führen. N-A ist ein Komfortvorschlag (Datum und Phase beim Versand), N-C eine Verfeinerung der Kennzahl.
4. **Den Kunden informieren:**
   - Keine Öffnungsrate (Datenschutz).
   - Ticketstatus per Link statt Kundenkonto.
   - Kalender nur als Abo.
5. **H1 (Mail-Eingang bei ALL-INKL)** vor dem Produktivbetrieb klären.
