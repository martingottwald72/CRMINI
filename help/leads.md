---
titel: Leads
gruppe: Vertrieb
reihenfolge: 100
vorlagen: crm/leads/index, crm/leads/form, crm/leads/show
---
Ein Lead ist eine Anfrage oder ein Interessent, der noch nicht geprüft ist – aus Telefonat, Webformular, Messe, Import oder Kampagne. Du qualifizierst ihn und überführst ihn dann in eine Verkaufschance; dabei legt CRMini Unternehmen und Kontakt automatisch an.

## Ablauf {#ablauf}

1. **Erfassen** – über *Lead erfassen* (Startseite oder Leadliste). Webformulare, E-Mail-Eingang und Import legen Leads automatisch an.
2. **Kontaktieren** – Gespräch im Verlauf festhalten, Status auf *Kontaktiert*.
3. **Qualifizieren** – passt Bedarf, Budget, Zeitpunkt? Dann Status *Qualifiziert*, sonst *Disqualifiziert* (mit Notiz, warum).
4. **Überführen** – **In Verkaufschance überführen**. Das geht nur bei qualifizierten Leads. CRMini sucht ein Unternehmen mit genau diesem Namen (sonst wird es angelegt), legt einen Kontakt mit der E-Mail-Adresse an und eröffnet die Verkaufschance. Der Lead bekommt den Status *Überführt* und verlinkt auf die Chance.

## Leadliste {#liste}

- Die Reiter *Offen, Neu, Qualifiziert, Überführt, Disqualifiziert, Alle* filtern nach Status. *Offen* = alles außer überführt und disqualifiziert.
- `q` **Leads durchsuchen** – sucht in Bezeichnung, Firma und Ansprechperson.
- `mine` **nur meine** – zeigt nur Leads, für die du verantwortlich bist.
- Die Spalte *Fällig* zeigt die nächste Aktion; überfällige sind rot markiert.

## Felder {#felder}

- `title` **Bezeichnung** – worum es geht, z. B. „Prozessberatung Lager – Anfrage Messe“. Pflichtfeld.
- `company_name` **Unternehmen** – Name der Firma als Text. Beim Überführen wird daraus ein Unternehmen (oder ein vorhandenes mit gleichem Namen verwendet).
- `contact_name` **Ansprechperson** – Vor- und Nachname. Wird beim Überführen zum Kontakt.
- `email` **E-Mail** – für Rückfragen und spätere Mails. Werbe-Mails gehen nur mit Einwilligung (siehe Kundensicht).
- `phone` **Telefon** – beliebiges Format.
- `source` **Quelle** – woher der Lead kommt, z. B. „Webseite“, „Empfehlung“, „Hafenmesse“. Grundlage der Auswertung *Lead-Quellen* und des Lead-Scorings.
- `priority` **Priorität** – *Niedrig*, *Normal* oder *Hoch*. Hilft beim Sortieren; Workflows können darauf reagieren.
- `next_action` **Nächste Aktion** – der konkrete nächste Schritt, z. B. „Erstgespräch vereinbaren“.
- `next_action_at` **Fällig am** – bis wann. Erscheint auf der Startseite und wird nach drei Tagen ohne Bearbeitung zum Workflow-Auslöser „Lead seit 3 Tagen unbearbeitet“.
- `notes` **Notizen** – alles Weitere, was beim Qualifizieren hilft.
- `status` **Status ändern** – *Neu*, *Kontaktiert*, *Qualifiziert*, *Disqualifiziert*. *Überführt* setzt CRMini selbst beim Überführen.

## Punktzahl (Lead-Scoring) {#scoring}

Jeder Lead hat eine Punktzahl aus den Regeln unter *Einstellungen → Lead-Scoring* plus Interaktionen (Klick in Mail, Reaktion, Webformular). Hohe Punktzahl = heißer Lead. Details im Kapitel [Einstellungen](/anleitung/einstellungen#scoring).

## Automatische Verteilung {#verteilung}

Leads aus Webformularen und E-Mail-Eingang landen im passenden *Bereich*. Ist dort *reihum verteilen* eingeschaltet, bekommt die Person im Standard-Team mit den wenigsten offenen Leads den neuen Lead.
