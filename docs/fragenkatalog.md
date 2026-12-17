# Fragenkatalog Marketing · Vertrieb · Kundenservice

Zielkriterium des Vollausbaus: Jede typische Frage aus Marketing, Vertrieb und Kundenservice lässt sich in CRMini beantworten bzw. als Vorgang abbilden – im Web, in der App und über die API, immer im Sichtbereich der fragenden Person. Was bewusst nicht enthalten ist, steht unter „Grenzen“.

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

## Abgleich mit der unabhängigen Fachabnahme (80 Fragen, 16.12.2026)

Eine unabhängige Prüfung hat einen eigenen Katalog mit 80 typischen CRM-Fragen aufgestellt. Abgedeckt waren zunächst nur **69 %**; dieser Katalog hatte die Lücken verschwiegen. Bericht: `docs/pruefberichte/2026-12-16-fachabnahme-unabhaengig.md`. Nachgerüstet (Branch `crm-luecken`, Tests in `tests/LueckenTest.php`):

| Frage (Nr. der Abnahme) | Lösung | Wo |
| --- | --- | --- |
| Angebot mit Positionen, Produkten, Rabatt, USt (V8, V11) | Positionen je Version (Produkt, Menge, Einzelpreis, Rabatt, 0/7/19 % USt), Summen netto/Steuer/brutto | Angebot → „Neue Version“ |
| Angebotsdokument und Versand (V10) | Druckfähiges Dokument (Browser: Drucken → PDF), Versand mit persönlichem Link zur Online-Ansicht `/q/{token}` | Angebot → „Angebotsdokument“, „An Kunden senden“ |
| DSGVO-Auskunft und -Löschung (Ü4, Ü5) | Auskunft als JSON über alle Datensätze der Person, Löschung durch Anonymisierung; Werbewiderspruch bleibt als Prüfsumme | Kontakt/Lead → „Datenschutz“ (Recht `privacy.admin`) |
| Einwilligung bei Lead-Überführung (V2), Widerruf sperrt die Adresse (M3) | Einwilligung samt Nachweis geht auf den Kontakt über; manueller Widerruf → Sperrliste | automatisch |
| Dubletten erkennen und zusammenführen (M15, V2) | Formular und E-Mail-Eingang ergänzen offene Leads, verknüpfen bekannte Kontakte; Zusammenführen von Kontakten und Unternehmen | `/duplicates` |
| Dateien an Datensätzen (S15, Ü15) | Anhänge an Tickets, Angeboten, Verträgen, Unternehmen, Kontakten, Chancen, Projekten, Leads, Aufträgen (Typprüfung, 10 MB, außerhalb des Webroots) | Detailseiten → „Dateien“ |
| Textbausteine (S10) | Bausteine mit Platzhaltern {{name}}, {{ticket}}, {{agent}} | `/settings` → Textbausteine; Ticket → Antwort |
| Öffentliche Hilfe / FAQ (S9) | veröffentlichte, als öffentlich markierte Wissensartikel | `/hilfe/{mandant}` |
| Tickets zusammenführen (S14), Vertrag am Ticket (S13) | Verlauf, Dateien, Aufgaben wandern ins Zielticket; Vertragsauswahl im Ticket | Ticket |
| SLA in Geschäftszeiten (S4) | Wochentage und Uhrzeit, Mandanten-Zeitzone | `/settings` → SLA |
| Pipelines und Phasen pflegen (V5) | mehrere Pipelines, Phasen anlegen/umbenennen/sortieren/löschen, Wahrscheinlichkeit | `/settings/pipelines` |
| Termine und geplante Anrufe (V7) | Anrufe/Meetings mit Fälligkeit erscheinen in Aufgaben und auf der Startseite | `/tasks`, Start |
| Kommunikationshistorie (Ü1) | versandte E-Mails in der Kundensicht (Kontakt, Unternehmen) | Kundensicht |
| MQL-Übergabe (M14) | Auslöser „Lebenszyklus geändert“ für Workflows | `/workflows` |
| Regelmäßige Kundenpflege (K12) | Auslöser „Kunde seit X Tagen ohne Kontakt“ (Einstellung care_days) | `/workflows` |
| Suche über alle Bereiche (Ü7) | zusätzlich Angebote, Verträge, Tickets, Kampagnen, Projekte, Wissensartikel | `/search` |
| Listenexport (Ü6) | Kontakte, Unternehmen, Leads, Chancen, Tickets, Verträge als CSV (Recht `*.export`) | Listen → „CSV-Export“ |
| Änderungsprotokoll (Ü3), Vertragshistorie (K14) | Protokoll für Administration; Vertragsänderungen mit alt/neu | `/admin/audit`, Vertrag |
| Firmenhierarchie, Rollen im Kaufprozess (V16) | Muttergesellschaft/Töchter; Entscheider, Beeinflusser, Einkauf … | Unternehmen, Kontakt |
| Eigene Felder (Ü14) | Text, Zahl, Datum, Auswahl, Ja/Nein je Bereich | `/settings/fields`, Detailseiten |
| Frei konfigurierbare Berichte (Ü10) | Berichtsbaukasten: Quelle × Gruppierung × Kennzahl × Zeitraum, CSV | `/reports/builder` |
| A/B-Test (M16) | Variante B im E-Mail-Schritt, Klick- und Reaktionsrate je Variante | Kampagne → Ablauf |
| Veranstaltungen (M10) | Beginn, Ort, Kapazität, Warteliste, Teilnahme | Kampagne (Art Veranstaltung/Webinar) |
| Zielgruppe rückt nach (M5) | neue Treffer laufender Kampagnen werden automatisch aufgenommen | Kampagne → „automatisch aufnehmen“ |
| NPS erheben (K9) | Sammelumfrage an eine Kontakt-Zielgruppe – nur mit Werbeeinwilligung, höchstens alle 90 Tage | Zielgruppe → „Umfrage senden“ |
| Kundenwert (K7) | gewonnene Chancen + bisheriger Vertragsumsatz | `/reports?r=customers` |

## Grenzen (bewusst, mit Ausbaupfad)

- **Rechnungen und Zahlungsstatus**: gehören in die Buchhaltung (z. B. büro+/DATEV); Ausbaupfad: Schnittstelle, die den Zahlungsstatus am Vertrag anzeigt.
- **Angebots-PDF auf dem Server**: Das Dokument wird über den Browser gedruckt bzw. als PDF gesichert (keine PDF-Bibliothek, E-002). Der Kunde nimmt online über den persönlichen Link an (E-023); keine qualifizierte elektronische Signatur.
- **E-Mail-Versand im Massenumfang**: Warteschlange über SMTP des Mandanten; für sehr große Verteiler ein externer Versanddienst (Schnittstelle vorbereitet: `outbound_messages`).
- **Öffnungsraten**: abgedeckt seit E-026 – je Mandant einschaltbar (Standard aus), nur Werbe-Mails mit Einwilligung, Näherungswert wegen Bildsperren und Vorabladen.
- **Bounces**: Unzustellbare Adressen werden derzeit von Hand markiert; automatische Bounce-Verarbeitung über den E-Mail-Eingang ist der nächste Schritt.
- **E-Mail-Eingang**: Webhook (JSON) statt IMAP-Abruf.
- **Kalender**: Termine, Anrufe und Aufgaben werden in CRMini geplant und lassen sich unter „Apps & Geräte“ als Kalender-Abo (ICS) in Outlook, Apple oder Google Kalender einbinden (nur lesend). Ein Zwei-Wege-Abgleich (Termine im Kalender anlegen → CRM) ist nicht enthalten.
- **Kundenportal**: Kundinnen und Kunden sehen Status und Verlauf ihres Tickets über den persönlichen Link aus jeder Antwortmail und können dort antworten (`/ticket/{token}`, 90 Tage gültig). Ein Portal mit eigenem Konto und Übersicht aller Tickets ist nicht enthalten. Öffentlich ist außerdem die Hilfe (FAQ).
- **App**: Angebotspositionen, Dateien, eigene Felder und die neuen Verwaltungsseiten gibt es nur im Web. Die App zeigt Angebote mit Gesamtbetrag.
