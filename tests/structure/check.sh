#!/usr/bin/env bash
# Structural rules for everything that ships (src/). Run with `composer check`.
# legacy/ is the unported framework code: it isn't shipped and isn't checked.
set -uo pipefail
cd "$(dirname "$0")/../.."
fail=0
report() { echo "FAIL: $1"; shift; printf '  %s\n' "$@"; fail=1; }

# 1. No HTTP code. The package works offline, as a fact of what it contains.
hits=$(grep -rnE '\b(wp_remote_[a-z_]+|wp_safe_remote_[a-z_]+|curl_[a-z_]+|download_url|fsockopen|stream_socket_client)\s*\(' src --include='*.php' || true)
[ -n "$hits" ] && report "remote calls in src/" "$hits"

# 2. Every PHP file refuses direct access.
while IFS= read -r f; do
  grep -qE "defined\(\s*'ABSPATH'\s*\)\s*\|\|\s*exit;" "$f" || report "no ABSPATH guard" "$f"
done < <(find src -name '*.php')

# 3. Classes only: no hooks at file scope. boot() adds them, once, from the copy that wins.
hits=$(grep -rnE '^(add_action|add_filter|register_activation_hook|register_deactivation_hook)\s*\(' src --include='*.php' || true)
[ -n "$hits" ] && report "hooks at file scope in src/" "$hits"

# 4. One literal text domain, so strings can be extracted and aliased.
hits=$(grep -rnE "\b(__|_e|_x|_n|_nx|_ex|esc_html__|esc_html_e|esc_html_x|esc_attr__|esc_attr_e|esc_attr_x)\s*\(" src --include='*.php' | grep -v "'tangible-onboarder'" || true)
[ -n "$hits" ] && report "gettext call without the literal 'tangible-onboarder' domain (keep each call on one line)" "$hits"

# 5. PHP syntax.
while IFS= read -r f; do
  php -l "$f" >/dev/null 2>&1 || report "syntax error" "$f"
done < <(find src tests/phpunit tests/fixtures -name '*.php' -not -path '*/vendor/*' -not -path '*/jetpack_vendor/*')

[ $fail -eq 0 ] && echo "Structure checks passed."
exit $fail
