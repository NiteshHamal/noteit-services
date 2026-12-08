#!/bin/sh
# Runs once, when the MySQL volume is first created: gives the notifier its own database and user
# (database-per-service) next to core's database.
set -eu
mysql -uroot -p"$MYSQL_ROOT_PASSWORD" <<SQL
CREATE DATABASE IF NOT EXISTS \`${NOTIFIER_DB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${NOTIFIER_DB_USERNAME}'@'%' IDENTIFIED BY '${NOTIFIER_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${NOTIFIER_DB_DATABASE}\`.* TO '${NOTIFIER_DB_USERNAME}'@'%';
FLUSH PRIVILEGES;
SQL
