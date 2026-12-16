# Fragenkatalog Marketing · Vertrieb · Kundenservice

Zielkriterium des Vollausbaus: Jede typische Frage aus Marketing, Vertrieb und Kundenservice lässt sich in CRMini beantworten bzw. als Vorgang abbilden – im Web, in der App und über die API, immer im Sichtbereich der fragenden Person.

Legende: **Web** = Pfad unter `/t/{mandant}`, **App** = Bereich in der Apple-App, **API** = `/api/v1/…`, **Test** = automatischer Nachweis in `tests/`.

## Kundenweg im Überblick

```
Adressen (Import, Formular, E-Mail, manuell)
  → Zielgruppe (Segment) → Kampagne mit Ablauf (E-Mail · Warten · Verzweigung · Aufgabe)
  → Reaktion (Klick, Antwort, Anmeldung) → Lead (Scoring, Bereich) → Qualifizierung
  → Verkaufschance (Pipeline, Prognose) → Angebot (Versionen) → Auftrag → Projekt
  → Vertrag (Laufzeit, Kündigungsfrist, MRR) → Verlängerung (Chance + Aufgabe)
  → Service (Tickets, SLA, Wissensdatenbank) → Zufriedenheit (CSAT, NPS) → Empfehlung / Folgegeschäft
```

## Marketing

| # | Frage / Aufgabe | Wo | Nachweis |
| --- | --- | --- | --- |
| M1 | Wie spiele ich neue Adressen ein (Messe, Liste, Excel)? | Web `/import` (CSV, BOM/Excel, Dubletten per E-Mail ergänzt, optional direkt in Kampagne) | Test „Import: …“ |
| M2 | Wie gewinne ich Adressen über die Website? | Web `/forms` → öffentlicher Link `/f/{token}`, Double-Opt-In, Honeypot | Test „Webformular …“ |
| M3 | Darf ich diese Person per E-Mail bewerben – und kann ich es nachweisen? | Kontakt → Kundensicht „Werbeeinwilligung“ + Einwilligungsprotokoll (Zeitpunkt, Herkunft, Person) | Tests Import/Formular/Kampagne |
| M4 | Wer hat sich abgemeldet, und bekommt er wirklich nichts mehr? | Abmeldelink `/u/{token}` → Sperrliste + Widerruf, Ablauf stoppt | Test „Kampagne: …“ |
| M5 | Wie baue ich eine Zielgruppe (z. B. Geschäftsführer in Kiel mit Einwilligung)? | Web `/segments` (UND/ODER-Regeln, Firmenfelder, Schlagwörter), Vorschau | Test „Kampagne: …“ |
| M6 | Wie gestalte ich den Ablauf einer Kampagne? | Kampagne → „Ablauf (Kampagnen-Workflow)“: E-Mail, Warten, Verzweigung nach Reaktion, Aufgabe, Status, Hinweis | Test „Kampagne: …“ |
| M7 | Welche E-Mail-Texte verwende ich? | Web `/templates` (Platzhalter, automatischer Abmeldelink) | Test „Kampagne: …“ |
| M8 | Wer hat geklickt / reagiert / sich angemeldet / teilgenommen? | Kampagne → Teilnehmer mit Status; Trichter | Test „Kampagne: …“ |
| M9 | Welche Kampagne bringt wie viele Leads, Chancen, Umsatz? Was kostet ein Lead? ROI? | Web `/reports?r=marketing`, Kampagnenseite, App „Auswertungen“, API `reports/marketing` | Test „Kampagne: …“ (ROI 525 %) |
| M10 | Welche Lead-Quellen funktionieren am besten? | `/reports?r=marketing` → Lead-Quellen (Anzahl, Überführungsquote, Ø Punkte) | Bericht |
| M11 | Welche Kontakte sind „heiß“? | Lead-Scoring (Regeln + Interaktion), Lebenszyklus MQL ab Schwelle, Segmentfeld „Punktzahl“ | Tests Kampagne/Formular |
| M12 | Wie bekommen neue Interessenten automatisch die richtige Folgeaktion? | Workflows (`lead.created`, `form.submitted`, `campaign.member_responded` …) | Test „Workflow-Editor …“ |
| M13 | Wie verhindere ich Versand aus dem Testmandanten? | Versand im Testmandanten grundsätzlich unterdrückt (auch Service-Mails) | Test „Testmandant …“ |

## Vertrieb

| # | Frage / Aufgabe | Wo | Nachweis |
| --- | --- | --- | --- |
| V1 | Welche Anfragen sind neu, und wer kümmert sich? | Start (neue Leads), `/leads`, Bereich + Standard-Zuständige, E-Mail-Eingang klassifiziert | Test „Service: E-Mail-Eingang …“ (Vertriebsanfrage → Lead) |
| V2 | Wie wird aus einem Lead eine Verkaufschance? | Lead → qualifizieren → überführen (idempotent; Kampagne wird zugerechnet) | CrmTest, ApiSyncTest |
| V3 | Wie sieht meine Pipeline aus – gewichtet und je Phase? | `/pipeline`, App „Pipeline“ (Drag & Drop), `/reports?r=sales` | Test „Auswertungen …“ |
| V4 | Was schließen wir voraussichtlich wann ab? (Prognose) | `/reports?r=sales` → Prognose je Monat | Test „Auswertungen …“ |
| V5 | Wie hoch sind Abschlussquote, Ø Auftragswert, Ø Verkaufszyklus? | `/reports?r=sales` | Test „Auswertungen …“ |
| V6 | Erreicht jede Person ihr Ziel? | Einstellungen → Vertriebsziele; Bericht „Nach Verantwortlichen“ | Test „Auswertungen …“ (50 %) |
| V7 | Warum verlieren wir? | Verlustgrund Pflicht; Bericht „Verlustgründe“ | Test „Auswertungen …“ |
| V8 | Welche Chancen haben keine nächste Aktion / liegen brach? | Start „ohne nächste Aktion“, Workflow `opportunity.stale` (14 Tage) | Bericht, Tick |
| V9 | Wie erstelle und versioniere ich Angebote? Annahmequote? | Chance → Angebot (Versionen unveränderlich), Bericht „Angebote“ | QuoteOrderProjectTest |
| V10 | Was passiert nach dem Gewinn? | Auftrag + Projekt + Übergabeaufgaben, Workflow „Chance gewonnen“, Lebenszyklus → Kunde | Tests |
| V11 | Welche Produkte/Leistungen verkaufen wir zu welchem Preis? | `/products` | Web |
| V12 | Welche Verträge laufen, was bringen sie monatlich (MRR/ARR)? | `/contracts`, `/reports?r=customers` | Test „Verträge …“ |
| V13 | Wann muss ich mich um eine Verlängerung kümmern? | Automatisch: Chance + Aufgabe + Hinweis X Tage vor Kündigungsfrist | Test „Verträge …“ |
| V14 | Kann ich unterwegs ohne Netz arbeiten? | Apple-App offline, Abgleich mit Konfliktlösung | ApiSyncTest, CRMiniKit-Tests |

## Kundenservice

| # | Frage / Aufgabe | Wo | Nachweis |
| --- | --- | --- | --- |
| S1 | Welche Anfragen sind offen, und wer bearbeitet sie? | `/cases` (Offen, Mir zugewiesen, Nicht zugewiesen, SLA verletzt), App „Tickets“ | Web-Smoke-Test |
| S2 | Kommen Mails an info@ / service@ automatisch als Ticket an – im richtigen Bereich? | E-Mail-Eingang (Webhook), Klassifizierung über Adresse/Schlüsselwörter | Test „Service: …“ |
| S3 | Landen Kundenantworten im bestehenden Ticket? | Ticketnummer `[T-JJJJ-NNN]` im Betreff | Test „Service: …“ |
| S4 | Halten wir unsere Reaktions- und Lösungszeiten ein? | SLA je Priorität, Verstoß-Markierung + Hinweis + Workflow, Bericht „SLA eingehalten“ | Tests „Service …“, „Auswertungen …“ |
| S5 | Wie schnell antworten/lösen wir im Schnitt? | `/reports?r=service` (Ø Erstreaktion, Ø Lösungszeit, Alter offener Tickets) | Test „Auswertungen …“ |
| S6 | Wie zufrieden sind Kunden mit der Lösung? | CSAT-Umfrage nach „Gelöst“, Ergebnis am Ticket, Bericht | Test „Service: …“ |
| S7 | Gibt es eine Standardantwort? | Wissensdatenbank `/kb`, Vorschläge im Ticket, „hilfreich“-Zählung | Web |
| S8 | Welche Kunden sind gefährdet? | Bericht „Gefährdete Kunden“ (dringende Tickets, Kündigung, NPS ≤ 6) | Test „Service: …“ |
| S9 | Wie reagieren wir auf Kritiker? | Workflow „Unzufriedener Kunde → Rückruf“ (NPS ≤ 6) | Test „Service: …“ |
| S10 | Was weiß der Service über den Kunden? | Kundensicht (Tickets, Verträge, Kampagnen, Bewertungen, Einwilligung) an Kontakt/Unternehmen | Web |

## Kundenpflege & Steuerung

| # | Frage / Aufgabe | Wo |
| --- | --- | --- |
| K1 | Wie hoch ist unser NPS? | `/reports?r=customers` |
| K2 | Wie hoch ist die Abwanderung (Kündigungsquote, entgangener MRR)? | `/reports?r=customers` (Test „Verträge …“) |
| K3 | Wer sind unsere Top-Kunden? | `/reports?r=customers` |
| K4 | Wer hat welche Aufgaben offen/überfällig? | `/reports?r=activities`, Start |
| K5 | Welche Abläufe laufen automatisch, und was haben sie getan? | `/workflows` (Laufprotokoll, Testlauf) |
| K6 | Kann ich Kennzahlen weiterverarbeiten? | CSV-Export je Tabelle (Formelschutz, Export-Recht), API `reports/{name}` |
| K7 | Wer darf was sehen? | Rollen Administration, Teamleitung, Beratung/Vertrieb, Marketing, Kundenservice, Lesen; Sichtbereiche own/team/tenant – auch in Berichten, Sync und Workflows |

## Grenzen (bewusst, mit Ausbaupfad)

- **E-Mail-Versand im Massenumfang**: Warteschlange über SMTP des Mandanten; für sehr große Verteiler externer Versanddienst (Schnittstelle vorbereitet: `outbound_messages`).
- **Öffnungsraten**: bewusst kein Tracking-Pixel (Datenschutz, E-017); gemessen werden Klicks und Reaktionen.
- **E-Mail-Eingang**: Webhook (JSON) statt IMAP-Abruf; IMAP als Ausbaustufe (Cronjob vorhanden).
- **SLA nach Geschäftszeiten**: derzeit Kalenderzeit.
- **Rechnungsstellung**: außerhalb des Umfangs (Buchhaltungsschnittstelle als Option).
