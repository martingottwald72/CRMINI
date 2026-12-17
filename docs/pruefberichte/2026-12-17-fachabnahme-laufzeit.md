# Fachabnahme am laufenden System (17.12.2026, Branch `crm-luecken`)

Prüfer: unabhängige Abnahme. Der Prüfer hat den Code nicht gebaut. Bewertet wird nur, was im laufenden System nachgewiesen wurde. `docs/fragenkatalog.md` und die Tests zählen nicht als Beleg. Code wurde nur gelesen, um eine beobachtete Abweichung einzuordnen.

**Kundenziel:** „Alle Fragestellungen rund um Marketing, Vertrieb und Customer Service in der Application abbilden – von der Kampagne (neue Adressen einstellen, Workflow designen) bis Vertragsabschluss und Kundenpflege.“

## Gesamturteil

**Das Kundenziel ist fachlich weitgehend erreicht, aber nicht vollständig.** Der Kundenweg ist Ende-zu-Ende in einem Durchlauf durchspielbar, von den importierten Adressen bis zur Datenschutzauskunft. Alle Stationen haben funktioniert.

Drei Lücken verhindern ein „vollständig“:

1. **Der Wert eines angenommenen Angebots landet nicht in der Verkaufschance.** Dadurch melden Umsatz-, Kampagnen-ROI- und Kundenwert-Berichte falsche Zahlen. Das ist der schwerwiegendste Befund.
2. **Termine und Anrufe lassen sich nicht planen.** Ein künftiges Meeting wird sofort als erledigt gespeichert.
3. Es fehlen:
   - die Online-Annahme von Angeboten,
   - ein Kundenportal,
   - die Öffnungsmessung,
   - der 1:1-Mailversand aus dem CRM,
   - eine Kalenderanbindung.

| Bereich | Fragen | vollständig | teilweise | fehlt | Quote |
|---|---|---|---|---|---|
| Marketing | 18 | 14 | 3 | 1 | **86 %** |
| Vertrieb | 19 | 13 | 4 | 2 | **79 %** |
| Customer Service | 18 | 17 | 0 | 1 | **94 %** |
| Kundenpflege/Verträge | 17 | 12 | 5 | 0 | **85 %** |
| Bereichsübergreifend | 18 | 14 | 3 | 1 | **86 %** |
| **Gesamt** | **90** | **70** | **15** | **5** | **86 %** |

Die Quote rechnet so: vollständig = 1, teilweise = 0,5, fehlt = 0. Die Vorabnahme vom 16.12. hat dieselbe Methode verwendet, nur per Codelektüre, und kam auf 69 %.

## Methode

- **Umgebung:** Kopie `/tmp/abn` des Branches `crm-luecken`, frische SQLite-Datenbank, `seed`, Server `php -S 127.0.0.1:8097`.
- **Zugriff:** Alle Aktionen liefen per `curl` mit Cookie-Jar und dem CSRF-Token aus dem jeweiligen Formular. Öffentliche Seiten wurden mit einem eigenen Jar ohne Anmeldung aufgerufen.
- **Rollen:** `abnahme@example.com` (admin). Zusätzlich je ein Nutzer für consultant, marketing, service, reader und teamlead im Testmandanten.
- **Zwei Mandanten:**
  - **Testmandant `tom-kyle-demo`:** Hier werden Mails absichtlich nicht versendet. Nachgewiesen: `outbound_messages.status = suppressed`, Grund „Testmandant – kein Versand“.
  - **Nicht-Test-Mandant `abnahme-live`:** „Abnahme Reederei Live GmbH“, angelegt über `Provisioner` im laufenden System, für den Versand- und Ende-zu-Ende-Test. Mail-Transport ist `log`, also nur `.eml`-Dateien in `storage/mail`, kein echter Versand.
    - Adressen auf `example.com/.org` blockiert der Mailer zu Recht: Status `failed`, Grund „reservierte Beispieladresse – Versand unterbunden“.
    - Für den Zustellnachweis wurden deshalb Fantasieadressen `@mailfaenger-abnahme.de` verwendet. Sie verließen das System nie.
- **Zeitsimulation:** Zeitabhängige Abläufe wurden per Direktzugriff auf die Datenbank vorgezogen, danach lief `php bin/console tick`. Betroffen:
  - Wartezeit im Kampagnenablauf
  - Vertragsende
  - SLA-Frist
  - „ohne Kontakt seit 90 Tagen“
  - stündliche Nachfüllung von Zielgruppen

  Alles andere lief ausschließlich über die Oberfläche oder die öffentlichen Endpunkte.
- **Fragenkatalog:** Grundlage sind die 80 Fragen der Vorabnahme. Dort liegt nur die Zusammenfassung vor, ihre Lückenliste wurde vollständig aufgenommen. Ergänzt wurden eigene typische CRM-Fragen, insgesamt 90.

## Ende-zu-Ende-Durchlauf (Mandant `abnahme-live`, ein Durchgang)

| # | Station | Route / Aktion | Ergebnis (Beleg) |
|---|---|---|---|
| 1 | Adressen importieren | `POST /t/abnahme-live/import` (CSV, Einwilligungsherkunft „Messe Kiel 2026 Abnahme“) | 200, „3 neu angelegt 0 ergänzt 1 übersprungen 3 Einwilligungen“. Die Dublette `ANNA.abnahme@…` (Großschreibung) wurde erkannt. Bernd mit „nein“ steht auf `email_consent=unknown`. |
| 2 | Zielgruppe | `POST /segments` (Branche = Logistik) | 303 → `/segments/3`, Vorschau mit 2 Treffern |
| 3 | Kampagne mit Ablauf | `POST /campaigns`, danach 5 × `POST /campaigns/3/steps` | Ablauf: E-Mail → Warten 1 Tag → Verzweigung „wenn Geklickt, dann weiter, sonst beenden“ → Aufgabe → Status „Reagiert“. Danach Teilnehmer hinzugefügt und Kampagne gestartet. |
| 4 | Versand | `tick` | Je Teilnehmer eine Nachricht mit Klick-Token. `links=["https://example.com/angebot"]`. |
| 5 | Klick / Reaktion | `GET /r/aacf…/0` | 302 auf die Zielseite. Ein ungültiger Linkindex liefert 404, es gibt also keinen offenen Redirect. Teilnehmer `clicked`, Punktzahl +5. |
| 6 | Verzweigung | Wartezeit abgelaufen, `tick` | Anna (geklickt): Status `responded`, Aufgabe „Anna Abnahme anrufen“. Clara (nicht geklickt): Ablauf beendet bei Schritt 5, `next_step_at=NULL`. |
| 7 | Lead | Webformular `/f/{token}` mit Double-Opt-In, Bestätigungsmail, `POST /f/confirm/{token}` | Lead „Dampfer Logistik AG“: `email_consent=granted`, `campaign_id=3`, Punktzahl 45. Die Aufgabe „Lead qualifizieren“ legte ein Workflow automatisch an. |
| 8 | Qualifizierung | `POST /leads/5/status` (qualified) | 303 |
| 9 | Chance | `POST /leads/5/convert` | 303 → `/opportunities/6`. Kontakt Dora angelegt, Einwilligung übernommen (`granted`), Lebenszyklus `opportunity`. |
| 10 | Angebot mit Positionen | `POST /quotes`: 10 Beratungstage mit 10 % Rabatt, 12 Monate Wartung, Reisekostenpauschale | `quote_items`: 3 Zeilen. Dokument: „Summe netto 17.150,00 €, zzgl. 19 % USt 3.258,50 €, Gesamtbetrag 20.408,50 €“. |
| 11 | Versand / Online-Ansicht | `POST /quotes/3/send`, `tick`, `GET /q/{token}` | Mail „Ihr Angebot A-2026-001“ mit Link `/q/…`, „gültig bis 15.01.2027“. Die öffentliche Ansicht zeigt Positionen und Summen und hat **nur** „Drucken / als PDF sichern“. |
| 12 | Annahme | `POST /quotes/3/status` (accepted), intern erfasst | Angebot `accepted`. Chance automatisch auf „Gewonnen“. **Befund: `opportunities.amount_cents = 0`** |
| 13 | Auftrag + Projekt | `POST /opportunities/6/order` | Auftrag AU-2026-001 über 17.150,00 € (aus dem Angebot). Projekt angelegt, 3 Übergabeaufgaben geplant. |
| 14 | Vertrag | `GET /contracts/new?order_id=2`, danach `POST /contracts` | Vertrag V-2026-002 mit Verweis auf den Auftrag. Zusätzlich Wartungsvertrag V-2026-001 über 500 €/Monat mit automatischer Verlängerung. |
| 15 | Verlängerung | `tick` (Kündigungsfrist erreicht), danach Vertragsende simuliert | `renewal_due: 1`. Verlängerungschance über 6.000 € angelegt, dazu Aufgabe „Verlängerungsgespräch“ und Benachrichtigung. Nach Ablauf `renewed: 1`, Ende 2027-12-15. |
| 16 | Kündigung | `POST /contracts/3/cancel` | Status `notice_given`. Nach Vertragsende `ended: 1`, Status `cancelled`. |
| 17 | Ticket mit SLA | `POST /cases` (dringend, mit Vertrag) | T-2026-001: Erstreaktion fällig nach 60 Minuten, Lösung nach 480 Minuten. Antwort per Mail verschickt, `first_responded_at` gesetzt. |
| 18 | Zufriedenheitsumfrage | Status „gelöst“, `tick`, `/s/{token}`, Bewertung 4 | Mail „Wie zufrieden waren Sie?“ verschickt. `cases.csat_score=4`. Der Service-Bericht zeigt „4,0 / 5 Zufriedenheit“. |
| 19 | Kundenwert / Berichte | `/reports?r=customers` | Kundenwert zeigt **„Auftragsumsatz 0,00 €“**, obwohl der Auftrag 17.150 € beträgt. Der Vertrieb meldet „0,00 € gewonnen“. **Befund, siehe L1.** |
| 20 | Datenschutzauskunft | `GET /privacy/contact/13/export` | 200, JSON-Anhang. Enthält Kontakte, Leads, Einwilligungen (2), Kampagnen, 4 versandte Nachrichten, Aktivitäten, Ticket, Chance, Bewertung und Formulareingabe. |

**Ergebnis:** Alle 20 Stationen sind in einem Durchlauf ohne Datenbankeingriff erreichbar. Ausnahme sind die simulierten Wartezeiten. Fachlich falsch ist nur die Wertübernahme Angebot → Chance in den Stationen 12 und 19.

## Ergebnisse je Bereich

Abkürzungen: **v** = vollständig, **t** = teilweise, **f** = fehlt. „live“ steht für `/t/abnahme-live`, „demo“ für `/t/tom-kyle-demo`.

### Marketing (18): 14 v · 3 t · 1 f → 86 %

| # | Frage | Beleg (Route · Status · Auszug) | Bew. |
|---|---|---|---|
| M1 | Adressen aus Excel/CSV einstellen | `POST live/import` 200 „3 neu angelegt“. Englische Kopfzeilen (`First Name,Email,…`) erkannt: „1 neu angelegt“. | v |
| M2 | Dubletten beim Import | Großschreibungs-Dublette in der Datei übersprungen. Vorhandene Firma „Abnahme Reederei“ wiederverwendet (`company_id 8`). | v |
| M3 | Einwilligung mit Herkunftsnachweis | `consent_log`: „granted · Import: Messe Kiel 2026 Abnahme“. „nein“ wird zu `unknown`. | v |
| M4 | Zielgruppe nach Regeln (UND/ODER, Firma, Schlagwort) | `POST demo/segments` 303, „Vorschau: 2 Treffer in Ihrem Sichtbereich“ | v |
| M5 | Zielgruppe füllt Kampagne automatisch nach | Neuer Kontakt „Nina“ mit Tag `abn`. Nach `tick`: `campaign_auto_enroll: 1`, Nina `added_by=segment`. Der Lauf ist auf einmal pro Stunde gedrosselt. | v |
| M6 | E-Mail-Vorlagen mit Platzhaltern | Betreff „Hallo {{first_name}} – Einladung“ ergibt „Hallo Anna – Einladung“ | v |
| M7 | Kampagnenablauf designen (Mail, Warten, Verzweigung, Aufgabe, Status) | E2E-Stationen 3 bis 6: Verzweigung wirkt, Aufgabe angelegt, Nicht-Klicker gestoppt | v |
| M8 | A/B-Test | `live/campaigns/4`: Varianten A und B auf zwei Empfänger verteilt. Tabelle „A 1 · 100 % · B 1 · 0 %“ mit Hinweis auf kleine Gruppen. Kein automatischer Gewinner. | v |
| M9 | Klickmessung | `/r/{token}/0` 302, `/r/{token}/5` 404. Ereignis `click` gespeichert, Punktzahl +5. | v |
| M10 | Abmeldung und Sperrliste | `POST /u/{token}` 200 „Ihre Einwilligung wurde widerrufen“. `suppressions` +1, Teilnehmer `unsubscribed`. Manueller Widerruf `POST live/contacts/12/consent` schreibt jetzt ebenfalls einen Sperrlisteneintrag (2). | v |
| M11 | Webformular mit Double-Opt-In → Lead | Station 7 | v |
| M12 | Lead-Scoring konfigurierbar | Regel „Position = CEO +60“ über `POST live/settings` (scoring). Neuer Kontakt Mia: Punktzahl 60. **Bestandskontakt Erik nach Änderung auf CEO: Punktzahl 0, auch nach `tick`.** Neuberechnung erfolgt nur beim Anlegen und bei Klick. | t |
| M13 | MQL-Übergabe an den Vertrieb | Workflow „Lebenszyklus geändert → neu = mql“: Bei Mia entstanden Aufgabe und Benachrichtigung. **Aufgabentext „MQL übernehmen: “**, der Platzhalter `{{title}}` bleibt beim Kontakt leer. Ein manueller Wechsel des Lebenszyklus oder eine Bearbeitung löst den Auslöser nicht aus (siehe M12). | t |
| M14 | Kampagnenerfolg, ROI, Kosten je Lead | Trichter „Teilnehmer 3 … Gewonnen 1“, „Kosten je Lead 200,00 €“. **„0,00 € Umsatz aus Kampagnen, −100 % ROI“**, obwohl ein Auftrag über 17.150 € daraus entstand (siehe L1). | t |
| M15 | Veranstaltungen (Anmeldung, Teilnahme, Kapazität) | Formular-Leads der Kampagne sind `registered`. `POST demo/campaigns/1/members/3/status` (registered) liefert 303. Statusauswahl: Angemeldet, Teilgenommen, Unzustellbar. | v |
| M16 | Budget und Kosten je Kampagne | Felder Budget, Ist-Kosten und erwarteter Umsatz. Anzeige „250,00 € Kosten (Ist, sonst Budget)“. | v |
| M17 | Öffnungsrate von Mails | Keine Öffnungsmessung, nur Klicks. Keine Kennzahl, kein Ereignis. | f |
| M18 | Marketing-Berichte (Lead-Quellen, Lebenszyklus, Einwilligung) | `live/reports?r=marketing` 200: „Webformular 1 · 1 · 100 % · 45“, „Einwilligung erteilt 3“ | v |

### Vertrieb (19): 13 v · 4 t · 2 f → 79 %

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| V1 | Lead manuell erfassen | `POST live/leads` 303 → `/leads/6`, Punktzahl 50 (Quelle Empfehlung, Priorität hoch) | v |
| V2 | Leads automatisch zuweisen | Bereich Vertrieb mit Standardzuständigem: Formular-Lead „Route3“ bekommt `owner_user_id=2`. **Keine Rundum-Verteilung** (Round-Robin). Ohne Standardzuständigen bleiben Leads unzugewiesen (Rota1/2). | t |
| V3 | Lead qualifizieren | Nur ein Status (Kontaktiert, Qualifiziert, Disqualifiziert). Es gibt keine Kriterien wie Budget, Bedarf oder Zeitpunkt, möglich nur über eigene Felder. **Die Lead-Ansicht zeigt weder Punktzahl noch Kampagne noch Einwilligung.** Ein Lead lässt sich erst nach Qualifizierung überführen (422 „Nur qualifizierte Leads können überführt werden“). | t |
| V4 | Lead überführen (Kontakt, Firma, Chance) mit Einwilligung | Station 9: Einwilligung bleibt erhalten. Die Lücke der Vorabnahme ist behoben. | v |
| V5 | Dublettenschutz bei Überführung | Lead mit Eriks Mailadresse überführt: Chance 10 hängt an dem vorhandenen Kontakt 14 und der Firma 8. Kein zweiter Kontakt. | v |
| V6 | Pipeline-Board, Phasenwechsel | `GET live/pipeline` 200 (Spalten mit Summen). Veraltete Version: `POST /opportunities/7/stage` liefert **409** „wurde zwischenzeitlich geändert“. | v |
| V7 | Pipelines und Phasen pflegen | `POST live/settings/pipelines`: Phase „Workshop“ ergänzt (stage_add), neue Pipeline „Wartungsgeschäft“ angelegt (pipeline_add) | v |
| V8 | Gewichtete Prognose | Bericht „6.000,00 € offene Pipeline, 4.500,00 € gewichtet“ und Prognose nach Monat. Die Aussagekraft hängt an den Beträgen (L1). | v |
| V9 | Produktkatalog (Einheit, Steuersatz, wiederkehrend) | `POST live/products` 303. Produkte im Angebot auswählbar: „Beratungstag (1.200,00 €)“ | v |
| V10 | Angebot mit Positionen, Rabatt, USt | Station 10 | v |
| V11 | Angebotsversionen | `POST live/quotes/4/versions` 303: Version 1 mit 6.000 €, Version 2 mit 5.700 € (5 % Rabatt). Anzeige „Aktuelle Version 2“. | v |
| V12 | Angebotsdokument und Versand | Druckansicht `/quotes/3/document` mit Absender, Positionen und USt. Mail mit Online-Link. Kein PDF-Anhang, PDF nur über den Browserdruck. | v |
| V13 | Kunde nimmt Angebot online an | `/q/{token}` hat kein Formular, nur „Drucken“. Die Annahme muss intern erfasst werden. | f |
| V14 | Annahme → gewonnen → Auftrag mit richtigem Wert | Auftrag mit 17.150 € korrekt. **Chance 6 behält 0,00 €.** Chance 7 behält 6.000 € statt des angenommenen Werts von 5.700 €. | t |
| V15 | Verlustgründe | `POST /opportunities/8/stage` (Verloren, „Preis zu hoch“). Bericht: „Preis zu hoch: 1 (5.000,00 €)“. | v |
| V16 | Termine und Anrufe planen | `POST live/activities` type=meeting mit `due_at=2026-12-18 14:00`. **Gespeichert mit `due_at=NULL`, `done_at=2026-12-18 13:00`**, also als erledigt. Der Termin erscheint nicht in Aufgaben und nicht auf der Startseite. Das Formular hat kein Feld „planen“. Aufgaben funktionieren. | t |
| V17 | Vertriebsziele | `POST live/settings` (target, 50.000 € für 2026-12). Bericht „Ziel 50.000,00 € · Erreichung 12 %“. | v |
| V18 | Auftrag → Beratungsprojekt mit Meilensteinen und Feedback | Meilenstein angelegt und erledigt, Feedback 5, Projekt mit Übergabeaufgaben | v |
| V19 | 1:1-E-Mail an einen Kontakt aus dem CRM | Es gibt nur die Aktivität „E-Mail (dokumentiert)“. Mails verschicken lassen sich nur aus Tickets und Angeboten. | f |

### Customer Service (18): 17 v · 0 t · 1 f → 94 %

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| S1 | Ticket mit Kontakt, Firma und Vertrag erfassen | Station 17. Vertragsauswahl im Formular vorhanden: „V-2026-001 … (Aktiv)“. | v |
| S2 | Ticket aus E-Mail-Eingang | `POST /api/v1/inbound/abnahme-live/{secret}`: `{"type":"case","id":5}`. Falsches Geheimnis liefert 404. Setzt einen Weiterleitungsdienst Mail → JSON voraus (siehe L9). | v |
| S3 | Ticket aus Webformular | Formular `target=case`. Öffentliches POST liefert 200 „Ihre Anfrage ist eingegangen“. T-2026-004, Kanal `web`. | v |
| S4 | Automatische Zuordnung Ticket/Lead nach Stichworten | „Fehler beim Export“ wird Ticket im Bereich Kundenservice. „Bitte um Angebot“ wird Lead im Bereich Vertrieb mit Standardzuständigem. | v |
| S5 | Kundenantwort landet im Ticket | Betreff „Re: [T-2026-001] …“ ergibt `{"type":"case_message"}`. Ticket wieder `open`. | v |
| S6 | SLA nach Priorität | dringend 60/480 min, normal 480/4320 min (über Einstellungen pflegbar) | v |
| S7 | SLA in Geschäftszeiten | „1-5 08:00-17:00“ gesetzt. Ticket Mi 21:11 Uhr: Erstreaktion fällig Do 16:00 Uhr, Lösung fällig Mo 28.12. 17:00 Uhr (Ortszeit), korrekt. Feiertage werden nicht berücksichtigt. | v |
| S8 | Eskalation bei SLA-Verletzung | Frist abgelaufen, `tick`: `sla_breaches: 1`, `sla_breached=1`, Benachrichtigung „SLA überschritten: T-2026-002“ | v |
| S9 | Antwort an den Kunden aus dem Ticket | `POST /cases/4/messages` (reply), Mail „[T-2026-001] …“ verschickt | v |
| S10 | Interne Notiz | `kind=note` gespeichert, keine Mail zum Ticket | v |
| S11 | Textbausteine | demo `/cases/1`: Auswahl „Textbaustein“ mit Personalisierung. Pflege unter Einstellungen (Bereich `snippet`). | v |
| S12 | Wissensdatenbank mit Vorschlägen im Ticket | demo `/cases/1`: „Passende Wissensartikel: Segelriss: Sofortmaßnahmen an Bord“ | v |
| S13 | Öffentliche Hilfe/FAQ | `GET /hilfe/tom-kyle-demo` 200, Suche und Artikel | v |
| S14 | Kundenportal (eigene Tickets einsehen) | `GET /portal` 404. Es gibt keinen Kundenzugang. „Portal“ existiert nur als Kanalbezeichnung. | f |
| S15 | Tickets zusammenführen | `POST /cases/6/merge` (T-2026-002) 303. T-2026-003 `closed`, `merged_into_id=5`, Notiz übernommen. | v |
| S16 | Anhänge an Tickets | `POST live/files` (case 5) 303. Download 200 `text/plain`. | v |
| S17 | Zufriedenheitsumfrage nach Lösung | Station 18 | v |
| S18 | Service-Berichte | „100 % SLA eingehalten · 4,0 / 5 Zufriedenheit“, nach Bereich, Alter und Zuständigkeit | v |

### Kundenpflege und Verträge (17): 12 v · 5 t · 0 f → 85 %

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| K1 | Vertrag mit Laufzeit, Kündigungsfrist und Abrechnungsintervall | `POST live/contracts` 303. Anzeige „Kündigung möglich bis 01.03.2027“. | v |
| K2 | Vertrag aus Auftrag | `/contracts/new?order_id=2` vorbelegt, `contracts.order_id=2` | v |
| K3 | Rechtzeitige Verlängerungserinnerung | Station 15: Chance, Aufgabe und Benachrichtigung „Verlängerung steht an“ | v |
| K4 | Automatische Verlängerung | Station 15: Vertrag verlängert, neues Ende 2027-12-15 | v |
| K5 | Kündigung zum Laufzeitende | Station 16 | v |
| K6 | Vertragsänderung nachvollziehbar | Wert 500 € auf 550 € geändert. Im Protokoll `/admin/audit`: „contract.updated … {"value_cents":[50000,55000]}“. Die Lücke der Vorabnahme ist behoben, die Darstellung ist technisch. | v |
| K7 | Service mit Vertragsbezug | S1 | v |
| K8 | Wiederkehrender Umsatz (MRR/ARR) | „550,00 € MRR · 6.600,00 € ARR“ | v |
| K9 | Kundenwert (CLV) | Bericht „Top-Kunden nach Kundenwert“ vorhanden, rechnet aber mit falschem Auftragsumsatz. Dampfer: „Auftragsumsatz 6.000,00 €“, tatsächlich 17.150 € + 5.700 € (L1). | t |
| K10 | Gefährdete Kunden und Abwanderung | „Gefährdete Kunden: Dampfer Logistik AG – gekündigt“ und „Abwanderung 1 Verträge … entgangener MRR 1.429,16 €“. **Die Kennzahl „Kündigungsquote 12 Mon.“ bleibt „–“**, obwohl es eine Kündigung gibt. | t |
| K11 | NPS-Umfrage an eine Zielgruppe | `POST live/segments/4/nps` 303. 2 Mails versendet, `/s/{token}` mit Skala 0–10. Bericht „NPS (1 Antworten)“. | v |
| K12 | Unzufriedene Kunden zurückrufen | NPS 3 erzeugt die Aufgabe „Rückruf: kritische Bewertung (3)“ (Workflow) | v |
| K13 | Projektfeedback | `POST /projects/2/feedback` 303, Bericht „5,0 / 5 Projektfeedback“ | v |
| K14 | Kunde seit X Tagen ohne Kontakt | Workflow „company.no_contact“ erzeugt per `tick` die Aufgabe „Kunde anrufen: Abnahme Werft“. **X ist fest auf 90 Tage** (`care_days`) und in der Oberfläche nicht einstellbar. | t |
| K15 | Kunde-360 (alles auf einen Blick) | Die Unternehmensseite zeigt Chancen, Verlauf, Kontakte, Tickets, Verträge, Bewertungen, E-Mails und Dateien. **Es fehlen Angebote, Aufträge, Projekte und Kundenwert.** | t |
| K16 | Folgegeschäft aus Projekt | `POST /projects/2/followup` 303 → Chance 9 mit `source_project_id=2` | v |
| K17 | Lebenszyklus „Kunde“ bei Gewinn | Nach Gewinn Kontakt `customer`, Firma `customer_status=customer`. Bericht „customer 1“. | v |

### Bereichsübergreifend (18): 14 v · 3 t · 1 f → 86 %

| # | Frage | Beleg | Bew. |
|---|---|---|---|
| B1 | Rollen und Rechte | GET-Matrix demo: marketing kommt nicht an quotes, cases, contracts (403), service nicht an leads, opportunities, campaigns (403), reader nicht an reports (403). POST eines Leads als reader liefert 403. | v |
| B2 | Mandantentrennung | consultant: Fremddatensatz im Sichtbereich 404, Demo-ID über Live-URL 404. reader ohne Mitgliedschaft in live: 404. | v |
| B3 | Globale Suche | `search?q=Dampfer`: Unternehmen, Kontakte, Leads, Chancen, Verträge, Projekte. Auch Ticketnummer `T-2026-002` und Angebotsnummer `A-2026-001` werden gefunden. | v |
| B4 | Listenexport | `/export/{contacts, companies, leads, opportunities, cases, contracts}` 200 CSV. **Beträge stehen als „Betrag (Cent)“.** `/export/quotes` und `/export/orders` liefern 404. | t |
| B5 | Änderungsprotokoll mit Oberfläche | `/admin/audit` 200 (nur Administration) | v |
| B6 | Eigene Felder | Feld „Budget“ (Zahl) für Leads angelegt, Wert 30000 gespeichert und angezeigt. **Nicht nutzbar in Zielgruppen, Export und Berichten.** | t |
| B7 | Konfigurierbare Berichte | `/reports/builder`: Quelle × Gruppierung × Kennzahl, z. B. „Verkaufschancen nach Branche … Werft 1 5.000,00 €“ | v |
| B8 | Workflow-Editor (Auslöser → Bedingung → Aktion) | Eigene Regeln „MQL-Uebergabe“ und „Kundenpflege“ angelegt und wirksam, 26 Auslöser und 12 Aktionen. Bedingungsfelder heißen technisch (`owner_user_id`, `_to`). | v |
| B9 | Benachrichtigungen | Einträge für SLA, MQL, dringendes Ticket und Verlängerung | v |
| B10 | Dateien an Datensätzen | Upload und Download an Ticket. Upload-Formular auch an Lead, Chance, Angebot, Projekt und Unternehmen. | v |
| B11 | DSGVO-Auskunft | Station 20 | v |
| B12 | DSGVO-Löschung / Anonymisierung | `POST /privacy/contact/11/anonymize` (confirm=ANONYMISIEREN) 303. Name „Gelöschte Person #11“, E-Mail und Telefon leer, Einwilligungsprotokoll 0. Die Sperrliste bleibt erhalten (3). | v |
| B13 | Dubletten finden und zusammenführen | `/duplicates` findet gleiche E-Mail, Zusammenführen funktioniert (Kontakt 17 → 13). **Kein Hinweis beim Anlegen** (`DORA@…` ohne Warnung angelegt). Gleicher Name mit anderer Mail wird nicht erkannt. | t |
| B14 | API und mobile Synchronisation | `POST /api/v1/auth/token`, `GET /api/v1/contacts` und `GET /api/v1/sync` liefern Daten, `DELETE` liefert 200 | v |
| B15 | Paralleles Bearbeiten | Kontakt mit alter Version speichern: 422 „Der Datensatz wurde zwischenzeitlich geändert“. Chance: 409. | v |
| B16 | Nutzer einladen, Rollen, Teams | `POST /admin/invitations` 303, Einladung `pending`, Mail im Mail-Fänger | v |
| B17 | Kalender- und Postfachanbindung (Outlook/Google, ICS) | nicht vorhanden | f |
| B18 | Startseite / Arbeitsvorrat | „Überfällig · Heute · Nächste 7 Tage · Chancen ohne nächsten Schritt · SLA verletzt · Verlängerungen in 90 Tagen“ | v |

## Lücken nach Bedeutung

1. **L1 – Wert des angenommenen Angebots wird nicht in die Chance übernommen** (V14, M14, K9, V8). Hoch, verfälscht Kennzahlen.
   - Chance 6 bleibt bei 0,00 €, obwohl Angebot und Auftrag 17.150 € ausweisen. Chance 7 behält 6.000 € statt der angenommenen 5.700 €.
   - Folge: „0,00 € gewonnen im Zeitraum“, Kampagnen-ROI „−100 %“, Kundenwert und Zielerreichung zu niedrig.
   - Die Lead-Überführung legt die Chance ohne Betrag an.
2. **L2 – Termine und Anrufe lassen sich nicht planen** (V16). Hoch, alltäglich.
   - Ein künftiges Meeting wird als erledigt gespeichert (`done_at` in der Zukunft, `due_at` leer) und taucht weder in Aufgaben noch auf der Startseite auf.
   - Ursache: Das Formular sendet kein `plan=1` (`ActivityController.php`, Zeilen 69–76).
3. **L3 – Keine Online-Annahme von Angeboten** (V13). Mittel. Der Kunde kann über `/q/{token}` nur ansehen und drucken.
4. **L4 – Lead-Scoring und MQL nur beim Anlegen** (M12, M13). Mittel.
   - Änderungen am Datensatz oder an den Regeln berechnen die Punktzahl nicht neu.
   - Ein manueller Wechsel des Lebenszyklus löst den Workflow nicht aus.
   - Der Platzhalter `{{title}}` bleibt bei Kontakten leer.
5. **L5 – Kein Kundenportal** (S14). Mittel. Kunden sehen ihre Tickets nicht.
6. **L6 – Kunde-360 unvollständig** (K15). Mittel. Auf der Unternehmensseite fehlen Angebote, Aufträge, Projekte und Kundenwert.
7. **L7 – Keine 1:1-Mail aus dem CRM, keine Kalenderanbindung, keine Öffnungsmessung** (V19, B17, M17). Mittel.
8. **L8 – Kleinere Funktionslücken.** Niedrig bis mittel.
   - kein Round-Robin bei Leads (V2)
   - Lead-Ansicht ohne Punktzahl, Kampagne und Einwilligung (V3)
   - „ohne Kontakt seit X Tagen“ fest auf 90 Tage (K14)
   - Kündigungsquote bleibt „–“ (K10)
   - eigene Felder nicht filterbar oder exportierbar (B6)
   - Export in Cent, keine Exporte für Angebote und Aufträge (B4)
   - keine Dublettenwarnung beim Anlegen (B13)
9. **L9 – Betriebsvoraussetzung für den E-Mail-Eingang** (S2). Hinweis.
   - Der Eingang funktioniert nur über einen externen Weiterleitungsdienst (Mail → JSON-Webhook). IMAP gibt es nicht.
   - Vor dem Produktivbetrieb klären, wie das bei ALL-INKL umgesetzt wird.
10. **L10 – Oberflächendetails.** Niedrig.
    - Technische Schlüssel sichtbar: Lebenszyklus „subscriber“ auf der Kontaktseite, Bedingungsfelder im Workflow-Editor, Audit als JSON.
    - SLA ohne Feiertage.

## Gegenüber der Vorabnahme behoben (im Laufbetrieb bestätigt)

| Lücke der Vorabnahme | Status heute |
|---|---|
| Angebotspositionen, Rabatt, Produkte, Dokument, Versand | vorhanden |
| DSGVO-Auskunft und -Löschung | vorhanden |
| Einwilligung geht bei Überführung verloren | übernommen |
| Manueller Widerruf ohne Sperrliste | schreibt jetzt Sperrliste |
| Dubletten: kein Zusammenführen | Zusammenführen vorhanden, Erkennung nur per E-Mail |
| Dateien an Tickets | vorhanden |
| Service-Lücken | Textbausteine, öffentliche Hilfe, Zusammenführen von Tickets, Vertragsauswahl und Geschäftszeiten-SLA vorhanden |
| Pipelines und Phasen pflegbar | vorhanden |
| Versandte Mails in der Kundensicht | vorhanden |
| MQL-Auslöser | vorhanden (siehe L4) |
| Suche | über weitere Objektarten |
| Audit-Oberfläche, Vertrags-Audit | vorhanden |
| Listenexport | vorhanden |
| Segmente füllen nach | vorhanden |
| A/B-Test | vorhanden |
| Eigene Felder | vorhanden |
| Berichtsbaukasten | vorhanden |
| CLV aus Verträgen | vorhanden |
| NPS-Sammelversand | vorhanden |
| Pflege-Auslöser | vorhanden |
| Termine in Aufgaben und auf der Startseite | **weiterhin nicht gelöst** (L2) |

## Bewertung des Kundenziels

- **Kampagne:** Adressen einstellen, Zielgruppe bilden, Workflow designen, Reaktion messen – **erreicht**.
- **Vertrieb bis Vertragsabschluss:** Prozessual **erreicht**. Wertmäßig **nicht korrekt**, weil der Angebotswert fehlt (L1).
- **Customer Service:** **erreicht**, bis auf das Kundenportal.
- **Kundenpflege:** **erreicht**, mit eingeschränkter Kennzahlenqualität (Kundenwert, Kündigungsquote).

**Empfehlung:** Erst L1 und L2 beheben, dann erneut abnehmen. Beide sind klein im Umfang, wirken sich aber auf den Alltag und auf alle Umsatzkennzahlen aus. Danach ist das Ziel aus fachlicher Sicht erfüllt. L3 bis L7 sind Ausbaustufen.
