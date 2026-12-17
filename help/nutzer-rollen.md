---
titel: Nutzer, Rollen, Teams und Änderungsprotokoll
gruppe: Administration
reihenfolge: 520
zielgruppe: admin
vorlagen: admin/members, admin/audit
---
Unter *Nutzer & Rollen* lädst du Personen ein, vergibst Rollen und Teams und sperrst Zugänge. Das *Änderungsprotokoll* zeigt, wer wann was geändert hat. Nötig ist das Recht `users.admin`.

## Person einladen {#einladen}

- `email` **E-Mail-Adresse** – an diese Adresse geht der Einladungslink. Er ist 72 Stunden gültig, einmal verwendbar und nur für diese Adresse und diesen Mandanten.
- `role_id` **Rolle** – die Startrolle, siehe Tabelle unten.

*Offene Einladungen* lassen sich **neu ausstellen** (neuer Link, alter wird ungültig) oder **widerrufen**.

## Mitglieder {#mitglieder}

- `role_ids` **Rollen** – eine Person kann mehrere Rollen haben; es gilt jeweils das weitestgehende Recht.
- `team_ids` **Teams** – bestimmt den Sichtbereich „Team“.
- `status` **Status** – *Aktiv* oder *Gesperrt*. Gesperrte Personen können sich nicht mehr anmelden; ihre App-Zugänge und ihr Kalender-Abo werden ungültig. Die letzte Administration kann nicht gesperrt oder entfernt werden.

## Teams {#teams}

- `name` **Neues Team** – z. B. „Vertrieb Nord“ oder „Support“. Teams steuern, wer was sieht, und dienen der Rundum-Verteilung von Leads.

## Rollen und Rechte {#rollen}

| Rolle | Sieht | Darf |
|---|---|---|
| Mandantenadministration | alles | alles, inklusive aller Verwaltungsrechte |
| Teamleitung | Daten des Teams | anlegen, ändern und zuweisen im Team, Kampagnen starten, Auswertungen |
| Beratung/Vertrieb | Daten des Teams | anlegen; eigene Datensätze ändern und zuweisen; Auswertungen |
| Marketing | Kampagnen, Kontakte, Leads, Unternehmen | Marketing verwalten, Kampagnen starten, importieren, Auswertungen |
| Kundenservice | Tickets, Wissensdatenbank, Kunden, Verträge | Tickets bearbeiten, Wissensartikel pflegen, Auswertungen |
| Lesen | alles | nur lesen |

Sichtbereiche: **eigene** (nur, wofür ich verantwortlich bin), **Team** (alles meiner Teams), **Mandant** (alles). Handlungen: lesen, anlegen, ändern, zuweisen, zusammenführen, löschen, exportieren.

Verwaltungsrechte:

| Recht | Erlaubt |
|---|---|
| `users.admin` | Nutzer, Einladungen, Rollen, Teams verwalten |
| `tenant.admin` | Mandanteneinstellungen, Pipelines, Bereiche verwalten |
| `marketing.admin` | Segmente, Vorlagen, Formulare, Lead-Scoring verwalten |
| `marketing.send` | Kampagnen starten und E-Mails versenden |
| `import.run` | Adressen importieren (CSV) |
| `service.admin` | SLA-Richtlinien und Service-Einstellungen verwalten |
| `workflow.admin` | Workflows (Automatisierung) verwalten |
| `reports.read` | Auswertungen ansehen (im eigenen Sichtbereich) |
| `privacy.admin` | Datenschutzanfragen bearbeiten (Auskunft, Anonymisierung) |

> Ausblenden ist kein Schutz: CRMini prüft jedes Recht auf dem Server – in Listen, Suche, Exporten, Dateien, Auswertungen, Workflows und in der App.

## Änderungsprotokoll {#protokoll}

- `q` **Aktion oder Bereich** – filtert, z. B. „export“, „contact“ oder „privacy“.
- `user` **Person** – nur Änderungen dieser Person.

Protokolliert werden u. a. Anlegen, Ändern, Zusammenführen, Exporte, Datenschutzaktionen, Rollen- und Statusänderungen mit Zeitpunkt und Person.
