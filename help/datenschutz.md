---
titel: Datenschutz, Einwilligung und Messung
gruppe: Nachschlagen
reihenfolge: 610
---
CRMini ist auf DSGVO-konforme Arbeit ausgelegt: Werbe-Mails nur mit nachweisbarer Einwilligung, Abmeldung mit einem Klick, Auskunft und Anonymisierung auf Knopfdruck, Messung von Öffnungen nur auf Wunsch. Dieses Kapitel fasst die Regeln zusammen.

## Einwilligung {#einwilligung}

- Stufen: *unbekannt*, *ausstehend (Double-Opt-In)*, *erteilt*, *widerrufen*, *Erteilung abgelehnt (Abmeldung)*.
- Werbe-Mails (Kampagnen, Workflow-Mails, NPS) gehen nur bei *erteilt* hinaus – nie an gesperrte oder abgemeldete Adressen.
- Jede Änderung landet mit Zeitpunkt, Person und Herkunft im **Einwilligungsprotokoll** (Kundensicht).
- Webformulare holen die Einwilligung per Double-Opt-In; Importe übernehmen sie nur mit angegebener Herkunft.
- Jede Werbe-Mail enthält einen Abmeldelink. Wer sich abmeldet, bleibt dauerhaft gesperrt – auch nach einer Anonymisierung (als Prüfsumme).

## Klick- und Öffnungsmessung {#messung}

- **Klicks** werden gezählt, solange *Klicks in Werbe-Mails zählen* eingeschaltet ist.
- **Öffnungen** misst CRMini nur, wenn die Administration es einschaltet (Standard: aus) – über ein unsichtbares Bild in Werbe-Mails. Der Einwilligungstext muss diese Messung nennen. Service-Mails werden nie gemessen.

## Auskunft und Löschung {#rechte}

Mit dem Recht `privacy.admin`: **Auskunft herunterladen (Art. 15)** und **Personenbezogene Daten löschen (Art. 17)** bei jedem Kontakt und Lead – siehe [Bedienung und gemeinsame Bausteine](/anleitung/gemeinsame-bausteine#datenschutz).

## Testmandant {#testmandant}

Testmandanten enthalten nur erfundene Daten mit Beispieladressen (example.com) und verschicken nichts an Kontakte. Zum Ausprobieren und Schulen.

## Datenschutzerklärung {#erklaerung}

Die Seite `/datenschutz` zeigt die Datenschutzerklärung des Betreibers; die Apps verlinken sie in den Einstellungen.
