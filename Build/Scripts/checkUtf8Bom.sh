#!/bin/bash

#########################
#
# Check all UTF-8 files do not contain BOM.
#
# Derived from Build/Scripts/checkUtf8Bom.sh of the TYPO3 core. Newer versions of
# "file" print "Unicode text, UTF-8 (with BOM) text" instead of
# "UTF-8 Unicode (with BOM)", so both are matched.
#
##########################

FILES=`find . -type f \
    ! -path "./.Build/*" \
    ! -path "./.git/*" \
    ! -path "./.idea/*" \
    ! -path "./var/*" \
    ! -path "./Build/tests/playwright/node_modules/*" \
    ! -path "./Build/node_modules/*" \
    -print0 | xargs -0 -r -n1 -P8 file {} | grep -E 'UTF-8 Unicode \(with BOM\)|UTF-8 \(with BOM\)'`

if [ -n "${FILES}" ]; then
    echo "Found UTF-8 files with BOM:";
    echo ${FILES};
    exit 1;
fi

exit 0
