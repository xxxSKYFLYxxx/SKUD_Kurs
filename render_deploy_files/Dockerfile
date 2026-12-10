FROM php:8.3-apache

# Включаем mod_rewrite для работы правил .htaccess
RUN a2enmod rewrite

# Настройка PHP: часовой пояс Челябинска и безопасный вывод ошибок в логи
RUN printf "date.timezone = Asia/Yekaterinburg\ndisplay_errors = Off\nlog_errors = On\n" \
    > /usr/local/etc/php/conf.d/custom.ini

# Разрешаем .htaccess и дополнительно закрываем служебные каталоги на уровне Apache
RUN printf "<Directory /var/www/html>\n\
    Options -Indexes +FollowSymLinks\n\
    AllowOverride All\n\
    Require all granted\n\
</Directory>\n\
<DirectoryMatch \"^/var/www/html/(config|database|includes)\">\n\
    Require all denied\n\
</DirectoryMatch>\n" > /etc/apache2/conf-available/app-security.conf \
    && a2enconf app-security

WORKDIR /var/www/html
COPY . /var/www/html/

# Удаляем локальную Windows-БД (если попала в контекст) и даём Apache права на запись в database/
# При первом HTTP-запросе config/db.php автоматически создаст и заполнит SQLite БД
RUN rm -f /var/www/html/database/access_system.sqlite \
    && mkdir -p /var/www/html/database \
    && chown -R www-data:www-data /var/www/html/database \
    && chmod -R 775 /var/www/html/database

# Render передаёт порт в переменной PORT (по умолчанию 10000)
ENV PORT=10000
EXPOSE 10000

CMD ["sh", "-c", "sed -i \"s/Listen 80/Listen ${PORT}/g\" /etc/apache2/ports.conf && sed -i \"s/:80/:${PORT}/g\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
