#!/bin/sh
# Calls `bin/console scheduler:run` (contributte/scheduler) every minute, forever: it runs the jobs that are due (config/ext/scheduler.neon,
# classes in app/ConsoleModule/Jobs). It is the command of a second container made from the web image (docker-compose.yml:
# web-project-scheduler; production: readme.md), so no cron is needed on the server. The scheduler asks the cron expression of every job
# itself. The calls are aligned to the START of a minute (not "a run + sleep 60", which drifts and skips a whole minute now and then), and a job
# that fails is logged by the scheduler (Tracy, log/exception.log) and asked again at its next due time: the cleanup runs every hour for that.
#
# SCHEDULER_INTERVAL                 seconds between the calls (60: the finest cron expression is a minute)
# SCHEDULER_COMMAND, SCHEDULER_RUNS  another command, stop after that many calls (0 = never): for the test
set -u

interval="${SCHEDULER_INTERVAL:-60}"
command="${SCHEDULER_COMMAND:-php $(dirname "$0")/console scheduler:run --no-interaction}"
max="${SCHEDULER_RUNS:-0}"

# development only: temp/ and log/ are shared with the commands run from outside the container
[ -e /.docker-production-build ] || umask 000

# `docker stop` does not wait for the end of the sleep
trap 'exit 0' TERM INT

runs=0

while true; do
    if $command; then
        echo "$(date -Iseconds) scheduler done (a job that failed is in log/exception.log)"
    else
        echo "$(date -Iseconds) scheduler failed, next call in ${interval}s"
    fi

    runs=$((runs + 1))

    if [ "$max" -gt 0 ] && [ "$runs" -ge "$max" ]; then
        exit 0
    fi

    # to the start of the next interval (a minute): the time that the run took does not move the next call
    pause="$interval"
    [ "$interval" -gt 0 ] && pause=$((interval - $(date +%s) % interval))

    sleep "$pause" &
    wait $!
done
