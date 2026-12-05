#!/bin/sh
set -eu

# Un comando explícito (pre-deploy o job de un solo uso) reemplaza al rol.
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

case "${SERVICE_ROLE:-web}" in
    demo-init)
        exec php artisan demo:inicializar --espera="${DB_READY_TIMEOUT:-60}"
        ;;
    migrate)
        exec php artisan migrate --force
        ;;
    web)
        exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
        ;;
    reverb)
        exec php artisan reverb:start \
            --host="${REVERB_SERVER_HOST:-0.0.0.0}" \
            --port="${REVERB_SERVER_PORT:-8080}"
        ;;
    queue)
        exec php artisan queue:work \
            --queue="${QUEUE_WORKER_QUEUES:-realtime,default}" \
            --sleep="${QUEUE_WORKER_SLEEP:-3}" \
            --tries="${QUEUE_WORKER_TRIES:-3}" \
            --timeout="${QUEUE_WORKER_TIMEOUT:-90}"
        ;;
    schedule)
        exec php artisan schedule:work
        ;;
    *)
        printf 'Unsupported SERVICE_ROLE: %s\n' "$SERVICE_ROLE" >&2
        exit 64
        ;;
esac
