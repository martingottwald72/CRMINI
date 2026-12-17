---
titel: Apps, Geräte und Kalender-Abo
gruppe: Erste Schritte
reihenfolge: 40
vorlagen: account/devices
---
CRMini gibt es auch als App für Mac, iPhone und iPad. Die App arbeitet offline mit einer lokalen Kopie und gleicht sich mit dem Server ab. Außerdem kannst du deine Termine als Kalender abonnieren.

## App verbinden {#app}

1. App öffnen und als Serveradresse die Adresse deines CRMini eintragen, z. B. `https://crm.deine-domain.de`.
2. Mit E-Mail und Passwort anmelden. Das Gerät erscheint danach unter *Angemeldete Geräte*.
3. Jedes Gerät hat einen eigenen Zugangsschlüssel, der 180 Tage gilt. Die App sieht genau die Daten, die du auch im Browser siehst.

Änderungen, die du offline machst, überträgt die App beim nächsten Abgleich. Hat jemand denselben Datensatz zwischenzeitlich geändert, meldet die App einen Konflikt, statt still zu überschreiben.

## Geräte abmelden {#abmelden}

**Abmelden** neben einem Gerät macht dessen Schlüssel sofort ungültig – etwa bei Verlust des Telefons.

## Agenten-Schlüssel (API) {#agenten}

Mit einem Agenten-Schlüssel können KI-Agenten (z. B. Claude) oder Automatisierungen über die JSON-API Leads, Unternehmen und Kontakte anlegen und ändern sowie Notizen und Aufgaben dazu erfassen und bearbeiten. Die Beschreibung aller Endpunkte steht unter `/api/v1/openapi.json` – die meisten Agenten können sie direkt einlesen.

- `name` **Name des Agenten** – erscheint in der Liste und im Änderungsprotokoll bei jeder Änderung des Agenten, z. B. „Claude Vertriebsassistent“.
- `days` **Gültig für** – nach Ablauf funktioniert der Schlüssel nicht mehr; dann einfach einen neuen erstellen.
- `access` **Rechte** – *Lesen, anlegen und ändern* oder *Nur lesen*. Der Schlüssel kann nie mehr als du selbst: Er sieht nur deinen Sichtbereich und darf nur, was deine Rolle darf.
- `can_delete` **Auch löschen erlauben** – standardmäßig aus. Gelöscht wird wie im Browser: Der Datensatz wird als gelöscht markiert und verschwindet aus allen Listen.

Der Schlüssel wird **nur einmal** angezeigt – gleich im Agenten hinterlegen. **Widerrufen** macht ihn sofort ungültig. Angebote, Tickets, Kampagnen, Abgleich und Einstellungen bleiben für Agenten-Schlüssel gesperrt.

## Kalender abonnieren {#kalender}

Deine geplanten Termine, Anrufe und Aufgaben als Kalender-Abo (ICS) für Outlook, Apple Kalender oder Google Kalender. Enthalten sind nur Betreff, Zeit und Firma. Die Abo-Adresse wird nur einmal angezeigt – gleich in den Kalender übernehmen. **Abo beenden** macht die Adresse ungültig; der Kalender aktualisiert sich je nach Programm alle paar Stunden.
