#!/bin/bash
# CRMini lokal auf dem Mac starten: Datenbank anlegen (einmalig), eigenes Konto, Webserver und Hintergrundjobs.
# Aufruf im Projektordner:  ./bin/start-lokal.sh deine@adresse.de
# Beenden: Ctrl+C (stoppt Webserver und Hintergrundjobs). Daten bleiben in storage/dev.sqlite erhalten.
set -euo pipefail
cd "$(dirname "$0")/.."

EMAIL="${1:-}"
PORT="${CRMINI_PORT:-8080}"

command -v php >/dev/null || { echo "PHP fehlt. Installation: brew install php"; exit 1; }
php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || { echo "PHP 8.2 oder neuer nötig (brew upgrade php)."; exit 1; }
php -m | grep -qi pdo_sqlite || { echo "PHP-Erweiterung pdo_sqlite fehlt."; exit 1; }

if [ ! -f storage/dev.sqlite ]; then
  [ -n "$EMAIL" ] || { echo "Beim ersten Start bitte deine E-Mail-Adresse angeben: ./bin/start-lokal.sh deine@adresse.de"; exit 1; }
  echo "Erster Start: Datenbank, Startmandanten und Demodaten anlegen …"
  php bin/console seed --admin-email="$EMAIL"
  echo
  echo "Passwort für dein lokales Konto festlegen (mindestens 12 Zeichen):"
  read -rs PW; echo
  CRMINI_PASSWORD="$PW" php bin/console dev:member "$EMAIL" beratung admin
  CRMINI_PASSWORD="$PW" php bin/console dev:member "$EMAIL" tom-kyle-demo admin
  unset PW
else
  php bin/console migrate
fi

# Hintergrundjobs (Workflows, Kampagnen, SLA, Verträge, Mailversand → storage/mail/*.eml) jede Minute
( while true; do php bin/console tick >/dev/null 2>&1 || true; sleep 60; done ) &
TICK=$!
trap 'kill $TICK 2>/dev/null; echo; echo "CRMini beendet."' EXIT

URL="http://127.0.0.1:$PORT"
echo
echo "CRMini läuft: $URL   (Mandanten: beratung = dein Beratungshaus, tom-kyle-demo = Testmandant)"
echo "Mac-/iPhone-App: Serveradresse $URL, deine E-Mail und dein Passwort."
echo "Ausgehende E-Mails werden nicht versendet, sondern unter storage/mail/ abgelegt."
( sleep 1; command -v open >/dev/null && open "$URL" ) &
php -S "127.0.0.1:$PORT" -t public public/index.php
