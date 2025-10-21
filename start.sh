#!/bin/bash
set -e

# Create PHP-FPM runtime directory
mkdir -p /run/php-fpm
chown apache:apache /run/php-fpm

# Generate mock firewall rules file (simulating firewalld output)
cat > /var/www/html/firewall-rules.txt << 'FIREWALL_EOF'
ushr
  target: default
  icmp-block-inversion: no
  interfaces:
  sources: 4.2.2.2 8.8.8.8
  services:
  ports:
  protocols:
  forward: no
  masquerade: no
  forward-ports:
  source-ports:
  icmp-blocks:
  rich rules:
	rule family="ipv4" source address="4.2.2.2" port port="22" protocol="tcp" accept
	rule family="ipv4" source address="4.2.2.2" port port="22" protocol="udp" accept
	rule family="ipv4" source address="4.2.2.2" port port="1234" protocol="tcp" accept
	rule family="ipv4" source address="4.2.2.2" port port="1234" protocol="udp" accept
	rule family="ipv4" source address="4.2.2.2" port port="3456" protocol="tcp" accept
	rule family="ipv4" source address="4.2.2.2" port port="3456" protocol="udp" accept
	rule family="ipv4" source address="4.2.2.2" port port="8888" protocol="tcp" accept
	rule family="ipv4" source address="4.2.2.2" port port="8888" protocol="udp" accept
	rule family="ipv4" source address="8.8.8.8" port port="22" protocol="tcp" accept
	rule family="ipv4" source address="8.8.8.8" port port="22" protocol="udp" accept
	rule family="ipv4" source address="8.8.8.8" port port="1234" protocol="tcp" accept
	rule family="ipv4" source address="8.8.8.8" port port="1234" protocol="udp" accept
	rule family="ipv4" source address="8.8.8.8" port port="3456" protocol="tcp" accept
	rule family="ipv4" source address="8.8.8.8" port port="3456" protocol="udp" accept
	rule family="ipv4" source address="8.8.8.8" port port="8888" protocol="tcp" accept
	rule family="ipv4" source address="8.8.8.8" port port="8888" protocol="udp" accept

public (active)
  target: default
  icmp-block-inversion: no
  interfaces: eth0
  sources:
  services: dhcpv6-client ssh
  ports:
  protocols:
  forward: no
  masquerade: no
  forward-ports:
  source-ports:
  icmp-blocks:
  rich rules:
FIREWALL_EOF

chown apache:apache /var/www/html/firewall-rules.txt

# Start PHP-FPM
php-fpm -D

# Start Apache in foreground
exec /usr/sbin/httpd -D FOREGROUND
