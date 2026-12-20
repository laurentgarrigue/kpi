#!/usr/bin/env bash
#
# downtime-probe.sh — mesure la coupure de service pendant un déploiement (DEPLOYMENT_ZERO_DOWNTIME.md § 4.8).
#
#   scripts/deploy/downtime-probe.sh <durée_s> <url>…
#   make downtime_probe duration=600 urls="https://preprod.kayak-polo.info/ https://app.preprod.kayak-polo.info/"
#
# Interroge chaque URL une fois par seconde pendant <durée_s>, puis affiche, par URL, le nombre de mesures en
# échec et chaque coupure : début → fin, durée, codes reçus et leur nombre (heure locale). Réussite = 2xx ou 3xx
# (une redirection vers la page de connexion prouve que le service répond) ; échec = 4xx, 5xx ou 000 (pas de
# réponse en 2 s). À lancer depuis le poste, AVANT de déclencher le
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
echo "Bilan (une mesure par seconde environ ; réussite = 2xx ou 3xx, 000 = pas de réponse en 2 s) :"
i=0
for url in "$@"; do
  log="$logdir/$i"
  total="$(wc -l < "$log" 2>/dev/null || echo 0)"
  down="$(awk '$2 !~ /^[23]/ { n++ } END { print n + 0 }' "$log" 2>/dev/null || echo 0)"
  if [ "$down" -eq 0 ]; then verdict="aucune coupure"; else verdict="en échec"; fi
  printf '  %-50s %4s / %s mesure(s) %s\n' "$url" "$down" "$total" "$verdict"
  # Une ligne par coupure : « début → fin (durée, n mesures) : code×nombre … ».
  awk '
    function secs(t,  a) { split(t, a, ":"); return a[1] * 3600 + a[2] * 60 + a[3] }
    function flush(  d, out, c) {
      d = secs(last) - secs(start) + 1; if (d < 0) d += 86400
      out = ""; for (c in count) out = out " " c "×" count[c]
      printf "      %s → %s (%s, %d mesure(s)) :%s\n", start, last, (d >= 60 ? int(d / 60) " min " d % 60 " s" : d " s"), n, out
      delete count; open = 0
    }
    $2 !~ /^[23]/ { if (!open) { start = $1; n = 0 } open = 1; last = $1; n++; count[$2]++; next }
    open { flush() }
    END { if (open) flush() }
  ' "$log" 2>/dev/null
  i=$((i + 1))
done
