---
titel: Servicedesk – Postfach, Kennzahlen, KI-Export
gruppe: Kundenservice
reihenfolge: 305
vorlagen: service/mailboxes/index, service/mailboxes/form, service/metrics/index, service/metrics/export
---
Der Servicedesk holt Kundenmails aus einem eigenen Postfach (z. B. service@ihre-firma.de) und macht daraus Tickets oder ergänzt den Verlauf. Antworten aus dem Ticket gehen mit diesem Postfach als Absender hinaus. Kennzahlen zeigen Menge, Geschwindigkeit und Qualität; gelöste Tickets lassen sich als vollständiger Verlauf zum Anlernen einer KI exportieren.

## Servicepostfach einrichten {#postfach}

Unter *Tickets → Postfächer* (Recht `service.admin`). Abgerufen wird per IMAP, verschlüsselt (SSL/TLS oder STARTTLS). Beim ersten Abruf übernimmt CRMini nur Mails, die **nach** dem Einrichten eingehen.

- `name` **Bezeichnung (Absendername)** – erscheint als Absender, z. B. „Kundenservice Musterfirma“.
- `email` **E-Mail-Adresse** – die Adresse des Postfachs; Kunden antworten dorthin.
- `area_id` **Bereich für neue Tickets** – leer = Zuordnung nach Schlüsselwörtern. Der Bereich bestimmt die Standard-Zuständigkeit.
- `default_priority` **Priorität neuer Tickets** – meist *Normal*.
- `send_ack` **Eingangsbestätigung** – kurze Mail mit Ticketnummer an den Absender; nie an Abwesenheitsnotizen, Newsletter oder Rückläufer, höchstens eine je Adresse in 10 Minuten.
- `is_active` **Aktiv** – nur aktive Postfächer werden abgerufen.
- `imap_host` **IMAP-Server** – bei ALL-INKL der Servername aus dem KAS, z. B. `w0123456.kasserver.com`.
- `imap_encryption` **Verschlüsselung** – *SSL/TLS* (Port 993) oder *STARTTLS* (Port 143).
- `imap_port` **Port** – leer = passend zur Verschlüsselung.
- `folder` **Ordner** – meist `INBOX`.
- `imap_user` **Benutzername** – bei ALL-INKL der Postfachname, z. B. `m0123456`.
- `imap_pass` **Passwort** – wird verschlüsselt gespeichert und nie wieder angezeigt; leer lassen, um es zu behalten.
- `import_unseen` **Vorhandene ungelesene übernehmen** – beim ersten Abruf zusätzlich die bereits ungelesenen Mails übernehmen.
- `smtp_host` **SMTP-Server** – optional. Mit eigenem SMTP gehen Antworten direkt von der Postfachadresse hinaus; ohne Angabe nutzt CRMini den zentralen Versand und setzt die Postfachadresse als „Antwort an“.
- `smtp_encryption` **Verschlüsselung (SMTP)** – *SSL/TLS* (Port 465) oder *STARTTLS* (Port 587).
- `smtp_port` **Port (SMTP)** – leer = passend zur Verschlüsselung.
- `smtp_user` **Benutzername (SMTP)** – leer = wie IMAP.
- `smtp_pass` **SMTP-Passwort** – leer = wie IMAP.

Mit **Verbindung prüfen** testest du Anmeldung und Ordner, mit **Jetzt abrufen** holst du sofort neue Mails.

## Wann wird abgerufen? {#abruf}

- Automatisch über den Cronjob `/_ops/tick` (alle 5–15 Minuten, siehe Betrieb).
- Ohne Cronjob beim Öffnen der Ticketliste, höchstens alle 3 Minuten (nach einem Fehler erst nach 15 Minuten).
- Jede Mail wird genau einmal verarbeitet und danach im Postfach als gelesen markiert. Das **Eingangsprotokoll** zeigt für die letzten 50 Mails Absender, Betreff und Ergebnis (*Neues Ticket, Verlauf ergänzt, Ignoriert, Fehler*).
- Im Testmandanten werden keine echten Postfächer abgerufen. Dort hilft der **Test-Eingang**.

## Zuordnung zu bestehenden Tickets {#zuordnung}

1. Antwort auf eine Mail aus CRMini (Antwort, Eingangsbestätigung): Zuordnung über die Kennung der Mail – auch ohne Ticketnummer im Betreff.
2. Ticketnummer im Betreff, z. B. „AW: [T-2026-001] …“ – nur vom bekannten Absender (Anfragende Adresse oder Kontakt des Tickets). Von anderen Adressen entsteht ein neues Ticket.
3. Zusammengeführte Tickets: die Nachricht landet im Zielticket.

Zitierter Text („Am … schrieb …“, „> …“) und Signaturen ab „-- “ werden abgeschnitten, Anhänge erlaubter Typen (bis 10 MB) hängen am Ticket. Abwesenheitsnotizen, Newsletter und Mails der eigenen Adresse werden ignoriert; Rückläufer stehen als Notiz im Ticket.

## Test-Eingang {#test}

Spielt eine Mail ein, als käme sie im Postfach an – mit derselben Verarbeitung.

- `from` **Absender** – z. B. `kunde@example.com`.
- `subject` **Betreff** – für eine Antwort auf ein Ticket mit Nummer, z. B. „AW: [T-2026-001] Drucker“.
- `text` **Text** – der Inhalt der Mail.

## Kennzahlen {#kennzahlen}

*Tickets → Kennzahlen* (Recht `reports.read`, nur Tickets im eigenen Sichtbereich). Grundlage sind die im Zeitraum eingegangenen Tickets ohne zusammengeführte Dubletten; Zeiten in Kalenderzeit.

- `from` **Von** – Beginn des Zeitraums; Schnellwahl 30 Tage, 90 Tage, 12 Monate.
- `to` **Bis** – Ende des Zeitraums.
- `area` **Bereich** – nur Tickets dieses Bereichs.
- `assignee` **Bearbeitung** – nur Tickets dieser zuständigen Person.
- `channel` **Kanal** – nur Tickets aus diesem Eingangskanal.
- **Jetzt:** offene Tickets, wartend, nicht zugewiesen, Frist überschritten.
- **Menge:** Eingang, gelöst, Kundennachrichten je Ticket, Verlauf je Woche bzw. Monat.
- **Geschwindigkeit:** Erstreaktion und Lösungszeit als Median, Durchschnitt und 90-%-Wert; Anteil in der SLA-Frist.
- **Qualität:** Rückfragen je Ticket und Anteil Tickets mit Rückfrage, Erstlösungsquote (gelöst mit höchstens einer Antwort, ohne Rückfrage und ohne Wiedereröffnung), Wiedereröffnungsquote, Antworten bis zur Lösung, Zufriedenheit.
- Tabellen **je Bearbeitung, je Bereich, je Kanal** mit denselben Werten.

## Lösungen für KI exportieren {#ki-export}

*Kennzahlen → Lösungen für KI exportieren* (Recht `case.export`, Sichtbereich des Exportrechts). Exportiert gelöste und geschlossene Tickets als JSON Lines (eine Zeile je Ticket). Jeder Export wird protokolliert.

- `from` **Gelöst ab** – Beginn des Zeitraums (Datum der Lösung).
- `to` **bis** – Ende des Zeitraums.
- `area` **Bereich** – optional.
- `format` **Format** – *Vollständiger Verlauf*: Betreff, Beschreibung, alle Nachrichten mit Rolle (kunde, service, intern), Zeit und Rückfrage-Kennzeichen, Lösung, Kennzahlen. *Chat-Format*: `messages` mit system, user (Kunde) und assistant (Service), endet mit der Antwort des Service – passend zum Feinabstimmen von Sprachmodellen.
- `pseudonymize` **Personenbezogene Angaben** – Standard: ersetzen (E-Mail, Telefon, IBAN, Namen von Kunden, Firmen und Mitarbeitenden, Ticketnummer). Die Ersetzung erkennt nicht jede Angabe im Freitext; vor dem Training Zweck und Rechtsgrundlage prüfen.
- `only_resolution` **Nur Tickets mit Lösungstext** – nur Tickets, bei denen eine Lösung eingetragen ist.
- `notes` **Interne Notizen mitnehmen** – nur im vollständigen Verlauf.
