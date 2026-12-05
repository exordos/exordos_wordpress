#!/usr/bin/env bash
# The application's first-boot work, run through run.sh (which loads the
# env file and cd's to /opt/wordpress) and retried by bootstrap.sh until
# the database answers. Idempotent: it runs again after every update.

set -eu
set -x

# WordPress reads its settings only as constants in wp-config.php; the
# installer refuses to run without the file (and exits 0 in CLI when it
# is missing), so render it from the environment first.
php /opt/wordpress/exordos/images/render-wp-config.php

# The wp-content root on the data disk (WP_CONTENT_DIR): the directories
# WordPress writes into, and the default themes it ships.
mkdir -p /var/lib/wordpress/wp-content/uploads /var/lib/wordpress/wp-content/upgrade /var/lib/wordpress/wp-content/plugins /var/lib/wordpress/wp-content/themes
cp -rn wp-content/themes/. /var/lib/wordpress/wp-content/themes/
chown -R www-data:www-data /var/lib/wordpress

if [ ! -f /var/lib/wordpress/.installed ]; then
    # The installer has no CLI front end: drive its step 2 the way its
    # web form would. WP_SITEURL is defined (rendered above), so
    # wp_guess_url() needs no request variables here.
    php -r '$_GET["step"]="2"; $_POST=array("weblog_title"=>getenv("WP_SITE_TITLE") ?: "WordPress Site", "user_name"=>getenv("WP_ADMIN_USER") ?: "admin", "admin_password"=>getenv("WP_ADMIN_PASSWORD"), "admin_password2"=>getenv("WP_ADMIN_PASSWORD"), "admin_email"=>getenv("WP_ADMIN_EMAIL") ?: "admin@example.com", "blog_public"=>1, "language"=>"en_US"); require "/opt/wordpress/wp-admin/install.php";'
    # install.php reports failures with wp_die(), which exits 0 on the
    # CLI: verify the administrator row landed before claiming the
    # install, so a failed one is retried instead of marked done.
    db_host="${DB_HOST%%:*}"
    db_port="${DB_PORT:-3306}"
    case "$DB_HOST" in *:*) db_port="${DB_HOST##*:}" ;; esac
    mariadb -h "$db_host" -P "$db_port" -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" \
        -e 'SELECT ID FROM wp_users LIMIT 1' >/dev/null
    touch /var/lib/wordpress/.installed
fi

# After an element update the code on the root disk can be newer than the
# schema on the data disk: run the same silent upgrade the web UI triggers
# (upgrade.php?step=upgrade_db). wp_upgrade() returns without doing
# anything when the schema is already current, so this is idempotent.
php -r '$_GET["step"]="upgrade_db"; require "/opt/wordpress/wp-admin/upgrade.php";'
