---
titel: Webformulare
gruppe: Marketing
reihenfolge: 230
vorlagen: marketing/forms/index, marketing/forms/form, marketing/forms/embed
---
Webformulare sammeln Anfragen auf deiner Website: neue Interessenten (als Lead, mit Double-Opt-In) oder Service-Anfragen (als Ticket). Jedes Formular hat einen öffentlichen Link, den du verlinkst oder einbindest.

## Felder {#felder}

- `name` **Name** – erscheint als Überschrift des Formulars.
- `target` **Eingänge werden zu** – *Leads (Interessenten, mit Double-Opt-In)* oder *Tickets (Service-Anfragen)*. Bei Leads bekommt die Person eine Bestätigungsmail; erst nach dem Klick entsteht der Lead und gilt die Einwilligung (Workflow-Auslöser „Webformular bestätigt (neuer Lead)“).
- `area_id` **Bereich** – bestimmt Zuständigkeit und ggf. Rundum-Verteilung.
- `campaign_id` **Kampagne zuordnen** – bestätigte Anmeldungen werden Teilnehmer mit Status *Angemeldet* (ideal für Veranstaltungen und Webinare).
- `consent_text` **Einwilligungstext (Checkbox)** – Pflicht bei Lead-Formularen; wird mit Zeitpunkt und Herkunft protokolliert. Formuliere, wofür du Mails schickst – und ob Öffnungen und Klicks gemessen werden.
- `success_text` **Text nach dem Absenden** – z. B. „Danke! Bitte bestätigen Sie die Mail, die wir Ihnen gerade geschickt haben.“
- `is_active` **Formular ist aktiv** – inaktive Formulare zeigen „nicht verfügbar“.

Das Formular fragt Name, E-Mail, Firma, Telefon und Nachricht ab. Ein unsichtbares Fangfeld hält einfache Spam-Roboter ab.

## Auf der Website einbinden {#einbinden}

Über **Auf Website einbinden** (in der Übersicht und beim Bearbeiten) erzeugst du HTML-Code zum Kopieren in deine Website, z. B. in einen HTML-Block von WordPress, Jimdo oder Wix.

- `variant` **Art der Einbindung** – *Reines HTML ohne Gestaltung* übernimmt Schrift und Farben deiner Website. *HTML mit schlichter Gestaltung* bringt einfache Rahmen und einen Knopf mit. *Eingebettetes Fenster (iframe)* zeigt die CRMini-Seite in einem Rahmen.
- `width` **Breite** – Höchstbreite des Formulars, z. B. `100%`, `600px` oder `40rem`. Auf schmalen Bildschirmen wird es automatisch schmaler.
- `height` **Höhe in Pixeln (nur iframe)** – Höhe des Rahmens; ein iframe wächst nicht mit dem Inhalt.

Mit **HTML kopieren** landet der Code in der Zwischenablage. Die Vorschau zeigt das Formular ohne die Gestaltung deiner Website und sendet nichts ab. Nach dem Absenden sieht die Person die Danke-Seite von CRMini. Änderst du Name oder Einwilligungstext, kopiere den Code beim reinen HTML erneut – das iframe zeigt Änderungen sofort.
