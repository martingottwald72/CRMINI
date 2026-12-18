---
titel: Tickets (Kundenservice)
gruppe: Kundenservice
reihenfolge: 300
vorlagen: service/cases/index, service/cases/form, service/cases/show, service/cases/_sla
---
Tickets sind Kundenanliegen – per E-Mail, Telefon, Webformular, Portal oder Chat. Jedes Ticket hat eine Nummer (z. B. T-2026-001), eine Priorität mit Service-Level (SLA), eine zuständige Person und einen Verlauf aus Antworten und internen Notizen. Der Kunde verfolgt den Stand über einen persönlichen Link, ganz ohne eigenes Konto.

## Ticketliste {#liste}

- Reiter: *Offen, Mir zugewiesen, Nicht zugewiesen, SLA verletzt, Wieder geöffnet, Gelöst, Alle*.
- Oben rechts: **Kennzahlen** (siehe [Servicedesk](/anleitung/servicedesk#kennzahlen)) und **Postfächer** (siehe [Servicepostfach](/anleitung/servicedesk#postfach)).
- `area` **Bereich** – filtert nach Anfragekategorie.
- `q` **Suche** – im Betreff, nach Ticketnummer oder E-Mail-Adresse.
- Die Spalte **SLA** zeigt die Restzeit bis zur Lösung: grün = in Ordnung, gelb = weniger als 4 Stunden, rot = überfällig.

## Ticket anlegen – Felder {#felder}

- `subject` **Betreff** – kurz das Anliegen, z. B. „Login in Lagersoftware schlägt fehl“.
- `priority` **Priorität** – *Niedrig, Normal, Hoch, Dringend*. Bestimmt die SLA-Fristen (Einstellungen → Service-Level).
- `channel` **Eingangskanal** – *E-Mail, Telefon, Webformular, Portal, Chat, Sonstiges*.
- `area_id` **Bereich** – leer lassen = automatische Zuordnung nach Schlüsselwörtern; der Bereich bestimmt die Standard-Zuständigkeit.
- `category` **Kategorie** – freie Unterteilung, z. B. „Zugang“, „Rechnung“.
- `contact_id` **Kontakt** – die anfragende Person.
- `company_id` **Unternehmen** – der Kunde, zu dem das Ticket gehört.
- `contract_id` **Vertrag (Leistungsanspruch)** – zeigt, ob die Anfrage unter einen laufenden Vertrag fällt.
- `requester_name` **Name (falls kein Kontakt)** – für Anfragen von Personen, die noch kein Kontakt sind.
- `requester_email` **E-Mail für Antworten** – dorthin gehen Antworten, wenn kein Kontakt verknüpft ist.
- `assignee_user_id` **Zuständig** – wer das Ticket bearbeitet. Ohne Angabe greift die Standard-Zuständigkeit des Bereichs.
- `description` **Beschreibung** – das Anliegen im Wortlaut.

## Antworten und Notizen {#antworten}

- `snippet_id` **Textbaustein** – fügt eine vorbereitete Antwort ins Textfeld ein; angeboten werden nur heute gültige Bausteine für den Kundenservice ohne Bereich oder aus dem Bereich des Tickets. Platzhalter wie `{{name}}`, `{{ticket}}`, `{{agent}}` werden ersetzt (siehe [Textbausteine](/anleitung/textbausteine)). Unter dem Textfeld steht, welche Bausteine automatisch an die Mail angehängt werden.
- `body` **Antwort oder Notiz** – der Text.
- `kind` **Antwort an Kunden** oder **Interne Notiz** – Antworten gehen sofort per Mail an den Kunden (Absender ist das Servicepostfach, mit Link zum Ticketstatus); Notizen sieht nur das Team. Am Eintrag im Verlauf steht, ob die Mail versendet wurde.
- `then` **Danach (bei Antwort)** – *Antwort – wartet auf Rückmeldung des Kunden* (Status *Wartet auf Kunde*), *Rückfrage – wir brauchen Angaben vom Kunden* (ebenso, zählt aber als Rückfrage in den Qualitätskennzahlen), *Zwischenstand – Ticket bleibt in Bearbeitung* oder *Lösung – Ticket als gelöst markieren* (der Text wird als Lösung gespeichert). Antwortet der Kunde per Mail oder über den Link, geht das Ticket wieder auf *In Bearbeitung*.

## Status und Zuordnung {#status}

- Status: *Neu → In Bearbeitung → Wartet auf Kunde → Gelöst → Geschlossen*. Gelöste Tickets lassen sich wieder öffnen. Nach *Gelöst* kann CRMini eine Zufriedenheitsumfrage (CSAT 1–5) senden.
- `resolution` **Lösung** – was geholfen hat, kurz und nachvollziehbar. Grundlage für Wissensartikel und den [KI-Export](/anleitung/servicedesk#ki-export). Wird mit *Als gelöst markieren* gespeichert.
- **Wiedereröffnung:** Schreibt der Kunde zu einem gelösten oder geschlossenen Ticket, öffnet es sich wieder. Es geht zurück an die bisherige Bearbeitung, wenn diese noch aktiv ist und Tickets bearbeiten darf; sonst wird es wie ein neuer Eingang behandelt (Status *Neu*, Zuständigkeit nach Bereich). Die Lösungsfrist beginnt neu, die Anzahl der Wiedereröffnungen steht beim Status.
- Unter *Zuordnung* änderst du `priority` **Priorität**, `assignee_user_id` **Zuständig**, `contract_id` **Vertrag** und `area_id` **Bereich**. Wer ein Ticket umverteilt, darf es nur Personen mit Zugriff geben.
- **Passende Wissensartikel** schlägt Artikel aus der Wissensdatenbank vor.

## Doppelte Tickets {#zusammenfuehren}

- `target` **Übernehmen in Ticket-Nr.** – z. B. T-2026-001. Verlauf, Dateien und Aufgaben wandern ins Zielticket, dieses wird geschlossen. Das geht nur bei Tickets derselben Person.

## Service-Level (SLA) {#sla}

Je Priorität gelten Fristen für Erstreaktion und Lösung, auf Wunsch nur in Geschäftszeiten. Verstöße markiert der Cronjob, benachrichtigt die zuständige Person und löst „Ticket-SLA überschritten“ aus. Auslöser außerdem: „Ticket angelegt“ und „Ticket-Status geändert“.

## Ticketstatus für Kunden {#portal}

Jede Antwortmail enthält einen persönlichen Link (90 Tage gültig). Dort sieht der Kunde Status und Verlauf ohne interne Notizen und kann antworten.
