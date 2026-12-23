#!/usr/bin/env bash
# Installs or upgrades E-Book Reader into a Nextcloud.
#
#   deploy/install.sh --docker nextcloud       # Nextcloud in a container named "nextcloud" (podman or docker)
#   deploy/install.sh --path /var/www/nextcloud  # Nextcloud on this machine
#   options:
#     --user www-data     web server user (default: www-data)
#     --skip-build        use the existing js/ build
set -euo pipefail
cd "$(dirname "$0")/.."

container="" path="" web_user="www-data" build=1
while [[ $# -gt 0 ]]; do
    case "$1" in
        --docker) container="$2"; shift 2 ;;
        --path) path="$2"; shift 2 ;;
        --user) web_user="$2"; shift 2 ;;
        --skip-build) build=0; shift ;;
        -h|--help) sed -n '2,10p' "$0"; exit 0 ;;
        *) echo "unknown option $1" >&2; exit 2 ;;
    esac
done
[[ -n "$container" || -n "$path" ]] || { echo "use --docker <container> or --path <nextcloud dir>" >&2; exit 2; }

runtime=""
if [[ -n "$container" ]]; then
    runtime="$(command -v podman || command -v docker || true)"
    [[ -n "$runtime" ]] || { echo "podman or docker is required for --docker" >&2; exit 1; }
fi

if (( build )); then
    npm ci --no-audit --no-fund --loglevel=error && npm run build
fi
[[ -f js/ebookreader-main.mjs && -f js/ebookreader-files.mjs ]] || { echo "build output missing (js/)" >&2; exit 1; }

stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
mkdir -p "$stage/ebookreader"
tar --exclude-vcs --exclude='*.map' -cf - \
    $(for p in appinfo css dist img js l10n lib resources templates LICENSE README.md CHANGELOG.md CHANGELOG.de.md openapi.json; do [ -e "$p" ] && echo "./$p"; done) \
    | tar -xf - -C "$stage/ebookreader"

occ() {
    if [[ -n "$container" ]]; then
        "$runtime" exec -u "$web_user" "$container" php occ "$@"
    else
        SUDO_ASKPASS="$__hermes_sudo_dir/a" sudo "${__hermes_sudo_o[@]}" -u "$web_user" php "$path/occ" "$@"
    fi
}

apps_dir=$(occ config:system:get apps_paths --output=json 2>/dev/null \
    | php -r '$p = json_decode(stream_get_contents(STDIN), true) ?: []; foreach ($p as $e) { if (!empty($e["writable"])) { echo $e["path"]; exit; } }' 2>/dev/null || true)
if [[ -z "$apps_dir" ]]; then
    apps_dir=$([[ -n "$container" ]] && echo /var/www/html/custom_apps || echo "$path/custom_apps")
fi
echo "Installing E-Book Reader into $apps_dir/ebookreader"

if [[ -n "$container" ]]; then
    "$runtime" exec "$container" sh -c "mkdir -p '$apps_dir/ebookreader' && find '$apps_dir/ebookreader' -mindepth 1 -maxdepth 1 -exec rm -rf {} +"
    "$runtime" cp "$stage/ebookreader/." "$container:$apps_dir/ebookreader/"
    "$runtime" exec "$container" chown -R "$web_user:$web_user" "$apps_dir/ebookreader"
else
    SUDO_ASKPASS="$__hermes_sudo_dir/a" sudo "${__hermes_sudo_o[@]}" mkdir -p "$apps_dir/ebookreader"
    SUDO_ASKPASS="$__hermes_sudo_dir/a" sudo "${__hermes_sudo_o[@]}" find "$apps_dir/ebookreader" -mindepth 1 -maxdepth 1 -exec rm -rf {} +
    SUDO_ASKPASS="$__hermes_sudo_dir/a" sudo "${__hermes_sudo_o[@]}" cp -a "$stage/ebookreader/." "$apps_dir/ebookreader/"
    SUDO_ASKPASS="$__hermes_sudo_dir/a" sudo "${__hermes_sudo_o[@]}" chown -R "$web_user:$web_user" "$apps_dir/ebookreader"
fi

if occ app:list --enabled --output=json | grep -q '"ebookreader"'; then
    occ upgrade >/dev/null || true
else
    occ app:enable ebookreader
fi
echo "Done. Settings are under Administration settings ▸ E-Book Reader; updates via occ ebookreader:self-update."
