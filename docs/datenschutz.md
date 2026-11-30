# Datenschutz – Konzept und offene Entscheidungen

Keine Rechtsberatung. Vor Einsatz mit echten Kundendaten mit einer fachkundigen Person prüfen.

## Rollenverteilung

- Für eigene CRM-Daten im eigenen Mandanten: Martins Beratungshaus = Verantwortlicher.
- Für Kundenmandanten: Kunde = Verantwortlicher, Betreiber = **Auftragsverarbeiter** → AV-Vertrag mit jedem Kunden; ALL-INKL = Unterauftragsverarbeiter (dessen AV-Vertrag prüfen).

## Umsetzung im System

| Pflicht | Umsetzung |
| --- | --- |
| Berichtigung | Bearbeiten im CRM, Audit-Eintrag |
| Auskunft | Export je Kontakt (geplant, Recht `contact.export`) |
| Löschung | Soft-Delete sofort unsichtbar; endgültige Löschung nach Frist; Anonymisierung von Aktivitäten |
| Mandantenkündigung | Sperre → Export bereitstellen → Löschfrist → Löschung; Backups laufen nach Rotationsfrist aus |
| Protokolle | minimal: Aktion, Ressource, ID, Zeit, Akteur – keine Inhalte |

## ⚠ Von Martin vor Echtbetrieb zu entscheiden

1. Aufbewahrungsfristen (Vorschlag: Audit 12 Monate, gelöschte Datensätze 30 Tage, Backups 30 Tage)
2. AV-Vertrag-Vorlage für Kunden und TOM-Dokumentation
3. Prüfung des ALL-INKL-AV-Vertrags für SaaS-Weitergabe
4. Datenschutzhinweise und Impressum der Produktseite
5. Umgang mit Supportzugriff (Freigabeprozess)
6. MFA-Pflicht für alle Nutzer oder nur Admins
