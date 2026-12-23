#!/usr/bin/env bash
# Reinicia la demostración, la levanta en segundo plano y ejecuta las pruebas automatizadas.
#   ./tests/ejecutar.sh                 → pruebas en http://127.0.0.1:8095
#   PORT=8099 ./tests/ejecutar.sh       → usa otro puerto
# Deja el informe en tests/resultados.md y el registro del servidor en demo/.run/servidor.log.
# Borra los datos de la demo (demo/.run): no toca private/config.php ni datos reales.
set -euo pipefail
cd "$(dirname "$0")/.."
PORT="${PORT:-8095}"
URL="http://127.0.0.1:$PORT/"

echo "== Revisión de sintaxis PHP"
fail=0
while IFS= read -r f; do php -l "$f" >/dev/null || { php -l "$f"; fail=1; }; done < <(find private public_html demo tests -name '*.php')
[[ $fail -eq 0 ]] || { echo "Hay errores de sintaxis."; exit 1; }
echo "   sin errores"

echo "== Demostración en $URL"
# Varios procesos del servidor integrado, para que la prueba de concurrencia (PA-34) envíe peticiones realmente simultáneas.
PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}" PORT="$PORT" ./demo/levantar.sh --reiniciar > /tmp/ox3-demo-$PORT.out 2> /tmp/ox3-demo-$PORT.log &
PID=$!
trap 'kill $PID 2>/dev/null || true' EXIT
for _ in $(seq 1 60); do
  php -r 'exit(@file_get_contents($argv[1]) === false ? 1 : 0);' "$URL" && break
  sleep 0.5
done

echo "== Pruebas"
status=0
php tests/funcionales.php "$URL" demo/.run/private --informe tests/resultados.md || status=$?

cp /tmp/ox3-demo-$PORT.log demo/.run/servidor.log 2>/dev/null || true
if grep -E "PHP (Fatal error|Parse error|Warning|Notice|Deprecated)" /tmp/ox3-demo-$PORT.log; then
  echo "El servidor registró errores o advertencias PHP durante las pruebas."
  status=1
fi
exit $status
