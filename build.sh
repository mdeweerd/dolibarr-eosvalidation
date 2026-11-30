#!/usr/bin/env bash
# build.sh - local build: the same checks as the CI lint job, plus the
# PHPUnit test files when a Dolibarr instance is reachable.
# Usage: bash build.sh [DOLIBARR_HTDOCS]
set -u
cd "$(dirname "$0")" || exit 1

command -v php >/dev/null 2>&1 || { echo "php not found: required by the lint and the tests" >&2; exit 1; }

echo "== PHP syntax check (the module and the CI scripts)"
# The same list as .github/workflows/lint.yml: the module layout itself.
find admin class core lib check.php .ci/scripts -type f -name '*.php' -print0 | xargs -0 -r -n1 php -l
status=$?
if [ "${status}" -ne 0 ]; then
	exit "${status}"
fi

# The PHPUnit files need a Dolibarr instance (DOLIBARR_HTDOCS, see
# .github/workflows/test.yml): the argument wins over the environment.
if [ "${1:-}" != "" ]; then
	export DOLIBARR_HTDOCS="${1}"
fi
if [ "${DOLIBARR_HTDOCS:-}" = "" ] || [ ! -f "${DOLIBARR_HTDOCS}/master.inc.php" ]; then
	echo "== PHPUnit skipped: no Dolibarr instance (pass its htdocs path as the argument or through DOLIBARR_HTDOCS)"
	exit 0
fi
command -v curl >/dev/null 2>&1 || { echo "curl not found: required to fetch phpunit" >&2; exit 1; }
curl -fsSLo phpunit.phar https://phar.phpunit.de/phpunit-9.6.29.phar
chmod +x phpunit.phar
echo "== PHPUnit test files (instance ${DOLIBARR_HTDOCS})"
failed=""
for file in test/phpunit/*Test.php; do
	[ -e "${file}" ] || continue
	echo "==== $(basename "${file}")"
	if php phpunit.phar --no-configuration --testdox "${file}"; then
		:
	else
		failed="${failed} $(basename "${file}")"
	fi
done
if [ -n "${failed}" ]; then
	echo "Failed test files:${failed}" >&2
	exit 1
fi
