FROM registry.access.redhat.com/ubi9/ubi:latest

# Install EPEL and Remi repositories for PHP 8.3
RUN dnf install -y https://dl.fedoraproject.org/pub/epel/epel-release-latest-9.noarch.rpm && \
    dnf install -y https://rpms.remirepo.net/enterprise/remi-release-9.rpm && \
    dnf module reset php -y && \
    dnf module enable php:remi-8.3 -y

# Install Apache and PHP with required extensions
RUN dnf install -y \
    httpd \
    php \
    php-cli \
    php-common \
    php-gd \
    php-xml \
    php-zip \
    php-mbstring \
    php-json \
    unzip \
    git \
    && dnf clean all

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy composer files
COPY composer.json /var/www/html/

# Install dependencies
RUN composer install --no-dev --optimize-autoloader

# Copy application files
COPY public/ /var/www/html/public/

# Create uploads directory with proper permissions
RUN mkdir -p /var/www/html/uploads && \
    chown -R apache:apache /var/www/html/uploads && \
    chmod -R 755 /var/www/html/uploads && \
    chown -R apache:apache /var/www/html

# Configure Apache DocumentRoot and disable proxy_fcgi
RUN sed -i 's|DocumentRoot "/var/www/html"|DocumentRoot "/var/www/html/public"|g' /etc/httpd/conf/httpd.conf && \
    sed -i 's|<Directory "/var/www/html">|<Directory "/var/www/html/public">|g' /etc/httpd/conf/httpd.conf && \
    sed -i 's|AllowOverride None|AllowOverride All|g' /etc/httpd/conf/httpd.conf && \
    sed -i 's|DirectoryIndex index.html|DirectoryIndex index.php index.html|g' /etc/httpd/conf/httpd.conf && \
    rm -f /etc/httpd/conf.d/php-fpm.conf /etc/httpd/conf.modules.d/15-php-fpm.conf

# Increase PHP upload limits
RUN echo "upload_max_filesize = 50M" >> /etc/php.ini && \
    echo "post_max_size = 50M" >> /etc/php.ini && \
    echo "memory_limit = 256M" >> /etc/php.ini

# Create PHP session directory
RUN mkdir -p /var/lib/php/session /var/lib/php/wsdlcache && \
    chown -R apache:apache /var/lib/php

# Copy and setup startup script
COPY start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh

# Expose port 80
EXPOSE 80

# Run startup script
CMD ["/usr/local/bin/start.sh"]
