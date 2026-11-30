# Anforderung: Angebote, Aufträge, Beratungsprojekte, Kundenpflege

Rolle: Produkt und CRM · Stand 30.11.2026 · Etappe 4, Teil 1

## Zweck
Den Kundenweg nach der Verkaufschance schließen: Angebot (versioniert) → Auftrag → Beratungsprojekt → Abschluss, Feedback, Wiedervorlage und Folgegeschäft. Buchhaltung und Zahlung bleiben außen vor.

## Angebot
| Feld | Regel |
| --- | --- |
| Nummer | automatisch `A-JJJJ-NNN`, je Mandant eindeutig |
| Bezug | Pflicht: Verkaufschance; Unternehmen wird von der Chance übernommen |
| Titel | Pflicht |
| Version | unveränderlich; je Version Betrag (Cent + Währung), gültig bis, Leistungsbeschreibung |
| Status | `draft` Entwurf → `sent` versendet → `accepted` angenommen / `rejected` abgelehnt; `sent → draft` bei Überarbeitung |

- Neue Version nur in `draft`/`sent`; setzt Status auf `draft`. Alte Versionen bleiben lesbar.
- Angenommen/abgelehnt ist endgültig. Annahme gilt immer für die aktuelle Version.
- Annahme setzt die Verkaufschance automatisch auf „Gewonnen“, sofern sie offen ist und die Person sie ändern darf.
- Dokumente (PDF-Anhang) folgen mit dem Dateimodul.

## Auftrag
- Entsteht nur aus einer **gewonnenen** Chance, höchstens **ein** Auftrag je Chance (DB-eindeutig). Wiederholter Aufruf öffnet den vorhandenen Auftrag.
- Betrag/Leistung aus dem angenommenen Angebot (aktuelle Version), sonst aus der Chance.
- Legt in derselben Transaktion das Beratungsprojekt und Standard-Übergabeaufgaben an (Kickoff vorbereiten, Übergabe Vertrieb → Beratung).
- Status: `open` → `in_progress` → `completed` / `cancelled`.

## Beratungsprojekt
| Feld | Regel |
| --- | --- |
| Leistungsumfang | Text, vorbelegt aus Angebot |
| Zeitraum | Start/Ende (Datum), Ende ≥ Start |
| Status | `planned`, `active`, `on_hold`, `completed`, `cancelled` |
| Meilensteine | Titel, Fälligkeit, erledigt |
| Abschluss | Abschlussgespräch (Aufgabe), Feedback (1–5 + Text) |

## Kundenpflege
- Aus dem Projekt: Abschlussgespräch planen, Feedback erfassen, Wiedervorlage planen (Aufgabe mit Datum), Verlängerung/Folgechance anlegen (neue Chance mit Bezug zum Projekt und Unternehmen).
- Startseite und Projektliste zeigen Projekte, die in ≤ 30 Tagen enden, ohne geplante Wiedervorlage.

## Rechte
Neue Ressourcen `quote`, `order`, `project` mit denselben Aktionen und Scopes wie die übrigen CRM-Ressourcen; Standardrollen erhalten sie analog. Bestehende Mandanten werden per Migration nachgezogen.

## Abnahmekriterien
- Gegeben eine gewonnene Chance, wenn zweimal „Auftrag anlegen“ ausgelöst wird, dann existiert genau ein Auftrag und ein Projekt.
- Gegeben eine offene Chance, wenn „Auftrag anlegen“ ausgelöst wird, dann wird abgelehnt.
- Gegeben ein Angebot mit Version 1, wenn eine neue Version angelegt wird, dann bleibt Version 1 unverändert lesbar und der Status ist Entwurf.
- Gegeben ein angenommenes Angebot, wenn eine neue Version versucht wird, dann wird abgelehnt.
- Angebote, Aufträge, Projekte und Meilensteine eines fremden Mandanten sind weder lesbar noch verknüpfbar.
- Demo: versioniertes Angebot, Auftrag mit Projekt, Wiedervorlage vor Projektende – nur im Testmandanten.

## Entscheidungen Martin (30.11.2026)
- Nummernkreis `A-JJJJ-NNN` / `AU-JJJJ-NNN`: bestätigt.
- Angebotsannahme gewinnt die Chance automatisch: ja.
