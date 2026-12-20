#!/usr/bin/env bash
#
# ssh-deploy.sh — lance le wrapper de déploiement du VPS depuis GitHub Actions (deploy-preprod.yml,
# deploy-prod.yml).
#
#   SSH_HOST=… SSH_USER=… SSH_PORT=… SSH_KEY=… scripts/deploy/ssh-deploy.sh <preprod|production> <sha>
#
# Deux temps, pour distinguer un serveur INJOIGNABLE (rien n'a été touché) d'un déploiement en ÉCHEC :
#   1. sonde : `ssh … true`, jusqu'à CONNECT_TRIES essais espacés de CONNECT_PAUSE s ;
#   2. appel du wrapper, une seule fois (il n'est jamais relancé ici : c'est un autre job qui le fait).
#
# Écrit dans $GITHUB_OUTPUT : result=ok | unreachable | failed
#   - unreachable : aucune connexion établie → le workflow relance dans un NOUVEAU job (autre machine, donc
#     autre IP) et n'ouvre pas de PR de revert ;
#   - failed : le wrapper a tourné et échoué (il a déjà fait son rollback sur le VPS), ou la connexion a été
#     perdue en cours de route → comportement d'échec normal (revert en préprod).
# Code de sortie : 0 si ok, 1 si injoignable, sinon celui de ssh / du wrapper ; 2 si les entrées sont invalides.

set -euo pipefail

env_name="${1:-}"
sha="${2:-}"
case "$env_name" in preprod|production) ;; *) echo "::error::environnement invalide : '$env_name'" >&2; exit 2 ;; esac
printf '%s' "$sha" | grep -qE '^[0-9a-f]{40}$' || { echo "::error::SHA invalide : '$sha'" >&2; exit 2; }
for var in SSH_HOST SSH_USER SSH_PORT SSH_KEY; do
  [ -n "${!var:-}" ] || { echo "::error::variable $var vide" >&2; exit 2; }
done

tries="${CONNECT_TRIES:-3}"
pause="${CONNECT_PAUSE:-15}"
output="${GITHUB_OUTPUT:-/dev/null}"

keydir="$(mktemp -d)"
trap 'rm -rf "$keydir"' EXIT
key="$keydir/id"
( umask 077; printf '%s\n' "$SSH_KEY" > "$key" )

# Pas d'empreinte de l'hôte en secret : accept-new équivaut au comportement de l'ancienne action
# (appleboy/ssh-action, sans fingerprint). ServerAlive* détecte une connexion morte pendant le wrapper.
ssh_cmd=(ssh -i "$key" -p "$SSH_PORT"
  -o BatchMode=yes -o ConnectTimeout=30 -o StrictHostKeyChecking=accept-new
  -o UserKnownHostsFile="$keydir/known_hosts" -o ServerAliveInterval=30 -o ServerAliveCountMax=6
  "$SSH_USER@$SSH_HOST")

# IP publique de la machine GitHub : permet de la retrouver dans les journaux du VPS (fail2ban, pare-feu).
runner_ip="$(curl -s --max-time 5 https://api.ipify.org 2>/dev/null || true)"
echo "Machine GitHub : IP publique ${runner_ip:-inconnue}"

attempt=1
until "${ssh_cmd[@]}" true; do
  if [ "$attempt" -ge "$tries" ]; then
    echo "::warning::VPS injoignable en SSH après $tries essais depuis ${runner_ip:-?} : rien n'a été déployé"
    echo "result=unreachable" >> "$output"
    exit 1
  fi
  echo "Connexion SSH impossible (essai $attempt/$tries), nouvel essai dans ${pause} s…"
  sleep "$pause"
  attempt=$((attempt + 1))
done

echo "Connexion SSH établie, lancement du wrapper ($env_name, $sha)"
set +e
"${ssh_cmd[@]}" /home/deploy/deploy-wrapper.sh "$env_name" "$sha"
code=$?
set -e
if [ "$code" -eq 0 ]; then
  echo "result=ok" >> "$output"
else
  echo "result=failed" >> "$output"
fi
exit "$code"
