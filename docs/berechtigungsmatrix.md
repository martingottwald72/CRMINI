# Berechtigungsmatrix

## Ebenen

1. **Plattformbetrieb** (`users.is_operator`): Mandanten anlegen, Status/Tarif ändern, erste Einladung auslösen, technische Metadaten. **Kein** Zugriff auf CRM-Daten. Supportzugriff später als eigener, befristeter, protokollierter Vorgang mit Kundenfreigabe. Vergabe per `operator:create` (Kommandozeile) oder ohne SSH über `/_ops/operator` mit Betriebsschlüssel (E-031, nur bestehende aktive Konten, protokolliert). Test- sowie gesperrte/gekündigte Mandanten endgültig löschen nur mit Kürzel + Betriebsschlüssel, mit Sicherung und Protokoll (E-034).
2. **Mandantenrollen**: konfigurierbare Vorlagen aus Einzelrechten, je Mitgliedschaft mehrere.

## Einzelrechte

CRM-Ressourcen `company`, `contact`, `lead`, `opportunity`, `activity`, `quote`, `order`, `project` × Aktionen `read`, `create`, `update`, `assign`, `merge`, `delete`, `export`. Scope je Recht: `own` (eigene/zugewiesene), `team` (eigene + Teams), `tenant` (gesamter Mandant). `create` ohne Scope.
Zusätzlich: `users.admin` (Konten, Einladungen, Rollen, Teams), `tenant.admin` (Pipelines, Felder, Branding, Workflows). **Konto-Administration und CRM-Datenzugriff sind getrennt.**

## Standardvorlagen

| Recht | Mandanten-admin | Teamleitung | Beratung/Vertrieb | Lesen |
| --- | --- | --- | --- | --- |
| CRM read | tenant | team | team | tenant |
| CRM create | ✓ | ✓ | ✓ | – |
| CRM update | tenant | team | own | – |
| CRM assign | tenant | team | own | – |
| CRM merge | tenant | team | – | – |
| CRM delete | tenant | own | – | – |
| CRM export | tenant | team | – | – |
| users.admin | ✓ | – | – | – |
| tenant.admin | ✓ | – | – | – |

**Explizit freigegebene Datensätze** (`record_shares`): Lesen und – falls die Rolle `update` mit irgendeinem Scope hat – Ändern.

Rechnungen (`invoice`, E-039): Admin alles, Teamleitung wie CRM-Ressourcen, Beratung/Vertrieb nur `read` (team), Lesen `read` (tenant), Service/Marketing nichts. Rechnung aus Auftrag braucht `invoice.create` und Lesezugriff auf den Auftrag; Festschreiben, Senden, Bezahlt, Storno über `invoice.update`; *Einstellungen → Rechnungen* nur `tenant.admin`. Festgeschriebene Rechnungen sind für niemanden änderbar oder löschbar.

Dokumente (E-040/E-041): Dokumentvorlagen und Zahlungsbedingungen verwalten über `tenant.admin`; Zahlungsbedingung im Unternehmen zuordnen über `company.update` (nur Bedingungen des eigenen Mandanten); Angebotsdokument bearbeiten, Vorschau und Zurücksetzen über `quote.update` im Sichtbereich, nur im Status Entwurf/Versendet.

Sonderfälle: Auftrag anlegen braucht `order.create` **und** `project.create` sowie Lesezugriff auf die Chance. Folgechance braucht `opportunity.create` und Lesezugriff aufs Projekt. Meilensteine und Feedback laufen über `project.update`.

## Zusammenspiel

- Mehrere Rollen: je Recht gilt der weiteste Scope (Vereinigung).
- Teamwechsel: wirkt ab der nächsten Anfrage (Scope wird je Anfrage berechnet).
- Rechteentzug / Mitgliedschaft gesperrt: nächste Anfrage im Mandanten → 404. Konto gesperrt: `session_epoch` erhöht → Abmeldung überall.
- Letzte Administration: Entfernen der Rolle `admin` oder Sperren der letzten aktiven Mitgliedschaft mit `users.admin` wird abgelehnt.

## Durchsetzung

`Router` prüft das Routenrecht, `Authorizer::assertCan()` das Objekt, `Authorizer::scopeSql()` jede Liste, Suche, Zählung und jeden Export. Workflows prüfen beim Ausführen erneut.

## Vollausbau (E-018)

Neue Ressourcen im Scope-Modell: `campaign`, `case` (eigen = verantwortlich **oder zuständig**), `contract`, `product`, `kb`. Fachadministration: `marketing.admin` (Zielgruppen, Vorlagen, Formulare inkl. Designer, Mail-Catcher, Ergebnisse/CSV-Export und Einbindungscode, Scoring), `marketing.send` (Kampagne starten), `import.run`, `service.admin` (SLA), `workflow.admin`, `reports.read`, `privacy.admin` (Datenschutzanfragen; nur Systemrolle Administration).

Servicedesk (E-035): Servicepostfächer verwalten, prüfen, abrufen und Test-Eingang über `service.admin`; Kennzahlen über `reports.read` (Sichtbereich `case.read`); KI-Export über `case.export` (Sichtbereich des Exportrechts, protokolliert).

Ergänzungen (crm-luecken): Zusammenführen über `contact.merge`/`company.merge`/`case.merge` (beide Datensätze im Sichtbereich des Zusammenführungsrechts), Listenexport über `<ressource>.export` mit Sichtbereich des Exportrechts, Dateien über die Rechte am Elterndatensatz, Pipelines/Phasen, eigene Felder und Dokumentvorlagen (E-040) über `tenant.admin` (Auswahl der Vorlage je Angebot über `quote.update`), Änderungsprotokoll über `users.admin`, Textbausteine je Einsatzbereich über `service.admin` (Kundenservice), `marketing.admin` (Marketing) bzw. `tenant.admin` (Vertrieb, alle Mails), Liste für jedes dieser Rechte (E-036), NPS-Sammelversand über `marketing.send`. Newsletter und Verteiler (E-037): Seiten und Bearbeiten über `marketing.admin`, Testversand/Planen/Abbrechen zusätzlich `marketing.send`; Kontaktauswahl und Empfänger im Sichtbereich `contact.read` (beim Versand der planenden Person). Korrektur: Produktkatalog und Wissensartikel sind für Beratung und Teamleitung mandantenweit lesbar.

| Rolle | Schwerpunkt |
| --- | --- |
| Mandantenadministration | alles (tenant) |
| Teamleitung | CRM im Team, Kampagnen starten, Auswertungen |
| Beratung/Vertrieb | Lesen im Team, eigene ändern, Auswertungen im Sichtbereich |
| Marketing (neu) | Kampagnen, Kontakte, Leads, Unternehmen (tenant), Zielgruppen/Vorlagen/Formulare/Import, Versand |
| Kundenservice (neu) | Tickets (tenant), Wissensdatenbank, Kontakte/Unternehmen anlegen, Verträge/Projekte lesen |
| Lesen | alles lesen |

API und App nutzen exakt dieselben Rechte; Berichte, Synchronisation (Tombstones bei Rechteverlust) und Workflows filtern über `Authorizer::scopeSql`.

**Agenten-Schlüssel (E-030):** Rechte der erstellenden Person, zusätzlich eingeschränkt auf Unternehmen, Kontakte, Leads und Aktivitäten (Notizen, Aufgaben) sowie auf die beim Erstellen gewählten Rechte (nur lesen / lesen und schreiben / zusätzlich löschen). Erstellen und Widerrufen darf jede Person nur für sich selbst.
