---
titel: Formulare und Formulardesigner
gruppe: Marketing
reihenfolge: 230
vorlagen: marketing/forms/index, marketing/forms/new, marketing/forms/form, marketing/forms/embed, marketing/forms/results, marketing/forms/catchers
---
Mit dem Formulardesigner gestaltest du eigene Formulare für deine Website: Kontaktanfragen, Anmeldungen, Umfragen und Tests. Für jeden Anlass erfasst du andere Daten – mit Bereichen, Trennlinien, Hinweistexten und Seitenumbrüchen. Jedes Formular hat einen öffentlichen Link, den du verlinkst oder einbindest. Die Antworten landen geordnet in der Datenbank (eine Zeile je Frage und Eingang) und lassen sich auswerten und als CSV exportieren.

## Neues Formular {#neu}

- `name` **Name (intern)** – z. B. „Kontakt“, „Kundenumfrage 2027“ oder „Wissenstest Datenschutz“. Erscheint als Überschrift des Formulars.
- `preset` **Vorlage** – füllt die ersten Felder vor: *Kontaktformular*, *Umfrage* (Beispielfragen auf zwei Seiten), *Test / Quiz* (Beispielfrage mit richtiger Antwort) oder *Leeres Formular*. Beim Mail-Catcher: *nur E-Mail-Adresse* oder *Vorname, Nachname und E-Mail-Adresse*.
- `target` **Eingänge werden zu** – *Lead anlegen* (Interessent, mit Double-Opt-In), *Ticket anlegen* (Service-Anfrage) oder *Nur Ergebnisse speichern* (Umfrage, Test, Anmeldung ohne CRM-Datensatz). Bei Leads bekommt die Person eine Bestätigungsmail; erst nach dem Klick entsteht der Lead und gilt die Einwilligung (Workflow-Auslöser „Webformular bestätigt (neuer Lead)“).

## Felder gestalten {#designer}

Im Bereich **Felder und Aufbau** stehen alle Elemente in ihrer Reihenfolge. Mit ↑ und ↓ verschiebst du sie, **Entfernen** nimmt sie heraus, **Felder speichern** sichert alles. Ungespeicherte Änderungen gehen beim Verschieben oder Hinzufügen nicht verloren.

- `new_type` **Neues Element** – wähle den Typ und klicke **Hinzufügen**. Eingabefelder: Textzeile, Textfeld (mehrzeilig), E-Mail, Telefon, Zahl, Datum, Auswahlliste, Einfachauswahl (Optionen), Mehrfachauswahl (Häkchen), einzelnes Häkchen (Ja/Zustimmung) und Bewertung (Skala 1 bis 3…10). Gestaltung: **Bereich** (Überschrift mit Text als optische Trennung), **Trennlinie**, **Hinweistext** und **Seitenumbruch**. Die Knöpfe *+ Bereich*, *+ Trennlinie* und *+ Seitenumbruch* fügen diese direkt an.

Je Eingabefeld legst du fest:

- **Frage / Bezeichnung** und einen **Hilfetext** unter dem Feld.
- **Antwortmöglichkeiten** – bei Auswahlfeldern eine je Zeile. Im Test markierst du richtige Antworten mit einem `*` am Zeilenanfang, z. B. `* Berlin`, und vergibst **Punkte bei richtiger Antwort**. Bei der Mehrfachauswahl zählt die Frage nur, wenn genau die richtigen Antworten angehakt sind.
- **Pflichtfeld** – ohne Antwort lässt sich das Formular nicht absenden.
- **Übernehmen als** – füllt Name, Vorname, Nachname, E-Mail, Firma, Telefon oder Nachricht am Lead, Ticket bzw. Kontakt. Jede Zuordnung gibt es einmal. Formulare für Leads, Tickets und Newsletter brauchen ein Feld mit der Zuordnung *E-Mail*. Alle übrigen Antworten stehen in den Ergebnissen und in der Notiz am Lead oder Ticket.

**Seitenumbrüche:** Mit einem Seitenumbruch blättern Besucher seitenweise (Weiter/Zurück, „Seite 1 von 3“) – ideal für längere Umfragen und Tests. Die Bezeichnung des Seitenumbruchs ist die Überschrift der neuen Seite. Pflichtfelder werden vor dem Weiterblättern geprüft.

Jedes Feld hat einen festen **Feldnamen** (z. B. `abteilung`). Er bleibt nach dem Anlegen gleich, damit eingebundener Code und Auswertung zusammenpassen. Felder, die schon Antworten haben, verschwinden beim Entfernen nur aus dem Formular – ihre Antworten bleiben in den Ergebnissen erhalten. Ältere Formulare nutzen bis zum ersten Speichern die Standardfelder Name, E-Mail, Firma, Telefon und Nachricht; ihre Feldnamen bleiben dabei gleich.

Die **Vorschau** zeigt den zuletzt gespeicherten Stand, auch bei inaktiven Formularen, und sendet nichts ab. Mit **Kopieren** legst du eine inaktive Kopie mit allen Feldern für einen neuen Anlass an.

## Einstellungen {#einstellungen}

- `name` **Name (intern)** – Überschrift des Formulars.
- `target` **Eingänge werden zu** – siehe oben; ein Mail-Catcher bleibt ein Mail-Catcher.
- `mode` **Art** – *Formular*, *Umfrage* oder *Test / Quiz*. Beim Test zählen Auswahlfragen mit markierter richtiger Antwort.
- `show_score` **Punktzahl nach dem Absenden anzeigen (Test)** – die Person sieht z. B. „3 von 4 Punkten (75 %)“.
- `intro` **Einleitung über dem Formular** – beim Mail-Catcher der **Hinweistext**, z. B. was und wie oft du schreibst.
- `submit_label` **Beschriftung der Schaltfläche** – z. B. „Anmelden“ oder „Antworten senden“.
- `area_id` **Bereich** – bestimmt Zuständigkeit und ggf. Rundum-Verteilung.
- `campaign_id` **Kampagne zuordnen** – bestätigte Anmeldungen werden Teilnehmer mit Status *Angemeldet* (ideal für Veranstaltungen und Webinare).
- `consent_text` **Einwilligungstext (Checkbox)** – Pflicht bei Lead-Formularen und Mail-Catchern; wird mit Zeitpunkt und Herkunft protokolliert. Formuliere, wofür du Mails schickst – und ob Öffnungen und Klicks gemessen werden.
- `success_text` **Text nach dem Absenden** – z. B. „Danke! Bitte bestätigen Sie die Mail, die wir Ihnen gerade geschickt haben.“
- `is_active` **Formular ist aktiv** – inaktive Formulare zeigen „nicht verfügbar“.

Ein unsichtbares Fangfeld hält einfache Spam-Roboter ab.

## Mail-Catcher für den Newsletter {#mail-catcher}

Ein Mail-Catcher ist ein Anmeldeformular für deine Newsletter. Du findest ihn unter **Newsletter → Mail-Catcher**. Die Anmeldung läuft immer mit **Double-Opt-In**: Nach dem Absenden kommt eine Bestätigungsmail; erst der Klick auf den Link trägt die Person ein. Dann wird sie Kontakt (Lebenszyklus *Abonnent*) mit Werbeeinwilligung und Nachweis im Einwilligungsprotokoll und kommt in die gewählten Newsletter-Kategorien (Verteiler). Eine frühere Abmeldung hebt nur eine neue, bestätigte Anmeldung auf. Workflow-Auslöser: „Newsletter-Anmeldung bestätigt (Mail-Catcher)“.

Der einfachste Mail-Catcher hat nur E-Mail-Adresse, Hinweistext und Absenden. Weitere Felder (z. B. Name oder Interessen) fügst du im Designer hinzu.

- `lists` **Newsletter-Kategorien – Angeboten** – welche Verteiler zur Auswahl stehen. Beim ersten Mail-Catcher legt CRMini den Verteiler „Allgemeiner Newsletter“ an.
- `preselected` **Standard (vorausgewählt)** – diese Kategorien sind schon angehakt; ohne Auswahl gilt die erste.
- `topic_choice` **Themenwahl** – *Auf der Bestätigungsseite* (Standard: die Person wählt nach dem Klick auf den Link ihre Themen), *Im Formular* (Themen direkt beim Anmelden) oder *Keine Auswahl* (alle angebotenen Kategorien). Bei nur einer Kategorie entfällt die Auswahl.
- `confirm_text` **Text auf der Bestätigungsseite** – steht über der Themenauswahl.

**Durchgehender Ablauf:** 1. Newsletter-Kategorien anlegen (unter *Verteiler*, mit Name und Kurzbeschreibung für Abonnenten) → 2. Mail-Catcher bauen → 3. auf der Website einbinden → 4. Abonnenten bestätigen und wählen ihre Themen → 5. Newsletter anlegen und die Kategorien als Empfänger wählen → 6. versenden. Die Seite *Mail-Catcher* zeigt diese Schritte mit Häkchen, sobald sie erledigt sind.

## Ergebnisse und Export {#ergebnisse}

Unter **Ergebnisse** (beim Mail-Catcher **Anmeldungen**) siehst du die Zahl der Eingänge, je Frage die Verteilung der Antworten, den Durchschnitt bei Zahlen und Bewertungen und im Test den Anteil richtiger Antworten und die durchschnittliche Punktzahl. Die Tabelle zeigt die neuesten 200 Eingänge mit Verweis auf Lead, Ticket oder Kontakt. **Als CSV exportieren** liefert alle Eingänge mit einer Spalte je Frage (entfernte Felder mit dem Zusatz „entfernt“), Punktzahl und gewählten Themen; jeder Export wird protokolliert.

## Auf der Website einbinden {#einbinden}

Über **Auf Website einbinden** erzeugst du HTML-Code zum Kopieren in deine Website, z. B. in einen HTML-Block von WordPress, Jimdo oder Wix – für Formulare und Mail-Catcher gleich.

- `variant` **Art der Einbindung** – *Reines HTML ohne Gestaltung* übernimmt Schrift und Farben deiner Website. *HTML mit schlichter Gestaltung* bringt einfache Rahmen und einen Knopf mit. *Eingebettetes Fenster (iframe)* zeigt die CRMini-Seite in einem Rahmen.
- `width` **Breite** – Höchstbreite des Formulars, z. B. `100%`, `600px` oder `40rem`. Auf schmalen Bildschirmen wird es automatisch schmaler.
- `height` **Höhe in Pixeln (nur iframe)** – Höhe des Rahmens; ein iframe wächst nicht mit dem Inhalt.

Mit **HTML kopieren** landet der Code in der Zwischenablage. Die Vorschau zeigt das Formular ohne die Gestaltung deiner Website und sendet nichts ab. Nach dem Absenden sieht die Person die Danke-Seite von CRMini. Mehrseitige Formulare blättern nur im iframe seitenweise; als reines HTML stehen alle Seiten untereinander. Änderst du Felder oder Texte, kopiere den Code beim reinen HTML erneut – das iframe zeigt Änderungen sofort.
