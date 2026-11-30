#!/usr/bin/env bash
#
# Verifica el endurecimiento del CMS headless de UP10.
#
# Uso:
#   apps/cms/scripts/security-check.sh          # plugin + servidor
#   apps/cms/scripts/security-check.sh plugin   # solo lo que resuelve el plugin
#
# Variables:
#   UP10_API_URL              URL base del API (default: https://api.up10.cl)
#   UP10_EXPECTED_VERSION     Versión esperada del plugin (default: 0.1.6)

set -uo pipefail

BASE="${UP10_API_URL:-https://api.up10.cl}"
SCOPE="${1:-all}"
EXPECTED_VERSION="${UP10_EXPECTED_VERSION:-0.1.6}"

PASS=0
FAIL=0

ok() {
	printf 'OK   %s\n' "$1"
	PASS=$((PASS + 1))
}

bad() {
	printf 'FAIL %s\n' "$1"
	FAIL=$((FAIL + 1))
}

status() {
	curl -sS -m 20 -o /dev/null -w '%{http_code}' "$@" 2>/dev/null || printf '000'
}

expect_status() {
	local desc="$1" expected="$2" url="$3" method="${4:-GET}" code
	code="$(status -X "$method" "$url")"
	if [[ " $expected " == *" $code "* ]]; then
		ok "$desc ($code)"
	else
		bad "$desc (esperado $expected, obtuvo $code)"
	fi
}

headers_for() {
	curl -sS -m 20 -D - -o /dev/null "$@" 2>/dev/null | tr -d '\r'
}

echo "== Plugin ($BASE) =="

PING_BODY="$(curl -sS -m 20 "$BASE/wp-json/up10/v1/ping" 2>/dev/null || true)"
VERSION="$(printf '%s' "$PING_BODY" | python3 -c 'import json,sys
try:
    print(json.load(sys.stdin).get("data", {}).get("version", ""))
except Exception:
    print("")' 2>/dev/null || true)"

if [[ "$VERSION" == "$EXPECTED_VERSION" ]]; then
	ok "plugin $EXPECTED_VERSION activo"
else
	bad "versión del plugin (esperado $EXPECTED_VERSION, obtuvo '${VERSION:-sin respuesta}')"
fi

expect_status "API propia responde" "200" "$BASE/wp-json/up10/v1/top10"
expect_status "wp/v2 posts bloqueado a anónimos" "401 403" "$BASE/wp-json/wp/v2/posts?per_page=1&cb=$RANDOM"
expect_status "índice /wp-json/ bloqueado a anónimos" "401 403" "$BASE/wp-json/?cb=$RANDOM"
expect_status "wp/v2 media bloqueado a anónimos" "401 403" "$BASE/wp-json/wp/v2/media?per_page=1&cb=$RANDOM"
expect_status "wp/v2 comments bloqueado a anónimos" "401 403" "$BASE/wp-json/wp/v2/comments?per_page=1&cb=$RANDOM"

AUTHOR_RESULT="$(curl -sS -m 20 -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE/?author=1&cb=$RANDOM" 2>/dev/null || true)"
AUTHOR_CODE="${AUTHOR_RESULT%% *}"
AUTHOR_LOCATION="${AUTHOR_RESULT#* }"
if [[ ( "$AUTHOR_CODE" == "301" || "$AUTHOR_CODE" == "404" ) && "$AUTHOR_LOCATION" != *"/author/"* ]]; then
	ok "enumeración ?author bloqueada ($AUTHOR_CODE)"
else
	bad "enumeración ?author (código $AUTHOR_CODE, destino ${AUTHOR_LOCATION:-vacío})"
fi

CORS_GET="$(headers_for -H 'Origin: https://up10-blog.vercel.app' "$BASE/wp-json/up10/v1/top10?cb=$RANDOM")"
if grep -qi '^access-control-allow-origin: \*' <<<"$CORS_GET"; then
	ok "CORS GET público usa *"
else
	bad "CORS GET público no usa *"
fi
if grep -qi '^access-control-allow-credentials:' <<<"$CORS_GET"; then
	bad "CORS GET no debe enviar Allow-Credentials"
else
	ok "CORS GET sin Allow-Credentials"
fi

CORS_EVIL="$(headers_for -X OPTIONS \
	-H 'Origin: https://evil.example' \
	-H 'Access-Control-Request-Method: POST' \
	"$BASE/wp-json/up10/v1/top10?cb=$RANDOM")"
if grep -qi '^access-control-allow-origin:' <<<"$CORS_EVIL"; then
	bad "CORS de origen ajeno debe quedar bloqueado"
else
	ok "CORS de origen ajeno bloqueado"
fi

CORS_ALLOWED="$(headers_for -X OPTIONS \
	-H 'Origin: https://up10-blog.vercel.app' \
	-H 'Access-Control-Request-Method: POST' \
	"$BASE/wp-json/up10/v1/top10?cb=$RANDOM")"
if grep -qi '^access-control-allow-origin: https://up10-blog.vercel.app' <<<"$CORS_ALLOWED"; then
	ok "CORS de origen permitido responde"
else
	bad "CORS de origen permitido no responde"
fi

PING_HEADERS="$(headers_for "$BASE/wp-json/up10/v1/ping")"
for header in "Strict-Transport-Security" "X-Frame-Options" "Referrer-Policy" "Permissions-Policy"; do
	if grep -qi "^${header}:" <<<"$PING_HEADERS"; then
		ok "cabecera $header presente"
	else
		bad "cabecera $header ausente"
	fi
done
if grep -qi '^x-powered-by:' <<<"$PING_HEADERS"; then
	bad "X-Powered-By debe estar oculto"
else
	ok "X-Powered-By oculto"
fi

if [[ "$SCOPE" == "all" ]]; then
	echo
	echo "== Servidor =="

	expect_status "xmlrpc.php bloqueado" "403" "$BASE/xmlrpc.php" "POST"
	expect_status "wp-cron.php bloqueado" "403" "$BASE/wp-cron.php?cb=$RANDOM"
	expect_status "readme.html bloqueado" "403 404" "$BASE/readme.html?cb=$RANDOM"
	expect_status "license.txt bloqueado" "403 404" "$BASE/license.txt?cb=$RANDOM"
fi

echo
echo "Resultado: $PASS OK, $FAIL fallo(s)."
exit $((FAIL > 0 ? 1 : 0))
