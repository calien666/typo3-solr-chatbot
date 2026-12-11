#!/bin/sh

#
# Builds a composer instance of TYPO3 v14 with this extension, for the Playwright tests.
#
# Derived from Build/Scripts/setupAcceptanceComposer.sh of the TYPO3 core. The core
# imports its backend environment with packages that are not published
# (typo3tests/dataset-import, typo3tests/playwright-helper); this instance is set up by
# "typo3 setup" with an administrator instead.
#
# Called by runTests.sh inside the PHP container, with the instance path relative to the
# repository root as first argument.
#

set -e

cd "$(dirname $(realpath $0))/../../"

PROJECT_PATH=${1:-.Build/tests/playwright-composer}

mkdir -p "${PROJECT_PATH}"
cd "${PROJECT_PATH}"
rm -rf composer.json composer.lock config/ public/ var/ vendor/

# The extension is required through a path repository pointing at the repository root, so
# the instance always runs the working tree.
# Computed as the core script does: BusyBox realpath in the image has no --relative-to.
RELATIVE_ROOT="$(echo "${PROJECT_PATH}" | sed -e 's/[^\/][^\/]*/../g' -e 's/\/$//')"
cat > composer.json <<EOF
{
    "name": "calien/solr-chatbot-acceptance",
    "description": "TYPO3 instance for the acceptance tests of calien/solr-chatbot",
    "license": "GPL-2.0-or-later",
    "repositories": [
        {
            "type": "path",
            "url": "${RELATIVE_ROOT}",
            "options": {
                "symlink": true
            }
        }
    ],
    "minimum-stability": "dev",
    "prefer-stable": true,
    "config": {
        "allow-plugins": {
            "typo3/class-alias-loader": true,
            "typo3/cms-composer-installers": true
        },
        "sort-packages": true
    },
    "extra": {
        "typo3/cms": {
            "web-dir": "public"
        }
    }
}
EOF

mkdir -p "config/system/"
cat > "config/system/additional.php" <<\EOF
<?php
$GLOBALS['TYPO3_CONF_VARS']['BE']['debug'] = true;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['displayErrors'] = true;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['devIPmask'] = '*';
$GLOBALS['TYPO3_CONF_VARS']['SYS']['exceptionalErrors'] = E_ALL;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['errorHandlerErrors'] = E_ALL;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['trustedHostsPattern'] = '.*';
$GLOBALS['TYPO3_CONF_VARS']['GFX']['processor'] = 'GraphicsMagick';
$GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport'] = 'mbox';
$GLOBALS['TYPO3_CONF_VARS']['MAIL']['transport_mbox_file'] = \TYPO3\CMS\Core\Core\Environment::getVarPath() . '/log/mail.mbox';

// SQLite optimization: enable WAL mode and busy timeout to prevent "database is locked" errors
// `typo3 setup` boots without a configured driver, TYPO3_DB_DRIVER makes the settings apply there as well
if (($GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default']['driver'] ?? '') === 'pdo_sqlite' || getenv('TYPO3_DB_DRIVER') === 'sqlite') {
    $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default']['driverOptions'] = [
        \PDO::ATTR_TIMEOUT => 120,
    ];
    $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Default']['initCommands'] =
        'PRAGMA journal_mode = WAL;' . LF .
        'PRAGMA busy_timeout = 120000;' . LF .
        'PRAGMA synchronous = NORMAL;';
}
EOF

# `composer require` will implicitly perform an initial `composer install` since there is no composer.lock
composer require \
    --no-progress \
    --no-interaction \
    --optimize-autoloader \
    calien/solr-chatbot:@dev \
    typo3/cms-backend:^14.3 \
    typo3/cms-core:^14.3 \
    typo3/cms-extbase:^14.3 \
    typo3/cms-fluid:^14.3 \
    typo3/cms-fluid-styled-content:^14.3 \
    typo3/cms-frontend:^14.3 \
    typo3/cms-install:^14.3

# The credentials are those of Build/tests/playwright/config.ts.
TYPO3_SERVER_TYPE=apache \
TYPO3_PROJECT_NAME="calien/solr-chatbot acceptance" \
TYPO3_SETUP_ADMIN_USERNAME=admin \
TYPO3_SETUP_ADMIN_PASSWORD='SolrChatbot-Test-123!' \
TYPO3_SETUP_ADMIN_EMAIL=admin@example.com \
TYPO3_SETUP_CREATE_SITE="http://web/" \
vendor/bin/typo3 setup --force --no-interaction

# The created site "main" gets the chatbot, with Solr and Ollama answered by the WireMock server of runTests.sh,
# which the acceptance tests stub, and a German language for the language switch of the "Chatbot chunks" module.
php -r '
require "vendor/autoload.php";
$file = "config/sites/main/config.yaml";
$site = Symfony\Component\Yaml\Yaml::parseFile($file);
$site["dependencies"] = ["calien/solr-chatbot"];
$site["solr_enabled_read"] = true;
$site["solr_scheme_read"] = "http";
$site["solr_host_read"] = "mock";
$site["solr_port_read"] = 8080;
$site["languages"][0]["solr_core_read"] = "core_en";
$site["languages"][] = [
    "languageId" => 1,
    "title" => "Deutsch",
    "enabled" => true,
    "base" => "/de/",
    "locale" => "de_DE.UTF-8",
    "flag" => "de",
    "solr_core_read" => "core_de",
];
$site["settings"]["solrChatbot"] = [
    "ollama" => [
        "url" => "http://mock:8080/ollama",
        "embeddingModel" => "embeddinggemma",
    ],
];
file_put_contents($file, Symfony\Component\Yaml\Yaml::dump($site, 99, 2));
'

# Fail early when the extension is not active in the instance.
vendor/bin/typo3 extension:list | grep -q ' solr_chatbot '

# Create favicon.ico to suppress potential javascript errors in console
ln -snf ../vendor/typo3/cms-backend/Resources/Public/Icons/favicon.ico public/favicon.ico
