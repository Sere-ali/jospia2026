# ============================================================
# JOSPIA 2026 - Image Docker pour déploiement sur Render.com
# Render n'a pas de runtime PHP natif : ce Dockerfile fournit
# PHP 8.2 + Apache avec l'extension pdo_mysql nécessaire au site.
# ============================================================
FROM php:8.2.35-apache

# Sécurité (octobre 2026) : correctifs PHP2Shell (PHP >= 8.2.35) et certificats racines à jour.
# L'image de base est retirée à chaque build ; on met aussi à jour les certificats et on affiche la version de PHP dans les journaux.
RUN apt-get update && apt-get install -y --no-install-recommends --only-upgrade ca-certificates openssl libssl3 \
    && rm -rf /var/lib/apt/lists/* \
    && php -v | head -1 \
    && php -r 'exit(version_compare(PHP_VERSION, "8.2.35", ">=") ? 0 : 1);'

# Extensions PHP nécessaires (connexion MySQL via PDO)
# GD (freetype/jpeg/webp) : génération des badges et diplômes PDF
RUN apt-get update && apt-get install -y --no-install-recommends libfreetype6-dev libjpeg62-turbo-dev libwebp-dev libpng-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd \
    && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-install pdo pdo_mysql mysqli opcache

# Détection de visage (recadrage automatique des photos sur les badges) : Python + OpenCV (sans interface graphique)
RUN apt-get update && apt-get install -y --no-install-recommends python3 python3-pip \
    && pip3 install --no-cache-dir --break-system-packages opencv-python-headless==4.10.0.84 numpy \
    && rm -rf /var/lib/apt/lists/* /root/.cache

# Détourage des photos (fond retiré, remplacé par un fond neutre) : rembg + modèle u2net, téléchargé au build.
# --no-deps pour ne pas toucher à OpenCV (épinglé ci-dessus) ; les dépendances utiles sont listées ensuite.
RUN pip3 install --no-cache-dir --break-system-packages --no-deps rembg==2.0.91 \
    && pip3 install --no-cache-dir --break-system-packages onnxruntime pooch pymatting scipy scikit-image pillow \
    && mkdir -p /opt/rembg \
    && python3 -c "import urllib.request; urllib.request.urlretrieve('https://github.com/danielgatis/rembg/releases/download/v0.0.0/u2net.onnx', '/opt/rembg/u2net.onnx')" \
    && rm -rf /root/.cache
ENV U2NET_HOME=/opt/rembg

# Active mod_rewrite (non strictement requis par le site, mais utile
# et sans risque si vous ajoutez des règles plus tard)
RUN a2enmod rewrite deflate expires headers

# Évite l'avertissement "Could not reliably determine the server's
# fully qualified domain name" dans les logs Apache
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf

# Réglages PHP : mise en tampon de la sortie (nécessaire pour les redirections
# et session_regenerate_id() après l'affichage de l'en-tête) et erreurs masquées
COPY docker/php-perf.ini /usr/local/etc/php/conf.d/jospia.ini
COPY docker/apache-perf.conf /etc/apache2/conf-available/perf.conf
RUN a2enconf perf && sed -i "s/AllowOverride None/AllowOverride All/" /etc/apache2/apache2.conf

# Copie du code source de l'application
COPY . /var/www/html/

# Le dossier uploads/ doit être accessible en écriture par Apache
# (photos des membres/séminaristes)
RUN chown -R www-data:www-data /var/www/html/uploads \
    && chmod -R 755 /var/www/html/uploads

# Render fournit dynamiquement le port d'écoute via la variable
# d'environnement $PORT (souvent 10000) : ce script adapte la
# configuration Apache à ce port avant de démarrer le serveur.
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 10000
ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
