---
titel: Bedienung und gemeinsame Bausteine
gruppe: Erste Schritte
reihenfolge: 30
global: ja
vorlagen: partials/timeline, partials/owner-fields, partials/attachments, partials/custom-fields, partials/customer360, partials/mail-form, partials/rich-editor, partials/privacy, partials/fields
---
Viele Seiten in CRMini sind gleich aufgebaut: oben Titel und Hauptaktion, darunter Angaben, Verlauf, Dateien und – bei Personen – die Kundensicht. Dieses Kapitel erklärt die Bausteine, die überall vorkommen.

## Grundregeln der Bedienung {#bedienung}

- **Pflichtfelder** sind mit * markiert. Fehlt etwas, bleibt das Formular stehen und zeigt oben, was zu tun ist.
- **Speichern** übernimmt Änderungen; **Abbrechen** verwirft sie. Erfolgsmeldungen erscheinen oben und bleiben stehen, bis du weiterklickst.
- **Gleichzeitige Änderungen:** Hat jemand anderes denselben Datensatz inzwischen geändert, speichert CRMini nicht still darüber, sondern meldet einen Konflikt. Seite neu laden, Änderungen erneut eintragen.
- **Sichtbereich:** Du siehst nur, was deine Rolle erlaubt (eigene Datensätze, die deines Teams oder alle). Fehlt ein Menüpunkt, fehlt dir das Recht – frag die Administration.
- **Tastatur:** Alles ist per Tab bedienbar. *Escape* schließt Menüs und die Hilfe, **F1** öffnet die Hilfe zum aktiven Feld.
- **CSV-Export:** Listen mit dem Link *CSV-Export* lassen sich für Excel herunterladen – nur mit Exportrecht und nur im eigenen Sichtbereich. Beträge stehen in Euro, eigene Felder als zusätzliche Spalten.
- **Hilfe:** Der Kapitän unten rechts zeigt die Erklärung zum zuletzt angeklickten Feld direkt daneben. Im Hilfefenster kannst du die ganze Anleitung durchsuchen.

## Verantwortlich und Team {#zustaendigkeit}

- `owner_user_id` **Verantwortlich** – wer sich um den Datensatz kümmert. Bestimmt, wer ihn im Sichtbereich „eigene“ sieht, und wen Workflows benachrichtigen. Andere Personen kannst du nur eintragen, wenn du zuweisen darfst.
- `team_id` **Team** – ordnet den Datensatz einem Team zu. Personen mit Sichtbereich „Team“ sehen alles ihres Teams.

## Verlauf & nächste Schritte {#verlauf}

Unter *Gespräch dokumentieren oder Aufgabe planen* hältst du fest, was passiert ist, und planst, was als Nächstes kommt. Alles erscheint chronologisch im Verlauf.

- `type` **Art** – *Anruf*, *Meeting*, *E-Mail (dokumentiert)*, *Notiz* oder *Aufgabe*. Eine dokumentierte E-Mail wird nicht verschickt, nur festgehalten.
- `due_at` **Datum / Fälligkeit** – leer heißt „jetzt“. Bei Aufgaben ist es die Fälligkeit; Anrufe und Termine in der Zukunft werden als geplant vorgemerkt.
- `plan` **Als geplanten Anruf/Termin vormerken** – erscheint dann in *Aufgaben*, auf der Startseite und im Kalender-Abo.
- `subject` **Betreff** – kurz und eindeutig, z. B. „Rückruf wegen Angebot“.
- `body` **Notiz** – Gesprächsinhalt, Ergebnisse, Vereinbarungen.
- `assignee_user_id` **Zuständig (für Aufgaben)** – wer die Aufgabe erledigen soll; leer heißt „ich“. Die Person bekommt eine Benachrichtigung.

## Dateien {#dateien}

- `file` **Datei hochladen** – Angebote, Protokolle, Fotos, Mails. Erlaubt sind PDF, Bilder (PNG, JPG, GIF, WebP), Text, CSV, E-Mails (EML, MSG), Word, Excel, PowerPoint, OpenDocument und ZIP bis 10 MB. Wer den Datensatz sehen darf, darf die Datei laden; ändern darf, wer den Datensatz ändern darf.

## Weitere Angaben (eigene Felder) {#eigene-felder}

- `cf` **Eigene Felder** – Felder, die deine Administration zusätzlich angelegt hat (Text, Zahl, Datum, Auswahl, Ja/Nein). Sie erscheinen unter *Weitere Angaben*, in Zielgruppen, Exporten und im Berichtsbaukasten.

## Kundensicht (360°) {#kundensicht}

Bei Kontakten und Leads zeigt die *Kundensicht* auf einen Blick: Schlagwörter, Lebenszyklus und Punktzahl, Einwilligung, Kampagnen, verschickte E-Mails, Tickets, Verträge und Bewertungen.

- `tag` **Schlagwort** – frei wählbare Markierung, z. B. „Messe 2026“ oder „VIP“. Nutzbar in Zielgruppen und Workflows. Mit × entfernen.
- `status` **Status der Einwilligung** – *erteilt*, *widerrufen* usw. Nur mit erteilter Einwilligung gehen Werbe-Mails hinaus.
- `source` **Herkunft / Nachweis** – woher die Einwilligung stammt, z. B. „Visitenkarte Messe“ oder „E-Mail vom 03.12.“. Pflicht für den Nachweis nach DSGVO; jede Änderung landet im *Einwilligungsprotokoll*.

## E-Mail schreiben {#email}

Bei Kontakten und Leads mit Adresse (ohne Sperre und ohne Widerspruch) kannst du eine persönliche Nachricht senden. Sie wird über die Warteschlange verschickt und im Verlauf festgehalten. Keine Werbung über diesen Weg.

- `subject` **Betreff** der Mail.
- `snippet_id` **Textbaustein** – übernimmt einen gültigen Vertriebsbaustein (bei Leads auch aus dem Bereich des Leads) ins Textfeld (siehe [Textbausteine](/anleitung/textbausteine)).
- `body` **Text** der Mail, mit Formatierung (siehe unten). Höchstens 50 Mails pro Stunde und Person. Automatisch angehängte Bausteine (z. B. Signatur) stehen als Hinweis darunter.

## Mail-Editor und Anhänge {#mail-editor}

Überall, wo du eine Mail schreibst – *E-Mail schreiben* bei Kontakten und Leads, Antworten im Ticket, *An Kunden senden* beim Angebot –, steht derselbe Editor bereit.

- **Werkzeugleiste:** fett, kursiv, unterstrichen, Zwischenüberschrift, Aufzählung, Nummerierung, Zitat, Link einfügen oder entfernen und *Formatierung entfernen*. Kurzbefehle: Strg+B, Strg+I, Strg+U (Mac: ⌘). Mit Tab erreichst du die Leiste, mit den Pfeiltasten wechselst du zwischen den Knöpfen.
- **Einfügen aus Word oder Webseiten:** Fettung, Listen und Links bleiben, Schriftarten, Farben, Tabellen und Bilder fallen weg. Der Empfänger bekommt die formatierte Fassung und zusätzlich eine reine Textfassung.
- **Links** sind nur mit `https://`, `http://` oder `mailto:` möglich.
- `attachments` **Anhänge** – eine oder mehrere Dateien wählen: bis zu 10 Dateien, zusammen höchstens 15 MB; erlaubt sind PDF, Bilder, Office-Dokumente, Text, E-Mail und ZIP. Neue Dateien legt CRMini zusätzlich unter *Dateien* am Kontakt, Lead, Ticket oder Angebot ab – so bleibt nachvollziehbar, was verschickt wurde.
- `attach_existing` **Vorhandene Dateien mitsenden** – Dateien, die schon am Datensatz liegen (z. B. das Angebot als PDF), per Häkchen anhängen.

Ohne JavaScript erscheint ein einfaches Textfeld; Absätze und Links werden dann automatisch übernommen.

## Datenschutz: Auskunft und Löschung {#datenschutz}

Mit dem Recht *Datenschutzanfragen* (`privacy.admin`) erscheinen bei Personen zwei Aktionen:

- **Auskunft herunterladen (Art. 15)** – alle gespeicherten Daten zur E-Mail-Adresse als Datei.
- **Personenbezogene Daten löschen (Art. 17)** – anonymisiert alle Kontakte und Leads mit derselben Adresse. Name, Kontaktdaten, Notizen, Formulareingaben, Dateien und Nachrichteninhalte werden entfernt; Chancen, Verträge und Tickets bleiben ohne Personenbezug. Ein Werbewiderspruch bleibt als Prüfsumme gespeichert, damit die Person nie wieder angeschrieben wird.
- `confirm` **Bestätigung** – zur Sicherheit das Wort ANONYMISIEREN eintippen. Nicht umkehrbar.
