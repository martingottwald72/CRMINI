---
titel: Newsletter und Verteiler
gruppe: Marketing
reihenfolge: 205
vorlagen: marketing/newsletters/index, marketing/newsletters/form, marketing/newsletters/report, marketing/lists/index, marketing/lists/form, marketing/lists/show
---
Mit Newslettern schreiben Sie viele Kontakte auf einmal an: Sie stellen einen **Verteiler** (Kontaktpool) zusammen, gestalten den Newsletter im Editor, hängen Dokumente an und planen den Versand. Es erhalten nur Kontakte mit erteilter Werbeeinwilligung eine Mail; gesperrte und abgemeldete Adressen bleiben außen vor. Jede Mail trägt automatisch einen Abmeldelink.

## Verteiler {#verteiler}

Ein Verteiler ist eine Liste von Kontakten, z. B. „Kunden-Info“ oder „Veranstaltungen“. Der Name erscheint für Empfänger auf der Abmeldeseite.

- `name` **Name** – sichtbar für Empfänger beim Abmelden.
- `description` **Beschreibung (intern)** – wofür der Verteiler gedacht ist.
- `segment_id` **Zielgruppe dynamisch einbeziehen** – optional: alle Treffer einer Zielgruppe gehören beim Versand automatisch dazu, zusätzlich zu den von Hand gewählten Kontakten.
- `public_name` **Name für Abonnenten (Themenauswahl)** – jeder Verteiler ist zugleich eine **Newsletter-Kategorie**. Dieser Name erscheint im Mail-Catcher und auf der Bestätigungsseite (leer: wie der Name).
- `public_description` **Kurzbeschreibung für Abonnenten** – z. B. „einmal im Monat, Neuigkeiten und Termine“.

Abonnenten sammeln Sie mit einem **Mail-Catcher** auf Ihrer Website (siehe Kapitel *Formulare und Formulardesigner*): Nach bestätigtem Double-Opt-In stehen sie mit Werbeeinwilligung in den gewählten Kategorien.

**Kontakte auswählen:** Suchen Sie nach Name, E-Mail oder Firma und filtern Sie nach Ort, Schlagwort und Einwilligung. Haken setzen und **Ausgewählte aufnehmen** – oder **Alle Treffer aufnehmen**. Sie sehen und wählen nur Kontakte in Ihrem Sichtbereich.

- `q` **Suche** – Name, E-Mail oder Firma.
- `city` **Ort** – genauer Ortsname des Kontakts.
- `tag` **Schlagwort** – nur Kontakte mit diesem Schlagwort.
- `consent` **Einwilligung** – *nur mit Einwilligung* (Standard) oder *alle Kontakte*.
- `contact_ids` **Auswahl** – Haken an den Kontakten, die aufgenommen oder entfernt werden sollen.

Unter **Kontakte im Verteiler** entfernen Sie Kontakte oder kennzeichnen sie als **abgemeldet** (z. B. nach einem Anruf). Abgemeldete bleiben sichtbar und werden auch über die Zielgruppe nicht wieder aufgenommen.

## Newsletter gestalten {#gestalten}

- `name` **Name (intern)** – z. B. „Kunden-Info Januar“.
- `subject` **Betreff** – Platzhalter möglich, z. B. „Neues für {{first_name}}“.
- `preheader` **Vorschautext** – kurzer Text, den viele Postfächer neben dem Betreff zeigen.
- `body_html` **Inhalt** – im Editor mit Überschriften, Fett, Kursiv, Listen, Zitaten, Links, Trennlinien und Bildern. Platzhalter: `{{first_name}}`, `{{last_name}}`, `{{company}}`, `{{email}}`, `{{tenant}}`. Eingefügter Code wird bereinigt: Skripte, Formulare und Formatierungen außerhalb der Werkzeugleiste entfallen.
- `list_ids` **Verteiler** – an wen der Newsletter geht; neben jedem Verteiler steht, wie viele Kontakte mit Einwilligung erreichbar sind.

**Bilder und Anhänge:** Laden Sie Dateien bis zusammen 10 MB hoch. Bilder setzen Sie über die Werkzeugleiste in den Text; sie gehen dann nicht zusätzlich als Anhang mit. Alle anderen Dateien (z. B. ein PDF-Programm) werden jeder Mail angehängt. Große Dokumente besser verlinken.

- `file` **Datei** – PDF, Bilder, Office-Dokumente, Text, ZIP.

**Vorschau** zeigt den Newsletter mit Ihren eigenen Daten. **Testversand** schickt ihn an Ihre eigene Adresse.

## Versand planen {#versand}

- `when` **Zeitpunkt** – *sofort* (mit dem nächsten Lauf des Zeitplans) oder *geplant am*.
- `send_at` **Versandzeitpunkt** – Datum und Uhrzeit in der Zeitzone des Mandanten.

Bis zum Versandstart können Sie den Newsletter weiter ändern oder die **Planung aufheben**. Beim Start ermittelt CRMini die Empfänger neu – im Sichtbereich der Person, die geplant hat – und reiht die Mails ein. Jede Adresse bekommt den Newsletter nur einmal, auch wenn sie in mehreren Verteilern steht. Ein laufender Versand lässt sich **abbrechen**; noch wartende Mails gehen dann nicht mehr hinaus.

Der Versand läuft über den Cronjob (`tick`, siehe Plattformbetrieb). Meldet er sich nicht, zeigt die Seite einen Hinweis. Im Testmandanten wird nie etwas versendet.

## Auswertung und Abmeldung {#auswertung}

Nach dem Versand zeigt die Seite versendete Mails, Öffnungsrate (nur wenn die Öffnungsmessung in den Einstellungen eingeschaltet ist), Klickrate, Abmeldungen und nicht versendete Mails mit Grund. **Als neuen Entwurf kopieren** übernimmt Inhalt, Verteiler und Dateien für die nächste Ausgabe.

Empfänger können sich auf zwei Wegen abmelden: **nur vom Verteiler** dieses Newsletters (andere Werbung, der sie zugestimmt haben, erhalten sie weiter) oder **ganz** (Einwilligung widerrufen, Adresse gesperrt). Postfächer wie Gmail bieten zusätzlich eine Ein-Klick-Abmeldung an; sie wirkt wie die vollständige Abmeldung. Jede Abmeldung steht im Einwilligungsprotokoll des Kontakts.
