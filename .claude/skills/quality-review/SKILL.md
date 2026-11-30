---
name: quality-review
description: Unabhängige Qualitätsprüfung einer Etappe oder eines Releases (Tests, Isolation, Rechte, UI-Zustände, Barrierefreiheit). Verwenden nach jeder Etappe und vor jedem Release.
---

# Qualitätsprüfung

**Zweck:** Ehrlicher Befund, was funktioniert und was nicht.

**Aktivierung:** Etappenende, Release-Kandidat, nach Sicherheitsänderung.

**Verbindliche Regeln**
- Nur berichten, was tatsächlich ausgeführt wurde (Befehl + Ergebnis).
- Isolationsfehler = Blocker. Fehlende Tests für verweigerte Zugriffe = Blocker.
- Mindestens zwei Mandanten + ein Konto mit beiden Mitgliedschaften in Tests.

**Eingaben:** Commit/Version. **Ergebnisse:** `docs/pruefberichte/<datum>-<thema>.md`.

**Abnahme**
- [ ] `php bin/console lint` und `test` grün
- [ ] Fremdmandant: Lesen, Schreiben, Suche, Export, Verknüpfung verweigert
- [ ] Einladungen: einmalig, Mandant/Rolle korrekt, GET löst nicht ein
- [ ] Seed wiederholt ohne Duplikate
- [ ] UI: Leer-, Fehler-, Rechtezustand; Tastatur; 360 px
