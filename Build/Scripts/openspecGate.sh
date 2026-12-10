#!/bin/sh

#
# Merge gate of AGENTS.md section 2. Fails when
#   - "openspec validate --all --strict" fails,
#   - "openspec validate --archived" fails (an archived change has unchecked tasks),
#   - a change outside openspec/changes/archive/ has all of its tasks checked, i.e. it is
#     implemented but was not archived.
#
# Called by "Build/Scripts/runTests.sh -s openspecGate" from the repository root, inside the
# Node.js container. The OpenSpec CLI is pinned in Build/package.json.
#

OPENSPEC="Build/node_modules/.bin/openspec"
EXIT_CODE=0

if [ ! -x "${OPENSPEC}" ]; then
    npm --prefix Build ci --no-audit --no-fund || exit 1
fi

export OPENSPEC_TELEMETRY=0

echo "> openspec validate --all --strict"
${OPENSPEC} validate --all --strict --no-interactive || EXIT_CODE=1

echo "> openspec validate --archived"
${OPENSPEC} validate --archived --no-interactive || EXIT_CODE=1

echo "> changes with all tasks checked that are not archived"
for TASKS in openspec/changes/*/tasks.md; do
    [ -f "${TASKS}" ] || continue
    CHANGE=$(basename "$(dirname "${TASKS}")")
    [ "${CHANGE}" = "archive" ] && continue
    OPEN=$(grep -cE '^[[:space:]]*- \[ \]' "${TASKS}")
    DONE=$(grep -cE '^[[:space:]]*- \[[xX]\]' "${TASKS}")
    if [ "${OPEN}" -eq 0 ] && [ "${DONE}" -gt 0 ]; then
        echo "Change \"${CHANGE}\" has all ${DONE} tasks checked but is not archived. Run: openspec archive ${CHANGE} --yes"
        EXIT_CODE=1
    fi
done

exit ${EXIT_CODE}
