#!/usr/bin/env bash
# Staging environment overrides from dedicated GitHub secrets.
#
#   env-overrides.sh build OUTPUT
#     Reads the allowed keys from the process environment, validates every
#     non-empty value and writes KEY=VALUE lines to OUTPUT (mode 600).
#   env-overrides.sh apply BASE_ENV OVERRIDES OUTPUT
#     Re-validates OVERRIDES and writes BASE_ENV to OUTPUT with every
#     overridden key removed and the new value appended once.
#
# Values are never printed; errors and notices name the key only.
set -euo pipefail
umask 077

allowed_keys=(APP_URL QUEUE_CONNECTION SESSION_LIFETIME MAIL_FROM_ADDRESS STAGING_MAIL_TO)

valid_value() {
  local key=$1 value=$2
  # Only printable ASCII without quotes, backslash, $, backtick, spaces or #:
  # nothing that dotenv could interpolate or that could start a new line.
  [[ $value =~ ^[A-Za-z0-9._~:/@%+,-]+$ ]] || return 1
  case $key in
    APP_URL) [[ $value =~ ^https?://[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?(:[0-9]{1,5})?(/[A-Za-z0-9._~-]+)*/?$ ]] ;;
    QUEUE_CONNECTION) [[ $value =~ ^[a-z][a-z0-9_]{0,31}$ ]] ;;
    SESSION_LIFETIME) [[ $value =~ ^[1-9][0-9]{0,5}$ ]] ;;
    MAIL_FROM_ADDRESS|STAGING_MAIL_TO) [[ $value =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?\.[A-Za-z]{2,}$ ]] ;;
    *) return 1 ;;
  esac
}

is_allowed() {
  local key
  for key in "${allowed_keys[@]}"; do [[ $1 == "$key" ]] && return 0; done
  return 1
}

build() {
  local output=${1:?Output file required} key value
  : > "$output"
  # Explicit mode: a default ACL on the parent directory can override umask.
  chmod 600 "$output"
  for key in "${allowed_keys[@]}"; do
    value=${!key:-}
    # Tolerate surrounding whitespace from copy-paste (including CR/LF).
    value=${value#"${value%%[![:space:]]*}"}
    value=${value%"${value##*[![:space:]]}"}
    [[ -n $value ]] || continue
    valid_value "$key" "$value" || { echo "Invalid value in secret $key (not printed)." >&2; rm -f -- "$output"; return 1; }
    printf '%s=%s\n' "$key" "$value" >> "$output"
  done
}

apply() {
  local base=${1:?Base environment required} overrides=${2:?Overrides file required} output=${3:?Output file required}
  local line key value seen=' ' pattern=''
  test -r "$base" || { echo 'Base environment is not readable.' >&2; return 1; }
  while IFS= read -r line || [[ -n $line ]]; do
    [[ -n $line ]] || continue
    key=${line%%=*}
    value=${line#*=}
    if ! { [[ $line == *=* ]] && is_allowed "$key" && valid_value "$key" "$value"; }; then
      echo 'Rejected environment override line (not printed).' >&2; return 1
    fi
    [[ $seen != *" $key "* ]] || { echo "Duplicate environment override: $key" >&2; return 1; }
    seen+="$key "
    pattern+="${pattern:+|}$key"
  done < "$overrides"
  if [[ -z $pattern ]]; then
    install -m 600 "$base" "$output"
    return 0
  fi
  # Replace the first definition of each overridden key in place (also the
  # `export KEY=` and spaced forms), drop later duplicates and append keys
  # that were missing. An unchanged value therefore leaves the file identical.
  awk -v pattern="^[[:space:]]*(export[[:space:]]+)?($pattern)[[:space:]]*=" '
    FNR == NR { i = index($0, "="); value[substr($0, 1, i - 1)] = $0; order[++n] = substr($0, 1, i - 1); next }
    $0 ~ pattern {
      key = $0; sub(/^[[:space:]]*(export[[:space:]]+)?/, "", key); sub(/[[:space:]]*=.*/, "", key)
      if (!(key in done)) { print value[key]; done[key] = 1 }
      next
    }
    { print }
    END { for (j = 1; j <= n; j++) if (!(order[j] in done)) print value[order[j]] }
  ' "$overrides" "$base" > "$output.tmp"
  chmod 600 "$output.tmp"
  mv -f -- "$output.tmp" "$output"
  echo "Environment overrides applied for:${seen% }"
}

command=${1:-}
shift || true
case $command in
  build) build "$@" ;;
  apply) apply "$@" ;;
  *) echo 'Usage: env-overrides.sh build OUTPUT | apply BASE OVERRIDES OUTPUT' >&2; exit 2 ;;
esac
