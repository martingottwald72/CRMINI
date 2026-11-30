# Berechtigungsmatrix

## Ebenen

1. **Plattformbetrieb** (`users.is_operator`): Mandanten anlegen, Status/Tarif ändern, erste Einladung auslösen, technische Metadaten. **Kein** Zugriff auf CRM-Daten. Supportzugriff später als eigener, befristeter, protokollierter Vorgang mit Kundenfreigabe.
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

Sonderfälle: Auftrag anlegen braucht `order.create` **und** `project.create` sowie Lesezugriff auf die Chance. Folgechance braucht `opportunity.create` und Lesezugriff aufs Projekt. Meilensteine und Feedback laufen über `project.update`.

## Zusammenspiel

- Mehrere Rollen: je Recht gilt der weiteste Scope (Vereinigung).
- Teamwechsel: wirkt ab der nächsten Anfrage (Scope wird je Anfrage berechnet).
- Rechteentzug / Mitgliedschaft gesperrt: nächste Anfrage im Mandanten → 404. Konto gesperrt: `session_epoch` erhöht → Abmeldung überall.
- Letzte Administration: Entfernen der Rolle `admin` oder Sperren der letzten aktiven Mitgliedschaft mit `users.admin` wird abgelehnt.

## Durchsetzung

`Router` prüft das Routenrecht, `Authorizer::assertCan()` das Objekt, `Authorizer::scopeSql()` jede Liste, Suche, Zählung und jeden Export. Workflows prüfen beim Ausführen erneut.
