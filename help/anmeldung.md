---
titel: Anmelden, Einladung, Mandant wählen
gruppe: Erste Schritte
reihenfolge: 10
vorlagen: auth/login, auth/invite, auth/tenants
---
CRMini meldest du mit deiner E-Mail-Adresse und deinem Passwort an. Neue Personen kommen nur über eine Einladung hinein; wer mehreren Organisationen (Mandanten) angehört, wählt nach der Anmeldung, in welchem Mandanten gearbeitet wird.

## Anmelden {#anmelden}

- `email` **E-Mail-Adresse** – die Adresse, an die deine Einladung ging. Groß- und Kleinschreibung spielt keine Rolle.
- `password` **Passwort** – dein persönliches Passwort. Nach mehreren Fehlversuchen sperrt CRMini weitere Versuche für einige Minuten, um Angriffe zu bremsen.

> Passwort vergessen? Bitte die Administration deines Mandanten, dir unter *Nutzer & Rollen* eine neue Einladung auszustellen. Passwörter schickt CRMini nie per Mail.

## Einladung annehmen {#einladung}

Die Einladung kommt per Mail mit einem Link, der 72 Stunden gilt und nur einmal funktioniert. Er gilt nur für die eingeladene Adresse und den einen Mandanten.

- `name` **Ihr Name** – so erscheinst du bei Aufgaben, im Verlauf und als Absender von Antworten (Platzhalter `{{agent}}`).
- `password_confirm` **Passwort wiederholen** – zur Sicherheit noch einmal dasselbe Passwort. Es muss lang genug sein; CRMini zeigt an, was fehlt.

Bist du schon angemeldet, nimmt der Link die Einladung für dein bestehendes Konto an – wenn die Adresse passt.

## Mandant wählen {#mandant}

Ein **Mandant** ist eine Organisation mit eigenen, streng getrennten Daten (z. B. dein Beratungshaus und ein Testmandant). Oben links in der Seitenleiste siehst du immer, in welchem Mandanten du arbeitest, und kannst dort wechseln. Ein **Testmandant** ist mit einem gelben Hinweis markiert: Er enthält erfundene Daten und verschickt keine Nachrichten an Kontakte.

## Abmelden {#abmelden}

Unten in der Seitenleiste auf **Abmelden** klicken. Nach längerer Untätigkeit meldet CRMini dich automatisch ab.
