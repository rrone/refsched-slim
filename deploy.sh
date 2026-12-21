#!/usr/bin/env bash
## Build the production copy of the Referee Scheduler (Symfony 7.4) in _services/rs.
## Exit immediately if a command exits with a non-zero status.
set -e

web="$HOME"/development/_websites

dev="${web}"/_dev/rsd
prod="${web}"/_services/rs

PHP=/opt/homebrew/etc/php/8.5/conf.d

## clear the screen
printf "\033c"

cd "${dev}"

#echo ">>> Running the test suite..."
php bin/phpunit --display-all-issues --colors=never
#echo

echo ">>> Purge development items..."
## Disable xdebug for composer performance
if [[ -e ${PHP}"/ext-xdebug.ini" ]]
then
    mv "$PHP"/ext-xdebug.ini "$PHP"/ext-xdebug.~ini
fi

## Keep an existing production .env.local. The prod environment itself (APP_ENV=prod) is set by
## "SetEnv" in the rs.vhx.cloud Apache vhost; database credentials come from .env.prod.local.
keep="$(mktemp -d)"
if [[ -f "${prod}/.env.local" ]]
then
    cp -p "${prod}/.env.local" "${keep}/env.local"
fi

echo ">>> Clear distribution folder..."
rm -rf "${prod:?}"
mkdir -p "${prod}"
echo

echo ">>> Copying app to distribution..."
cp -f composer.json composer.lock symfony.lock README.md license.txt "${prod}"
cp -f ./.env "${prod}"/.env
cp -f ./.env.prod.local "${prod}"/.env.prod.local

mkdir "${prod}"/bin
cp bin/console "${prod}"/bin

cp -rf config "${prod}"
cp -rf public "${prod}"
cp -rf src "${prod}"
cp -rf templates "${prod}"
mkdir -p "${prod}"/var/uploads

if [[ -f "${keep}/env.local" ]]
then
    cp -p "${keep}/env.local" "${prod}"/.env.local
fi
rm -rf "${keep}"

echo ">>> Clear distribution config..."
rm -rf "${prod}"/config/packages/dev
rm -rf "${prod}"/config/packages/test
rm -rf "${prod}"/config/routes/dev
echo

echo ">>> Removing OSX jetsam..."
find "${prod}" -type f -name '.DS_Store' -delete
echo

cd "${prod}"
    APP_ENV=prod composer install --no-dev --optimize-autoloader --no-scripts
    APP_ENV=prod php bin/console cache:clear
    APP_ENV=prod php bin/console cache:warmup

    ln -sfn public ../public_html

cd "${dev}"

echo ">>> Re-enable xdebug..."
## Restore xdebug
if [[ -e ${PHP}"/ext-xdebug.~ini" ]]
then
    mv "${PHP}"/ext-xdebug.~ini "${PHP}"/ext-xdebug.ini
fi
echo

echo "...distribution complete"
