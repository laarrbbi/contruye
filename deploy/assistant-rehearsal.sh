#!/bin/sh
# Nicolás's evaluation, rehearsed on a scratch database.
#
# The evaluation that opens Nicolás to students is the server's own: deploy.sh runs it on the
# live database, where the pass is recorded. This one asks the same questions to the real
# model from any machine with PHP, Node and the repository, and touches no other database:
# it builds a throwaway SQLite file with the course and its translations, indexes it, checks
# the search, and runs the set. It is how a change to the instructions, the models or the
# search is tried before a deploy, and how the real cost of an answer is measured.
#
# It calls the model, so it costs what an evaluation costs (the last line says how much), and
# it needs ANTHROPIC_API_KEY in the environment: never on the command line, never in a file
# of the repository. The pass it records lives in the scratch file and opens nothing.
#
#   deploy/assistant-rehearsal.sh                      # the whole set
#   deploy/assistant-rehearsal.sh --case=nota-simple   # some cases (never counts as a pass)
#   deploy/assistant-rehearsal.sh --list               # the cases; no key, no call
set -eu
cd "$(dirname "$0")/../api"

if [ "${1:-}" = "--list" ]; then
  exec php artisan assistant:eval --list
fi
if [ -z "${ANTHROPIC_API_KEY:-}" ]; then
  echo "ANTHROPIC_API_KEY is not in the environment: nothing was run and nothing was spent." >&2
  exit 1
fi

DB="${ASSISTANT_REHEARSAL_DB:-${TMPDIR:-/tmp}/construye-assistant-rehearsal.sqlite}"
export APP_ENV=local APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE="$DB" \
  CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=log LOG_CHANNEL=stderr \
  PLANTILLA_TRANSPORT=process
# A clone that was never set up has no settings file, and so no key to sign with.
[ -f .env ] || export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"

echo "▸ A scratch database with the course and its translations: $DB"
rm -f "$DB" && touch "$DB"
php artisan migrate --force > /dev/null
for seeder in ProvinceSeeder CurriculumV2Seeder ChecklistSeeder ProvinceGuideSeeder CourseTranslationSeeder; do
  php artisan db:seed --class="$seeder" --force > /dev/null
done

echo "▸ Its index"
php artisan assistant:index

echo "▸ The evaluation set, asked to the real model (the search check goes first, at no cost)"
php artisan assistant:eval "$@"
