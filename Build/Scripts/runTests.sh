#!/usr/bin/env bash

#
# calien/solr-chatbot test runner based on docker or podman.
#
# Derived from Build/Scripts/runTests.sh of the TYPO3 core (14.3) by way of
# calien/notifications. Kept: options, images, the database handling of the functional
# tests and the Playwright setup. Added: a shared WireMock server for the functional
# tests, the integration suite against Solr 10.0 and Ollama, documentation rendering and
# the OpenSpec gate.
#
if [ "${CI}" != "true" ]; then
    trap 'echo "runTests.sh SIGINT signal emitted";cleanUp;exit 2' SIGINT
fi

printSummary() {
    cleanUp

    echo "" >&2
    echo "###########################################################################" >&2
    echo "Result of ${TEST_SUITE}" >&2
    echo "Container runtime: ${CONTAINER_BIN}" >&2
    echo "Container suffix: ${SUFFIX}"
    echo "PHP: ${PHP_VERSION}" >&2
    if [[ ${TEST_SUITE} =~ ^functional$ ]]; then
        case "${DBMS}" in
            mariadb|mysql|postgres)
                echo "DBMS: ${DBMS}  version ${DBMS_VERSION}  driver ${DATABASE_DRIVER}" >&2
                ;;
            sqlite)
                echo "DBMS: ${DBMS}" >&2
                ;;
        esac
    fi
    if [[ ${SUITE_EXIT_CODE} -eq 0 ]]; then
        echo "SUCCESS" >&2
    else
        echo "FAILURE" >&2
    fi
    echo "###########################################################################" >&2
    echo "" >&2
    exit ${SUITE_EXIT_CODE}
}

# Waits for one or more "host port" pairs to accept connections. All pairs are
# probed by a single container: each container attached to or detached from the
# network reconfigures it, which browsers in other containers observe as a
# network change and answer with aborted requests.
waitFor() {
    local HOST
    local PORT
    local TESTCOMMAND=""
    while [[ $# -gt 1 ]]; do
        HOST=${1}
        PORT=${2}
        shift 2
        # 60 rather than the core's 10 seconds: mysql needs 12-13 seconds under docker to
        # initialise a fresh data directory.
        TESTCOMMAND="${TESTCOMMAND}
        COUNT=0;
        while ! nc -z ${HOST} ${PORT}; do
            if [ \"\${COUNT}\" -gt 60 ]; then
              echo \"Can not connect to ${HOST} port ${PORT}. Aborting.\";
              exit 1;
            fi;
            sleep 1;
            COUNT=\$((COUNT + 1));
        done;
    "
    done
    ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name wait-for-${SUFFIX} ${XDEBUG_MODE} -e XDEBUG_CONFIG="${XDEBUG_CONFIG}" ${IMAGE_PHP} /bin/sh -c "${TESTCOMMAND}"
    if [[ $? -gt 0 ]]; then
        # Not "kill -SIGINT -$$": the SIGINT trap is only installed when CI is not "true".
        SUITE_EXIT_CODE=1
        printSummary
    fi
}

# Waits until an HTTP URL answers with a 2xx status, for services whose port opens before
# they are usable (Solr loads its cores after it listens).
waitForHttp() {
    local URL=${1}
    ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name wait-for-http-${SUFFIX} ${IMAGE_PHP} /bin/sh -c "
        COUNT=0;
        while ! curl -sf -o /dev/null ${URL}; do
            if [ \"\${COUNT}\" -gt 120 ]; then
                echo \"${URL} did not answer. Aborting.\";
                exit 1;
            fi;
            sleep 1;
            COUNT=\$((COUNT + 1));
        done;
    "
    if [[ $? -gt 0 ]]; then
        SUITE_EXIT_CODE=1
        printSummary
    fi
}

# Starts Solr 10.0 with the configset and the English and German cores shipped by EXT:solr,
# whose solr.xml enables the language-models module. The data lives in a tmpfs, so nothing
# is written below the repository.
startSolr() {
    local SOLR_SOURCE=${ROOT_DIR}/.Build/vendor/apache-solr-for-typo3/solr/Resources/Private/Solr
    if [ ! -d "${SOLR_SOURCE}" ]; then
        echo "EXT:solr is not installed, run \"Build/Scripts/runTests.sh -s composerInstall\" first." >&2
        SUITE_EXIT_CODE=1
        printSummary
    fi
    ${CONTAINER_BIN} run --rm ${CI_PARAMS} -d --name solr-${SUFFIX} --network ${NETWORK} \
        -v ${SOLR_SOURCE}:/opt/ext-solr:ro --tmpfs /var/solr/data:rw,mode=1777 \
        ${IMAGE_SOLR} /bin/sh -c "cp -r /opt/ext-solr/solr.xml /opt/ext-solr/configsets /opt/ext-solr/typo3lib /var/solr/data/ \
            && mkdir -p /var/solr/data/cores /var/solr/data/data \
            && cp -r /opt/ext-solr/cores/english /opt/ext-solr/cores/german /var/solr/data/cores/ \
            && exec solr-foreground --user-managed" >/dev/null
    waitForHttp "http://solr-${SUFFIX}:8983/solr/core_de/admin/ping"
}

# Starts Ollama and pulls the pinned models. Models are kept in .Build/.cache/ollama, so only
# the first run downloads them.
startOllama() {
    mkdir -p ${ROOT_DIR}/.Build/.cache/ollama
    local OLLAMA_ENV="-e HOME=${ROOT_DIR}/.Build/.cache -e OLLAMA_MODELS=${ROOT_DIR}/.Build/.cache/ollama"
    ${CONTAINER_BIN} run --rm ${CI_PARAMS} -d --name ollama-${SUFFIX} --network ${NETWORK} ${USERSET} \
        -v ${ROOT_DIR}:${ROOT_DIR} ${OLLAMA_ENV} ${IMAGE_OLLAMA} serve >/dev/null
    waitForHttp "http://ollama-${SUFFIX}:11434/api/version"
    for MODEL in ${OLLAMA_EMBEDDING_MODEL} ${OLLAMA_CHAT_MODEL}; do
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name ollama-pull-${SUFFIX} -e OLLAMA_HOST=http://ollama-${SUFFIX}:11434 \
            ${IMAGE_OLLAMA} pull ${MODEL}
        if [[ $? -gt 0 ]]; then
            SUITE_EXIT_CODE=1
            printSummary
        fi
    done
}

# Starts the WireMock server shared by all tests of third-party HTTP APIs and sets
# MOCK_PARAMS, which passes its base URL into the test container. The acceptance
# instance reaches it by its network alias "mock".
startWireMock() {
    ${CONTAINER_BIN} run --rm ${CI_PARAMS} -d --name mock-${SUFFIX} --network ${NETWORK} --network-alias mock \
        -v ${ROOT_DIR}/Build/mocks/wiremock:/home/wiremock:ro ${IMAGE_WIREMOCK} >/dev/null
    waitFor mock-${SUFFIX} 8080
    MOCK_PARAMS="-e MOCK_BASE_URL=http://mock-${SUFFIX}:8080"
}

# Dumps the web and php-fpm container logs of a failed browser test run into the
# log directory of the test instance.
dumpWebContainerLogs() {
    local LOG_DIR=${1}
    mkdir -p "${LOG_DIR}"
    ${CONTAINER_BIN} logs "ac-web-${SUFFIX}" > "${LOG_DIR}/container-ac-web.log" 2>&1
    ${CONTAINER_BIN} logs "ac-phpfpm-${SUFFIX}" > "${LOG_DIR}/container-ac-phpfpm.log" 2>&1
}

cleanUp() {
    echo "Remove container for network \"${NETWORK}\""
    ATTACHED_CONTAINERS=$(${CONTAINER_BIN} ps --filter network=${NETWORK} --format='{{.Names}}')
    for ATTACHED_CONTAINER in ${ATTACHED_CONTAINERS}; do
        ${CONTAINER_BIN} kill ${ATTACHED_CONTAINER} >/dev/null
    done
    if [ ${CONTAINER_BIN} = "docker" ]; then
        ${CONTAINER_BIN} network rm ${NETWORK} >/dev/null
    else
        ${CONTAINER_BIN} network rm -f ${NETWORK} >/dev/null
    fi
}

handleDbmsOptions() {
    # -a, -d, -i depend on each other. Validate input combinations and set defaults.
    case ${DBMS} in
        mariadb)
            [ -z "${DATABASE_DRIVER}" ] && DATABASE_DRIVER="mysqli"
            if [ "${DATABASE_DRIVER}" != "mysqli" ] && [ "${DATABASE_DRIVER}" != "pdo_mysql" ]; then
                echo "Invalid combination -d ${DBMS} -a ${DATABASE_DRIVER}" >&2
                echo >&2
                echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
                exit 1
            fi
            [ -z "${DBMS_VERSION}" ] && DBMS_VERSION="10.4"
            if ! [[ ${DBMS_VERSION} =~ ^(10.4|10.5|10.6|10.7|10.8|10.9|10.10|10.11|11.0|11.1|11.2|11.3|11.4|11.5|11.6|11.7|11.8)$ ]]; then
                echo "Invalid combination -d ${DBMS} -i ${DBMS_VERSION}" >&2
                echo >&2
                echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
                exit 1
            fi
            ;;
        mysql)
            [ -z "${DATABASE_DRIVER}" ] && DATABASE_DRIVER="mysqli"
            if [ "${DATABASE_DRIVER}" != "mysqli" ] && [ "${DATABASE_DRIVER}" != "pdo_mysql" ]; then
                echo "Invalid combination -d ${DBMS} -a ${DATABASE_DRIVER}" >&2
                echo >&2
                echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
                exit 1
            fi
            [ -z "${DBMS_VERSION}" ] && DBMS_VERSION="8.0"
            if ! [[ ${DBMS_VERSION} =~ ^(8.0|8.1|8.2|8.3|8.4)$ ]]; then
                echo "Invalid combination -d ${DBMS} -i ${DBMS_VERSION}" >&2
                echo >&2
                echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
                exit 1
            fi
            ;;
        postgres)
            if [ -n "${DATABASE_DRIVER}" ]; then
                echo "Invalid combination -d ${DBMS} -a ${DATABASE_DRIVER}" >&2
                echo >&2
                echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
                exit 1
            fi
            [ -z "${DBMS_VERSION}" ] && DBMS_VERSION="10"
            if ! [[ ${DBMS_VERSION} =~ ^(10|11|12|13|14|15|16|17|18)$ ]]; then
                echo "Invalid combination -d ${DBMS} -i ${DBMS_VERSION}" >&2
                echo >&2
                echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
                exit 1
            fi
            ;;
        sqlite)
            if [ -n "${DATABASE_DRIVER}" ]; then
                echo "Invalid combination -d ${DBMS} -a ${DATABASE_DRIVER}" >&2
                echo >&2
                echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
                exit 1
            fi
            if [ -n "${DBMS_VERSION}" ]; then
                echo "Invalid combination -d ${DBMS} -i ${DATABASE_DRIVER}" >&2
                echo >&2
                echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
                exit 1
            fi
            ;;
        *)
            echo "Invalid option -d ${DBMS}" >&2
            echo >&2
            echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
            exit 1
            ;;
    esac
}

cleanCacheFiles() {
    echo -n "Clean caches ... "
    rm -rf \
        .Build/.cache \
        .php-cs-fixer.cache
    echo "done"
}

cleanTestFiles() {
    echo -n "Clean test related files ... "
    rm -rf \
        .Build/Web/typo3temp/var/tests/ \
        .Build/tests/ \
        Build/tests/playwright/.auth/
    echo "done"
}

cleanRenderedDocumentation() {
    echo -n "Clean rendered documentation ... "
    rm -rf Documentation-GENERATED-temp
    echo "done"
}

getPhpImageVersion() {
    case ${1} in
        8.2)
            echo -n "1.15"
            ;;
        8.3)
            echo -n "1.16"
            ;;
        8.4)
            echo -n "1.8"
            ;;
        8.5)
            echo -n "1.8"
            ;;
    esac
}

installPlaywrightDependencies() {
    if [[ ! -x "${PLAYWRIGHT_PACKAGE}/node_modules/.bin/playwright" ]]; then
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name playwright-${SUFFIX}-npm-ci \
            -e HOME=${ROOT_DIR}/.Build/.cache \
            ${IMAGE_NODEJS_CHROME} \
            npm --prefix="${PLAYWRIGHT_PACKAGE}" ci
        if [[ $? -ne 0 ]]; then
            SUITE_EXIT_CODE=1
            printSummary
        fi
    fi
}

# Builds a composer instance with this extension, served by apache and php-fpm, and runs
# the Playwright specs against it. SQLite only, as in the core.
runPlaywright() {
    PLAYWRIGHT_INSTANCE=".Build/tests/playwright-composer"
    PLAYWRIGHT_DOCROOT="${ROOT_DIR}/${PLAYWRIGHT_INSTANCE}/public"

    if [ "${PLAYWRIGHT_USE_EXISTING_INSTANCE}x" = "x" ]; then
        rm -rf "${ROOT_DIR}/${PLAYWRIGHT_INSTANCE}" "${ROOT_DIR}/.Build/tests/playwright-reports" "${ROOT_DIR}/.Build/tests/playwright-results"
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name playwright-prepare-${SUFFIX} ${XDEBUG_MODE} -e COMPOSER_CACHE_DIR=${ROOT_DIR}/.Build/.cache/composer ${COMPOSER_AUTH_ENV} -e XDEBUG_CONFIG="${XDEBUG_CONFIG}" -e TYPO3_DB_DRIVER=sqlite ${IMAGE_PHP} "${ROOT_DIR}/Build/Scripts/setupAcceptanceComposer.sh" "${PLAYWRIGHT_INSTANCE}"
        if [[ $? -gt 0 ]]; then
            SUITE_EXIT_CODE=1
            printSummary
        fi
    fi

    installPlaywrightDependencies
    startWireMock

    APACHE_OPTIONS="-v ${ROOT_DIR}/Build/tests/apache/custom.conf:/usr/local/apache2/conf/custom.conf:ro -e APACHE_RUN_USER=#${HOST_UID} -e APACHE_RUN_SERVERNAME=web -e APACHE_RUN_GROUP=#${HOST_PID} -e APACHE_RUN_DOCROOT=${PLAYWRIGHT_DOCROOT} -e PHPFPM_HOST=phpfpm -e PHPFPM_PORT=9000"
    if [[ ${PLAYWRIGHT_PREPARE_ONLY} -eq 1 ]]; then
        APACHE_OPTIONS="${APACHE_OPTIONS} -p 127.0.0.1::80"
    fi

    if [ ${CONTAINER_BIN} = "docker" ]; then
        ${CONTAINER_BIN} run --rm -d --name ac-phpfpm-${SUFFIX} --network ${NETWORK} --network-alias phpfpm --add-host "${CONTAINER_HOST}:host-gateway" ${USERSET} -e PHPFPM_USER=${HOST_UID} -e PHPFPM_GROUP=${HOST_PID} -e PHPFPM_PM_MAX_CHILDREN=50 -e PHPFPM_PM_START_SERVERS=10 -e PHPFPM_PM_MIN_SPARE_SERVERS=5 -e PHPFPM_PM_MAX_SPARE_SERVERS=15 -v ${ROOT_DIR}:${ROOT_DIR} ${IMAGE_PHP} php-fpm ${PHP_FPM_OPTIONS} >/dev/null
        SUITE_EXIT_CODE=$? && [[ "${SUITE_EXIT_CODE}" -ne 0 ]] && printSummary
        ${CONTAINER_BIN} run --rm -d --name ac-web-${SUFFIX} --network ${NETWORK} --network-alias web --add-host "${CONTAINER_HOST}:host-gateway" -v ${ROOT_DIR}:${ROOT_DIR} ${APACHE_OPTIONS} ${IMAGE_APACHE} >/dev/null
        SUITE_EXIT_CODE=$? && [[ "${SUITE_EXIT_CODE}" -ne 0 ]] && printSummary
    else
        ${CONTAINER_BIN} run ${CI_PARAMS} -d --name ac-phpfpm-${SUFFIX} --network ${NETWORK} --network-alias phpfpm ${USERSET} -e PHPFPM_USER=0 -e PHPFPM_GROUP=0 -e PHPFPM_PM_MAX_CHILDREN=50 -e PHPFPM_PM_START_SERVERS=10 -e PHPFPM_PM_MIN_SPARE_SERVERS=5 -e PHPFPM_PM_MAX_SPARE_SERVERS=15 -v ${ROOT_DIR}:${ROOT_DIR} ${IMAGE_PHP} php-fpm -R ${PHP_FPM_OPTIONS} >/dev/null
        SUITE_EXIT_CODE=$? && [[ "${SUITE_EXIT_CODE}" -ne 0 ]] && printSummary
        ${CONTAINER_BIN} run --rm ${CI_PARAMS} -d --name ac-web-${SUFFIX} --network ${NETWORK} --network-alias web -v ${ROOT_DIR}:${ROOT_DIR} ${APACHE_OPTIONS} ${IMAGE_APACHE} >/dev/null
        SUITE_EXIT_CODE=$? && [[ "${SUITE_EXIT_CODE}" -ne 0 ]] && printSummary
    fi

    waitFor phpfpm 9000 web 80

    # Remaining positional arguments (a spec file path, "--grep <pattern>", ...) are
    # forwarded to Playwright as-is. They must come before "--project", which Playwright
    # parses as a variadic option that would otherwise swallow a following file path.
    COMMAND=(npm "--prefix=${PLAYWRIGHT_PACKAGE}" run playwright:run -- "$@" ${PLAYWRIGHT_PROJECT})

    if [[ ${PLAYWRIGHT_PREPARE_ONLY} -eq 0 ]]; then
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name playwright-${SUFFIX} -e CHROME_SANDBOX=false -e CI=1 ${MOCK_PARAMS} ${IMAGE_PLAYWRIGHT} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        if [[ ${SUITE_EXIT_CODE} -ne 0 ]]; then
            dumpWebContainerLogs "${ROOT_DIR}/${PLAYWRIGHT_INSTANCE}/var/log"
        fi
    else
        PLAYWRIGHT_BASE_URL="http://$(${CONTAINER_BIN} port ac-web-${SUFFIX} 80/tcp)/"
        echo
        echo -en "\033[32m✓\033[0m "
        echo "Environment prepared at ${PLAYWRIGHT_BASE_URL}typo3/ (user \"admin\", see Build/tests/playwright/config.ts)."
        echo "Press Enter to run all tests in the container."
        echo
        echo -e "(Press \033[31mControl-C\033[0m to quit, \033[32mEnter\033[0m to run tests in container)"
        while read -r _; do
            ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name playwright-${SUFFIX} -e CHROME_SANDBOX=false -e CI=1 ${MOCK_PARAMS} ${IMAGE_PLAYWRIGHT} "${COMMAND[@]}"
            SUITE_EXIT_CODE=$?
            echo
            echo -e "(Press \033[31mControl-C\033[0m to quit, \033[32mEnter\033[0m to re-run tests in container)"
        done </dev/tty
    fi
}

loadHelp() {
    # Load help text into $HELP
    read -r -d '' HELP <<EOF
calien/solr-chatbot test runner. Executes unit, functional, integration and acceptance
tests, static analysis and code style checks in a container based environment, so that
neither PHP, Composer nor Node.js are needed on the host.

Usage: $0 [options] [file]

Options:
    -s <...>
        Specifies which test suite to run
            - acceptance: Playwright acceptance tests against a composer instance with this extension
            - acceptancePrepare: build the acceptance instance and start the web server only, for
              manual testing, then run the tests on demand
            - buildJs: compile the TypeScript sources 1:1 into Resources/Public/JavaScript
            - cgl: check and fix the code style of all PHP files
            - checkBom: check UTF-8 files do not contain BOM
            - checkExceptionCodes: find duplicate exception codes, and exceptions without code
            - checkIntegrityXliff: check the XLIFF label files for validity
            - checkRst: check the headline adornments of the .rst files
            - checkTestMethodsPrefix: check that no test method starts with "test"
            - clean: clean up cache, testing and documentation related files and folders
            - cleanCache: clean up cache related files and folders
            - cleanRenderedDocumentation: clean up the rendered documentation
            - cleanTests: clean up testing related files and folders
            - composer: "composer" with all remaining arguments dispatched.
              End the options of this script with "--" before composer's own options.
            - composerInstall: "composer install"
            - composerUpdate: "composer update", after removing the vendor tree and the lock file
            - composerValidate: "composer validate"
            - functional: PHP functional tests, with the shared WireMock server (MOCK_BASE_URL)
            - integration: PHP integration tests against Solr 10.0 and Ollama
            - lintJs: lint and type check the TypeScript sources
            - lintPhp: PHP linting
            - lintTypoScript: TypoScript linting
            - npm: "npm" in Build/ with all remaining arguments dispatched
            - npmInstall: "npm ci" in Build/
            - openspecGate: validate the OpenSpec changes and specs, and fail on changes that are
              implemented but not archived
            - phpstan: PHPStan static analysis
            - phpstanGenerateBaseline: regenerate the PHPStan baseline
            - renderDocumentation: render Documentation/ with the official rendering container,
              failing on every warning
            - unit (default): PHP unit tests
            - unitRandom: PHP unit tests in random order, add -o <number> to use a custom seed
            - unitJs: TypeScript unit tests of the frontend client with the Node test runner

    -b <docker|podman>
        Container environment:
            - docker
            - podman

        If not specified, podman will be used if available. Otherwise, docker is used.

    -a <mysqli|pdo_mysql>
        Only with -s functional
        Specifies to use another driver, following combinations are available:
            - mysql
                - mysqli (default)
                - pdo_mysql
            - mariadb
                - mysqli (default)
                - pdo_mysql

    -d <sqlite|mariadb|mysql|postgres>
        Only with -s functional
        Specifies on which DBMS tests are performed
            - sqlite: (default): use sqlite
            - mariadb: use mariadb
            - mysql: use MySQL
            - postgres: use postgres

    -i version
        Specify a specific database version
        With "-d mariadb":
            - 10.4 (default) up to 11.8
        With "-d mysql":
            - 8.0 (default), 8.1, 8.2, 8.3, 8.4
        With "-d postgres":
            - 10 (default) up to 18

    -p <8.2|8.3|8.4|8.5>
        Specifies the PHP minor version to be used
            - 8.2: (default) use PHP 8.2
            - 8.3: use PHP 8.3
            - 8.4: use PHP 8.4
            - 8.5: use PHP 8.5

    -x
        Only with -s functional|unit|unitRandom|integration|acceptance
        Send information to host instance for test or system under test break points. This is especially
        useful if a local PhpStorm instance is listening on default xdebug port 9003. A different port
        can be selected with -y

    -y <port>
        Send xdebug information to a different port than default 9003 if an IDE like PhpStorm
        is not listening on default port.

    -n
        Only with -s cgl
        Activate dry-run in CGL check that does not actively change files and only prints broken ones.

    -u
        Update existing typo3/core-testing-*:latest container images and remove dangling local volumes.

    -h
        Show this help.

Examples:
    # Run unit tests using PHP 8.2
    ./Build/Scripts/runTests.sh -s unit

    # Run functional tests on postgres 17 with PHP 8.5
    ./Build/Scripts/runTests.sh -s functional -d postgres -i 17 -p 8.5

    # Run functional tests of one file with xdebug
    ./Build/Scripts/runTests.sh -x -s functional Tests/Functional/SomeTest.php

    # Check the code style without changing files
    ./Build/Scripts/runTests.sh -s cgl -n

    # Run the acceptance tests, or one spec of them
    ./Build/Scripts/runTests.sh -s acceptance
    ./Build/Scripts/runTests.sh -s acceptance Build/tests/playwright/e2e/backend.spec.ts
EOF
}

# Test if docker exists, else exit out with error
if ! type "docker" >/dev/null 2>&1 && ! type "podman" >/dev/null 2>&1; then
    echo "This script relies on docker or podman. Please install" >&2
    exit 1
fi

# Go to the directory this script is located, so everything else is relative
# to this dir, no matter from where this script is called, then go up two dirs.
THIS_SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" >/dev/null && pwd)"
cd "$THIS_SCRIPT_DIR" || exit 1
cd ../../ || exit 1
ROOT_DIR="${PWD}"
PLAYWRIGHT_PACKAGE="${ROOT_DIR}/Build/tests/playwright"

# Default variables
TEST_SUITE="unit"
DBMS="sqlite"
DBMS_VERSION=""
PHP_VERSION="8.2"
PHP_XDEBUG_ON=0
PHP_XDEBUG_PORT=9003
CGLCHECK_DRY_RUN=""
DATABASE_DRIVER=""
PHPUNIT_RANDOM=""
PLAYWRIGHT_PREPARE_ONLY=0
CONTAINER_BIN=""
COMPOSER_ROOT_VERSION="0.1.x-dev"
CONTAINER_INTERACTIVE="-it --init"
HOST_UID=$(id -u)
HOST_PID=$(id -g)
USERSET=""
CI_PARAMS="${CI_PARAMS:-}"
SUFFIX=$(echo $RANDOM)
NETWORK="calien-solr-chatbot-${SUFFIX}"
CONTAINER_HOST="host.docker.internal"
MOCK_PARAMS=""

# Option parsing updates above default vars
# Reset in case getopts has been used previously in the shell
OPTIND=1
# Array for invalid options
INVALID_OPTIONS=()
# Simple option parsing based on getopts (! not getopt)
while getopts ":a:b:s:d:i:p:o:xy:nhu" OPT; do
    case ${OPT} in
        s)
            TEST_SUITE=${OPTARG}
            ;;
        b)
            if ! [[ ${OPTARG} =~ ^(docker|podman)$ ]]; then
                INVALID_OPTIONS+=("${OPTARG}")
            fi
            CONTAINER_BIN=${OPTARG}
            ;;
        a)
            DATABASE_DRIVER=${OPTARG}
            ;;
        d)
            DBMS=${OPTARG}
            ;;
        i)
            DBMS_VERSION=${OPTARG}
            ;;
        p)
            PHP_VERSION=${OPTARG}
            if ! [[ ${PHP_VERSION} =~ ^(8.2|8.3|8.4|8.5)$ ]]; then
                INVALID_OPTIONS+=("${OPTARG}")
            fi
            ;;
        o)
            PHPUNIT_RANDOM="--random-order-seed=${OPTARG}"
            ;;
        x)
            PHP_XDEBUG_ON=1
            ;;
        y)
            PHP_XDEBUG_PORT=${OPTARG}
            ;;
        n)
            CGLCHECK_DRY_RUN="-n"
            ;;
        h)
            loadHelp
            echo "${HELP}"
            exit 0
            ;;
        u)
            TEST_SUITE=update
            ;;
        \?)
            INVALID_OPTIONS+=("${OPTARG}")
            ;;
        :)
            INVALID_OPTIONS+=("${OPTARG}")
            ;;
    esac
done

# Exit on invalid options
if [ ${#INVALID_OPTIONS[@]} -ne 0 ]; then
    echo "Invalid option(s):" >&2
    for I in "${INVALID_OPTIONS[@]}"; do
        echo "-"${I} >&2
    done
    echo >&2
    echo "Use \"Build/Scripts/runTests.sh -h\" to display help and valid options" >&2
    exit 1
fi

handleDbmsOptions

if [ "${CI}" == "true" ]; then
    CONTAINER_INTERACTIVE=""
elif [ ! -t 0 ] || [ ! -t 1 ]; then
    # If stdin or stdout is not a TTY (e.g. a script runner, pipe, or non-interactive shell),
    # drop the interactive "-it" flags automatically to avoid podman warning "The input device
    # is not a TTY." and docker failure, and to keep composer from waiting for an answer to a
    # plugin trust question nobody gives. Keep "--init" so signals still reach the process.
    CONTAINER_INTERACTIVE="--init"
fi

# determine default container binary to use: 1. podman 2. docker
if [[ -z "${CONTAINER_BIN}" ]]; then
    if type "podman" >/dev/null 2>&1; then
        CONTAINER_BIN="podman"
    elif type "docker" >/dev/null 2>&1; then
        CONTAINER_BIN="docker"
    fi
fi

if [ "$(uname)" != "Darwin" ] && [ "${CONTAINER_BIN}" = "docker" ]; then
    # Run docker jobs as current user to prevent permission issues. Not needed with podman.
    USERSET="--user $HOST_UID"
fi

if ! type ${CONTAINER_BIN} >/dev/null 2>&1; then
    echo "Selected container environment \"${CONTAINER_BIN}\" not found. Please install or use -b option to select one." >&2
    exit 1
fi

# Forward COMPOSER_AUTH by name only, so the token never appears on a command line or in a process list.
COMPOSER_AUTH_ENV=""
if [ -n "${COMPOSER_AUTH:-}" ]; then
    COMPOSER_AUTH_ENV="-e COMPOSER_AUTH"
fi

IMAGE_APACHE="ghcr.io/typo3/core-testing-apache24:1.7"
IMAGE_PHP="ghcr.io/typo3/core-testing-$(echo "php${PHP_VERSION}" | sed -e 's/\.//'):$(getPhpImageVersion $PHP_VERSION)"
IMAGE_NODEJS="ghcr.io/typo3/core-testing-nodejs24:1.1"
IMAGE_NODEJS_CHROME="ghcr.io/typo3/core-testing-nodejs24-chrome:1.1"
# Keep the Playwright version in sync with Build/tests/playwright/package.json
IMAGE_PLAYWRIGHT="mcr.microsoft.com/playwright:v1.56.1-noble"
IMAGE_MARIADB="docker.io/mariadb:${DBMS_VERSION}"
IMAGE_MYSQL="docker.io/mysql:${DBMS_VERSION}"
IMAGE_POSTGRES="docker.io/postgres:${DBMS_VERSION}-alpine"
IMAGE_RSTRENDERING="ghcr.io/typo3-documentation/render-guides:0.40"
IMAGE_WIREMOCK="docker.io/wiremock/wiremock:3.13.2"
# Solr 10.0 only: 10.1 renamed the language-models classes the EXT:solr 14 configset uses.
IMAGE_SOLR="docker.io/solr:10.0.0"
IMAGE_OLLAMA="docker.io/ollama/ollama:0.40.21"
# Pinned models of the integration suite; the embedding model must return 768 dimensions,
# the default of solr.vector.dimension.
OLLAMA_EMBEDDING_MODEL="embeddinggemma:300m"
OLLAMA_CHAT_MODEL="qwen3:4b-instruct-2507-q4_K_M"
# PostgreSQL 18 moved `PGDATA` and refuses to start with a mount at the old location.
POSTGRES_TMPFS_MOUNT="/var/lib/postgresql/data"
if [ "${DBMS}" = "postgres" ] && [ "${DBMS_VERSION}" -ge 18 ]; then
    POSTGRES_TMPFS_MOUNT="/var/lib/postgresql"
fi

# Remove handled options and leaving the rest in the line, so it can be passed raw to commands
shift $((OPTIND - 1))

# Create .cache dir: composer and npm need this.
mkdir -p .Build/.cache
mkdir -p .Build/Web/typo3temp/var/tests

${CONTAINER_BIN} network create ${NETWORK} >/dev/null

if [ ${CONTAINER_BIN} = "docker" ]; then
    # docker needs the add-host for xdebug remote debugging. podman has host.container.internal built in
    CONTAINER_COMMON_PARAMS="${CONTAINER_INTERACTIVE} ${CI_PARAMS} --rm --network ${NETWORK} --add-host "${CONTAINER_HOST}:host-gateway" ${USERSET} -v ${ROOT_DIR}:${ROOT_DIR} -w ${ROOT_DIR}"
    TMPFS_MOUNT_OPTIONS="rw,noexec,nosuid,uid=${HOST_UID},gid=${HOST_PID},mode=1777"
else
    # podman
    CONTAINER_HOST="host.containers.internal"
    CONTAINER_COMMON_PARAMS="${CONTAINER_INTERACTIVE} ${CI_PARAMS} --rm --network ${NETWORK} -v ${ROOT_DIR}:${ROOT_DIR} -w ${ROOT_DIR}"
    TMPFS_MOUNT_OPTIONS="rw,noexec,nosuid,mode=1777"
fi
COMPOSER_PARAMS="-e COMPOSER_CACHE_DIR=.Build/.cache/composer -e COMPOSER_ROOT_VERSION=${COMPOSER_ROOT_VERSION} ${COMPOSER_AUTH_ENV}"

if [ ${PHP_XDEBUG_ON} -eq 0 ]; then
    XDEBUG_MODE="-e XDEBUG_MODE=off"
    XDEBUG_CONFIG=" "
    PHP_FPM_OPTIONS="-d xdebug.mode=off"
else
    XDEBUG_MODE="-e XDEBUG_MODE=debug -e XDEBUG_TRIGGER=foo"
    XDEBUG_CONFIG="client_port=${PHP_XDEBUG_PORT} client_host=${CONTAINER_HOST}"
    PHP_FPM_OPTIONS="-d xdebug.mode=debug -d xdebug.start_with_request=yes -d xdebug.client_host=${CONTAINER_HOST} -d xdebug.client_port=${PHP_XDEBUG_PORT} -d memory_limit=256M"
fi

# Suite execution
case ${TEST_SUITE} in
    acceptance)
        PLAYWRIGHT_PROJECT="--project e2e"
        PLAYWRIGHT_PREPARE_ONLY=0
        runPlaywright "$@"
        ;;
    acceptancePrepare)
        PLAYWRIGHT_PROJECT="--project e2e"
        PLAYWRIGHT_PREPARE_ONLY=1
        runPlaywright "$@"
        ;;
    cgl)
        # Active dry-run for cgl needs not "-n" but specific options
        if [ -n "${CGLCHECK_DRY_RUN}" ]; then
            CGLCHECK_DRY_RUN="--dry-run --diff"
        fi
        COMMAND="php -dxdebug.mode=off .Build/bin/php-cs-fixer fix -v ${CGLCHECK_DRY_RUN} --config=Build/php-cs-fixer/config.php --using-cache=no"
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name cgl-${SUFFIX} ${IMAGE_PHP} ${COMMAND}
        SUITE_EXIT_CODE=$?
        ;;
    checkBom)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name check-utf8bom-${SUFFIX} ${IMAGE_PHP} Build/Scripts/checkUtf8Bom.sh
        SUITE_EXIT_CODE=$?
        ;;
    checkTestMethodsPrefix)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name check-test-methods-prefix-${SUFFIX} ${IMAGE_PHP} php -dxdebug.mode=off Build/Scripts/testMethodPrefixChecker.php
        SUITE_EXIT_CODE=$?
        ;;
    checkIntegrityXliff)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name check-integrity-xliff-${SUFFIX} ${IMAGE_PHP} php -dxdebug.mode=off Build/Scripts/checkIntegrityXliff.php
        SUITE_EXIT_CODE=$?
        ;;
    checkExceptionCodes)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name check-exception-codes-${SUFFIX} ${IMAGE_PHP} Build/Scripts/duplicateExceptionCodeCheck.sh
        SUITE_EXIT_CODE=$?
        ;;
    checkRst)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name check-rst-${SUFFIX} ${IMAGE_PHP} php -dxdebug.mode=off Build/Scripts/validateRstFiles.php
        SUITE_EXIT_CODE=$?
        ;;
    clean)
        cleanCacheFiles
        cleanTestFiles
        cleanRenderedDocumentation
        ;;
    cleanCache)
        cleanCacheFiles
        ;;
    cleanRenderedDocumentation)
        cleanRenderedDocumentation
        ;;
    cleanTests)
        cleanTestFiles
        ;;
    composer)
        COMMAND=(composer "$@")
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name composer-${SUFFIX} ${COMPOSER_PARAMS} ${IMAGE_PHP} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        ;;
    composerInstall)
        COMMAND=(composer install --no-progress --no-interaction "$@")
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name composer-install-${SUFFIX} ${COMPOSER_PARAMS} ${IMAGE_PHP} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        ;;
    composerUpdate)
        # The vendor tree must go, not just the lock file: Composer boots plugins from it before
        # resolving. ".Build/.cache" is kept so the reinstall is served from the local Composer cache.
        rm -rf .Build/vendor .Build/bin composer.lock
        COMMAND=(composer update --no-progress --no-interaction "$@")
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name composer-update-${SUFFIX} ${COMPOSER_PARAMS} ${IMAGE_PHP} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        ;;
    composerValidate)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name composer-validate-${SUFFIX} ${COMPOSER_PARAMS} ${IMAGE_PHP} composer validate --no-check-lock
        SUITE_EXIT_CODE=$?
        ;;
    functional)
        startWireMock
        COMMAND=(.Build/bin/phpunit -c Build/phpunit/FunctionalTests.xml --exclude-group not-${DBMS} "$@")
        case ${DBMS} in
            mariadb)
                echo "Using driver: ${DATABASE_DRIVER}"
                ${CONTAINER_BIN} run --rm ${CI_PARAMS} --name mariadb-func-${SUFFIX} --network ${NETWORK} -d -e MYSQL_ROOT_PASSWORD=funcp --tmpfs /var/lib/mysql/:rw,noexec,nosuid ${IMAGE_MARIADB} >/dev/null
                waitFor mariadb-func-${SUFFIX} 3306
                CONTAINERPARAMS="-e typo3DatabaseDriver=${DATABASE_DRIVER} -e typo3DatabaseName=func_test -e typo3DatabaseUsername=root -e typo3DatabaseHost=mariadb-func-${SUFFIX} -e typo3DatabasePassword=funcp"
                ;;
            mysql)
                echo "Using driver: ${DATABASE_DRIVER}"
                ${CONTAINER_BIN} run --rm ${CI_PARAMS} --name mysql-func-${SUFFIX} --network ${NETWORK} -d -e MYSQL_ROOT_PASSWORD=funcp --tmpfs /var/lib/mysql/:rw,noexec,nosuid ${IMAGE_MYSQL} >/dev/null
                waitFor mysql-func-${SUFFIX} 3306
                CONTAINERPARAMS="-e typo3DatabaseDriver=${DATABASE_DRIVER} -e typo3DatabaseName=func_test -e typo3DatabaseUsername=root -e typo3DatabaseHost=mysql-func-${SUFFIX} -e typo3DatabasePassword=funcp"
                ;;
            postgres)
                ${CONTAINER_BIN} run --rm ${CI_PARAMS} --name postgres-func-${SUFFIX} --network ${NETWORK} -d -e POSTGRES_PASSWORD=funcp -e POSTGRES_USER=funcu --tmpfs ${POSTGRES_TMPFS_MOUNT}:rw,noexec,nosuid ${IMAGE_POSTGRES} >/dev/null
                waitFor postgres-func-${SUFFIX} 5432
                CONTAINERPARAMS="-e typo3DatabaseDriver=pdo_pgsql -e typo3DatabaseName=bamboo -e typo3DatabaseUsername=funcu -e typo3DatabaseHost=postgres-func-${SUFFIX} -e typo3DatabasePassword=funcp"
                ;;
            sqlite)
                # create sqlite tmpfs mount typo3temp/var/tests/functional-sqlite-dbs/ to avoid permission issues
                mkdir -p "${ROOT_DIR}/.Build/Web/typo3temp/var/tests/functional-sqlite-dbs/"
                CONTAINERPARAMS="-e typo3DatabaseDriver=pdo_sqlite --tmpfs ${ROOT_DIR}/.Build/Web/typo3temp/var/tests/functional-sqlite-dbs/:${TMPFS_MOUNT_OPTIONS}"
                ;;
        esac
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name functional-${SUFFIX} ${XDEBUG_MODE} -e XDEBUG_CONFIG="${XDEBUG_CONFIG}" ${CONTAINERPARAMS} ${MOCK_PARAMS} ${IMAGE_PHP} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        ;;
    buildJs)
        COMMAND="[ -e node_modules/.bin/tsc ] || npm ci || exit 1; npm run build"
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} -w ${ROOT_DIR}/Build -e HOME=${ROOT_DIR}/.Build/.cache --name build-js-${SUFFIX} ${IMAGE_NODEJS} /bin/sh -c "${COMMAND}"
        SUITE_EXIT_CODE=$?
        ;;
    integration)
        startSolr
        startOllama
        mkdir -p "${ROOT_DIR}/.Build/Web/typo3temp/var/tests/functional-sqlite-dbs/"
        CONTAINERPARAMS="-e typo3DatabaseDriver=pdo_sqlite --tmpfs ${ROOT_DIR}/.Build/Web/typo3temp/var/tests/functional-sqlite-dbs/:${TMPFS_MOUNT_OPTIONS}"
        INTEGRATION_PARAMS="-e SOLR_HOST=solr-${SUFFIX} -e SOLR_PORT=8983 -e OLLAMA_URL=http://ollama-${SUFFIX}:11434 -e OLLAMA_EMBEDDING_MODEL=${OLLAMA_EMBEDDING_MODEL} -e OLLAMA_CHAT_MODEL=${OLLAMA_CHAT_MODEL}"
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name integration-${SUFFIX} ${XDEBUG_MODE} -e XDEBUG_CONFIG="${XDEBUG_CONFIG}" ${CONTAINERPARAMS} ${INTEGRATION_PARAMS} ${IMAGE_PHP} .Build/bin/phpunit -c Build/phpunit/IntegrationTests.xml "$@"
        SUITE_EXIT_CODE=$?
        if [[ ${SUITE_EXIT_CODE} -ne 0 ]]; then
            mkdir -p "${ROOT_DIR}/.Build/tests/integration-logs"
            ${CONTAINER_BIN} logs "solr-${SUFFIX}" > "${ROOT_DIR}/.Build/tests/integration-logs/solr.log" 2>&1
            ${CONTAINER_BIN} logs "ollama-${SUFFIX}" > "${ROOT_DIR}/.Build/tests/integration-logs/ollama.log" 2>&1
        fi
        ;;
    unitJs)
        COMMAND="[ -e node_modules/.bin/tsc ] || npm ci || exit 1; npm test"
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} -w ${ROOT_DIR}/Build -e HOME=${ROOT_DIR}/.Build/.cache --name unit-js-${SUFFIX} ${IMAGE_NODEJS} /bin/sh -c "${COMMAND}"
        SUITE_EXIT_CODE=$?
        ;;
    lintJs)
        COMMAND="[ -e node_modules/.bin/eslint ] || npm ci || exit 1; npm run lint"
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} -w ${ROOT_DIR}/Build -e HOME=${ROOT_DIR}/.Build/.cache --name lint-js-${SUFFIX} ${IMAGE_NODEJS} /bin/sh -c "${COMMAND}"
        SUITE_EXIT_CODE=$?
        ;;
    npm)
        COMMAND=(npm "$@")
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} -w ${ROOT_DIR}/Build -e HOME=${ROOT_DIR}/.Build/.cache --name npm-${SUFFIX} ${IMAGE_NODEJS} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        ;;
    npmInstall)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} -w ${ROOT_DIR}/Build -e HOME=${ROOT_DIR}/.Build/.cache --name npm-install-${SUFFIX} ${IMAGE_NODEJS} npm ci
        SUITE_EXIT_CODE=$?
        ;;
    lintPhp)
        COMMAND="php -v | grep '^PHP'; find . -name \\*.php ! -path './.Build/*' ! -path './var/*' ! -path './Build/tests/playwright/node_modules/*' ! -path './Build/node_modules/*' -print0 | xargs -0 -r -n1 -P"'$(nproc 2>/dev/null || echo 4)'" php -dxdebug.mode=off -l >/dev/null"
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name lint-php-${SUFFIX} ${IMAGE_PHP} /bin/sh -c "${COMMAND}"
        SUITE_EXIT_CODE=$?
        ;;
    lintTypoScript)
        COMMAND=(php -dxdebug.mode=off .Build/bin/typoscript-lint --ansi --fail-on-warnings --config=Build/typoscript-lint/typoscript-lint.yml "$@")
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name lint-typoscript-${SUFFIX} ${IMAGE_PHP} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        ;;
    openspecGate)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} -e HOME=${ROOT_DIR}/.Build/.cache --name openspec-gate-${SUFFIX} ${IMAGE_NODEJS} Build/Scripts/openspecGate.sh
        SUITE_EXIT_CODE=$?
        ;;
    phpstan)
        COMMAND=(php -dxdebug.mode=off .Build/bin/phpstan analyse -c Build/phpstan/phpstan.neon --verbose --no-interaction --no-progress --memory-limit 4G "$@")
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name phpstan-${SUFFIX} ${IMAGE_PHP} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        ;;
    phpstanGenerateBaseline)
        COMMAND=(php -dxdebug.mode=off .Build/bin/phpstan analyse -c Build/phpstan/phpstan.neon --verbose --no-interaction --no-progress --memory-limit 4G --allow-empty-baseline --generate-baseline=Build/phpstan/phpstan-baseline.neon "$@")
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name phpstan-baseline-${SUFFIX} ${IMAGE_PHP} "${COMMAND[@]}"
        SUITE_EXIT_CODE=$?
        ;;
    renderDocumentation)
        ${CONTAINER_BIN} run ${CONTAINER_INTERACTIVE} ${CI_PARAMS} --rm --name render-documentation-${SUFFIX} ${USERSET} -v ${ROOT_DIR}:/project -w /project ${IMAGE_RSTRENDERING} --fail-on-log --fail-on-error --no-progress --config=Documentation Documentation
        SUITE_EXIT_CODE=$?
        ;;
    unit)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name unit-${SUFFIX} ${XDEBUG_MODE} -e XDEBUG_CONFIG="${XDEBUG_CONFIG}" ${IMAGE_PHP} .Build/bin/phpunit -c Build/phpunit/UnitTests.xml "$@"
        SUITE_EXIT_CODE=$?
        ;;
    unitRandom)
        ${CONTAINER_BIN} run ${CONTAINER_COMMON_PARAMS} --name unit-random-${SUFFIX} ${XDEBUG_MODE} -e XDEBUG_CONFIG="${XDEBUG_CONFIG}" ${IMAGE_PHP} .Build/bin/phpunit -c Build/phpunit/UnitTests.xml --order-by=random ${PHPUNIT_RANDOM} "$@"
        SUITE_EXIT_CODE=$?
        ;;
    update)
        # pull typo3/core-testing-* versions of those ones that exist locally
        echo "> pull ghcr.io/typo3/core-testing-* versions of those ones that exist locally"
        ${CONTAINER_BIN} images "ghcr.io/typo3/core-testing-*" --format "{{.Repository}}:{{.Tag}}" | xargs -I {} ${CONTAINER_BIN} pull {}
        echo ""
        # remove "dangling" typo3/core-testing-* images (those tagged as <none>)
        echo "> remove \"dangling\" ghcr.io/typo3/core-testing-* images (those tagged as <none>)"
        ${CONTAINER_BIN} images --filter "reference=ghcr.io/typo3/core-testing-*" --filter "dangling=true" --format "{{.ID}}" | xargs -I {} ${CONTAINER_BIN} rmi -f {}
        echo ""
        ;;
    *)
        loadHelp
        echo "Invalid -s option argument ${TEST_SUITE}" >&2
        echo >&2
        echo "${HELP}" >&2
        cleanUp
        exit 1
        ;;
esac

# Cleanup, print summary && exit with exitcode
printSummary
