# Unabhängige fachliche Abnahme (16.12.2026, Stand main 2cd92f2)

Prüfer: Rolle produkt-crm. Eigener Katalog mit 80 typischen CRM-Fragen, aufgestellt **vor** dem Lesen von `docs/fragenkatalog.md`. Bewertung nach Code-Lektüre. Eine Laufzeitprüfung war in dieser Rolle nicht möglich, die Tests liefen getrennt davon grün.

**Gesamturteil:** Fachlich nur teilweise erreicht. Der Kundenweg ist durchgängig, aber nicht „alle Fragestellungen“ sind abgedeckt.

| Bereich | voll | teilw. | fehlt | Quote |
|---|---|---|---|---|
| Marketing (17) | 11 | 5 | 1 | 79 % |
| Vertrieb (17) | 10 | 3 | 4 | 68 % |
| Service (16) | 9 | 3 | 4 | 66 % |
| Kundenpflege/Verträge (15) | 9 | 5 | 1 | 77 % |
| Bereichsübergreifend (15) | 6 | 4 | 5 | 53 % |
| **Gesamt (80)** | **45** | **20** | **15** | **69 %** |

## Wichtigste Lücken
1. **Angebote:** Positionen, Rabatt und Produkte fehlen (`quote_items` ist angelegt, wird aber nicht genutzt). Kein Dokument, kein Versand.
2. **DSGVO:** Auskunft und Löschung bzw. Anonymisierung je Person fehlen.
3. **Einwilligung:** Sie geht bei der Lead-Überführung verloren (LeadController:156). Ein manueller Widerruf schreibt keinen Sperrlisteneintrag.
4. **Dubletten:** Formular und E-Mail-Eingang legen ohne Prüfung neue Datensätze an. Es gibt kein Zusammenführen, obwohl das Recht `merge` existiert.
5. **Dateien:** Keine Anhänge an Tickets, Angeboten, Verträgen und Unternehmen.
6. **Service:** Es fehlen Textbausteine, ein Kundenportal bzw. eine öffentliche FAQ, das Verknüpfen und Zusammenführen von Tickets und die Vertragsauswahl im Ticketformular. SLA läuft nur in Kalenderzeit.
7. **Pipeline:** Phasen und Pipelines sind nicht pflegbar.
8. **Verlauf und Termine:** Versandte Mails fehlen in der Kundensicht. Geplante Anrufe und Meetings fehlen in den Aufgaben und auf der Startseite.
9. **MQL-Übergabe:** Es gibt keinen Workflow-Auslöser für den Wechsel des Lebenszyklus.
10. **Weiteres:**
    - Suche über nur 4 Objektarten
    - Audit ohne Oberfläche
    - Vertragsänderung ohne Audit-Eintrag
    - kein Listenexport
    - Segmente füllen sich nicht automatisch nach
    - kein A/B-Test
    - keine eigenen Felder
    - keine frei konfigurierbaren Berichte
    - kein CLV aus Verträgen
    - kein NPS-Sammelversand
    - kein Pflege-Auslöser „ohne Kontakt seit X Tagen“

Nebenbefunde:
- `OpportunityController::stage` und `LeadController::status` schreiben ohne Versionsprüfung.
- `Events::emit` überspringt ab Tiefe 3 auch die eingebauten Reaktionen.
- `Tick::timeTriggers` liest `LIMIT 500` ohne Sortierung.

Die vollständigen Tabellen je Frage (80 Zeilen) mit Fundstellen stehen in der Agentenantwort vom 16.12.2026. Die Behebung erfolgt auf Branch `crm-luecken` und wird hier nachgetragen.
