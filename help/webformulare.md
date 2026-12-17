---
titel: Webformulare
gruppe: Marketing
reihenfolge: 230
vorlagen: marketing/forms/index, marketing/forms/form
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
