---
titel: Kampagnen und Kampagnen-Workflow
gruppe: Marketing
reihenfolge: 200
vorlagen: marketing/campaigns/index, marketing/campaigns/form, marketing/campaigns/show
---
Eine Kampagne bündelt eine Marketingaktion: Ziel, Budget, Zielgruppe, Teilnehmer und einen **Ablauf** aus Schritten (E-Mail, Warten, Verzweigung, Aufgabe …), den jeder Teilnehmer automatisch durchläuft. Der Trichter zeigt, wie viele erreicht, geklickt, reagiert, zu Leads, Chancen und Kunden wurden – inklusive Kosten pro Lead und ROI.

## So baust du eine Kampagne {#ablauf}

1. **Neue Kampagne** → Name, Art, Ziel, Zeitraum, Budget, Zielgruppe → Speichern (Status *Geplant*).
2. **Ablauf** zusammenstellen: z. B. *E-Mail senden* → *Warten 3 Tage* → *Verzweigung nach Reaktion* (geklickt? dann Aufgabe „anrufen“, sonst Erinnerungs-Mail).
3. **Teilnehmer hinzufügen** – aus einer Zielgruppe oder per Import.
4. **Kampagne starten** (Recht `marketing.send`). Danach arbeitet der Cronjob die Schritte ab. **Pausieren**, **Fortsetzen**, **Abschließen** jederzeit.

> Werbe-Mails gehen nur an Personen mit erteilter Einwilligung, nie an gesperrte oder abgemeldete Adressen. Abmeldungen stoppen den Ablauf sofort. Im Testmandanten wird nichts verschickt.

## Kampagne anlegen – Felder {#felder}

- `name` **Name** – z. B. „Webinar Lagerprozesse Q1“. Auf der Kampagnenseite auch die **Bezeichnung** eines Schritts.
- `type` **Art** – *E-Mail, Veranstaltung, Webinar, Telefonaktion, Brief/Mailing, Social Media, Anzeigen, Messe, Sonstiges*. Auf der Kampagnenseite die **Art des Schritts**, siehe unten.
- `area_id` **Bereich** – ordnet die Kampagne einem Bereich (Anfragekategorie) zu, z. B. Vertrieb Beratung.
- `objective` **Ziel** – messbar formulieren, z. B. „20 qualifizierte Leads für Prozessberatung“.
- `start_date` **Start** – Beginn der Kampagne.
- `end_date` **Ende** – geplantes Ende der Kampagne (für Planung und Auswertung).
- `budget` **Budget (€)** – geplante Kosten.
- `actual_cost` **Ist-Kosten (€)** – tatsächliche Kosten; ohne Angabe rechnet CRMini mit dem Budget. Grundlage für *Kosten pro Lead* und *ROI*.
- `expected_revenue` **Erwarteter Umsatz (€)** – Planwert zum Vergleich mit dem tatsächlich gewonnenen Umsatz.
- `segment_id` **Zielgruppe** – die Zielgruppe der Kampagne. Auf der Kampagnenseite unter *Teilnehmer hinzufügen* auch die Quelle, aus der Teilnehmer übernommen werden.
- `auto_enroll` **Neue Treffer der Zielgruppe täglich automatisch aufnehmen** – solange die Kampagne läuft, kommen neue passende Personen von selbst dazu.
- `event_start` **Veranstaltung: Beginn** – Datum und Uhrzeit (bei Veranstaltung/Webinar).
- `event_location` **Veranstaltung: Ort / Link** – Adresse oder Webinar-Link.
- `capacity` **Veranstaltung: Plätze** – weitere Anmeldungen landen auf der Warteliste und rücken bei Absagen automatisch nach.
- `description` **Beschreibung** – interne Notizen.

## Ablauf (Kampagnen-Workflow) {#schritte}

Jeder Teilnehmer durchläuft die Schritte von oben nach unten.

- `template_id` **E-Mail-Vorlage** – Schritt *E-Mail senden*: welche Vorlage verschickt wird.
- `template_b_id` **Variante B (A/B-Test, optional)** – zweite Vorlage; die Teilnehmer werden zufällig auf A und B verteilt. Die Kampagnenseite zeigt Klick- und Reaktionsrate je Variante. Unter etwa 100 Empfängern je Variante sind Unterschiede oft Zufall.
- `days` **Wartezeit (Tage)** – Schritt *Warten*.
- `subject` **Aufgabe / Hinweistext** – Schritt *Aufgabe für Verantwortliche* oder *Interne Benachrichtigung*. Platzhalter: `{{name}}` (Teilnehmer) und `{{campaign}}` (Kampagne), z. B. „{{name}} anrufen“.
- `due_days` **Aufgabe fällig nach (Tagen)**.
- `if_status` **Verzweigung: wenn Status …** – Schritt *Verzweigung nach Reaktion*: z. B. *Geklickt* oder *Reagiert*.
- `then` **dann** – was bei zutreffender Bedingung passiert: *weiter*, *Ablauf beenden* oder *zu Schritt N*.
- `else` **sonst** – was sonst passiert, mit denselben Möglichkeiten.
- `status` **Status setzen auf** – Schritt *Teilnehmerstatus setzen* bzw. *Lead-Status setzen* (z. B. *Lead: Qualifiziert*). In der Teilnehmerliste setzt du den Status auch von Hand.

Schritt-Arten: *E-Mail senden (optional A/B-Test)*, *Warten*, *Aufgabe für Verantwortliche*, *Verzweigung nach Reaktion*, *Teilnehmerstatus setzen*, *Lead-Status setzen*, *Interne Benachrichtigung*.

## Teilnehmer {#teilnehmer}

Status: *Geplant, Angeschrieben, Geklickt, Reagiert, Warteliste, Angemeldet, Teilgenommen, Konvertiert, Unzustellbar, Abgemeldet, Ausgeschlossen*. Von Hand setzbar sind *Reagiert, Warteliste, Angemeldet, Teilgenommen, Ausgeschlossen, Unzustellbar*. **→ Chance** macht aus einem Teilnehmer direkt eine Verkaufschance (Status *Konvertiert*).

## Kennzahlen {#kennzahlen}

Trichter (Teilnehmer → Erreicht → Geklickt → Reagiert → Leads → Chancen → Gewonnen), Öffnungsrate (nur wenn die Messung eingeschaltet ist), Klickrate, Reaktionsquote, gewonnener Umsatz, Kosten, Kosten pro Lead und ROI. Workflow-Auslöser: „Kampagnenteilnehmer hat geklickt“ und „… hat reagiert“.
