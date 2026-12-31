FROM dimaip/docker-neos-alpine:latest
ENV PHP_TIMEZONE=Europe/Moscow
ENV AWS_ENDPOINT=https://hb.bizmrg.com
ENV AWS_BACKUP_ARN=s3://psmb-neos-resources/db/psmb/
ENV REPOSITORY_URL=https://github.com/psmb/PsmbDistr
ENV DONT_PUBLISH_PERSISTENT=1
WORKDIR /data/www-provisioned
RUN chown -R 80:80 /composer/ && \
    chown -R 80:80 /data/www-provisioned && \
    /bin/bash -c "source /init-php-conf.sh"
RUN chgrp www-data /var/tmp/nginx && \
    chmod g+x /var/tmp/nginx && \
    install -d -o www-data -g www-data -m 0700 /var/tmp/nginx/psmb-calendar /var/tmp/nginx/psmb-html
COPY server/nginx/crawler-http.conf /etc/nginx/nginx.d/crawler.conf
COPY server/nginx/cache/psmb-calendar-http.conf /etc/nginx/nginx.d/psmb-calendar.conf
COPY server/nginx/cache/psmb-calendar-site.conf /etc/nginx/conf.d/psmb-calendar.conf
COPY server/php-fpm/psmb-calendar.conf /usr/local/etc/php-fpm.d/psmb-calendar.conf
USER 80
COPY --chown=80:80 composer.json /data/www-provisioned/composer.json
COPY --chown=80:80 composer.lock /data/www-provisioned/composer.lock
RUN composer install && \
    rm -rf /composer/cache && \
    mkdir -p /data/www-provisioned/Configuration && \
    cp /Settings.yaml /data/www-provisioned/Configuration/
COPY --chown=80:80 ./ /data/www-provisioned/
RUN composer run-script post-update-cmd && \
    git remote set-url origin $REPOSITORY_URL
USER root
# HEALTHCHECK --interval=30s --timeout=15s --start-period=30s --retries=3 CMD curl -f http://localhost/ | grep "This website is powered by Neos"
