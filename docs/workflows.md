# Workflows (Automatisierung)

**Modell:** Auslöser → Bedingungen (alle/mindestens eine) → Aktionen (geordnet, optional verzögert). Editor unter `/workflows` mit Testlauf (ohne Seiteneffekte) und Laufprotokoll. Positivliste: `App\Workflow\Catalog`.

| Baustein | Positivliste |
| --- | --- |
| Auslöser (Ereignis) | Lead angelegt / Status geändert / 3 Tage unbearbeitet*, Kontakt/Unternehmen angelegt, Chance angelegt / Phase geändert / gewonnen / verloren / 14 Tage ohne Aktivität*, Angebot angenommen/abgelehnt, Auftrag angelegt, Projekt abgeschlossen, Vertrag angelegt / Verlängerung steht an* / gekündigt, Ticket angelegt / Status geändert / SLA überschritten*, Kampagnenteilnehmer reagiert/geklickt, Webformular bestätigt, Newsletter-Anmeldung bestätigt (Mail-Catcher), Umfrage beantwortet, Aufgabe überfällig*, Lebenszyklus des Kontakts geändert (z. B. Marketing-qualifiziert → Übergabe an Vertrieb), Kunde seit X Tagen ohne Kontakt* (Einstellung `care_days`) (*zeitgesteuert über `tick`; bereits ausgelöste Datensätze werden übersprungen, damit neue nicht verhungern) |
| Bedingungen | Feld (Positivliste je Ressource) ist gleich / ungleich / enthält / leer / nicht leer / größer / kleiner / einer von; „vorheriger/neuer Wert“ bei Änderungsereignissen |
| Aktionen | Aufgabe anlegen, interne Benachrichtigung, Feld setzen (Positivliste mit erlaubten Werten), Zuständigkeit setzen (nur Mitglieder), Schlagwort, E-Mail aus Vorlage (nur mit Einwilligung), zu Kampagne hinzufügen, Ticket anlegen, Chance anlegen, NPS-Umfrage senden, Lebenszyklus setzen |

**Sicherheit:** Regeln wirken nur im eigenen Mandanten, nie auf Rollen/Rechte/Mitgliedschaften; gesperrter Mandant → keine Läufe. Personen für Aufgaben/Hinweise werden immer gegen aktive Mitgliedschaften geprüft.

**Robustheit:** Kettentiefe ≤ 3, ≤ 20 Aktionen; `workflow_runs` UNIQUE(rule, event_key) und `workflow_queue` UNIQUE(rule, event_key, action_index) verhindern Doppelausführung; zeitgesteuerte Ereignisse haben deterministische Schlüssel (z. B. `contract.renewal_due:{id}:{laufzeitende}`). Fehler je Aktion landen im Laufprotokoll.

**Standardregeln (neue Mandanten):** Neuer Lead → Aufgabe „Lead qualifizieren“ (+2 Tage); Chance gewonnen → „Projektübergabe vorbereiten“; dringendes Ticket → Hinweis an Zuständige; SLA verletzt → Hinweis an Verantwortliche; Vertragsverlängerung → „Verlängerungsgespräch“ (+7 Tage); NPS ≤ 6 → Rückruf (Priorität hoch).

**Kampagnenabläufe** (Kampagnen-Workflow) sind davon getrennt: je Teilnehmer Schritte E-Mail → Warten → Verzweigung nach Reaktion → Aufgabe/Status/Hinweis, abgearbeitet durch `tick`.

**Cronjob:** `php bin/console tick` alle 5–15 Minuten (Zeit-Auslöser, verzögerte Aktionen, nachrückende Zielgruppen, Kampagnenschritte, SLA, Verträge, Mailversand, Aufräumen). Herzschlag sichtbar unter `/workflows`.
