#!/usr/bin/env bash
# Sicherheitsscan mit OWASP ZAP gegen test (#1047, KONZEPT-API-GUIDELINE C10 Nr. 5). Nie gegen prod.
#
#   .zap/scan.sh baseline https://registry-test.eduksx.ch <ordner>     passiv, liest nur
#   .zap/scan.sh full     https://registry-test.eduksx.ch <ordner>     aktiv, greift an: nur von Hand
#
# Der Bericht liegt danach im Ordner. Er nennt Schwachstellen: nie ins Repository, in ein Issue, ein Protokoll oder ein Artefakt.
set -euo pipefail

ART=${1:-baseline}
ZIEL=${2:-https://registry-test.eduksx.ch}
ORDNER=${3:?Ordner für den Bericht fehlt}
HIER=$(cd "$(dirname "$0")" && pwd)
# ghcr.io/zaproxy/zaproxy:stable vom 2. Januar 2027
IMAGE=ghcr.io/zaproxy/zaproxy@sha256:fe2488fefce791fb4cb8588a19b0a3b055f50c66fb6fb729e0f91e3a2c9d88d8

case "$ART" in
  baseline) SKRIPT=zap-baseline.py ;;
  full) SKRIPT=zap-full-scan.py ;;
  *) echo "Unbekannte Art: baseline oder full" >&2; exit 2 ;;
esac
# feste Liste: weder prod noch fremde Adressen
case "$ZIEL" in
  https://registry-test.eduksx.ch) ;;
  *) echo "Ziel nicht erlaubt: nur https://registry-test.eduksx.ch" >&2; exit 2 ;;
esac

mkdir -p "$ORDNER"
ORDNER=$(cd "$ORDNER" && pwd)
# der Container schreibt als anderer Benutzer: nur der innere Ordner ist offen, der äussere gehört der Person allein
chmod 700 "$ORDNER"
INNEN="$ORDNER/wrk"
rm -rf "$INNEN" && mkdir "$INNEN" && chmod a+rwx "$INNEN"
rm -f "$ORDNER/bericht.json" "$ORDNER/bericht.html"

cp "$HIER/regeln.tsv" "$INNEN/regeln.tsv"

ZUSATZ=()
# Kopfzeile, mit der Cloudflare den Scan durchlässt (docs/PENTEST-SELBST.md); nur Buchstaben und Ziffern, weil ZAP den Wert als Konfiguration liest
if [ -n "${ZAP_SCAN_HEADER:-}" ]; then
  [[ "$ZAP_SCAN_HEADER" =~ ^[A-Za-z0-9]{20,100}$ ]] || { echo "ZAP_SCAN_HEADER: 20 bis 100 Buchstaben und Ziffern" >&2; exit 2; }
  R='-config replacer.full_list(0)'
  ZUSATZ=(-z "$R.description=scan $R.enabled=true $R.matchtype=REQ_HEADER $R.matchstr=X-Zap-Scan $R.regex=false $R.url=https://registry-test.eduksx.ch.* $R.replacement=$ZAP_SCAN_HEADER")
fi

# Eine Sperrseite gälte sonst als bestandener Scan. Der Wert geht über die Standardeingabe, nie in die Prozessliste
STATUS=$(if [ -n "${ZAP_SCAN_HEADER:-}" ]; then printf 'header = "X-Zap-Scan: %s"\n' "$ZAP_SCAN_HEADER"; fi | curl -sS --max-time 20 -K - -o /dev/null -w '%{http_code}' "$ZIEL/" || true)
case "$STATUS" in
  200 | 302) ;;
  *) echo "Die Registry antwortet nicht wie erwartet: Der Scan startet nicht." >&2; exit 3 ;;
esac

# -I: Warnungen brechen nicht ab; bewertet wird der Bericht (bewerten.py)
docker run --rm -v "$INNEN:/zap/wrk:rw" "$IMAGE" "$SKRIPT" -t "$ZIEL" -c regeln.tsv \
  -r bericht.html -J bericht.json -I -j "${ZUSATZ[@]}" || true
cp "$INNEN"/bericht.* "$ORDNER/" 2>/dev/null || true
[ -s "$ORDNER/bericht.json" ] || { echo "Kein Bericht: Der Scan kam nicht zustande." >&2; exit 3; }
