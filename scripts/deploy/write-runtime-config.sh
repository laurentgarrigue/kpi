#!/usr/bin/env bash
#
# write-runtime-config.sh — config d'exécution d'app2 et app4 en préprod / prod.
# Spec : DOC/specs/DEPLOYMENT_ZERO_DOWNTIME.md § 5.4 (lot L2).
#
# Lit docker/.env et écrit sources/<app>/runtime-config.json (gitignoré), que nginx sert sous
# /runtime-config.json (app2) et /admin2/runtime-config.json (app4) et que les apps lisent au démarrage : le
# même build sert alors en préprod et en prod. Appelé par `make runtime_config_write` à chaque déploiement ;
# changer une valeur hors déploiement = modifier docker/.env puis relancer la cible (ni build, ni redémarrage).
#
#   write-runtime-config.sh <app2 | app4 | all>
#
# Chaque valeur est validée avant l'écriture ; une valeur refusée fait échouer le script et laisse le fichier
# existant intact. Le JSON est trié et stable (même entrée → mêmes octets). Variables : KPI_ROOT (racine du
# dépôt, défaut : celle du script).

set -euo pipefail

KPI_ROOT="${KPI_ROOT:-$(cd "$(dirname "$(readlink -f "$0")")/../.." && pwd)}"
ENV_FILE="$KPI_ROOT/docker/.env"
CONFIG_NAME="runtime-config.json"

URL_PATTERN='^https?://[^"\\ ]+$'
SITE_ID_PATTERN='^[0-9]*$'
APP_ENV_PATTERN='^(preprod|production)$'

log() { echo "[runtime-config] $*" >&2; }
die() { echo "[runtime-config] ❌ $*" >&2; exit 1; }

# Clés de chaque app (liste blanche lue par utils/runtimeConfig.ts), triées : <clé>:<variable>:<règle>.
# Règles : url (obligatoire), optional-url (vide = Matomo coupé), site-id, app-env.
keys_of() {
  case "$1" in
    app2) printf '%s\n' \
      apiBaseUrl:APP2_API_BASE_URL:url \
      appEnv:KPI_ENV:app-env \
      backendBaseUrl:APP2_BACKEND_BASE_URL:url \
      matomoSiteId:APP2_MATOMO_SITE_ID:site-id \
      matomoUrl:MATOMO_URL:optional-url \
      publicSiteUrl:APP2_PUBLIC_SITE_URL:url ;;
    app4) printf '%s\n' \
      api2BaseUrl:APP4_API2_BASE_URL:url \
      app2BaseUrl:APP4_APP2_BASE_URL:url \
      appEnv:KPI_ENV:app-env \
      legacyBaseUrl:APP4_LEGACY_BASE_URL:url \
      matomoSiteId:APP4_MATOMO_SITE_ID:site-id \
      matomoUrl:MATOMO_URL:optional-url \
      publicSiteUrl:APP4_PUBLIC_SITE_URL:url ;;
    *) die "app inconnue : '$1' (attendu : app2 | app4 | all)" ;;
  esac
}

# Valeur d'une variable de docker/.env, comme docker compose : dernière occurrence, guillemets retirés.
# Code 1 si la variable n'y figure pas.
env_value() {
  local line value
  line="$(grep -E "^$1=" "$ENV_FILE" | tail -n 1)" || return 1
  value="${line#*=}"
  value="${value%$'\r'}"
  if [[ "$value" =~ ^\"(.*)\"$ || "$value" =~ ^\'(.*)\'$ ]]; then
    value="${BASH_REMATCH[1]}"
  fi
  printf '%s' "$value"
}

# Message d'erreur si <valeur> ne respecte pas <règle>, rien sinon.
invalid() {
  local rule="$1" value="$2"
  case "$rule" in
    url) [[ "$value" =~ $URL_PATTERN && "$value" != */ ]] || echo "URL attendue (http(s)://…, sans / final ni guillemet ni espace)" ;;
    optional-url) [[ -z "$value" ]] || invalid url "$value" ;;
    site-id) [[ "$value" =~ $SITE_ID_PATTERN ]] || echo "numéro de site Matomo attendu (chiffres, ou vide)" ;;
    app-env) [[ "$value" =~ $APP_ENV_PATTERN ]] || echo "preprod ou production attendu" ;;
  esac
}

# Écrit la config d'une app ; code 1 (fichier existant intact) si une valeur est absente ou refusée.
write_app() {
  local app="$1" target="$KPI_ROOT/sources/$1/$CONFIG_NAME" json="" errors=0
  local key variable rule value error
  while IFS=: read -r key variable rule; do
    if ! value="$(env_value "$variable")"; then
      log "❌ $app : $variable absente de docker/.env"
      errors=$((errors + 1))
      continue
    fi
    error="$(invalid "$rule" "$value")"
    if [[ -n "$error" ]]; then
      log "❌ $app : $variable='$value' refusée : $error"
      errors=$((errors + 1))
      continue
    fi
    # Valeurs validées : ni guillemet ni antislash, aucun échappement JSON nécessaire.
    json+="${json:+,}"$'\n'"  \"$key\": \"$value\""
  done < <(keys_of "$app")

  if ((errors > 0)); then
    log "❌ $app : $target non modifié"
    return 1
  fi
  local tmp
  tmp="$(mktemp "$target.XXXXXX")"
  printf '{%s\n}\n' "$json" > "$tmp"
  chmod 644 "$tmp"
  mv -f "$tmp" "$target"
  log "✅ $app : $target écrit"
}

main() {
  [[ $# -eq 1 ]] || die "usage : write-runtime-config.sh <app2 | app4 | all>"
  [[ -f "$ENV_FILE" ]] || die "$ENV_FILE introuvable"
  local apps=("$1") status=0 app
  [[ "$1" == all ]] && apps=(app2 app4)
  for app in "${apps[@]}"; do
    keys_of "$app" > /dev/null
    write_app "$app" || status=1
  done
  return "$status"
}

main "$@"
