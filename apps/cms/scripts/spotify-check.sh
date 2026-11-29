#!/usr/bin/env bash
#
# Verifica las credenciales de Spotify y el acceso a la playlist del Ranking
# UP10 antes de tocar producción. No imprime tokens ni secretos.
#
# Uso (recomendado: el script pregunta y el secreto no queda en el historial):
#   apps/cms/scripts/spotify-check.sh
#
# También acepta variables de entorno o un archivo:
#   UP10_SPOTIFY_CLIENT_ID=... UP10_SPOTIFY_CLIENT_SECRET=... $0
#   UP10_SPOTIFY_ENV_FILE=/ruta/al/archivo.env $0
#
# Opcional:
#   UP10_SPOTIFY_PLAYLIST_ID=<id>   (por defecto, la playlist oficial)

set -euo pipefail

if [[ -n "${UP10_SPOTIFY_ENV_FILE:-}" ]]; then
	if [[ ! -r "$UP10_SPOTIFY_ENV_FILE" ]]; then
		echo "No se puede leer UP10_SPOTIFY_ENV_FILE=$UP10_SPOTIFY_ENV_FILE" >&2
		exit 2
	fi
	set -a
	# shellcheck disable=SC1090
	source "$UP10_SPOTIFY_ENV_FILE"
	set +a
fi

if [[ -z "${UP10_SPOTIFY_CLIENT_ID:-}" || -z "${UP10_SPOTIFY_CLIENT_SECRET:-}" ]]; then
	if [[ -t 0 ]]; then
		echo "Credenciales de la app de Spotify (no se muestran ni se guardan)."
		read -rp "Client ID: " UP10_SPOTIFY_CLIENT_ID
		read -rsp "Client Secret: " UP10_SPOTIFY_CLIENT_SECRET
		echo
	else
		echo "Falta UP10_SPOTIFY_CLIENT_ID o UP10_SPOTIFY_CLIENT_SECRET." >&2
		echo "Uso: $0  (en una terminal interactiva) o define las variables de entorno." >&2
		exit 2
	fi
fi

# Limpia espacios accidentales al copiar/pegar.
UP10_SPOTIFY_CLIENT_ID="${UP10_SPOTIFY_CLIENT_ID//[[:space:]]/}"
UP10_SPOTIFY_CLIENT_SECRET="${UP10_SPOTIFY_CLIENT_SECRET//[[:space:]]/}"

if ! command -v python3 >/dev/null 2>&1; then
	echo "Se requiere python3 para leer las respuestas JSON." >&2
	exit 2
fi

PLAYLIST_ID="${UP10_SPOTIFY_PLAYLIST_ID:-3Iq8oHfADX6oHPi8jYs4vH}"
API="https://api.spotify.com/v1"

# Separa cuerpo y código HTTP de una respuesta de curl.
split_response() {
	RESP_BODY="${1%$'\n'*}"
	RESP_STATUS="${1##*$'\n'}"
}

json_get() {
	python3 -c 'import json,sys
data = json.load(sys.stdin)
value = data.get(sys.argv[1], "")
print(value if isinstance(value, str) else "")' "$1"
}

echo "== Credenciales =="
echo "Client ID: ${UP10_SPOTIFY_CLIENT_ID:0:6}… (${#UP10_SPOTIFY_CLIENT_ID} caracteres)"
echo "Playlist:  $PLAYLIST_ID"
echo

echo "== Token (Client Credentials) =="
BASIC="$(printf '%s:%s' "$UP10_SPOTIFY_CLIENT_ID" "$UP10_SPOTIFY_CLIENT_SECRET" | base64 | tr -d '\n')"
TOKEN_RESPONSE="$(curl -sS -m 20 -w $'\n%{http_code}' -X POST \
	'https://accounts.spotify.com/api/token' \
	-H "Authorization: Basic $BASIC" \
	-H 'Content-Type: application/x-www-form-urlencoded' \
	--data 'grant_type=client_credentials')" || {
	echo "No se pudo conectar con accounts.spotify.com." >&2
	exit 3
}
split_response "$TOKEN_RESPONSE"

if [[ "$RESP_STATUS" != "200" ]]; then
	echo "FALLÓ la autenticación (HTTP $RESP_STATUS)." >&2
	echo "$RESP_BODY" | python3 -c 'import json,sys
try:
    d = json.load(sys.stdin)
except Exception:
    print("Respuesta no JSON."); raise SystemExit
err = d.get("error", d)
print(err if isinstance(err, str) else err.get("message", err))' >&2
	echo >&2
	echo "Revisa que el Client ID/Secret correspondan a la app y que no tengan espacios." >&2
	exit 4
fi

TOKEN="$(printf '%s' "$RESP_BODY" | json_get 'access_token')"

if [[ -z "$TOKEN" ]]; then
	echo "Spotify respondió 200 pero sin access_token." >&2
	exit 4
fi

echo "OK: token obtenido."
echo

echo "== Playlist (GET /playlists/$PLAYLIST_ID/items?limit=10) =="
UA="WordPress/6.8; ${UP10_SITE_URL:-https://up10.cl}"
ITEMS_RESPONSE=""
for attempt in 1 2 3; do
	ITEMS_RESPONSE="$(curl -sS -m 20 -w $'\n%{http_code}' \
		"$API/playlists/$PLAYLIST_ID/items?limit=10" \
		-H "Authorization: Bearer $TOKEN" \
		-H 'Accept: application/json' \
		-A "$UA")" || {
		echo "No se pudo conectar con api.spotify.com." >&2
		exit 3
	}
	split_response "$ITEMS_RESPONSE"
	if [[ "$RESP_STATUS" != "429" && "$RESP_STATUS" != "503" ]]; then
		break
	fi
	if (( attempt < 3 )); then
		echo "Spotify/Cloudflare respondió HTTP $RESP_STATUS; reintentando en $((attempt * 2))s…" >&2
		sleep $((attempt * 2))
	fi
done

case "$RESP_STATUS" in
	200)
		echo "OK: la app puede leer la playlist."
		printf '%s' "$RESP_BODY" | python3 -c 'import json,sys
d = json.load(sys.stdin)
rows = d.get("items", [])
print("Canciones devueltas:", len(rows))
total = d.get("total")
if total is not None:
    print("Total en la playlist:", total)
for i, row in enumerate(rows, 1):
    track = row.get("item") or row.get("track") or {}
    if not track or track.get("is_local"):
        print("%2d. (vacío o canción local)" % i)
        continue
    artists = ", ".join(a.get("name", "") for a in track.get("artists", []))
    print("%2d. %s — %s  [%s]" % (i, track.get("name", "?"), artists, track.get("id", "")))'
		;;
	401)
		echo "FALLÓ: token inválido (HTTP 401)." >&2
		exit 5
		;;
	403)
		echo "FALLÓ: Spotify devolvió 403 (HTTP 403)." >&2
		echo "Causa habitual: una app en modo desarrollo solo puede leer los items" >&2
		echo "de playlists creadas por el dueño de la app o donde sea colaborador." >&2
		echo >&2
		echo "Contexto de la playlist:" >&2
		META_RESPONSE="$(curl -sS -m 20 -w $'\n%{http_code}' \
			"$API/playlists/$PLAYLIST_ID?fields=name,owner(display_name),collaborative,items(total)" \
			-H "Authorization: Bearer $TOKEN" -H 'Accept: application/json')" || true
		split_response "$META_RESPONSE"
		echo "  GET /playlists/$PLAYLIST_ID -> HTTP $RESP_STATUS" >&2
		if [[ "$RESP_STATUS" == "200" ]]; then
			printf '%s' "$RESP_BODY" | python3 -c 'import json,sys
d = json.load(sys.stdin)
print("  Nombre:", d.get("name", "?"))
print("  Dueño: ", d.get("owner", {}).get("display_name", "?"))
print("  Colaborativa:", d.get("collaborative", "?"))
print("  Canciones:", d.get("items", {}).get("total", "?"))' >&2
		else
			echo "  (tampoco se pudo leer el contexto de la playlist)" >&2
		fi
		echo >&2
		echo "Solución: agrega como colaborador de la playlist a la cuenta que creó" >&2
		echo "la app de Spotify (o crea la app con la cuenta dueña de la playlist)." >&2
		echo "Una app en modo desarrollo no puede pedir cuota extendida." >&2
		exit 6
		;;
	404)
		echo "FALLÓ: no se encontró la playlist (HTTP 404)." >&2
		exit 7
		;;
	429)
		echo "FALLÓ: Spotify limitó las solicitudes (HTTP 429). Reintenta en un rato." >&2
		exit 8
		;;
	503)
		echo "FALLÓ: HTTP 503 desde la red de Spotify/Cloudflare." >&2
		echo "No es un problema de credenciales. Suele ser transitorio o de la red/IP:" >&2
		echo "- reintenta en unos minutos;" >&2
		echo "- prueba desde otra red (por ejemplo, hotspot móvil);" >&2
		echo "- si usas VPN/proxy, desactívalo para esta prueba." >&2
		exit 8
		;;
	*)
		echo "FALLÓ: HTTP $RESP_STATUS." >&2
		printf '%s' "$RESP_BODY" | head -c 500 >&2
		echo >&2
		exit 9
		;;
esac

echo
echo "Listo: las credenciales sirven para el sync del Ranking UP10."
