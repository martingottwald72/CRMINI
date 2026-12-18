---
titel: Textbausteine
gruppe: Administration
reihenfolge: 515
zielgruppe: admin
vorlagen: snippets/index, snippets/form
---
Textbausteine sind wiederverwendbare Texte. Du legst fest, **wofür** sie gelten (Einsatzbereich), **für welchen Bereich**, **ab wann und bis wann** – und ob man sie beim Schreiben einfügt oder ob CRMini sie automatisch unter jede passende Mail setzt (z. B. Signatur, Pflichtangaben, Hinweis auf Betriebsferien).

Wer was pflegen darf: Kundenservice-Bausteine `service.admin`, Marketing-Bausteine `marketing.admin`, Vertriebsbausteine und Bausteine für alle Mails `tenant.admin`.

## Liste und Filter {#liste}

- `area` **Bereich** – nur Bausteine eines Bereichs oder nur die ohne Bereich (gelten überall).
- `channel` **Einsatzbereich** – Kundenservice, Vertrieb, Marketing oder alle Mails.
- `mode` **Verwendung** – zum Einfügen oder automatisch anhängen.
- `state` **Status** – *Gültig* (wird heute verwendet), *Geplant* (beginnt später), *Abgelaufen*, *Pausiert*.

Mit **kopieren** legst du einen neuen Baustein mit gleichem Inhalt an, z. B. den Ferienhinweis für das nächste Jahr – nur die Gültigkeit neu setzen.

## Felder {#felder}

- `title` **Titel** – Name in der Auswahlliste, z. B. „Signatur Service“.
- `body` **Text** – mit Platzhaltern (siehe [Platzhalter](/anleitung/platzhalter#textbausteine)). Unter dem Formular siehst du eine Vorschau mit Beispielwerten.
- `mode` **Verwendung** – *Zum Einfügen*: erscheint als Auswahl beim Schreiben (Ticketantwort, E-Mail an Kontakt oder Lead, Angebotsversand). *Automatisch an Mails anhängen*: steht unter jeder passenden ausgehenden Mail – nach deinem Text, vor Ticket-Link und Abmeldelink.
- `channel` **Einsatzbereich** – *Kundenservice* (Ticketantworten, Umfragen), *Vertrieb* (Einzelmails, Angebote), *Marketing* (Kampagnen, Workflows, Formularbestätigungen) oder *Alle Mails*.
- `area_id` **Bereich** – nur für Tickets, Kampagnen und Leads dieses Bereichs. Leer: gilt für alle.
- `position` **Reihenfolge** – kleinere Zahl steht weiter oben; mehrere angehängte Bausteine erscheinen in dieser Reihenfolge.
- `valid_from` **Gültig ab** – Datum in der Zeitzone des Mandanten; leer heißt sofort.
- `valid_until` **Gültig bis** – einschließlich; leer heißt unbegrenzt. Abgelaufene Bausteine werden weder angeboten noch angehängt.
- `active` **Aktiv** – zum vorübergehenden Abschalten, ohne die Gültigkeit zu ändern.

## Gut zu wissen {#hinweise}

- Angehängte Bausteine stehen nur in der versendeten Mail, nicht im Ticketverlauf. Beim Schreiben zeigt CRMini, welche Bausteine angehängt werden.
- Der Testmandant versendet nie Mails; die Bausteine kannst du dort trotzdem ausprobieren.
