#!/bin/sh
# Render impose son propre port d'écoute via la variable $PORT
# (Apache écoute sur le port 80 par défaut, il faut l'adapter).
set -e

PORT="${PORT:-10000}"

sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Détourage des photos existantes (fond retiré) : en arrière-plan, après le démarrage d'Apache.
# Idempotent (les photos déjà traitées sont ignorées) ; relancé si la base n'est pas encore prête.
if [ -f /var/www/html/tools/detourer_lot.php ]; then
  ( i=0; while [ $i -lt 10 ]; do sleep 30; runuser -u www-data -- php /var/www/html/tools/detourer_lot.php && break; i=$((i+1)); sleep 60; done ) &
fi

exec "$@"
