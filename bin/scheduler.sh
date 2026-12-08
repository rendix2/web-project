#!/bin/sh
# Runs `bin/console app:cleanup` once a day, forever. It is the command of a second container made from the web image
# (docker-compose.yml: web-project-scheduler; production: readme.md), so no cron is needed on the server.
# A failed run (for example the database is still starting) is tried again after an hour.
#
# CLEANUP_INTERVAL / CLEANUP_RETRY  seconds between runs / after a failed run
# CLEANUP_COMMAND, CLEANUP_RUNS     another command, stop after that many runs (0 = never): for the test
set -u

interval="${CLEANUP_INTERVAL:-86400}"
retry="${CLEANUP_RETRY:-3600}"
command="${CLEANUP_COMMAND:-php $(dirname "$0")/console app:cleanup --no-interaction}"
max="${CLEANUP_RUNS:-0}"

# development only: temp/ and log/ are shared with the commands run from outside the container
[ -e /.docker-production-build ] || umask 000

# `docker stop` does not wait for the end of the sleep
trap 'exit 0' TERM INT

runs=0

while true; do
    if $command; then
        pause="$interval"
        echo "$(date -Iseconds) cleanup done, next in ${pause}s"
    else
        pause="$retry"
        echo "$(date -Iseconds) cleanup failed, next try in ${pause}s"
    fi

    runs=$((runs + 1))

    if [ "$max" -gt 0 ] && [ "$runs" -ge "$max" ]; then
        exit 0
    fi

    sleep "$pause" &
    wait $!
done
