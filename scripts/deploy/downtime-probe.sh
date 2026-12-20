#!/usr/bin/env bash
#
# downtime-probe.sh — mesure la coupure de service pendant un déploiement (DEPLOYMENT_ZERO_DOWNTIME.md § 4.8).
#
#   scripts/deploy/downtime-probe.sh <durée_s> <url>…
#   make downtime_probe duration=600 urls="https://preprod.kayak-polo.info/ https://app.preprod.kayak-polo.info/"
#
# Interroge chaque URL une fois par seconde pendant <durée_s>, puis affiche, par URL, le nombre de secondes sans
# réponse 200 et les intervalles concernés (heure locale). À lancer depuis le poste, AVANT de déclencher le
# déploiement, et à arrêter (ou laisser finir) quand le workflow est terminé.

set -euo pipefail

[ $# -ge 2 ] || { echo "usage : $0 <durée_s> <url>…" >&2; exit 2; }
duration="$1"; shift
printf '%s' "$duration" | grep -qE '^[0-9]+$' || { echo "durée invalide : '$duration'" >&2; exit 2; }

logdir="$(mktemp -d)"
trap 'rm -rf "$logdir"' EXIT

probe() {
  local url="$1" log="$2" end=$((SECONDS + duration)) code
  while [ "$SECONDS" -lt "$end" ]; do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 2 "$url" || true)"
    echo "$(date +%H:%M:%S) ${code:-000}" >> "$log"
    sleep 1
  done
}

i=0
for url in "$@"; do
  probe "$url" "$logdir/$i" &
  i=$((i + 1))
done
echo "Sonde lancée pour ${duration} s sur $# URL (Ctrl-C pour arrêter et afficher le bilan)…" >&2
trap 'kill $(jobs -p) 2>/dev/null || true' INT
wait || true

echo
echo "Bilan (une mesure par seconde environ ; échec = pas de réponse 200) :"
i=0
for url in "$@"; do
  log="$logdir/$i"
  total="$(wc -l < "$log" 2>/dev/null || echo 0)"
  # Intervalles consécutifs de non-200 : « début → fin (codes) ».
  down="$(awk '$2 != "200" { n++ } END { print n + 0 }' "$log" 2>/dev/null || echo 0)"
  printf '  %-60s %4s mesure(s) en échec / %s\n' "$url" "$down" "$total"
  awk '
    $2 != "200" { if (!open) { start = $1; codes = "" } open = 1; last = $1; codes = codes " " $2; next }
    open { print "      " start " → " last " :" codes; open = 0 }
    END { if (open) print "      " start " → " last " :" codes }
  ' "$log" 2>/dev/null
  i=$((i + 1))
done
